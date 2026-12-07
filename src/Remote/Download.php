<?php
/**
 * Fetching a file from an address somebody gave, onto this disk.
 *
 * @package   SugarCommerce\Network
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     1.4.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Network\Remote;

use WP_Error;

/**
 * A picture or a file to sell, given as a link by somebody -- an assistant
 * building a shop, a command, an import -- and fetched by the server. Core's
 * download_url() is the obvious call and the wrong one: it asks the address
 * whatever it is (its "safe" check is one gethostbyname()), follows five
 * redirects unchecked, and reads as much as the other end sends.
 *
 * Every request goes through {@see SafeUrl} -- http or https, public
 * addresses only, each redirect checked again, never a metadata service --
 * and the body is streamed to a temporary file and cut off one byte past
 * the limit, so a server that sends forever costs the limit and no more.
 *
 * What comes back is the file and what is known about it: the name it gave
 * (`Content-Disposition`, else the last part of the address), the type it
 * said and its size. Whether that name or type is one the caller takes is
 * the caller's decision; the file is the caller's to move or delete.
 *
 *     $fetch = ( new Download( max_bytes: 50 * MB_IN_BYTES ) )->fetch( $url );
 *
 *     if ( is_wp_error( $fetch ) ) { … }      // in words the person who gave the link can read
 *     $fetch['path'];                        // a temporary file
 *     $fetch['name'];                        // 'Drum-Kit.zip'
 *
 * @since 1.4.0
 */
final class Download {

	/**
	 * How the address is asked.
	 *
	 * @var SafeUrl
	 */
	private readonly SafeUrl $guard;

	/**
	 * A downloader with a size limit, a timeout and a redirect allowance.
	 *
	 * @since 1.4.0
	 *
	 * @param SafeUrl|null $guard     How the address is checked and asked.
	 *                                Public http and https by default.
	 * @param int          $max_bytes The most a file may be; nought for no
	 *                                limit.
	 * @param int          $timeout   Seconds to wait for the whole file.
	 * @param int          $redirects Redirects to follow, each checked.
	 */
	public function __construct(
		?SafeUrl $guard = null,
		private readonly int $max_bytes = 0,
		private readonly int $timeout = 60,
		private readonly int $redirects = 3,
	) {
		$this->guard = $guard ?? new SafeUrl();
	}

