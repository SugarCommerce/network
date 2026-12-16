<?php
/**
 * What a web address starts with.
 *
 * @package SugarCommerce\Network
 */

declare( strict_types=1 );

namespace SugarCommerce\Network\Tests\Host;

use SugarCommerce\Network\Url;
use PHPUnit\Framework\TestCase;

/**
 * Class UrlTest
 */
final class UrlTest extends TestCase {

	/**
	 * http and https only, at the very start.
	 */
	public function test_a_web_address(): void {
		$this->assertTrue( Url::is_http( 'https://example.com' ) );
		$this->assertTrue( Url::is_http( 'HTTP://example.com' ) );
		$this->assertFalse( Url::is_http( 'ftp://example.com' ) );
		$this->assertFalse( Url::is_http( ' https://example.com' ) );
		$this->assertFalse( Url::is_http( 'javascript:https://example.com' ) );
		$this->assertFalse( Url::is_http( '//example.com' ) );
	}

	/**
	 * Any scheme with its slashes, and its name.
	 */
	public function test_a_scheme(): void {
		$this->assertTrue( Url::has_scheme( 's3://bucket/key' ) );
		$this->assertFalse( Url::has_scheme( 'mailto:pat@example.com' ) );
		$this->assertFalse( Url::has_scheme( 'files/a://b' ) );

		$this->assertSame( 's3', Url::scheme( 's3://bucket/key' ) );
		$this->assertSame( 'mailto', Url::scheme( 'mailto:pat@example.com' ) );
		$this->assertSame( '', Url::scheme( 'example.com/page' ) );
	}

	/**
	 * Off for showing, and only http's.
	 */
	public function test_the_scheme_comes_off(): void {
		$this->assertSame( 'example.com/a', Url::without_scheme( 'https://example.com/a' ) );
		$this->assertSame( 'example.com/?to=http://b.example', Url::without_scheme( 'http://example.com/?to=http://b.example' ) );
		$this->assertSame( 's3://bucket', Url::without_scheme( 's3://bucket' ) );
	}
}
