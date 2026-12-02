<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\SettingsPage;
use SitePwa\Admin\UsagePanel;
use SitePwa\App\Access;
use SitePwa\App\Frame;
use SitePwa\App\Usage;
use SitePwa\Settings;
use WP_REST_Request;
use WP_UnitTestCase;
use WPDieException;

/**
 * Who opens the installed app (#112): the last opening and the kind of device
 * per account, recorded through an authenticated REST route, counted and
 * listed on Settings → Site PWA → App usage, exported and erased with the
 * account's personal data.
 *
 * @covers \SitePwa\App\Usage
 * @covers \SitePwa\App\Frame
 * @covers \SitePwa\Admin\UsagePanel
 * @covers \SitePwa\Admin\SettingsPage
 */
final class UsageTest extends WP_UnitTestCase {

	private const NOW = 1798761600; // 2027-01-01 00:00:00 UTC.

	protected function setUp(): void {
		parent::setUp();
		update_option( Settings::OPTION, array( 'access' => Access::EVERYONE ) );
		wp_set_current_user( 0 );
		do_action( 'rest_api_init' );
	}

	protected function tearDown(): void {
		unset( $_GET['tab'], $_GET['period'], $_GET['s'], $_GET['paged'], $_POST['period'], $_POST['s'], $_POST['_wpnonce'], $_REQUEST['_wpnonce'] );
		delete_option( Settings::OPTION );
		parent::tearDown();
	}

	private function seen( string $name, int $days_ago, string $platform ): int {
		$user = self::factory()->user->create(
			array(
				'display_name' => $name,
				'user_email'   => strtolower( str_replace( ' ', '.', $name ) ) . '@example.org',
			)
		);
		Usage::record( $user, $platform, self::NOW - $days_ago * DAY_IN_SECONDS );
		return $user;
	}

	public function test_an_opening_is_kept_once_a_day_and_kind(): void {
		$user = self::factory()->user->create();

		self::assertNull( Usage::last( $user ) );
		self::assertTrue( Usage::record( $user, Usage::ANDROID, self::NOW ) );
		self::assertSame( array( 'at' => self::NOW, 'platform' => Usage::ANDROID ), Usage::last( $user ) );
		self::assertFalse( Usage::record( $user, Usage::ANDROID, self::NOW + 3600 ), 'the same day and kind is not written again' );
		self::assertTrue( Usage::record( $user, Usage::IOS, self::NOW + 3600 ), 'another kind the same day is' );
		self::assertTrue( Usage::record( $user, Usage::IOS, self::NOW + DAY_IN_SECONDS ) );
		self::assertSame( self::NOW + DAY_IN_SECONDS, Usage::last( $user )['at'] ?? 0, 'only the latest opening is kept' );

		self::assertFalse( Usage::record( $user, 'blackberry', self::NOW ) );
		self::assertFalse( Usage::record( 0, Usage::ANDROID, self::NOW ) );
		update_user_meta( $user, Usage::META_PLATFORM, 'junk' );
		self::assertSame( Usage::DESKTOP, Usage::last( $user )['platform'] ?? '', 'an unknown stored kind reads as a computer' );
	}

	public function test_the_route_takes_a_signed_in_account_the_app_is_there_for(): void {
		$routes = rest_get_server()->get_routes();
		self::assertArrayHasKey( '/' . Usage::REST_NAMESPACE . Usage::REST_ROUTE, $routes );

		$request = new WP_REST_Request( 'POST', '/' . Usage::REST_NAMESPACE . Usage::REST_ROUTE );
		$request->set_param( 'platform', Usage::IOS );
		self::assertSame( 401, rest_get_server()->dispatch( $request )->get_status(), 'a visitor records nothing' );

		$user = self::factory()->user->create();
		wp_set_current_user( $user );
		$response = rest_get_server()->dispatch( $request );
		self::assertSame( 200, $response->get_status() );
		self::assertSame( array( 'recorded' => true ), $response->get_data() );
		self::assertSame( Usage::IOS, Usage::last( $user )['platform'] ?? '' );
		self::assertSame( array( 'recorded' => false ), rest_get_server()->dispatch( $request )->get_data(), 'once a day' );

		$bad = new WP_REST_Request( 'POST', '/' . Usage::REST_NAMESPACE . Usage::REST_ROUTE );
		$bad->set_param( 'platform', 'blackberry' );
		self::assertSame( 400, rest_get_server()->dispatch( $bad )->get_status() );

		update_option( Settings::OPTION, array( 'access' => Access::TESTERS ) );
		self::assertSame( 403, rest_get_server()->dispatch( $request )->get_status(), 'not for someone the app is not there for' );
	}

