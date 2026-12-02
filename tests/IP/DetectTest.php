<?php
/**
 * Which way in a request points to.
 *
 * @package SugarCommerce\Network
 */

declare( strict_types=1 );

namespace SugarCommerce\Network\Tests\IP;

use SugarCommerce\Network\Models\Detection;
use SugarCommerce\Network\TrustedProxies;
use PHPUnit\Framework\TestCase;

/**
 * TrustedProxies::detect(): the facts of one request, and a suggestion that
 * goes no further than the connecting address allows.
 */
final class DetectTest extends TestCase {

	/** One of Cloudflare's edge addresses. */
	private const string EDGE = '162.158.1.5';

	/** A visitor on the internet. */
	private const string VISITOR = '81.2.69.160';

	/**
	 * A request.
	 *
	 * @param string                $remote  REMOTE_ADDR.
	 * @param array<string, string> $headers By the name they are sent under.
	 *
	 * @return array<string, string>
	 */
	private function request( string $remote, array $headers = [] ): array {
		$server = '' === $remote ? [] : [ 'REMOTE_ADDR' => $remote ];

		foreach ( $headers as $name => $value ) {
			$server[ 'HTTP_' . strtoupper( str_replace( '-', '_', $name ) ) ] = $value;
		}

		return $server;
	}

	public function test_from_cloudflare_is_cloudflare(): void {
		$seen = TrustedProxies::detect(
			$this->request(
				self::EDGE,
				[
					'CF-Connecting-IP' => self::VISITOR,
					'CF-IPCountry'     => 'GB',
					'X-Forwarded-For'  => self::VISITOR,
				]
			)
		);

		$this->assertSame( 'cloudflare', $seen->connection );
		$this->assertSame( 'cloudflare', $seen->source );
		$this->assertSame( Detection::CLOUDFLARE, $seen->reason );
		$this->assertSame( 'CF-Connecting-IP', $seen->header );
		$this->assertSame( self::VISITOR, $seen->visitor );
		$this->assertTrue( $seen->through_cloudflare() );
		$this->assertSame( 'GB', $seen->header( 'cf-ipcountry' ) );
		$this->assertSame( [ 'CF-Connecting-IP', 'X-Forwarded-For' ], array_keys( $seen->forwarding() ) );
		$this->assertStringContainsString( self::EDGE, $seen->explain() );
	}

	public function test_cloudflare_over_ipv6_and_a_fresher_list(): void {
		$this->assertSame( 'cloudflare', TrustedProxies::detect( $this->request( '2606:4700::1111' ) )->source );

		$fresh = TrustedProxies::detect( $this->request( '192.0.2.10', [ 'CF-Connecting-IP' => self::VISITOR ] ), [ '192.0.2.0/24' ] );

		$this->assertSame( 'cloudflare', $fresh->source );
		$this->assertSame( self::VISITOR, $fresh->visitor );

		// Not in the fresher list: the bundled one is replaced, not added to.
		$this->assertSame( '', TrustedProxies::detect( $this->request( self::EDGE, [ 'CF-Connecting-IP' => self::VISITOR ] ), [ '192.0.2.0/24' ] )->source );
	}

	public function test_a_private_proxy_that_cloudflare_reached_is_cloudflare_local(): void {
		$seen = TrustedProxies::detect(
			$this->request(
				'10.0.0.5',
				[
					'CF-Connecting-IP' => self::VISITOR,
					'X-Forwarded-For'  => self::VISITOR . ', ' . self::EDGE,
				]
			)
		);

		$this->assertSame( 'private', $seen->connection );
		$this->assertSame( 'cloudflare_local', $seen->source );
		$this->assertSame( Detection::CLOUDFLARE_THEN_PROXY, $seen->reason );
		$this->assertSame( self::EDGE, $seen->hop );
		$this->assertSame( self::VISITOR, $seen->visitor );
		$this->assertTrue( $seen->through_cloudflare() );
	}

	public function test_more_than_one_private_proxy_is_stepped_over(): void {
		$seen = TrustedProxies::detect( $this->request( '127.0.0.1', [ 'X-Forwarded-For' => self::VISITOR . ', ' . self::EDGE . ', 10.0.0.9' ] ) );

		$this->assertSame( 'loopback', $seen->connection );
		$this->assertSame( 'cloudflare_local', $seen->source );
		$this->assertSame( self::EDGE, $seen->hop );
		$this->assertStringContainsString( 'this server', $seen->explain() );
	}

