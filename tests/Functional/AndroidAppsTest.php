<?php
/**
 * The Android apps' file and the Bubblewrap configuration (#362).
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\AndroidAppsPanel;
use SitePwa\Admin\Diagnostics;
use SitePwa\Admin\Documentation;
use SitePwa\Admin\SettingsPage;
use SitePwa\App\Access;
use SitePwa\App\AssetLinks;
use SitePwa\App\Routes;
use SitePwa\Settings;
use WP_UnitTestCase;
use WPDieException;

/**
 * `/.well-known/assetlinks.json` answers 200 with exactly the listed apps and
 * does not exist while none is published; a value that fails validation is
 * refused with nothing stored; every action needs `manage_options` and a
 * nonce; the Bubblewrap file holds public values only; Diagnostics fetches
 * the file and says why it fails.
 *
 * @covers \SitePwa\App\AssetLinks
 * @covers \SitePwa\App\Routes
 * @covers \SitePwa\Admin\AndroidAppsPanel
 * @covers \SitePwa\Admin\Diagnostics
 */
final class AndroidAppsTest extends WP_UnitTestCase {

	private const PRINT_A = '14:6D:E9:83:C5:73:06:50:D8:EE:B9:95:2F:34:FC:64:16:A0:83:42:E6:1D:BE:A8:8A:04:96:B2:3F:CF:44:E5';
	private const PRINT_B = 'AA:BB:CC:DD:EE:FF:00:11:22:33:44:55:66:77:88:99:AA:BB:CC:DD:EE:FF:00:11:22:33:44:55:66:77:88:99';

	/**
	 * Every URL the diagnostics fetch asked for.
	 *
	 * @var list<string>
	 */
	private array $asked = array();

	/**
	 * What the fake HTTP answers, URL => response.
	 *
	 * @var array<string, mixed>
	 */
	private array $answers = array();

