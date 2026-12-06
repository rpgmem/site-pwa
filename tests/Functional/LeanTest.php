<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\SettingsPage;
use SitePwa\App\Access;
use SitePwa\App\Lean;
use SitePwa\Plugin;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * The lean app (#192): app screens load only Site PWA, the plugins that
 * integrate with it and the administrator's list; every other route loads
 * everything, and so does any request the loader cannot decide safely.
 *
 * @covers \SitePwa\App\Lean
 * @covers \SitePwa\Settings
 * @covers \SitePwa\Plugin
 * @covers \SitePwa\Admin\SettingsPage
 */
final class LeanTest extends WP_UnitTestCase {

	private const STATE = array(
		'prefix' => 'app',
		'home'   => '/',
		'sw'     => 'site-pwa-sw.js',
		'keep'   => array( 'consumer/consumer.php' ),
	);

	private string $self = '';

	private ?string $uri = null;

	protected function setUp(): void {
		parent::setUp();
		$this->self = plugin_basename( Plugin::file() );
		$this->uri  = $_SERVER['REQUEST_URI'] ?? null;
		$this->removeLoader();
	}

	protected function tearDown(): void {
		$this->removeLoader();
		if ( null === $this->uri ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $this->uri;
		}
		delete_option( Settings::OPTION );
		delete_option( Lean::STATE_OPTION );
		parent::tearDown();
	}

	private function removeLoader(): void {
		if ( is_file( Lean::loaderPath() ) ) {
			wp_delete_file( Lean::loaderPath() );
		}
	}

	/**
	 * @return array<string, array{string, bool}>
	 */
	public static function uris(): array {
		return array(
			'app home'               => array( '/app/', true ),
			'app home, no slash'     => array( '/app', true ),
			'more'                   => array( '/app/more/', true ),
			'news, page 2'           => array( '/app/news/?pg=2', true ),
			'a registered screen'    => array( '/app/s/certificates/', true ),
			'the manifest'           => array( '/app/manifest.webmanifest', true ),
			'the service worker'     => array( '/site-pwa-sw.js', true ),
			'the app sign-in'        => array( '/app/login/', false ),
			'the app sign-in, query' => array( '/app/login/?redirect_to=%2Fapp%2F', false ),
			'lost password'          => array( '/app/lost-password/', false ),
			'the install page'       => array( '/app/install/?invite=abc', false ),
			'a post in the app'      => array( '/app/?p=12', false ),
			'a page in the app'      => array( '/app/?page_id=3', false ),
			'a preview in the app'   => array( '/app/?p=12&preview=true', false ),
			'the site home'          => array( '/', false ),
			'a site page'            => array( '/sample-page/', false ),
			'a lookalike prefix'     => array( '/application/', false ),
			'the REST API'           => array( '/wp-json/site-pwa/v1/badge', false ),
			'admin-ajax'             => array( '/wp-admin/admin-ajax.php', false ),
			'wp-admin'               => array( '/wp-admin/', false ),
		);
	}

	/**
	 * @dataProvider uris
	 */
	public function test_only_app_screens_the_manifest_and_the_worker_run_lean( string $uri, bool $lean ): void {
		self::assertSame( $lean, Lean::applies( $uri, self::STATE ) );
	}

	public function test_a_site_in_a_subdirectory_is_matched_under_its_home(): void {
		$state = array( 'home' => '/blog/' ) + self::STATE;
		self::assertTrue( Lean::applies( '/blog/app/more/', $state ) );
		self::assertTrue( Lean::applies( '/blog/site-pwa-sw.js', $state ) );
		self::assertFalse( Lean::applies( '/app/more/', $state ) );
		self::assertFalse( Lean::applies( '/blog/app/login/', $state ) );
	}

	public function test_a_stored_state_must_have_its_shape(): void {
		self::assertSame( self::STATE, Lean::state( self::STATE ) );
		self::assertNull( Lean::state( null ) );
		self::assertNull( Lean::state( 'app' ) );
		self::assertNull( Lean::state( array( 'prefix' => '' ) + self::STATE ) );
		self::assertNull( Lean::state( array( 'keep' => 'x' ) + self::STATE ) );
		self::assertSame( array( 'a/a.php' ), Lean::state( array( 'keep' => array( 'a/a.php', 7 ) ) + self::STATE )['keep'] );
	}

	public function test_the_kept_list_is_a_subset_in_the_site_order(): void {
		self::assertSame( array( 'a/a.php', 'c/c.php' ), Lean::keep( array( 'a/a.php', 'b/b.php', 'c/c.php' ), array( 'c/c.php', 'a/a.php' ) ) );
		self::assertSame( array( 'c/c.php' => 5 ), Lean::keepNetwork( array( 'b/b.php' => 4, 'c/c.php' => 5 ), array( 'c/c.php' ) ) );
	}

	public function test_a_lean_request_keeps_only_the_app_plugins(): void {
		update_option( 'active_plugins', array( 'security/security.php', $this->self, 'consumer/consumer.php', 'slider/slider.php' ) );
		update_option( Settings::OPTION, array( 'access' => 'everyone', 'app_plugins' => array( 'security/security.php' ) ) );
		update_option( Lean::STATE_OPTION, self::STATE );
		$_SERVER['REQUEST_URI'] = '/app/more/';

		Lean::early( $this->self );

		self::assertTrue( Lean::running() );
		self::assertSame( array( 'security/security.php', $this->self, 'consumer/consumer.php' ), get_option( 'active_plugins' ) );
	}

	public function test_a_lean_request_runs_on_the_minimal_theme(): void {
		$site_theme = get_option( 'template' );
		update_option( 'active_plugins', array( $this->self ) );
		update_option( Settings::OPTION, array( 'access' => 'everyone' ) );
		update_option( Lean::STATE_OPTION, self::STATE );
		$_SERVER['REQUEST_URI'] = '/app/more/';

		Lean::early( $this->self );

		self::assertSame( Lean::THEME, get_template() );
		self::assertSame( Lean::THEME, get_stylesheet() );
		self::assertSame( Lean::themeRoot() . '/' . Lean::THEME, wp_normalize_path( get_template_directory() ) );
		self::assertSame( get_template_directory(), get_stylesheet_directory() );
		self::assertStringStartsWith( plugins_url( 'theme', Plugin::file() ), get_template_directory_uri() );
		self::assertFileDoesNotExist( get_template_directory() . '/functions.php', 'the minimal theme adds no code' );
		self::assertSame( $site_theme, get_option( 'template' ), 'the site\'s theme is never changed' );
	}

	public function test_the_minimal_theme_ships_with_a_plain_not_found_page(): void {
		$dir = Lean::themeRoot() . '/' . Lean::THEME;
		self::assertSame( 'Site PWA App', get_file_data( $dir . '/style.css', array( 'name' => 'Theme Name' ) )['name'] );
		$distignore = (string) file_get_contents( Plugin::dir() . '.distignore' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads the repository's own file.
		self::assertDoesNotMatchRegularExpression( '#^/theme#m', $distignore, 'the theme goes in the zip' );

		ob_start();
		require $dir . '/index.php';
		$html = (string) ob_get_clean();
		self::assertStringContainsString( 'Page not found', $html );
		self::assertStringContainsString( 'noindex', $html );
		self::assertStringNotContainsString( 'manifest', $html, 'nothing tells a visitor that an app is there' );
		self::assertStringNotContainsString( 'site-pwa', $html );
	}

	public function test_the_app_is_on_as_the_settings_read_it(): void {
		self::assertSame( array( 'off', 'testers', 'everyone' ), Access::MODES, 'Lean::appOn() reads the same modes' );
		self::assertFalse( Lean::appOn( array() ) );
		self::assertFalse( Lean::appOn( array( 'access' => 'off', 'enabled' => true ) ) );
		self::assertTrue( Lean::appOn( array( 'access' => 'testers' ) ) );
		self::assertTrue( Lean::appOn( array( 'access' => 'everyone' ) ) );
		self::assertTrue( Lean::appOn( array( 'enabled' => true ) ), 'a setting saved before access existed' );
		self::assertFalse( Lean::appOn( array( 'access' => 'nonsense' ) ) );
	}

	/**
	 * @return array<string, array{array<string, mixed>, array<string, mixed>|null, string, bool}>
	 */
	public static function fullLoads(): array {
		$on = array( 'access' => 'everyone' );
		return array(
			'switched off'        => array( array( 'lean' => false ) + $on, self::STATE, '/app/more/', true ),
			'the app is off'      => array( array( 'access' => 'off' ), self::STATE, '/app/more/', true ),
			'nothing stored yet'  => array( $on, null, '/app/more/', true ),
			'a broken state'      => array( $on, array( 'prefix' => '' ) + self::STATE, '/app/more/', true ),
			'the app sign-in'     => array( $on, self::STATE, '/app/login/', true ),
			'a post in the app'   => array( $on, self::STATE, '/app/?p=4', true ),
			'outside the app'     => array( $on, self::STATE, '/sample-page/', true ),
			'Site PWA not active' => array( $on, self::STATE, '/app/more/', false ),
		);
	}

	/**
	 * @dataProvider fullLoads
	 *
	 * @param array<string, mixed>      $settings The stored settings.
	 * @param array<string, mixed>|null $state    The stored state.
	 * @param string                    $uri      The request.
	 * @param bool                      $active   Whether Site PWA is in the active list.
	 */
	public function test_every_plugin_loads_when_the_request_cannot_run_lean( array $settings, ?array $state, string $uri, bool $active ): void {
		$plugins    = $active ? array( $this->self, 'slider/slider.php' ) : array( 'slider/slider.php' );
		$site_theme = get_template();
		update_option( Settings::OPTION, $settings );
		// Saving the settings stores a state (refresh()), so the stored one is set after.
		if ( null === $state ) {
			delete_option( Lean::STATE_OPTION );
		} else {
			update_option( Lean::STATE_OPTION, $state );
		}
		update_option( 'active_plugins', $plugins );
		$_SERVER['REQUEST_URI'] = $uri;

		Lean::early( $this->self );

		self::assertSame( $plugins, get_option( 'active_plugins' ) );
		self::assertSame( $site_theme, get_template(), 'the site\'s theme loads' );
	}

	public function test_the_switch_is_on_unless_turned_off(): void {
		self::assertTrue( Settings::defaults()['lean'] );
		self::assertTrue( Settings::sanitize( array() )['lean'] );
		self::assertFalse( Settings::sanitize( array( 'lean' => '0' ) )['lean'] );
		self::assertTrue( Settings::sanitize( array( 'lean' => '1' ) )['lean'] );
		self::assertTrue( Lean::on( array() ) );
		self::assertFalse( Lean::on( array( 'lean' => false ) ) );
		self::assertSame( array( 'a/a.php' ), Settings::sanitize( array( 'app_plugins' => array( '', 'a/a.php', 'x/y/z.php', $this->self ) ) )['app_plugins'] );
	}

	public function test_refresh_stores_the_state_and_writes_the_loader(): void {
		Lean::refresh();

		$state = Lean::state( get_option( Lean::STATE_OPTION ) );
		self::assertNotNull( $state );
		self::assertSame( 'app', $state['prefix'] );
		self::assertSame( '/', '/' . ltrim( $state['home'], '/' ) );
		self::assertSame( 'site-pwa-sw.js', $state['sw'] );
		self::assertContains( $this->self, $state['keep'] );
		self::assertSame( 'current', Lean::status() );
	}

	public function test_refresh_stamps_the_state_with_this_version(): void {
		Lean::refresh();

		self::assertSame( Plugin::VERSION, get_option( Lean::STATE_OPTION )['version'] ?? null );
	}

	public function test_admin_init_refreshes_only_a_stale_state(): void {
		self::assertSame( 10, has_action( 'admin_init', array( Lean::class, 'maybeRefresh' ) ) );
		self::assertFalse( has_action( 'admin_init', array( Lean::class, 'refresh' ) ), 'never rebuilt on every admin request (#208)' );

		Lean::refresh();
		$current         = get_option( Lean::STATE_OPTION );
		$current['keep'] = array( 'marker/marker.php' );
		update_option( Lean::STATE_OPTION, $current );
		$this->removeLoader();

		Lean::maybeRefresh();

		self::assertSame( array( 'marker/marker.php' ), get_option( Lean::STATE_OPTION )['keep'], 'a current state is left as it is' );
		self::assertSame( 'missing', Lean::status(), 'and the loader file is not even read' );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function staleStates(): array {
		return array(
			'another version' => array( 'version', '0.0.1' ),
			'marked stale'    => array( 'version', '' ),
			'another prefix'  => array( 'prefix', 'old-app' ),
			'another home'    => array( 'home', '/elsewhere/' ),
			'other hooks'     => array( 'hooks', 'd41d8cd98f00b204e9800998ecf8427e' ),
		);
	}

	/**
	 * @dataProvider staleStates
	 */
	public function test_a_stale_state_is_refreshed( string $key, string $value ): void {
		Lean::refresh();
		$stale         = get_option( Lean::STATE_OPTION );
		$stale[ $key ] = $value;
		$stale['keep'] = array( 'marker/marker.php' );
		update_option( Lean::STATE_OPTION, $stale );

		Lean::maybeRefresh();

		$state = get_option( Lean::STATE_OPTION );
		self::assertSame( Plugin::VERSION, $state['version'] );
		self::assertContains( $this->self, $state['keep'] );
	}

	public function test_a_plugin_that_gains_or_loses_an_integration_refreshes_the_state(): void {
		Lean::refresh();
		$stale         = get_option( Lean::STATE_OPTION );
		$stale['keep'] = array( 'marker/marker.php' );
		update_option( Lean::STATE_OPTION, $stale );
		$callback = static fn() => null;

		// A deploy that bypasses the upgrader fires no event: only the hooks tell (#265).
		add_action( 'site_pwa_lean_test_gained', $callback );
		Lean::maybeRefresh();

		$state = get_option( Lean::STATE_OPTION );
		self::assertContains( $this->self, $state['keep'], 'a new site_pwa_* callback refreshes the kept list' );
		self::assertSame( Lean::hooksSignature(), $state['hooks'] );

		$state['keep'] = array( 'marker/marker.php' );
		update_option( Lean::STATE_OPTION, $state );
		remove_action( 'site_pwa_lean_test_gained', $callback );
		Lean::maybeRefresh();

		self::assertContains( $this->self, get_option( Lean::STATE_OPTION )['keep'], 'and so does a callback that went away' );
	}

	public function test_the_hooks_signature_reads_only_site_pwa_hooks(): void {
		$before   = Lean::hooksSignature();
		$callback = static fn() => null;

		add_action( 'lean_test_unrelated_hook', $callback );
		self::assertSame( $before, Lean::hooksSignature(), 'another hook changes nothing' );

		add_action( 'site_pwa_lean_test_counted', $callback );
		self::assertNotSame( $before, Lean::hooksSignature() );

		remove_action( 'site_pwa_lean_test_counted', $callback );
		self::assertSame( $before, Lean::hooksSignature(), 'an emptied hook counts as absent' );
		remove_action( 'lean_test_unrelated_hook', $callback );
	}

	public function test_a_missing_state_is_refreshed(): void {
		delete_option( Lean::STATE_OPTION );

		Lean::maybeRefresh();

		self::assertNotNull( Lean::state( get_option( Lean::STATE_OPTION ) ) );
	}

	public function test_a_change_to_the_plugins_marks_the_state_stale_and_keeps_it(): void {
		Lean::refresh();
		$before = get_option( Lean::STATE_OPTION );

		update_option( 'active_plugins', array_merge( (array) get_option( 'active_plugins', array() ), array( 'new/new.php' ) ) );

		$after = get_option( Lean::STATE_OPTION );
		self::assertSame( '', $after['version'], 'the next admin request refreshes it' );
		self::assertSame( $before['keep'], $after['keep'], 'the lean app keeps running on it until then' );
		self::assertNotNull( Lean::state( $after ) );
	}

	public function test_a_plugin_update_marks_the_state_stale(): void {
		Lean::refresh();

		self::assertSame( 10, has_action( 'upgrader_process_complete', array( Lean::class, 'invalidate' ) ) );
		// Called directly: core's own callbacks on the action need the upgrader classes.
		Lean::invalidate();

		self::assertSame( '', get_option( Lean::STATE_OPTION )['version'] );
	}

	public function test_opening_the_settings_screen_rebuilds_the_state_and_the_loader(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		SettingsPage::addMenu();

		// Outside wp-admin the parent's hook prefix is not set, so ask WordPress for the name.
		$hook = get_plugin_page_hookname( SettingsPage::SLUG, 'options-general.php' );
		self::assertSame( 10, has_action( 'load-' . $hook, array( Lean::class, 'refresh' ) ), 'Diagnostics says to open the screen again to write the loader' );
	}

	public function test_marking_writes_nothing_without_a_state(): void {
		delete_option( Lean::STATE_OPTION );

		Lean::invalidate();

		self::assertFalse( get_option( Lean::STATE_OPTION ) );
	}

	public function test_the_loader_is_valid_php_that_calls_early_for_this_plugin(): void {
		$loader = Lean::loader();
		self::assertStringContainsString( Lean::MARKER, $loader );
		self::assertStringContainsString( "\\SitePwa\\App\\Lean::early( '" . $this->self . "' );", $loader );
		self::assertStringContainsString( wp_normalize_path( Plugin::dir() . 'src/app/lean.php' ), $loader );
		token_get_all( $loader, TOKEN_PARSE );
	}

	public function test_the_loader_is_kept_current_and_removed(): void {
		self::assertSame( 'missing', Lean::status() );
		self::assertTrue( Lean::install() );
		self::assertSame( 'current', Lean::status() );

		file_put_contents( Lean::loaderPath(), "<?php\n// site-pwa-lean-loader: 0\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- an older loader of ours, written by the test.
		self::assertSame( 'outdated', Lean::status() );
		self::assertTrue( Lean::install() );
		self::assertSame( 'current', Lean::status() );

		update_option( Settings::OPTION, array( 'lean' => false ) );
		self::assertSame( 'missing', Lean::status(), 'saving the switch off removes the loader' );

		update_option( Settings::OPTION, array( 'lean' => true ) );
		self::assertSame( 'current', Lean::status(), 'saving it on writes it again' );

		Plugin::deactivate();
		self::assertSame( 'missing', Lean::status() );
	}

	public function test_a_file_of_that_name_that_is_not_ours_is_never_touched(): void {
		file_put_contents( Lean::loaderPath(), "<?php\n// someone else's file\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a foreign file, written by the test.
		self::assertSame( 'foreign', Lean::status() );
		self::assertFalse( Lean::install() );
		Lean::remove();
		self::assertSame( "<?php\n// someone else's file\n", file_get_contents( Lean::loaderPath() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads the test's file.
	}

	public function test_the_screen_offers_the_switch_and_the_list(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Lean::install();
		ob_start();
		SettingsPage::render();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'Load only what the app needs (plugins and theme)', $html );
		self::assertMatchesRegularExpression( '#name="site_pwa_settings\[lean\]" value="1"\s+checked#', $html );
		self::assertStringContainsString( 'Plugins in the app', $html );
		self::assertStringContainsString( '<tr data-site-pwa-shown-by="site-pwa-lean">', $html, 'on, the dual list shows' );
		self::assertStringContainsString( '<tr data-site-pwa-hidden-by="site-pwa-lean" hidden>', $html, 'on, the hide list alone does not' );
		self::assertMatchesRegularExpression( '#data-site-pwa-hidden-by="site-pwa-lean" hidden><p>Recommended: keep this on#', $html );
		self::assertStringNotContainsString( 'Not in effect yet', $html );

		update_option( Settings::OPTION, array( 'lean' => false ) );
		ob_start();
		SettingsPage::render();
		$off = (string) ob_get_clean();
		self::assertStringContainsString( '<tr data-site-pwa-shown-by="site-pwa-lean" hidden>', $off, 'off, the dual list hides' );
		self::assertStringContainsString( '<tr data-site-pwa-hidden-by="site-pwa-lean">', $off, 'off, the hide list shows' );
		self::assertMatchesRegularExpression( '#data-site-pwa-hidden-by="site-pwa-lean"><p>Recommended: keep this on#', $off, 'off, the warning shows' );
		update_option( Settings::OPTION, array( 'lean' => true ) );

		$this->removeLoader();
		ob_start();
		SettingsPage::render();
		self::assertStringContainsString( 'Not in effect yet', (string) ob_get_clean() );
	}
}
