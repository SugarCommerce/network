<?php
/**
 * Cookie tests.
 *
 * @package SugarCommerce\Network
 */

declare( strict_types=1 );

namespace SugarCommerce\Network\Tests;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Network\Cookie;

/**
 * Covers Cookie.
 *
 * The header itself cannot be seen from the command line, where output has
 * begun before the first test; what it would carry is attributes(), which
 * set() hands to setcookie() as it is.
 */
class CookieTest extends TestCase {

	/**
	 * Clean slate.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		ru_reset_globals();
		$_COOKIE = [];
	}

	/**
	 * Clean slate.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		ru_reset_globals();
		$_COOKIE = [];
	}

	/**
	 * A cookie set is readable for the rest of the request, slashed as
	 * WordPress hands over the ones that arrived with it.
	 *
	 * @return void
	 */
	public function test_it_is_readable_in_the_same_request(): void {
		Cookie::set( 'shop_cart', "o'clock", 3600 );

		$this->assertSame( "o\\'clock", $_COOKIE['shop_cart'] );
	}

	/**
	 * An empty value clears it here as well.
	 *
	 * @return void
	 */
	public function test_an_empty_value_clears_it(): void {
		$_COOKIE['shop_cart'] = 'abc';

		Cookie::set( 'shop_cart', '', 3600 );

		$this->assertArrayNotHasKey( 'shop_cart', $_COOKIE );
	}

	/**
	 * Never readable by script, Lax, on the site's path.
	 *
	 * @return void
	 */
	public function test_it_is_http_only_and_lax(): void {
		$sent = Cookie::attributes( 'abc', 3600 );

		$this->assertTrue( $sent['httponly'] );
		$this->assertSame( 'Lax', $sent['samesite'] );
		$this->assertSame( '/', $sent['path'] );
		$this->assertSame( '', $sent['domain'] );
	}

	/**
	 * A marker asked for as one is readable by script, and nothing else
	 * about it changes.
	 *
	 * @return void
	 */
	public function test_a_marker_is_readable_by_script(): void {
		$marker = Cookie::attributes( '1', 3600, true );
		$secret = Cookie::attributes( '1', 3600 );

		$this->assertFalse( $marker['httponly'] );
		$this->assertSame( 'Lax', $marker['samesite'] );
		$this->assertSame( array_diff_key( $secret, [ 'httponly' => 1, 'expires' => 1 ] ), array_diff_key( $marker, [ 'httponly' => 1, 'expires' => 1 ] ) );
	}

	/**
	 * It lasts as long as it was given from now, and an empty one has
	 * already expired.
	 *
	 * @return void
	 */
	public function test_it_expires_after_its_lifetime(): void {
		$this->assertEqualsWithDelta( time() + 3600, Cookie::attributes( 'abc', 3600 )['expires'], 2 );
		$this->assertLessThan( time(), Cookie::attributes( '', 3600 )['expires'] );
	}

	/**
	 * Secure on HTTPS, and only there.
	 *
	 * @return void
	 */
	public function test_it_is_secure_on_https(): void {
		$this->assertFalse( Cookie::attributes( 'abc', 60 )['secure'] );

		$GLOBALS['ru_conditionals']['is_ssl'] = true;

		$this->assertTrue( Cookie::attributes( 'abc', 60 )['secure'] );
	}
}