	protected function setUp(): void {
		parent::setUp();
		delete_option( AssetLinks::OPTION );
		update_option( 'permalink_structure', '/%postname%/' );
		update_option( 'home', 'https://escola.example' );
		update_option( 'siteurl', 'https://escola.example' );
		update_option(
			Settings::OPTION,
			array(
				'access'     => Access::EVERYONE,
				'name'       => 'Escola Viva',
				'short_name' => 'Viva',
			)
		);
		add_filter( 'pre_http_request', array( $this, 'fakeHttp' ), 10, 3 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fakeHttp' ), 10 );
		unset( $_POST['package'], $_POST['fingerprints'], $_POST['start'], $_REQUEST['_wpnonce'], $_GET[ Diagnostics::RESULT ], $_GET[ AndroidAppsPanel::DONE ] );
		delete_option( AssetLinks::OPTION );
		delete_option( Settings::OPTION );
		parent::tearDown();
	}

	/**
	 * Answer from $this->answers and record the URL.
	 *
	 * @param mixed  $pre  Short-circuit value.
	 * @param mixed  $args Request arguments.
	 * @param string $url  The URL.
	 * @return mixed
	 */
	public function fakeHttp( $pre, $args, string $url ) {
		unset( $pre, $args );
		$this->asked[] = $url;
		return $this->answers[ $url ] ?? new \WP_Error( 'http_request_failed', 'no answer' );
	}

	/**
	 * A fake HTTP response.
	 *
	 * @param int                   $code    Status.
	 * @param string                $body    Body.
	 * @param array<string, string> $headers Headers.
	 * @return array<string, mixed>
	 */
	private static function answer( int $code, string $body, array $headers = array() ): array {
		return array(
			'headers'  => new \WpOrg\Requests\Utility\CaseInsensitiveDictionary( $headers ),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Post the form as an administrator with the screen's nonce.
	 *
	 * @param array<string, string> $fields The posted fields.
	 */
	private function post( array $fields ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( AndroidAppsPanel::NONCE );
		foreach ( $fields as $name => $value ) {
			$_POST[ $name ] = wp_slash( $value );
		}
	}

	public function test_no_published_app_means_no_file(): void {
		self::assertNull( Routes::response( 'assetlinks' ), 'no app at all' );

		AssetLinks::save( 'br.example.viva', '', '' );
		self::assertCount( 1, AssetLinks::all() );
		self::assertNull( Routes::response( 'assetlinks' ), 'an app without a fingerprint is listed, not published' );
	}

	public function test_a_published_app_answers_200_with_the_exact_statements(): void {
		AssetLinks::save( 'br.example.viva', self::PRINT_A, '' );
		AssetLinks::save( 'br.example.kiosk', strtolower( self::PRINT_B ) . "\n" . self::PRINT_A, '/app/s/issuer/' );

		$response = Routes::response( 'assetlinks' );
		self::assertNotNull( $response );
		self::assertSame( 200, $response['status'] );
		self::assertSame( 'application/json; charset=utf-8', $response['headers']['Content-Type'] );
		self::assertSame( 'nosniff', $response['headers']['X-Content-Type-Options'] );
		self::assertStringNotContainsString( 'no-store', $response['headers']['Cache-Control'] );
		self::assertArrayNotHasKey( 'Location', $response['headers'] );
		self::assertSame(
			array(
				array(
					'relation' => array( 'delegate_permission/common.handle_all_urls' ),
					'target'   => array(
						'namespace'                => 'android_app',
						'package_name'             => 'br.example.viva',
						'sha256_cert_fingerprints' => array( self::PRINT_A ),
					),
				),
				array(
					'relation' => array( 'delegate_permission/common.handle_all_urls' ),
					'target'   => array(
						'namespace'                => 'android_app',
						'package_name'             => 'br.example.kiosk',
						'sha256_cert_fingerprints' => array( self::PRINT_B, self::PRINT_A ),
					),
				),
			),
			json_decode( $response['body'], true )
		);
	}

	public function test_the_file_answers_while_the_app_is_off(): void {
		update_option( Settings::OPTION, array( 'access' => Access::OFF ) );
		AssetLinks::save( 'br.example.viva', self::PRINT_A, '' );
		self::assertSame( 200, Routes::response( 'assetlinks' )['status'] ?? 0 );
	}

	public function test_the_file_is_reached_at_the_root_without_a_redirect(): void {
		global $wp_rewrite;
		$wp_rewrite->init();
		Routes::addRules();
		$wp_rewrite->flush_rules( false );
		AssetLinks::save( 'br.example.viva', self::PRINT_A, '' );

		self::assertSame( 'https://escola.example/.well-known/assetlinks.json', AssetLinks::url() );
		$this->go_to( home_url( '/' . AssetLinks::PATH ) );
		self::assertSame( 'assetlinks', Routes::current() );
		// The rule must exist under the address the revision says it does.
		self::assertArrayHasKey( '^' . preg_quote( AssetLinks::PATH, '/' ) . '$', (array) get_option( 'rewrite_rules' ) );
		self::assertSame( 11, Routes::REVISION );
		// Answered at template_redirect priority 1, before redirect_canonical.
		self::assertSame( 1, has_action( 'template_redirect', array( Routes::class, 'dispatch' ) ) );
	}

	public function test_a_subdirectory_install_cannot_serve_the_root(): void {
		update_option( 'home', 'https://escola.example/site' );
		self::assertFalse( AssetLinks::atRoot() );
		self::assertSame( 'https://escola.example/.well-known/assetlinks.json', AssetLinks::url() );
		update_option( 'home', 'https://escola.example' );
		self::assertTrue( AssetLinks::atRoot() );
	}

	/**
	 * Package names and fingerprints that are refused.
	 *
	 * @return array<string, array{string, string, string, string}>
	 */
	public function refused(): array {
		return array(
			'one segment'           => array( 'viva', self::PRINT_A, '', 'package' ),
			'segment opens a digit' => array( 'br.1example', self::PRINT_A, '', 'package' ),
			'a hyphen'              => array( 'br.ex-ample', self::PRINT_A, '', 'package' ),
			'a short fingerprint'   => array( 'br.example.viva', substr( self::PRINT_A, 0, -3 ), '', 'fingerprints' ),
			'no colons'             => array( 'br.example.viva', str_replace( ':', '', self::PRINT_A ), '', 'fingerprints' ),
			'six fingerprints'      => array( 'br.example.viva', implode( ' ', self::six() ), '', 'fingerprints' ),
			'another host'          => array( 'br.example.viva', self::PRINT_A, 'https://outro.example/app/', 'start' ),
			'another scheme'        => array( 'br.example.viva', self::PRINT_A, 'http://escola.example/app/', 'start' ),
			'protocol-relative'     => array( 'br.example.viva', self::PRINT_A, '//outro.example/app/', 'start' ),
			'a script'              => array( 'br.example.viva', self::PRINT_A, 'javascript:alert(1)', 'start' ),
			'a relative path'       => array( 'br.example.viva', self::PRINT_A, 'app/', 'start' ),
			'a backslash'           => array( 'br.example.viva', self::PRINT_A, '/\\outro.example', 'start' ),
		);
	}

	/**
	 * Six distinct fingerprints.
	 *
	 * @return list<string>
	 */
	private static function six(): array {
		$prints = array();
		for ( $i = 0; $i < 6; $i++ ) {
			$prints[] = sprintf( '%02X', $i ) . substr( self::PRINT_A, 2 );
		}
		return $prints;
	}

	/**
	 * @dataProvider refused
	 */
	public function test_an_invalid_value_is_refused_and_nothing_is_stored( string $package, string $prints, string $start, string $which ): void {
		AssetLinks::save( 'br.example.kept', self::PRINT_A, '' );
		$before = get_option( AssetLinks::OPTION );

		$this->post(
			array(
				'package'      => $package,
				'fingerprints' => $prints,
				'start'        => $start,
			)
		);
		self::assertSame( 'invalid-' . $which, AndroidAppsPanel::saved() );
		self::assertSame( $before, get_option( AssetLinks::OPTION ) );
		self::assertNotNull( AndroidAppsPanel::message( 'invalid-' . $which ) );
	}

	public function test_a_valid_app_is_saved_normalised_and_replaced_by_package(): void {
		$this->post(
			array(
				'package'      => ' br.example.viva ',
				'fingerprints' => strtolower( self::PRINT_A ) . ', ' . self::PRINT_A,
				'start'        => 'https://escola.example/app/s/issuer/?mode=kiosk',
			)
		);
		self::assertSame( 'saved', AndroidAppsPanel::saved() );
		self::assertSame(
			array(
				array(
					'package'      => 'br.example.viva',
					'fingerprints' => array( self::PRINT_A ),
					'start'        => '/app/s/issuer/?mode=kiosk',
				),
			),
			AssetLinks::all()
		);
		self::assertFalse( wp_load_alloptions()[ AssetLinks::OPTION ] ?? false, 'not autoloaded' );

		AssetLinks::save( 'br.example.viva', self::PRINT_B, '' );
		self::assertCount( 1, AssetLinks::all() );
		self::assertSame( array( self::PRINT_B ), AssetLinks::all()[0]['fingerprints'] );
	}

	public function test_the_list_is_capped(): void {
		for ( $i = 0; $i < AssetLinks::MAX_APPS; $i++ ) {
			self::assertSame( '', AssetLinks::save( 'br.example.app' . $i, '', '' ) );
		}
		self::assertSame( 'full', AssetLinks::save( 'br.example.extra', '', '' ) );
		self::assertSame( '', AssetLinks::save( 'br.example.app0', self::PRINT_A, '' ), 'replacing one is not adding one' );
	}

	public function test_removing_the_last_app_removes_the_file(): void {
		AssetLinks::save( 'br.example.viva', self::PRINT_A, '' );
		self::assertFalse( AssetLinks::remove( 'br.example.other' ) );
		self::assertTrue( AssetLinks::remove( 'br.example.viva' ) );
		self::assertFalse( get_option( AssetLinks::OPTION ) );
		self::assertNull( Routes::response( 'assetlinks' ) );
	}

	public function test_every_action_needs_manage_options_and_the_nonce(): void {
		AssetLinks::save( 'br.example.viva', self::PRINT_A, '' );
		$_POST['package'] = 'br.example.viva';

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		foreach ( array( 'saved', 'file' ) as $method ) {
			try {
				AndroidAppsPanel::$method();
				self::fail( "{$method} let a request without a nonce through" );
			} catch ( WPDieException $e ) {
				self::assertInstanceOf( WPDieException::class, $e );
			}
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( AndroidAppsPanel::NONCE );
		foreach ( array( 'saved', 'file' ) as $method ) {
			try {
				AndroidAppsPanel::$method();
				self::fail( "{$method} let an editor through" );
			} catch ( WPDieException $e ) {
				self::assertStringContainsString( 'not allowed', $e->getMessage() );
			}
		}
		self::assertCount( 1, AssetLinks::all(), 'nothing changed' );
	}

	public function test_the_bubblewrap_file_comes_from_the_manifest_and_holds_no_secret(): void {
		AssetLinks::save( 'br.example.viva', '', '' );
		AssetLinks::save( 'br.example.kiosk', '', '/app/s/issuer/' );
		$this->post( array( 'package' => 'br.example.viva' ) );

		$file = AndroidAppsPanel::file();
		self::assertNotNull( $file );
		self::assertSame( 'twa-manifest-br.example.viva.json', $file['name'] );
		$twa = json_decode( $file['body'], true );
		self::assertIsArray( $twa );
		self::assertSame( 'br.example.viva', $twa['packageId'] );
		self::assertSame( 'escola.example', $twa['host'] );
		self::assertSame( 'Escola Viva', $twa['name'] );
		self::assertSame( 'Viva', $twa['launcherName'] );
		self::assertSame( '/app/', $twa['startUrl'] );
		self::assertSame( Routes::url( 'manifest' ), $twa['webManifestUrl'] );
		self::assertSame( 'customtabs', $twa['fallbackType'] );
		self::assertSame( 1, $twa['appVersionCode'] );
		self::assertSame( '1.0.0', $twa['appVersion'] );
		self::assertNotSame( '', $twa['iconUrl'] );
		self::assertSame(
			array(
				'path'  => './android.keystore',
				'alias' => 'android',
			),
			$twa['signingKey']
		);
		foreach ( $twa['shortcuts'] ?? array() as $shortcut ) {
			self::assertNotSame( '', $shortcut['chosenIconUrl'], 'Bubblewrap skips a shortcut without an icon' );
		}
		foreach ( array( 'password', 'keyPassword', 'storePassword', 'fingerprints', 'serviceAccountJsonFile' ) as $secret ) {
			self::assertArrayNotHasKey( $secret, $twa );
		}

		$_POST['package'] = 'br.example.kiosk';
		self::assertSame( '/app/s/issuer/', json_decode( AndroidAppsPanel::file()['body'] ?? '', true )['startUrl'] );

		$_POST['package'] = 'br.example.missing';
		self::assertNull( AndroidAppsPanel::file() );
	}

	public function test_the_tab_and_its_documentation(): void {
		self::assertArrayHasKey( AndroidAppsPanel::TAB, SettingsPage::tabs() );
		self::assertFalse( SettingsPage::tabs()[ AndroidAppsPanel::TAB ]['form'], 'its own forms, outside the settings form' );
		self::assertSame( AndroidAppsPanel::TAB, Documentation::topics()['android']['tab'] );

		AssetLinks::save( 'br.example.viva', '', '' );
		ob_start();
		AndroidAppsPanel::render();
		$html = (string) ob_get_clean();
		self::assertStringContainsString( 'br.example.viva', $html );
		self::assertStringContainsString( 'value="' . AndroidAppsPanel::DOWNLOAD . '"', $html );
		self::assertStringContainsString( 'value="' . AndroidAppsPanel::REMOVE . '"', $html );
		self::assertStringContainsString( 'name="_wpnonce"', $html );
		self::assertStringContainsString( 'Not published', $html );
	}

	public function test_diagnostics_skips_the_file_while_no_app_is_published(): void {
		AssetLinks::save( 'br.example.viva', '', '' );
		self::assertNull( Diagnostics::assetLinks( null ) );
		$ids = array_column( Diagnostics::checks(), 'id' );
		self::assertNotContains( 'assetlinks', $ids );

		$this->fetch();
		self::assertSame( array( Routes::url( 'manifest' ), Routes::url( 'sw' ) ), $this->asked );
	}

	public function test_diagnostics_fetches_the_file_and_passes_only_on_the_exact_json(): void {
		AssetLinks::save( 'br.example.viva', self::PRINT_A, '' );
		self::assertSame( Diagnostics::SKIP, Diagnostics::assetLinks( null )['status'] ?? '' );

		$good                                 = AssetLinks::response();
		$this->answers[ AssetLinks::url() ]   = self::answer( 200, $good['body'] ?? '', array( 'content-type' => 'application/json' ) );
		$result                               = $this->fetch();
		self::assertSame( 'ok', $result['assetlinks'] );
		self::assertContains( AssetLinks::url(), $this->asked );
		self::assertSame( Diagnostics::PASS, Diagnostics::assetLinks( 'ok' )['status'] ?? '' );

		$this->answers[ AssetLinks::url() ] = self::answer( 200, '[]', array( 'content-type' => 'application/json' ) );
		self::assertSame( 'invalid', $this->fetch()['assetlinks'] );
		$this->answers[ AssetLinks::url() ] = self::answer( 200, $good['body'] ?? '', array( 'content-type' => 'text/html' ) );
		self::assertSame( 'invalid', $this->fetch()['assetlinks'], 'the right JSON as a page is a cache answering' );
		$this->answers[ AssetLinks::url() ] = self::answer( 301, '', array( 'location' => 'https://www.escola.example/.well-known/assetlinks.json' ) );
		self::assertSame( '301', $this->fetch()['assetlinks'] );

		$redirect = Diagnostics::assetLinks( '301' );
		self::assertSame( Diagnostics::FAIL, $redirect['status'] ?? '' );
		self::assertStringContainsString( 'redirect', $redirect['detail'] ?? '' );
		self::assertStringContainsString( '/.well-known/', Diagnostics::assetLinks( '404' )['detail'] ?? '' );
		self::assertStringContainsString( 'apps listed', Diagnostics::assetLinks( 'invalid' )['detail'] ?? '' );
	}

	public function test_diagnostics_names_a_subdirectory_or_plain_permalinks(): void {
		AssetLinks::save( 'br.example.viva', self::PRINT_A, '' );
		update_option( 'home', 'https://escola.example/site' );
		self::assertStringContainsString( 'subdirectory', Diagnostics::assetLinks( 'ok' )['detail'] ?? '' );
		update_option( 'home', 'https://escola.example' );
		update_option( 'permalink_structure', '' );
		self::assertStringContainsString( 'plain permalinks', Diagnostics::assetLinks( 'ok' )['detail'] ?? '' );
	}

	/**
	 * Run the diagnostics fetch as an administrator.
	 *
	 * @return array<string, string>
	 */
	private function fetch(): array {
		$this->asked = array();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( Diagnostics::ACTION );
		parse_str( (string) wp_parse_url( Diagnostics::run(), PHP_URL_QUERY ), $query );
		$_GET[ Diagnostics::RESULT ] = $query[ Diagnostics::RESULT ];
		return Diagnostics::reported();
	}
}
