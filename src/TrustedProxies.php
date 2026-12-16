<?php
/**
 * Trusted Proxies
 *
 * Which connections may say who a visitor is, and in which header.
 *
 * @package SugarCommerce\Network
 * @since   1.3.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\Network;

use SugarCommerce\Network\Traits\TrustedProxies\Detects;

/**
 * TrustedProxies Class
 *
 * The list that makes {@see ClientIp} safe.
 *
 * `X-Forwarded-For` and `CF-Connecting-IP` are request headers, and
 * anyone can send them. A site that reads one because it expects to be
 * behind a proxy has let whoever reaches it some other way -- a leaked
 * origin address, a DNS record that goes round the CDN -- choose their
 * own address, and with it every decision keyed on an address: rate
 * limits, blocklists, fraud scores, the address on an order.
 *
 * A header means something only when the connection carrying it came
 * from a proxy you put there. This is where that is written down:
 *
 *     TrustedProxies::none();        // Reached directly. The default.
 *     TrustedProxies::cloudflare();  // Behind Cloudflare.
 *     TrustedProxies::local();       // nginx, Caddy or HAProxy on this
 *                                    // host or private network.
 *     TrustedProxies::none()->and_also( [ '198.51.100.7' ] );
 *
 * Trusting the connection is half of it; the other half is which
 * headers. `X-Forwarded-For` is the one every proxy appends to, so it is
 * read from the right and is right for a chain of any length; it is the
 * only header believed unless you say otherwise. `CF-Connecting-IP` is
 * a single value Cloudflare overwrites, so it is believed while the list
 * is Cloudflare's alone: add a proxy of your own with and_also() and it
 * is dropped, because your proxy passes it through from whoever reached
 * it, Cloudflare or not. using_headers() names headers yourself, last,
 * when you know what your proxies overwrite.
 *
 * Which of these a site needs is a question its owner often cannot
 * answer. detect() reads one request -- best the owner's own, on the
 * screen that asks -- and says which way in it points to, and why.
 *
 * Immutable: every method that changes something returns a copy.
 *
 * @since 1.3.0
 */
final class TrustedProxies {

	use Detects;

	/**
	 * The header every proxy appends to.
	 */
	public const string FORWARDED_FOR = 'X-Forwarded-For';

	/**
	 * The header Cloudflare puts the visitor's address in.
	 */
	public const string CF_CONNECTING_IP = 'CF-Connecting-IP';

	/**
	 * This machine and private networks: RFC 1918 and RFC 4193.
	 *
	 * Addresses a proxy of your own has and no visitor from the internet
	 * does. `fc00::/7` is the whole of RFC 4193's unique local range, not
	 * only `fd00::/8`, the half that is assigned today: neither half is
	 * routed on the internet.
	 */
	public const array LOCAL = [
		'127.0.0.0/8',
		'::1/128',
		'10.0.0.0/8',
		'172.16.0.0/12',
		'192.168.0.0/16',
		'fc00::/7',
	];

	/**
	 * The addresses Cloudflare connects from.
	 *
	 * As published at https://www.cloudflare.com/ips/ (checked 2026-12-01).
	 * They change rarely, and a range missing from here fails the right
	 * way round -- the header from that range is not believed, so the
	 * address seen is Cloudflare's -- but that is still wrong: pass a
	 * fresh list to {@see self::cloudflare()} rather than relying on this
	 * one for ever.
	 */
	public const array CLOUDFLARE = [
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	];

	/**
	 * The ways a site can be reached, as for_source() reads them.
	 *
	 * - `direct`: nothing in front; the connection, and no header.
	 * - `cloudflare`: Cloudflare, and nothing of your own behind it.
	 * - `cloudflare_local`: Cloudflare, then a proxy of your own on this
	 *   host or a private network.
	 * - `local`: a proxy of your own on this host or a private network.
	 * - `balancer`: a proxy whose address is public, changing or unknown
	 *   -- a managed load balancer -- believed from any address.
	 */
	public const array SOURCES = [ 'direct', 'cloudflare', 'cloudflare_local', 'local', 'balancer' ];

