<?php
/**
 * Which way in one request points to.
 *
 * @package SugarCommerce\Network
 * @since   1.4.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\Network\Traits\TrustedProxies;

use SugarCommerce\Network\ClientIp;
use SugarCommerce\Network\IP;
use SugarCommerce\Network\Models\Detection;
use SugarCommerce\Network\Server;

/**
 * Which way in one request points to: for a settings screen that asks how
 * the site is reached, and an owner who does not know.
 *
 * @since 1.4.0
 */
trait Detects {

	/**
	 * What a request says about the way the site is reached, and which of
	 * {@see self::SOURCES} fits it.
	 *
	 * Pure: everything comes from `$server`. Hand it the request of the
	 * person looking at the settings -- their own visit -- and show them
	 * the facts beside the suggestion.
	 *
	 *     $seen = TrustedProxies::detect( Server::get() );
	 *     $seen->source;      // "cloudflare", or '' when nothing fits for sure
	 *     $seen->explain();   // "The connection came from Cloudflare (162.158.1.5)."
	 *
	 * The suggestion goes only as far as the connecting address allows,
	 * because a header is anybody's to send:
	 *
	 * - from Cloudflare's addresses: `cloudflare`;
	 * - from a private or loopback address, whose `X-Forwarded-For` --
	 *   read from the right, past private addresses -- was written by
	 *   Cloudflare: `cloudflare_local`;
	 * - from a private address naming a visitor in `X-Forwarded-For`, or
	 *   `X-Real-IP` / `True-Client-IP` alone: `local` (with that header);
	 * - from a public address that is not Cloudflare's, with no forwarding
	 *   header and none of Cloudflare's: `direct`;
	 * - anything else -- a public address sending forwarding headers,
	 *   Cloudflare's headers from anywhere but Cloudflare, a private
	 *   address naming nobody -- nothing, and the reason says why.
	 *
	 * `balancer` is never suggested: whether the site can be reached round
	 * a public load balancer is not something one request can show.
	 *
	 * @param array      $server     `$_SERVER`, or a stand-in for it.
	 * @param array|null $cloudflare Cloudflare's ranges, fresher than the
	 *                               bundled {@see self::CLOUDFLARE}; null
	 *                               for those.
	 * @param array      $also       More headers to report, by name -- a
	 *                               network header a Cloudflare rule adds.
	 *                               Reported only: they decide nothing.
	 *
	 * @return Detection
	 * @since 1.0.0
	 */
	public static function detect( array $server, ?array $cloudflare = null, array $also = [] ): Detection {
		$cloudflare ??= self::CLOUDFLARE;
		$edge         = self::cloudflare( $cloudflare );
		$remote       = ClientIp::direct( $server );
		$headers      = self::sent( $server, $also );

		if ( null === $remote ) {
			return new Detection( null, '', $headers, null, '', Detection::NO_ADDRESS );
		}

		$connection = match ( true ) {
			$edge->trusts( $remote ) => 'cloudflare',
			IP::is_loopback( $remote ) => 'loopback',
			IP::is_local( $remote ) => 'private',
			default => 'public',
		};

		// Cloudflare's own, which only matter from Cloudflare.
		$from_cloudflare = [] !== array_filter( array_keys( $headers ), static fn( string $name ): bool => 0 === stripos( $name, 'CF-' ) );
		$forwarding      = array_intersect_key( $headers, array_flip( Detection::FORWARDING ) );

		$found = static fn( string $source, string $reason, string $header = '', ?string $hop = null ): Detection => new Detection(
			$remote,
			$connection,
			$headers,
			$hop,
			$source,
			$reason,
			$header,
			'' === $source ? null : ClientIp::resolve( $server, self::for_source( $source, Detection::PROXY_HEADER === $reason ? $header : '', $cloudflare ) )
		);

		if ( 'cloudflare' === $connection ) {
			$header = isset( $headers[ self::CF_CONNECTING_IP ] ) ? self::CF_CONNECTING_IP : ( isset( $headers[ self::FORWARDED_FOR ] ) ? self::FORWARDED_FOR : '' );

			return $found( 'cloudflare', Detection::CLOUDFLARE, $header );
		}

		// A public address that is not Cloudflare's wrote every header it
		// sent itself, as far as anything here can tell.
		if ( 'public' === $connection ) {
			if ( $from_cloudflare ) {
				return $found( '', Detection::PUBLIC_CLOUDFLARE_HEADERS );
			}

			return [] === $forwarding ? $found( 'direct', Detection::DIRECT ) : $found( '', Detection::PUBLIC_FORWARDING );
		}

		// A private address: a proxy of the site's own, which is believed
		// only for the entry it wrote -- the right-hand end.
		$hop   = null;
		$chain = null;

		if ( isset( $headers[ self::FORWARDED_FOR ] ) ) {
			$chain = ClientIp::walk( $headers[ self::FORWARDED_FOR ], self::local() );
			$hop   = $chain['client'];

			if ( null !== $hop && $edge->trusts( $hop ) ) {
				return $found( 'cloudflare_local', Detection::CLOUDFLARE_THEN_PROXY, self::FORWARDED_FOR, $hop );
			}
		}

		if ( $from_cloudflare ) {
			return $found( '', Detection::PROXY_CLOUDFLARE_HEADER, '', $hop );
		}

		if ( null !== ( $chain['nearest'] ?? null ) ) {
			return $found( 'local', Detection::PROXY, self::FORWARDED_FOR, $hop );
		}

		foreach ( [ 'X-Real-IP', 'True-Client-IP' ] as $single ) {
			if ( isset( $headers[ $single ] ) && null !== ClientIp::from_header( $headers[ $single ], self::local() ) ) {
				return $found( 'local', Detection::PROXY_HEADER, $single, $hop );
			}
		}

		return [] === $forwarding
			? $found( '', Detection::PRIVATE_ALONE )
			: $found( '', Detection::PROXY_UNREAD, '', $hop );
	}

	/**
	 * The headers looked for that were sent, cleaned to show.
	 *
	 * @param array $server `$_SERVER`, or a stand-in.
	 * @param array $also   More header names.
	 *
	 * @return array<string, string> By name: one line, 256 characters at most.
	 * @since 1.0.0
	 */
	private static function sent( array $server, array $also ): array {
		$names = Detection::REPORTED;

		foreach ( $also as $name ) {
			$name = self::header_name( $name );

			if ( '' !== $name && ! in_array( strtolower( $name ), array_map( 'strtolower', $names ), true ) ) {
				$names[] = $name;
			}
		}

		$sent = [];

		foreach ( $names as $name ) {
			$value = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', Server::header( $server, $name ) ) );

			if ( '' !== $value ) {
				$sent[ $name ] = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 256 ) : substr( $value, 0, 256 );
			}
		}

		return $sent;
	}
}
