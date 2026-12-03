<?php
/**
 * Fetching a file from an address somebody gave.
 *
 * @package SugarCommerce\Network
 */

declare( strict_types=1 );

namespace SugarCommerce\Network\Tests\Remote;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Network\Remote\Download;
use SugarCommerce\Network\Remote\SafeUrl;
use WP_Error;

/**
 * A link handed to the server is asked only where SafeUrl allows, read no
 * further than the limit, and handed back as a file with the name it gave
 * -- or refused in words for whoever gave it.
 */
final class DownloadTest extends TestCase {

	/**
	 * Files handed back, removed afterwards.
	 *
	 * @var string[]
	 */
	private array $made = [];

	/**
	 * Empty everything.
	 */
	protected function setUp(): void {
		ru_reset_globals();
		rs_reset();
		$GLOBALS['su_pin'] = null;
	}

	/**
	 * Remove what was fetched.
	 */
	protected function tearDown(): void {
		foreach ( $this->made as $path ) {
			if ( is_file( $path ) ) {
				unlink( $path );
			}
		}
	}

	/**
	 * A downloader whose DNS answers from a table.
	 *
	 * @param array<string, string[]> $dns  Host => addresses.
	 * @param array<string, mixed>    $args Download's other arguments.
	 *
	 * @return Download
	 */
	private function downloader( array $dns = [ 'files.example' => [ '93.184.216.34' ] ], array $args = [] ): Download {
		return new Download( new SafeUrl( resolver: static fn( string $host ): array => $dns[ $host ] ?? [] ), ...$args );
	}

	/**
	 * A file answer.
	 *
	 * @param string                $body    The bytes.
	 * @param array<string, string> $headers Headers.
	 * @param int                   $code    Status.
	 *
	 * @return array
	 */
	private static function file( string $body, array $headers = [], int $code = 200 ): array {
		return [ 'body' => $body ] + su_answer( $code, $headers );
	}

	/**
	 * Fetch, keeping the file to remove.
	 *
	 * @param Download $download The downloader.
	 * @param string   $url      The address.
	 *
	 * @return array|WP_Error
	 */
	private function fetch( Download $download, string $url ): array|WP_Error {
		$fetched = $download->fetch( $url );

		if ( is_array( $fetched ) ) {
			$this->made[] = $fetched['path'];
		}

		return $fetched;
	}

	/**
	 * A public address: the bytes in a temporary file, the name from the
	 * address, the type without its parameters, streamed through core's
	 * safe call.
	 */
	public function test_a_public_file_is_fetched(): void {
		$GLOBALS['rs_http'][] = self::file( 'PK-bytes', [ 'Content-Type' => 'application/zip; charset=binary' ] );

		$fetched = $this->fetch( $this->downloader(), 'https://files.example/packs/Drum%20Kit.zip?sig=abc' );

		$this->assertIsArray( $fetched );
		$this->assertSame( 'PK-bytes', file_get_contents( $fetched['path'] ) );
		$this->assertSame( 'Drum Kit.zip', $fetched['name'] );
		$this->assertSame( 'application/zip', $fetched['type'] );
		$this->assertSame( 8, $fetched['size'] );
		$this->assertTrue( $GLOBALS['rs_requests'][0]['args']['stream'] );
		$this->assertTrue( $GLOBALS['rs_requests'][0]['args']['safe'] );
	}

	/**
	 * The name the server gives wins over the address's, the UTF-8 form
	 * over the plain, and it is only ever a name.
	 */
	public function test_the_servers_name_is_used(): void {
		$this->assertSame( 'kit.zip', Download::name( 'https://x.example/dl?id=4', 'attachment; filename="kit.zip"' ) );
		$this->assertSame( 'Café.zip', Download::name( 'https://x.example/dl', "attachment; filename=\"Cafe.zip\"; filename*=UTF-8''Caf%C3%A9.zip" ) );
		$this->assertSame( 'passwd', Download::name( 'https://x.example/dl', 'attachment; filename="../../etc/passwd"' ) );
		$this->assertSame( 'cover.png', Download::name( 'https://x.example/a/b/cover.png#top' ) );
		$this->assertSame( '', Download::name( 'https://x.example/' ) );
	}