	/**
	 * Fetch an address into a temporary file.
	 *
	 * @since 1.4.0
	 *
	 * @param string $url The address.
	 *
	 * @return array{path: string, name: string, type: string, size: int}|WP_Error
	 *         The file, or why there is none -- in words for the person who
	 *         gave the address. Why the guard refused it is in the error's
	 *         data (`reason`), for a log, not for them: it would help them
	 *         probe.
	 */
	public function fetch( string $url ): array|WP_Error {
		$url    = trim( $url );
		$reason = $this->guard->malformed( $url );

		if ( null !== $reason ) {
			return self::error( 'download_refused', __( 'Only a public http or https address can be fetched.', 'sugarcommerce' ), $reason );
		}

		$path = self::temporary( $url );

		if ( '' === $path ) {
			return self::error( 'download_failed', __( 'There was nowhere to put the file while it was fetched.', 'sugarcommerce' ) );
		}

		$args = [
			'timeout'  => max( 1, $this->timeout ),
			'stream'   => true,
			'filename' => $path,
		];

		// One byte over, so a file exactly at the limit is told from one
		// that was cut off at it.
		if ( $this->max_bytes > 0 ) {
			$args['limit_response_size'] = $this->max_bytes + 1;
		}

		$response = $this->guard->get( $url, $args, max( 0, $this->redirects ) );

		if ( is_wp_error( $response ) ) {
			self::remove( $path );

			return 'http_request_not_executed' === $response->get_error_code()
				? self::error( 'download_refused', __( 'Only a public http or https address can be fetched.', 'sugarcommerce' ), $response->get_error_message() )
				: self::error( 'download_failed', __( 'The file could not be fetched from that address.', 'sugarcommerce' ), $response->get_error_message() );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( $status < 200 || $status > 299 ) {
			self::remove( $path );

			return self::error(
				'download_status',
				/* translators: %d: an HTTP status code, such as 404. */
				sprintf( __( 'That address answered %d, not a file.', 'sugarcommerce' ), $status )
			);
		}

		clearstatcache( true, $path );

		$size = is_file( $path ) ? (int) filesize( $path ) : 0;

		if ( $this->max_bytes > 0 && $size > $this->max_bytes ) {
			self::remove( $path );

			return self::error(
				'download_too_large',
				/* translators: %s: a size, such as "50 MB". */
				sprintf( __( 'The file is larger than %s.', 'sugarcommerce' ), self::size( $this->max_bytes ) )
			);
		}

		if ( $size < 1 ) {
			self::remove( $path );

			return self::error( 'download_empty', __( 'That address sent nothing.', 'sugarcommerce' ) );
		}

		return [
			'path' => $path,
			'name' => self::name( $url, (string) wp_remote_retrieve_header( $response, 'content-disposition' ) ),
			'type' => strtolower( trim( (string) strtok( (string) wp_remote_retrieve_header( $response, 'content-type' ), ';' ) ) ),
			'size' => $size,
		];
	}

	/**
	 * The name a file gave: `Content-Disposition`'s, else the last part of
	 * the address.
	 *
	 * Only a name, never a path, and nothing done to it beyond that: what a
	 * name may be is the caller's to decide when it stores it.
	 *
	 * @since 1.4.0
	 *
	 * @param string $url         The address.
	 * @param string $disposition The `Content-Disposition` header, if any.
	 *
	 * @return string '' when neither says.
	 */
	public static function name( string $url, string $disposition = '' ): string {
		$name = '';

		// RFC 6266: the extended form, in UTF-8, wins over the plain one.
		if ( 1 === preg_match( "/filename\*\s*=\s*(?:UTF-8|utf-8)''([^;]+)/", $disposition, $match ) ) {
			$name = rawurldecode( trim( $match[1], " \"\t" ) );
		} elseif ( 1 === preg_match( '/filename\s*=\s*"([^"]*)"|filename\s*=\s*([^;]+)/', $disposition, $match ) ) {
			$name = trim( '' !== ( $match[1] ?? '' ) ? $match[1] : ( $match[2] ?? '' ) );
		}

		if ( '' === $name ) {
			$name = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		}

		$name = str_replace( '\\', '/', $name );
		$name = substr( $name, (int) strrpos( '/' . $name, '/' ) );

		return trim( (string) preg_replace( '/[\x00-\x1f\x7f]/', '', $name ) );
	}

	/**
	 * A temporary file to stream into.
	 *
	 * @param string $url The address, for the temporary name core gives.
	 *
	 * @return string '' when none could be made.
	 * @since 1.0.0
	 */
	private static function temporary( string $url ): string {
		if ( ! function_exists( 'wp_tempnam' ) && defined( 'ABSPATH' ) && is_file( ABSPATH . 'wp-admin/includes/file.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$path = function_exists( 'wp_tempnam' )
			? (string) wp_tempnam( (string) wp_parse_url( $url, PHP_URL_PATH ) )
			: (string) tempnam( sys_get_temp_dir(), 'download' );

		return '' !== $path && is_file( $path ) ? $path : '';
	}

	/**
	 * Remove a file that will not be handed over.
	 *
	 * @param string $path The file.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	private static function remove( string $path ): void {
		if ( is_file( $path ) ) {
			unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- a temporary file this made.
		}
	}

	/**
	 * A size in words.
	 *
	 * @param int $bytes Bytes.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function size( int $bytes ): string {
		return function_exists( 'size_format' ) ? (string) size_format( $bytes ) : $bytes . ' B';
	}

	/**
	 * An error, with the guard's reason kept for a log.
	 *
	 * @param string $code    The code.
	 * @param string $message For the person who gave the address.
	 * @param string $reason  For a log.
	 *
	 * @return WP_Error
	 * @since 1.0.0
	 */
	private static function error( string $code, string $message, string $reason = '' ): WP_Error {
		return new WP_Error( $code, $message, '' !== $reason ? [ 'reason' => $reason ] : [] );
	}
}