	/**
	 * The addresses and ranges that are your own proxies.
	 *
	 * @var array<int, string>
	 */
	public readonly array $ranges;

	/**
	 * The headers believed from them, in the order they are tried.
	 *
	 * @var array<int, string>
	 */
	public readonly array $headers;

	/**
	 * Whether the headers are read whatever address connected.
	 *
	 * @var bool
	 */
	public readonly bool $any_address;

	/**
	 * Use one of the named constructors.
	 *
	 * @param array $ranges      Addresses and ranges.
	 * @param array $headers     Header names.
	 * @param bool  $any_address Whether every connection is a proxy's.
	 * @since 1.0.0
	 */
	private function __construct( array $ranges, array $headers, bool $any_address = false ) {
		$this->ranges      = self::clean_ranges( $ranges );
		$this->headers     = array_values( array_unique( array_filter( array_map( [ self::class, 'header_name' ], $headers ), 'strlen' ) ) );
		$this->any_address = $any_address;
	}

	/**
	 * Trust nothing: the connection's own address and no header.
	 *
	 * Right for a site reached directly, and the safe answer when unsure.
	 * It keeps `X-Forwarded-For` as its header, so
	 * `none()->and_also( … )` is a working list for a proxy of your own.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public static function none(): self {
		return new self( [], [ self::FORWARDED_FOR ] );
	}

	/**
	 * Cloudflare's addresses, believed for `CF-Connecting-IP`, then
	 * `X-Forwarded-For`.
	 *
	 * For a site that is behind Cloudflare, which overwrites the header on
	 * every request to one. On a site that is not, somebody's Cloudflare
	 * Worker may set the header itself (Cloudflare's docs, "HTTP headers"),
	 * and its addresses are shared by all its customers: there the visitor
	 * could choose the address they are counted by, and none() is the
	 * safer answer.
	 *
	 * @param array|null $ranges A fresher list from
	 *                           https://www.cloudflare.com/ips/, used in
	 *                           place of the bundled one. Null for the
	 *                           bundled list.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public static function cloudflare( ?array $ranges = null ): self {
		return new self( $ranges ?? self::CLOUDFLARE, [ self::CF_CONNECTING_IP, self::FORWARDED_FOR ] );
	}

	/**
	 * A proxy on this machine or a private network.
	 *
	 * For nginx, Caddy or HAProxy in front of PHP on the same box or
	 * inside the same private network. Safe because a connection from a
	 * private address cannot have begun on the internet -- provided the
	 * network really is private.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public static function local(): self {
		return new self( self::LOCAL, [ self::FORWARDED_FOR ] );
	}

	/**
	 * The list for a way the site is reached, as a settings screen offers it.
	 *
	 * One of {@see self::SOURCES}; anything else trusts nothing, which is
	 * the safe answer to a setting nobody recognises.
	 *
	 *     TrustedProxies::for_source( 'cloudflare' );                       // cloudflare()
	 *     TrustedProxies::for_source( 'cloudflare_local' );                 // and a proxy behind it
	 *     TrustedProxies::for_source( 'balancer', 'X-Real-IP' );            // a load balancer's header
	 *     TrustedProxies::for_source( 'cloudflare', 'CF-Connecting-IP' );   // that header alone
	 *
	 * - **direct**: none(). Nothing else given changes it.
	 * - **cloudflare**: cloudflare() -- `CF-Connecting-IP`, then
	 *   `X-Forwarded-For`, from Cloudflare's addresses.
	 * - **cloudflare_local**: cloudflare() and local() together. As with
	 *   and_also(), `X-Forwarded-For` alone, from the right, unless a
	 *   header is named: the proxy of your own may hand
	 *   `CF-Connecting-IP` on from anybody.
	 * - **local**: local().
	 * - **balancer**: local() and Cloudflare's addresses, the headers
	 *   read whatever address connected (from_any_address() -- a promise
	 *   that the site cannot be reached round the balancer). Private
	 *   addresses, Cloudflare's and `$proxies` are what is stepped over
	 *   reading the header from the right.
	 *
	 * @param string     $source     Which way, from {@see self::SOURCES}.
	 * @param string     $header     The one header to believe, as typed --
	 *                               cleaned by header_name() -- or '' for
	 *                               the source's own. A name with nothing
	 *                               of a header in it is ''.
	 * @param array|null $cloudflare Cloudflare's ranges, fresher than the
	 *                               bundled {@see self::CLOUDFLARE}; null
	 *                               for those.
	 * @param array      $proxies    Proxies of your own with public
	 *                               addresses, trusted as well (and_also()).
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public static function for_source( string $source, string $header = '', ?array $cloudflare = null, array $proxies = [] ): self {
		$cloudflare ??= self::CLOUDFLARE;

		$trust = match ( $source ) {
			'cloudflare'       => self::cloudflare( $cloudflare ),
			'cloudflare_local' => self::cloudflare( $cloudflare )->and_also( self::LOCAL ),
			'local'            => self::local(),
			'balancer'         => self::local()->and_also( $cloudflare )->from_any_address(),
			default            => null,
		};

		// Directly, or a setting nobody knows: nothing is believed, from
		// anybody, whatever else was given.
		if ( null === $trust ) {
			return self::none();
		}

		if ( [] !== self::clean_ranges( $proxies ) ) {
			$trust = $trust->and_also( $proxies );
		}

		$header = self::header_name( $header );

		return '' === $header ? $trust : $trust->using_headers( [ $header ] );
	}

	/**
	 * A copy that trusts more addresses as well.
	 *
	 * `CF-Connecting-IP` is no longer read by the copy. With a proxy of
	 * your own in the list the connection may be that proxy's, which
	 * hands the header on from whoever reached it. Follow with
	 * using_headers() if your proxy accepts nothing but Cloudflare.
	 *
	 * @param array $ranges Addresses and ranges, in any form {@see Range}
	 *                      reads.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public function and_also( array $ranges ): self {
		$headers = array_filter(
			$this->headers,
			static fn( string $header ): bool => 0 !== strcasecmp( $header, self::CF_CONNECTING_IP )
		);

		return new self(
			array_merge( $this->ranges, $ranges ),
			[] === $headers ? [ self::FORWARDED_FOR ] : $headers,
			$this->any_address
		);
	}

	/**
	 * A copy that believes these headers and no others.
	 *
	 * Name only headers that **every** trusted proxy overwrites or
	 * appends to. A proxy that passes a header through untouched hands
	 * it to the visitor. Call it last: and_also() after it takes
	 * `CF-Connecting-IP` back out.
	 *
	 * @param array $headers Header names as they are written in a request
	 *                       (`X-Real-IP`), in the order to try them.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public function using_headers( array $headers ): self {
		return new self( $this->ranges, $headers, $this->any_address );
	}

	/**
	 * A copy that reads the headers whatever address connected.
	 *
	 * For a site that can only be reached through its proxy, when the
	 * proxy's address is public, or changes, or is not known: a managed
	 * load balancer. The ranges then say only which entries of a
	 * forwarding header are stepped over as your own machinery.
	 *
	 * **This is a promise about the network that nothing here can
	 * check.** If the site can be reached any other way, whoever does so
	 * writes the header and chooses their address. Where the proxy's
	 * address is known, list it instead.
	 *
	 * @return self
	 * @since 1.0.0
	 */
	public function from_any_address(): self {
		return new self( $this->ranges, $this->headers, true );
	}