	/**
	 * Inside the network, by name or literal, is never asked, and the
	 * refusal does not say why to whoever gave the link.
	 */
	public function test_an_inside_address_is_refused_unasked(): void {
		foreach ( [ 'http://127.0.0.1/secret', 'http://10.0.0.5/x', 'http://169.254.169.254/latest/meta-data/', 'http://inside.example/x' ] as $url ) {
			$refused = $this->fetch( $this->downloader( [ 'inside.example' => [ '192.168.0.2' ] ] ), $url );

			$this->assertInstanceOf( WP_Error::class, $refused, $url );
			$this->assertSame( 'download_refused', $refused->get_error_code(), $url );
			$this->assertStringNotContainsString( 'private', $refused->get_error_message() );
			$this->assertNotEmpty( $refused->get_error_data()['reason'] );
		}

		$this->assertSame( [], $GLOBALS['rs_requests'] );
	}

	/**
	 * Only http and https.
	 */
	public function test_another_scheme_is_refused(): void {
		foreach ( [ 'file:///etc/passwd', 'ftp://files.example/kit.zip', 'gopher://files.example/', 'php://filter/resource=x' ] as $url ) {
			$this->assertSame( 'download_refused', $this->fetch( $this->downloader(), $url )->get_error_code(), $url );
		}

		$this->assertSame( [], $GLOBALS['rs_requests'] );
	}

	/**
	 * A redirect inside the network is refused at the hop.
	 */
	public function test_a_redirect_inside_is_refused(): void {
		$GLOBALS['rs_http'][] = su_answer( 302, [ 'Location' => 'http://10.0.0.5/admin' ] );

		$refused = $this->fetch( $this->downloader(), 'https://files.example/kit.zip' );

		$this->assertSame( 'download_refused', $refused->get_error_code() );
		$this->assertCount( 1, $GLOBALS['rs_requests'] );
	}

	/**
	 * Read no further than one byte past the limit, and over it is refused
	 * with nothing left behind.
	 */
	public function test_a_file_over_the_limit_is_refused(): void {
		$GLOBALS['rs_http'][] = self::file( str_repeat( 'x', 500 ) );

		$refused = $this->fetch( $this->downloader( args: [ 'max_bytes' => 100 ] ), 'https://files.example/big.wav' );

		$this->assertSame( 'download_too_large', $refused->get_error_code() );
		$this->assertSame( 101, $GLOBALS['rs_requests'][0]['args']['limit_response_size'] );
		$this->assertFileDoesNotExist( $GLOBALS['rs_requests'][0]['args']['filename'] );

		$GLOBALS['rs_http'][] = self::file( str_repeat( 'x', 100 ) );

		$this->assertSame( 100, $this->fetch( $this->downloader( args: [ 'max_bytes' => 100 ] ), 'https://files.example/ok.wav' )['size'] );
	}

	/**
	 * An error page is not a file, and nor is nothing.
	 */
	public function test_an_error_or_an_empty_answer_is_refused(): void {
		$GLOBALS['rs_http'][] = self::file( 'Not here', [], 404 );
		$GLOBALS['rs_http'][] = self::file( '' );

		$missing = $this->fetch( $this->downloader(), 'https://files.example/gone.zip' );

		$this->assertSame( 'download_status', $missing->get_error_code() );
		$this->assertStringContainsString( '404', $missing->get_error_message() );
		$this->assertFileDoesNotExist( $GLOBALS['rs_requests'][0]['args']['filename'] );
		$this->assertSame( 'download_empty', $this->fetch( $this->downloader(), 'https://files.example/empty.zip' )->get_error_code() );
	}
}
