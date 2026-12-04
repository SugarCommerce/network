<?php
/**
 * Sending a cookie
 *
 * @package   SugarCommerce\Network
 * @copyright Copyright (c) 2026, ArrayPress Limited
 * @license   GPL-2.0-or-later
 * @since     2.2.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Network;

/**
 * Class Cookie
 *
 * A cookie of the site's own, sent the way a shop's or a member area's
 * should be, and readable for the rest of the request that sent it.
 *
 * The superglobal first, and unconditionally. Everything later in the
 * request reads the cookie from there, so leaving it unset when the response
 * has already begun means what was just made -- a cart, say -- cannot be
 * found again on the page that made it. Slashed, because that is how
 * WordPress hands over every cookie that arrived with the request.
 *
 * The header itself can only go out before the body. Nothing can be done
 * about it afterwards, and it is not worth a warning on a page that
 * otherwise renders perfectly well.
 *
 * Never readable by script, and Lax rather than Strict: the visitor comes
 * back from a payment provider's domain, and Strict would drop the cookie on
 * that navigation -- the one journey that matters most. On the site's
 * cookie path and domain, and Secure on HTTPS.
 *
 * The one exception is a marker a page's script reads, asked for with
 * `$script`: a flag that holds no secret -- "this browser has a cart" --
 * so a page served from a cache can tell whether there is anything to ask
 * the server for. It is still Lax, Secure on HTTPS, on the same path.
 *
 * @since 2.2.0
 */
final class Cookie {

	/**
	 * Send a cookie, and have it readable for the rest of this request.
	 *
	 * @since 2.2.0
	 *
	 * @param string $name     The cookie's name.
	 * @param string $value    What it holds; empty to clear it.
	 * @param int    $lifetime How long it lasts, in seconds from now.
	 * @param bool   $script   Whether a page's script may read it: only for
	 *                         a marker that holds no secret. Default false.
	 *
	 * @return void
	 */
	public static function set( string $name, string $value, int $lifetime, bool $script = false ): void {
		if ( '' === $value ) {
			unset( $_COOKIE[ $name ] );
		} else {
			$_COOKIE[ $name ] = wp_slash( $value );
		}

		if ( headers_sent() ) {
			return;
		}

		setcookie( $name, $value, self::attributes( $value, $lifetime, $script ) );
	}

	/**
	 * What set() sends with a value: its expiry, path, domain and flags.
	 *
	 * @since 2.2.0
	 *
	 * @param string $value    What it holds; empty to clear it.
	 * @param int    $lifetime How long it lasts, in seconds from now.
	 * @param bool   $script   Whether a page's script may read it. Default false.
	 *
	 * @return array{expires: int, path: string, domain: string, secure: bool, httponly: bool, samesite: string}
	 */
	public static function attributes( string $value, int $lifetime, bool $script = false ): array {
		return [
			// An hour in the past clears it, whatever the visitor's clock.
			'expires'  => '' === $value ? time() - 3600 : time() + $lifetime,
			'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? (string) COOKIEPATH : '/',
			'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? (string) COOKIE_DOMAIN : '',
			'secure'   => is_ssl(),
			'httponly' => ! $script,
			'samesite' => 'Lax',
		];
	}
}