	/**
	 * Only the right-hand end of the header is the proxy's: a Cloudflare
	 * address written further left was written by the visitor.
	 */
	public function test_a_cloudflare_address_the_visitor_wrote_is_not_cloudflare(): void {
		$seen = TrustedProxies::detect( $this->request( '10.0.0.5', [ 'X-Forwarded-For' => self::EDGE . ', ' . self::VISITOR ] ) );

		$this->assertSame( 'local', $seen->source );
		$this->assertSame( Detection::PROXY, $seen->reason );
		$this->assertSame( self::VISITOR, $seen->hop );
		$this->assertSame( self::VISITOR, $seen->visitor );
		$this->assertFalse( $seen->through_cloudflare() );
	}

	public function test_a_private_proxy_naming_a_visitor_is_local(): void {
		$seen = TrustedProxies::detect( $this->request( '192.168.1.2', [ 'X-Forwarded-For' => self::VISITOR ] ) );

		$this->assertSame( 'local', $seen->source );
		$this->assertSame( 'X-Forwarded-For', $seen->header );
		$this->assertSame( self::VISITOR, $seen->visitor );
	}

	public function test_a_visitor_on_the_private_network_too_is_local(): void {
		$seen = TrustedProxies::detect( $this->request( '10.0.0.5', [ 'X-Forwarded-For' => '10.0.0.77' ] ) );

		$this->assertSame( 'local', $seen->source );
		$this->assertNull( $seen->hop );
		$this->assertSame( '10.0.0.77', $seen->visitor );
	}

	public function test_a_private_proxy_with_a_header_of_one_address_names_it(): void {
		foreach ( [ 'X-Real-IP', 'True-Client-IP' ] as $header ) {
			$seen = TrustedProxies::detect( $this->request( '10.0.0.5', [ $header => self::VISITOR ] ) );

			$this->assertSame( 'local', $seen->source, $header );
			$this->assertSame( Detection::PROXY_HEADER, $seen->reason, $header );
			$this->assertSame( $header, $seen->header );
			$this->assertSame( self::VISITOR, $seen->visitor, 'Read from the header named.' );
			$this->assertStringContainsString( $header, $seen->explain() );
		}
	}

	public function test_cloudflare_headers_through_a_private_proxy_cloudflare_did_not_reach_suggest_nothing(): void {
		$alone = TrustedProxies::detect( $this->request( '10.0.0.5', [ 'CF-Connecting-IP' => self::VISITOR ] ) );

		$this->assertSame( '', $alone->source );
		$this->assertSame( Detection::PROXY_CLOUDFLARE_HEADER, $alone->reason );
		$this->assertNull( $alone->visitor );

		$public = TrustedProxies::detect(
			$this->request(
				'10.0.0.5',
				[
					'CF-IPCountry'    => 'GB',
					'X-Forwarded-For' => self::VISITOR,
				]
			)
		);

		$this->assertSame( '', $public->source, 'The proxy was reached from an address that is not Cloudflare.' );
		$this->assertSame( self::VISITOR, $public->hop );
	}

	public function test_a_private_proxy_with_nothing_readable_suggests_nothing(): void {
		$forwarded = TrustedProxies::detect( $this->request( '10.0.0.5', [ 'Forwarded' => 'for=' . self::VISITOR . ';proto=https' ] ) );

		$this->assertSame( '', $forwarded->source );
		$this->assertSame( Detection::PROXY_UNREAD, $forwarded->reason );

		$garbage = TrustedProxies::detect( $this->request( '10.0.0.5', [ 'X-Forwarded-For' => 'unknown' ] ) );

		$this->assertSame( Detection::PROXY_UNREAD, $garbage->reason );
	}

	public function test_this_server_alone_suggests_nothing(): void {
		$seen = TrustedProxies::detect( $this->request( '127.0.0.1' ) );

		$this->assertSame( 'loopback', $seen->connection );
		$this->assertSame( '', $seen->source );
		$this->assertSame( Detection::PRIVATE_ALONE, $seen->reason );
		$this->assertFalse( $seen->has_suggestion() );
	}