	public function test_counts_and_the_list_follow_the_period(): void {
		$ana   = $this->seen( 'Ana Costa', 0, Usage::ANDROID );
		$joao  = $this->seen( 'Joao Pereira', 3, Usage::IOS );
		$carla = $this->seen( 'Carla Lima', 20, Usage::DESKTOP );
		$this->seen( 'Old Timer', 120, Usage::ANDROID );
		self::factory()->user->create();

		self::assertSame( 2, Usage::count( 7, null, self::NOW ) );
		self::assertSame( 3, Usage::count( 30, null, self::NOW ) );
		self::assertSame( 3, Usage::count( 90, null, self::NOW ) );
		self::assertSame( 1, Usage::count( 30, Usage::ANDROID, self::NOW ) );
		self::assertSame( 1, Usage::count( 30, Usage::IOS, self::NOW ) );

		$month = Usage::people( '30', '', 1, 20, self::NOW );
		self::assertSame( 3, $month['total'] );
		self::assertSame( array( $ana, $joao, $carla ), array_map( static fn( array $row ): int => (int) $row['user']->ID, $month['rows'] ), 'the most recent first' );

		$stale = Usage::people( Usage::STALE, '', 1, 20, self::NOW );
		self::assertSame( array( 'Old Timer' ), array_map( static fn( array $row ): string => $row['user']->display_name, $stale['rows'] ) );

		self::assertSame( array( $joao ), array_map( static fn( array $row ): int => (int) $row['user']->ID, Usage::people( '30', 'pereira', 1, 20, self::NOW )['rows'] ) );
		$paged = Usage::people( '30', '', 2, 2, self::NOW );
		self::assertSame( 3, $paged['total'] );
		self::assertCount( 1, $paged['rows'] );

		self::assertSame( '30', Usage::period( 'nonsense' ) );
		self::assertSame( '7', Usage::period( '7' ) );
		self::assertSame( Usage::STALE, Usage::period( Usage::STALE ) );
	}

	public function test_the_frame_hands_the_script_its_route_and_nonce(): void {
		$tag = Frame::scriptTag( '<script src="x.js"></script>', Usage::HANDLE );
		self::assertStringContainsString( 'data-url="' . esc_url( rest_url( 'site-pwa/v1/seen' ) ) . '"', $tag );
		self::assertStringContainsString( 'data-nonce="' . wp_create_nonce( 'wp_rest' ) . '"', $tag );
		self::assertSame( '<script src="y.js"></script>', Frame::scriptTag( '<script src="y.js"></script>', 'other' ) );
	}

	public function test_the_tab_shows_the_counts_the_kinds_and_the_people(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->seen( 'Ana Costa', 0, Usage::ANDROID );
		$_GET['tab'] = 'usage';

		ob_start();
		SettingsPage::render();
		$html = (string) ob_get_clean();

		self::assertMatchesRegularExpression( '#class="site-pwa-settings-tab is-active"[^>]*data-site-pwa-tab="usage"[^>]*aria-current="page">#', $html );
		self::assertStringContainsString( '<div class="site-pwa-settings-panel is-active" id="site-pwa-panel-usage"', $html );
		self::assertMatchesRegularExpression( '#data-site-pwa-save\s+hidden>#', $html, 'no Save on a tab outside the form' );
		self::assertStringContainsString( 'Opened in the last 7 days', $html );
		self::assertStringContainsString( 'site-pwa-usage-bar-100', $html, 'the widest kind fills its bar' );
		self::assertStringContainsString( 'Ana Costa', $html );
		self::assertStringContainsString( 'value="' . UsagePanel::EXPORT . '"', $html );
		self::assertStringContainsString( 'not who still has it installed', $html );
		self::assertStringContainsString( 'action="options.php"', $html, 'the other tabs stay in the page, hidden by the script' );

		$_GET['period'] = Usage::STALE;
		ob_start();
		SettingsPage::render();
		self::assertStringContainsString( 'Nobody in this period.', (string) ob_get_clean() );

		unset( $_GET['tab'] );
		ob_start();
		SettingsPage::render();
		$html = (string) ob_get_clean();
		self::assertMatchesRegularExpression( '#class="site-pwa-settings-tab is-active"[^>]*data-site-pwa-tab="general"[^>]*aria-current="page">#', $html );
		self::assertStringContainsString( 'action="options.php" id="site-pwa-settings-form"', $html );
		self::assertMatchesRegularExpression( '#data-site-pwa-save>#', $html );
		$_GET['tab'] = 'nonsense';
		self::assertSame( SettingsPage::TAB_SETTINGS, SettingsPage::tab() );
	}

