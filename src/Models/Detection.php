<?php
/**
 * Detection
 *
 * What one request says about the way the site is reached, and the setting
 * that fits it.
 *
 * @package SugarCommerce\Network
 * @since   1.4.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\Network\Models;

use SugarCommerce\Network\TrustedProxies;

/**
 * Detection Class
 *
 * Made by {@see TrustedProxies::detect()}, for a settings screen that asks
 * how the site is reached: the facts of one request -- the address that
 * connected and what kind of address it is, the forwarding headers it
 * carried and what each said -- and the way in they point to, with the
 * reason as a code (for words of the screen's own) and as one English
 * line ({@see self::explain()}).
 *
 * A suggestion goes no further than the connecting address justifies: a
 * header is anybody's to send, so a public address that is not
 * Cloudflare's and sends forwarding headers gets no suggestion at all.
 *
 * @since 1.4.0
 */
final readonly class Detection {

	/**
	 * No address connected: the command line, or a test.
	 */
	public const string NO_ADDRESS = 'no_address';

	/**
	 * The connection came from Cloudflare's addresses: `cloudflare`.
	 */
	public const string CLOUDFLARE = 'cloudflare';

	/**
	 * A private address connected, and its `X-Forwarded-For` shows
	 * Cloudflare reached it: `cloudflare_local`.
	 */
	public const string CLOUDFLARE_THEN_PROXY = 'cloudflare_then_proxy';

	/**
	 * A private address connected and names the visitor in
	 * `X-Forwarded-For`: `local`.
	 */
	public const string PROXY = 'proxy';

	/**
	 * A private address connected and names the visitor in a header of one
	 * address (`X-Real-IP`, `True-Client-IP`) and no `X-Forwarded-For`:
	 * `local`, reading {@see self::$header}.
	 */
	public const string PROXY_HEADER = 'proxy_header';

	/**
	 * A private address connected with Cloudflare's headers, and nothing
	 * shows Cloudflare reached it. No suggestion.
	 */
	public const string PROXY_CLOUDFLARE_HEADER = 'proxy_cloudflare_header';

	/**
	 * A private address connected with forwarding headers that hold no
	 * address that can be read (`Forwarded`, or something malformed). No
	 * suggestion.
	 */
	public const string PROXY_UNREAD = 'proxy_unread';

	/**
	 * A private address connected and names nobody behind it: this server
	 * itself, or a proxy that sends nothing. Every way in reads the same
	 * address. No suggestion.
	 */
	public const string PRIVATE_ALONE = 'private_alone';

	/**
	 * A public address that is not Cloudflare's connected, with no
	 * forwarding headers and none of Cloudflare's: `direct`.
	 */
	public const string DIRECT = 'direct';

	/**
	 * A public address that is not Cloudflare's connected with Cloudflare's
	 * headers. No suggestion.
	 */
	public const string PUBLIC_CLOUDFLARE_HEADERS = 'public_cloudflare_headers';

	/**
	 * A public address that is not Cloudflare's connected with forwarding
	 * headers, which anybody can send. No suggestion.
	 */
	public const string PUBLIC_FORWARDING = 'public_forwarding';

	/**
	 * The headers reported, in this order, when they are sent.
	 */
	public const array REPORTED = [ 'CF-Connecting-IP', 'CF-IPCountry', 'CF-Ray', 'X-Forwarded-For', 'X-Real-IP', 'Forwarded', 'True-Client-IP' ];

	/**
	 * The headers that carry an address.
	 */
	public const array FORWARDING = [ 'CF-Connecting-IP', 'X-Forwarded-For', 'X-Real-IP', 'Forwarded', 'True-Client-IP' ];

	/**
	 * Describe a request. Made by {@see TrustedProxies::detect()}.
	 *
	 * @param string|null           $remote     The address that connected
	 *                                          (`REMOTE_ADDR`), or null.
	 * @param string                $connection What it is: `cloudflare`,
	 *                                          `loopback`, `private`,
	 *                                          `public` (anything else),
	 *                                          or '' when none connected.
	 * @param array<string, string> $headers    The headers looked for that
	 *                                          were sent, by name, as sent:
	 *                                          one line, 256 characters at
	 *                                          most.
	 * @param string|null           $hop        From a private address: the
	 *                                          first `X-Forwarded-For`
	 *                                          entry from the right that is
	 *                                          not on a private network --
	 *                                          who reached the proxy.
	 * @param string                $source     The way in suggested, one of
	 *                                          {@see TrustedProxies::SOURCES},
	 *                                          or '' for none.
	 * @param string                $reason     Why: one of the constants.
	 * @param string                $header     The header the suggestion
	 *                                          reads the visitor from; ''
	 *                                          for none.
	 * @param string|null           $visitor    The address the suggestion
	 *                                          reads.
	 * @since 1.0.0
	 */
	public function __construct(
		public ?string $remote,
		public string $connection,
		public array $headers,
		public ?string $hop,
		public string $source,
		public string $reason,
		public string $header = '',
		public ?string $visitor = null
	) {}

	/**
	 * Whether there is a way in to suggest.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has_suggestion(): bool {
		return '' !== $this->source;
	}

	/**
	 * Whether the connection came from Cloudflare's addresses, or from a
	 * private proxy that Cloudflare reached.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function through_cloudflare(): bool {
		return 'cloudflare' === $this->connection || self::CLOUDFLARE_THEN_PROXY === $this->reason;
	}

	/**
	 * Whether a header was sent.
	 *
	 * @param string $name As written in a request, in any case.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function sends( string $name ): bool {
		return '' !== $this->header( $name );
	}

	/**
	 * What a header said.
	 *
	 * @param string $name As written in a request, in any case.
	 *
	 * @return string '' when it was not sent, or not looked for.
	 * @since 1.0.0
	 */
	public function header( string $name ): string {
		foreach ( $this->headers as $sent => $value ) {
			if ( 0 === strcasecmp( $sent, $name ) ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * The headers sent that carry an address.
	 *
	 * @return array<string, string> By name.
	 * @since 1.0.0
	 */
	public function forwarding(): array {
		return array_filter(
			$this->headers,
			static fn( string $name ): bool => in_array( $name, self::FORWARDING, true ),
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * The reason, as one line of English.
	 *
	 * A screen with words of its own goes by {@see self::$reason}.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function explain(): string {
		$remote = (string) $this->remote;
		$where  = 'loopback' === $this->connection
			? sprintf( 'this server (%s)', $remote )
			: sprintf( 'a private network (%s)', $remote );

		return match ( $this->reason ) {
			self::CLOUDFLARE                => sprintf( 'The connection came from Cloudflare (%s).', $remote ),
			self::CLOUDFLARE_THEN_PROXY     => sprintf( 'A proxy on %s passed on a request Cloudflare (%s) sent it.', $where, (string) $this->hop ),
			self::PROXY                     => sprintf( 'A proxy on %s says the visitor is %s.', $where, (string) $this->visitor ),
			self::PROXY_HEADER              => sprintf( 'A proxy on %s names the visitor in %s, not X-Forwarded-For.', $where, $this->header ),
			self::PROXY_CLOUDFLARE_HEADER   => sprintf( 'Cloudflare\'s headers came through a proxy on %s, but X-Forwarded-For does not show Cloudflare reaching it.', $where ),
			self::PROXY_UNREAD              => sprintf( 'A proxy on %s sent forwarding headers with no address that can be read.', $where ),
			self::PRIVATE_ALONE             => sprintf( 'The connection came from %s and names nobody behind it, so every setting reads the same address.', $where ),
			self::DIRECT                    => sprintf( 'The connection came straight from %s, with no forwarding headers.', $remote ),
			self::PUBLIC_CLOUDFLARE_HEADERS => sprintf( 'Cloudflare\'s headers came from %s, which is not Cloudflare: the site is reached round Cloudflare, or through a proxy of its own.', $remote ),
			self::PUBLIC_FORWARDING         => sprintf( '%s sent forwarding headers, and anybody can. Only if it is your own load balancer should they be believed.', $remote ),
			default                         => 'The request has no connecting address.',
		};
	}
}