	public function test_a_public_address_with_no_headers_is_direct(): void {
		$seen = TrustedProxies::detect( $this->request( '203.0.113.9' ) );

		$this->assertSame( 'public', $seen->connection );
		$this->assertSame( 'direct', $seen->source );
		$this->assertSame( Detection::DIRECT, $seen->reason );
		$this->assertSame( '203.0.113.9', $seen->visitor );
		$this->assertSame( [], $seen->headers );
	}

	/**
	 * A direct visitor can send any header: its forwarding headers say
	 * nothing about the site, and are reported, not believed.
	 */
	public function test_a_public_address_sending_forwarding_headers_suggests_nothing(): void {
		foreach ( [ 'X-Forwarded-For', 'X-Real-IP', 'Forwarded', 'True-Client-IP' ] as $header ) {
			$seen = TrustedProxies::detect( $this->request( '203.0.113.9', [ $header => self::VISITOR ] ) );

			$this->assertSame( '', $seen->source, $header );
			$this->assertSame( Detection::PUBLIC_FORWARDING, $seen->reason, $header );
			$this->assertNull( $seen->visitor );
			$this->assertSame( self::VISITOR, $seen->header( $header ), 'Reported as sent.' );
		}

		// Not even a chain that ends at Cloudflare.
		$chain = TrustedProxies::detect( $this->request( '203.0.113.9', [ 'X-Forwarded-For' => self::VISITOR . ', ' . self::EDGE ] ) );

		$this->assertSame( '', $chain->source );
	}

	public function test_cloudflares_headers_from_anywhere_else_suggest_nothing(): void {
		foreach ( [
			'CF-Connecting-IP' => self::VISITOR,
			'CF-IPCountry' => 'GB',
			'CF-Ray' => '8a1b2c3d4e5f6789-LHR',
		] as $header => $value ) {
			$seen = TrustedProxies::detect( $this->request( '203.0.113.9', [ $header => $value ] ) );

			$this->assertSame( '', $seen->source, $header );
			$this->assertSame( Detection::PUBLIC_CLOUDFLARE_HEADERS, $seen->reason, $header );
			$this->assertFalse( $seen->through_cloudflare() );
		}
	}

	public function test_no_address_suggests_nothing(): void {
		$seen = TrustedProxies::detect( $this->request( '', [ 'X-Forwarded-For' => self::VISITOR ] ) );

		$this->assertNull( $seen->remote );
		$this->assertSame( '', $seen->connection );
		$this->assertSame( Detection::NO_ADDRESS, $seen->reason );

		$this->assertSame( Detection::NO_ADDRESS, TrustedProxies::detect( [ 'REMOTE_ADDR' => 'not an address' ] )->reason );
	}

	public function test_more_headers_are_reported_and_decide_nothing(): void {
		$seen = TrustedProxies::detect( $this->request( '203.0.113.9', [ 'X-Visitor-ASN' => '2856' ] ), null, [ 'X-Visitor-ASN', 'x-forwarded-for', ' ' ] );

		$this->assertSame( [ 'X-Visitor-ASN' => '2856' ], $seen->headers );
		$this->assertSame( 'direct', $seen->source );
	}

	public function test_values_are_one_line_and_capped(): void {
		$seen = TrustedProxies::detect(
			[
				'REMOTE_ADDR'          => self::EDGE,
				'HTTP_X_FORWARDED_FOR' => "1.2.3.4\r\nSet-Cookie: x",
				'HTTP_X_REAL_IP'       => str_repeat( 'a', 400 ),
				'HTTP_CF_RAY'          => [ 'not', 'a', 'string' ],
			]
		);

		$this->assertSame( '1.2.3.4 Set-Cookie: x', $seen->header( 'X-Forwarded-For' ) );
		$this->assertSame( 256, strlen( $seen->header( 'X-Real-IP' ) ) );
		$this->assertFalse( $seen->sends( 'CF-Ray' ) );
	}

	public function test_every_reason_explains_itself(): void {
		$reasons = [];

		foreach ( ( new \ReflectionClass( Detection::class ) )->getConstants() as $name => $value ) {
			if ( is_string( $value ) ) {
				$reasons[] = $value;
			}
		}

		foreach ( $reasons as $reason ) {
			$line = ( new Detection( '10.0.0.5', 'private', [], null, '', $reason ) )->explain();

			$this->assertNotSame( '', $line, $reason );
			$this->assertStringEndsWith( '.', $line, $reason );
		}
	}
}