	/**
	 * Whether an address is one of your proxies.
	 *
	 * @param string $ip An address, in any spelling.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function trusts( string $ip ): bool {
		return [] !== $this->ranges && Range::contains_any( $this->ranges, $ip );
	}

	/**
	 * Whether a request came in through one of these proxies that is out
	 * on the internet: an edge, whose own headers -- a country, a ray id,
	 * a network -- are then true.
	 *
	 * The connection has to be one of these proxies. When it is one on
	 * this host or a private network, that is not enough: such a proxy
	 * passes on every header it was sent, by whoever sent it, and vouches
	 * only for the address it added to `X-Forwarded-For`. So that address
	 * -- the nearest hop that is not local -- has to be one of these
	 * proxies too. Without it, anybody who reaches the local proxy round
	 * the edge writes the edge's headers themselves.
	 *
	 *     $trust = TrustedProxies::for_source( 'cloudflare_local' );
	 *
	 *     // 10.0.0.5 passing on what 173.245.48.5 (Cloudflare) sent it.
	 *     $trust->came_through( [ 'REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9, 173.245.48.5' ] ); // true
	 *
	 *     // 10.0.0.5 passing on what a stranger sent it.
	 *     $trust->came_through( [ 'REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '173.245.48.5, 203.0.113.9' ] ); // false
	 *
	 * For a header the nearest proxy writes itself, ask {@see self::trusts()}
	 * of the connection instead.
	 *
	 * @param array|null $server `$_SERVER`, or a stand-in for it. Null
	 *                           reads the live request.
	 *
	 * @return bool False for a request that never left a private network.
	 * @since 1.6.0
	 */
	public function came_through( ?array $server = null ): bool {
		$server = Server::get( $server );
		$remote = ClientIp::direct( $server );

		if ( null === $remote || ! $this->trusts( $remote ) ) {
			return false;
		}

		if ( ! IP::is_local( $remote ) ) {
			return true;
		}

		$hop = ClientIp::walk( Server::header( $server, self::FORWARDED_FOR ), self::local() )['client'];

		return null !== $hop && $this->trusts( $hop );
	}

