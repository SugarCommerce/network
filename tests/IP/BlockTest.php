<?php
/**
 * What one visitor is counted by.
 *
 * @package SugarCommerce\Network
 */

declare( strict_types=1 );

namespace SugarCommerce\Network\Tests\IP;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Network\IP;

/**
 * An IPv4 visitor has one address; an IPv6 visitor has a /64 of them, and a
 * count kept by address is one they never reach the end of.
 */
final class BlockTest extends TestCase {

	/**
	 * An IPv4 address is counted as itself, in its one spelling.
	 */
	public function test_an_ipv4_address_is_its_own_block(): void {
		$this->assertSame( '203.0.113.9', IP::block( '203.0.113.9' ) );
		$this->assertSame( '203.0.113.9', IP::block( " 203.0.113.9\n" ) );
		$this->assertSame( '203.0.113.9', IP::block( '::ffff:203.0.113.9' ), 'Carried in an IPv6 one, it is still the IPv4 address.' );
		$this->assertNotSame( IP::block( '203.0.113.9' ), IP::block( '203.0.113.10' ), 'A neighbour is somebody else.' );
	}

	/**
	 * Every address of a /64 is one block, however it is spelled, and the
	 * next /64 is another.
	 */
	public function test_an_ipv6_address_is_counted_by_its_64(): void {
		$block = '2001:db8:85a3:8d3::';

		foreach (
			[
				'2001:db8:85a3:8d3:1319:8a2e:370:7348',
				'2001:db8:85a3:8d3::1',
				'2001:db8:85a3:8d3:ffff:ffff:ffff:ffff',
				'2001:DB8:85A3:08D3:0:0:0:2',
				'[2001:db8:85a3:8d3::7]',
				'2001:db8:85a3:8d3::',
			] as $address
		) {
			$this->assertSame( $block, IP::block( $address ), $address );
		}

		$this->assertSame( '2001:db8:85a3:8d4::', IP::block( '2001:db8:85a3:8d4::1' ), 'The next /64 is another block.' );
		$this->assertSame( '2001:db8::', IP::block( '2001:db8::1:0:0:1' ), 'Noughts in the network are part of it.' );
		$this->assertSame( '2001:db8:0:1::', IP::block( '2001:db8:0:1::1' ) );
		$this->assertSame( '::', IP::block( '::1' ) );

		// A block is its own block: what is stored can be asked again.
		$this->assertSame( $block, IP::block( $block ) );
	}

	/**
	 * What is not an address has no block.
	 */
	public function test_what_is_not_an_address_has_none(): void {
		foreach ( [ '', 'nonsense', '203.0.113', '203.0.113.9/24', '2001:db8::/64', '2001:db8:::1' ] as $not ) {
			$this->assertNull( IP::block( $not ), $not );
		}
	}
}