	public function test_a_last_opening_reads_as_today_or_how_long_ago(): void {
		self::assertStringStartsWith( 'Today (', UsagePanel::when( self::NOW, self::NOW ) );
		self::assertStringStartsWith( '3 days ago (', UsagePanel::when( self::NOW - 3 * DAY_IN_SECONDS, self::NOW ) );
	}

	public function test_the_csv_needs_the_capability_and_the_nonce_and_neutralises_formulas(): void {
		$formula = self::factory()->user->create(
			array(
				'display_name' => '=HYPERLINK("x")',
				'user_email'   => 'formula@example.org',
			)
		);
		Usage::record( $formula, Usage::ANDROID );

		wp_set_current_user( self::factory()->user->create() );
		try {
			UsagePanel::csv();
			self::fail( 'a non-administrator was let through' );
		} catch ( WPDieException $e ) {
			self::assertStringContainsString( 'not allowed', $e->getMessage() );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		try {
			UsagePanel::csv();
			self::fail( 'no nonce was let through' );
		} catch ( WPDieException $e ) {
			self::assertInstanceOf( WPDieException::class, $e, 'refused before any row is read' );
		}

		$_POST['_wpnonce']    = wp_create_nonce( UsagePanel::EXPORT );
		$_REQUEST['_wpnonce'] = $_POST['_wpnonce'];
		$_POST['period']      = '7';
		$csv                  = UsagePanel::csv();
		self::assertStringStartsWith( "\xEF\xBB\xBF\"Name\",\"Email\"", $csv );
		self::assertStringContainsString( '"\'=HYPERLINK(""x"")"', $csv );
		self::assertSame( '"\'-1"', UsagePanel::cell( '-1' ) );
		self::assertSame( '"plain"', UsagePanel::cell( 'plain' ) );
		self::assertSame( '""', UsagePanel::cell( '' ) );

		UsagePanel::register();
		self::assertNotFalse( has_action( 'admin_post_' . UsagePanel::EXPORT, array( UsagePanel::class, 'export' ) ) );
		self::assertFalse( has_action( 'admin_post_nopriv_' . UsagePanel::EXPORT ) );
	}

	public function test_the_record_is_exported_and_erased_with_the_account(): void {
		$user  = $this->seen( 'Ana Costa', 0, Usage::IOS );
		$email = 'ana.costa@example.org';

		self::assertArrayHasKey( 'site-pwa-usage', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		self::assertArrayHasKey( 'site-pwa-usage', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );

		$export = Usage::export( $email );
		self::assertTrue( $export['done'] );
		self::assertSame( 'iPhone', $export['data'][0]['data'][1]['value'] ?? '' );
		self::assertSame( array(), Usage::export( 'nobody@example.org' )['data'] );

		self::assertTrue( Usage::erase( $email )['items_removed'] );
		self::assertNull( Usage::last( $user ) );
		self::assertFalse( Usage::erase( $email )['items_removed'], 'nothing left to remove' );

		self::assertSame( 10, has_action( 'admin_init', array( Usage::class, 'policy' ) ), 'the policy guide text is offered where WordPress collects it' );
	}
}