	/**
	 * The ways a site can be reached, in words a settings screen offers.
	 *
	 *     TrustedProxies::labels();
	 *     // [ 'direct' => 'Directly (nothing in front of this site)', 'cloudflare' => 'Through Cloudflare', ... ]
	 *
	 * Keyed by {@see self::SOURCES}, in that order, so every choice it
	 * offers is one for_source() reads. Translated in the `sugarcommerce`
	 * domain.
	 *
	 * @return array<string, string> Source => label.
	 * @since 1.1.0
	 */
	public static function labels(): array {
		$labels = [
			'direct'           => __( 'Directly (nothing in front of this site)', 'sugarcommerce' ),
			'cloudflare'       => __( 'Through Cloudflare', 'sugarcommerce' ),
			'cloudflare_local' => __( 'Through Cloudflare, then a proxy on this server or private network', 'sugarcommerce' ),
			'local'            => __( 'Through a proxy on this server or private network (such as nginx)', 'sugarcommerce' ),
			'balancer'         => __( 'Through a load balancer from your host', 'sugarcommerce' ),
		];

		$ordered = [];

		foreach ( self::SOURCES as $source ) {
			$ordered[ $source ] = $labels[ $source ];
		}

		return $ordered;
	}

	/**
	 * A header's name, with anything that cannot be in one taken out.
	 *
	 * Letters, digits and hyphens, sixty-four at most: a name is looked
	 * up in `$_SERVER`, and nothing given here should be able to name
	 * anything there but a request header. `HTTP_X_REAL_IP`, pasted from
	 * somewhere that shows PHP's name for it, is the header `X-REAL-IP`.
	 *
	 * @param mixed $header What was typed.
	 *
	 * @return string Empty when nothing of a name is left.
	 * @since 1.0.0
	 */
	public static function header_name( mixed $header ): string {
		$header = is_scalar( $header ) ? trim( (string) $header ) : '';

		if ( 0 === stripos( $header, 'HTTP_' ) ) {
			$header = str_replace( '_', '-', substr( $header, 5 ) );
		}

		return substr( (string) preg_replace( '/[^A-Za-z0-9-]/', '', rtrim( $header, ':' ) ), 0, 64 );
	}

	/**
	 * A list of ranges as strings, without the empty ones.
	 *
	 * @param array $ranges What was given.
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	private static function clean_ranges( array $ranges ): array {
		$clean = [];

		foreach ( $ranges as $range ) {
			$range = is_scalar( $range ) ? trim( (string) $range ) : '';

			if ( '' !== $range ) {
				$clean[] = $range;
			}
		}

		return array_values( array_unique( $clean ) );
	}
}
