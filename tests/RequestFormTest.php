<?php
/**
 * The request's method and posted nonce.
 *
 * @package SugarCommerce\Network
 */

declare( strict_types=1 );

namespace SugarCommerce\Network\Tests;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Network\Request;

/**
 * Request::method(), is_post() and nonce().
 */
final class RequestFormTest extends TestCase {

	/**
	 * A clean request.
	 */
	protected function setUp(): void {
		unset( $_SERVER['REQUEST_METHOD'] );
		$_POST = [];
	}

	/**
	 * And again.
	 */
	protected function tearDown(): void {
		unset( $_SERVER['REQUEST_METHOD'] );
		$_POST = [];
	}

	/**
	 * Upper-case, whatever case it came in.
	 */
	public function test_the_method_is_upper_case(): void {
		$_SERVER['REQUEST_METHOD'] = 'post';

		$this->assertSame( 'POST', Request::method() );
		$this->assertTrue( Request::is_post() );

		$_SERVER['REQUEST_METHOD'] = 'PUT';

		$this->assertSame( 'PUT', Request::method() );
		$this->assertFalse( Request::is_post() );
	}

	/**
	 * No method, or something that is not one, is GET.
	 */
	public function test_no_method_is_get(): void {
		$this->assertSame( 'GET', Request::method() );
		$this->assertFalse( Request::is_post() );

		$_SERVER['REQUEST_METHOD'] = [ 'POST' ];
		$this->assertSame( 'GET', Request::method() );

		$_SERVER['REQUEST_METHOD'] = 'PO ST';
		$this->assertSame( 'GET', Request::method() );
	}

	/**
	 * The nonce as posted, unslashed and cleaned; a list is none.
	 */
	public function test_the_posted_nonce(): void {
		$this->assertSame( '', Request::nonce() );

		$_POST['_wpnonce'] = ' ab12cd34ef ';
		$this->assertSame( 'ab12cd34ef', Request::nonce() );

		$_POST['other'] = 'a\\\'b<i>c</i>';
		$this->assertSame( "a'bc", Request::nonce( 'other' ) );

		$_POST['_wpnonce'] = [ 'ab12cd34ef' ];
		$this->assertSame( '', Request::nonce() );
	}
}
