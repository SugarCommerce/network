<?php
/**
 * A browser's, a system's or a tool's logo.
 *
 * @package SugarCommerce\Network\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Network\Tests\UserAgent;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Network\UserAgent;

/**
 * Every logo named is a file, and a name gets the logo it should.
 */
final class LogoTest extends TestCase {

	public function test_every_logo_named_is_a_file_drawn_in_the_text_colour(): void {
		foreach ( array_unique( UserAgent::LOGOS ) as $logo ) {
			$file = UserAgent::logos_dir() . "/{$logo}.svg";

			$this->assertFileExists( $file, $logo );

			$svg = (string) file_get_contents( $file );

			$this->assertStringStartsWith( '<svg fill="currentColor" aria-hidden="true"', $svg, $logo );
			$this->assertStringNotContainsString( '<script', $svg, $logo );
		}
	}

	public function test_a_name_gets_its_logo_or_none(): void {
		$this->assertSame( 'googlechrome', UserAgent::logo( 'Chrome' ) );
		$this->assertSame( 'apple', UserAgent::logo( 'macOS' ) );
		$this->assertSame( 'openjdk', UserAgent::logo( 'Java/' ), 'As a tool is named, with its slash.' );
		$this->assertSame( '', UserAgent::logo( 'Edge' ), 'Not in Simple Icons.' );
		$this->assertSame( '', UserAgent::logo( 'Android' ), 'A licence that is not GPL-compatible.' );
		$this->assertSame( '', UserAgent::logo( 'Nonsense' ) );
	}

	public function test_every_name_the_parser_gives_a_logo_for_is_one_it_gives(): void {
		$this->assertSame( 'Chrome', UserAgent::parse( 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36' )['browser'] );
		$this->assertSame( 'macOS', UserAgent::parse( 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36' )['os'] );
	}
}
