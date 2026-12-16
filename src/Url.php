<?php
/**
 * Web Addresses, by How They Start
 *
 * @package SugarCommerce\Network
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\Network;

/**
 * Url Class
 *
 * What an address starts with, asked in one place instead of a pattern in
 * each. Taking an address apart is wp_parse_url()'s job, its host
 * {@see Host}'s, and whether it is safe to fetch {@see Remote\SafeUrl}'s:
 * nothing here makes an address safe to print or to follow.
 *
 * @since 1.0.0
 */
final class Url {

	/**
	 * Whether a value starts with `http://` or `https://`.
	 *
	 * @param string $value What was given.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_http( string $value ): bool {
		return 1 === preg_match( '#^https?://#i', $value );
	}

	/**
	 * Whether a value starts with a scheme and `//`: `https://`, `s3://`,
	 * `ftp://`.
	 *
	 * @param string $value What was given.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function has_scheme( string $value ): bool {
		return 1 === preg_match( '#^[a-z][a-z0-9+.-]*://#i', $value );
	}

	/**
	 * The scheme a value starts with, as written: `https` of `https://...`,
	 * `mailto` of `mailto:...`.
	 *
	 * @param string $value What was given.
	 *
	 * @return string '' when it starts with none.
	 * @since 1.0.0
	 */
	public static function scheme( string $value ): string {
		return 1 === preg_match( '#^([a-z][a-z0-9+.-]*):#i', $value, $found ) ? $found[1] : '';
	}

	/**
	 * An address with its `http://` or `https://` taken off, for showing or
	 * comparing.
	 *
	 * @param string $url The address.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function without_scheme( string $url ): string {
		return (string) preg_replace( '#^https?://#i', '', $url );
	}
}
