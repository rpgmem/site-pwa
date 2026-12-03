<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\SettingsPage;
use SitePwa\App\Mute;
use SitePwa\App\Routes;
use SitePwa\Plugin;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * Plugins hidden in the app (#114): inside the frame, a muted plugin's assets
 * and its callbacks on the page's hooks go; outside it nothing changes, and a
 * plugin that hooks the app's own contract is never offered or muted.
 *
 * Two throwaway plugins are written into the plugins directory for the test:
 * one that adds a share bar, and one that registers app screens.
 *
 * @covers \SitePwa\App\Mute
 * @covers \SitePwa\Admin\SettingsPage
 * @covers \SitePwa\Settings
 */
final class MuteTest extends WP_UnitTestCase {

	private const BAR      = 'site-pwa-fixture-bar/bar.php';
	private const CONSUMER = 'site-pwa-fixture-screens/screens.php';

	/**
	 * Callbacks the fixtures hooked, to remove after the test.
	 *
	 * @var array<string, callable>
	 */
	private static array $hooked = array();

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['wp_styles']  = null;
		$GLOBALS['wp_scripts'] = null;
		self::$hooked          = array();
		$this->fixture( self::BAR, "<?php\nreturn array(\n\t'footer'  => static function (): void { echo '<div>SHARE-BAR</div>'; },\n\t'content' => static function ( string \$c ): string { return \$c . 'AI-PANEL'; },\n);\n" );
		$this->fixture( self::CONSUMER, "<?php\nreturn array(\n\t'footer'  => static function (): void { echo 'CONSUMER-FOOTER'; },\n\t'screens' => static function (): void {},\n);\n" );

		$bar = require WP_PLUGIN_DIR . '/' . self::BAR;
		add_action( 'wp_footer', $bar['footer'] );
		add_filter( 'the_content', $bar['content'] );
		$consumer = require WP_PLUGIN_DIR . '/' . self::CONSUMER;
		add_action( 'wp_footer', $consumer['footer'] );
		add_action( 'site_pwa_register_screens', $consumer['screens'] );
		self::$hooked = array(
			'bar_footer'       => $bar['footer'],
			'bar_content'      => $bar['content'],
			'consumer_footer'  => $consumer['footer'],
			'consumer_screens' => $consumer['screens'],
		);

		update_option( 'active_plugins', array( plugin_basename( Plugin::file() ), self::BAR, self::CONSUMER ) );
		update_option( Settings::OPTION, array( 'access' => 'everyone', 'muted_plugins' => array( self::BAR, self::CONSUMER ) ) );
		wp_cache_delete( 'plugins', 'plugins' );
	}

	protected function tearDown(): void {
		remove_action( 'wp_footer', self::$hooked['bar_footer'] );
		remove_filter( 'the_content', self::$hooked['bar_content'] );
		remove_action( 'wp_footer', self::$hooked['consumer_footer'] );
		remove_action( 'site_pwa_register_screens', self::$hooked['consumer_screens'] );
		foreach ( array( self::BAR, self::CONSUMER ) as $fixture ) {
			wp_delete_file( WP_PLUGIN_DIR . '/' . $fixture );
			rmdir( dirname( WP_PLUGIN_DIR . '/' . $fixture ) );
		}
		wp_cache_delete( 'plugins', 'plugins' );
		set_query_var( Routes::QUERY_VAR, '' );
		delete_option( Settings::OPTION );
		parent::tearDown();
	}

	private function fixture( string $basename, string $body ): void {
		$file = WP_PLUGIN_DIR . '/' . $basename;
		wp_mkdir_p( dirname( $file ) );
		$header = "<?php\n/**\n * Plugin Name: " . ( self::BAR === $basename ? 'Fixture Share Bar' : 'Fixture Screens' ) . "\n */\n";
		file_put_contents( $file, $header . substr( $body, strlen( "<?php\n" ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a throwaway fixture in the test install's plugins directory.
	}

	public function test_the_setting_keeps_plugin_basenames_and_never_this_plugin(): void {
		self::assertSame( array(), Settings::defaults()['muted_plugins'] );
		self::assertSame(
			array( 'a/a.php', 'single.php' ),
			Mute::sanitize( array( 'a/a.php', '', '../etc/passwd', 'a/a.php', 'single.php', plugin_basename( Plugin::file() ), 7, 'x/y/z.php' ) )
		);
		self::assertSame( array(), Mute::sanitize( 'a/a.php' ) );
	}

	public function test_only_plugins_outside_the_app_contract_are_offered_and_muted(): void {
		self::assertSame( array( self::BAR => 'Fixture Share Bar' ), Mute::candidates(), 'this plugin and a screen consumer are not offered' );
		self::assertSame( array( self::BAR ), Mute::muted(), 'a stored consumer is never muted' );

		update_option( 'active_plugins', array( plugin_basename( Plugin::file() ) ) );
		self::assertSame( array(), Mute::muted(), 'an inactive plugin is not muted' );
	}

	public function test_inside_the_frame_the_muted_plugin_s_hooks_and_assets_go(): void {
		$style = plugins_url( 'bar.css', WP_PLUGIN_DIR . '/' . self::BAR );
		wp_enqueue_style( 'fixture-bar', $style, array(), '1' );
		wp_enqueue_script( 'fixture-bar', plugins_url( 'bar.js', WP_PLUGIN_DIR . '/' . self::BAR ), array(), '1', true );
		wp_enqueue_style( 'fixture-screens', plugins_url( 'screens.css', WP_PLUGIN_DIR . '/' . self::CONSUMER ), array(), '1' );

		set_query_var( Routes::QUERY_VAR, 'home' );
		Mute::unhook();
		Mute::dequeue();

		self::assertFalse( has_action( 'wp_footer', self::$hooked['bar_footer'] ) );
		self::assertFalse( has_filter( 'the_content', self::$hooked['bar_content'] ) );
		self::assertNotFalse( has_action( 'wp_footer', self::$hooked['consumer_footer'] ), 'a screen consumer keeps its output' );
		self::assertFalse( wp_style_is( 'fixture-bar', 'enqueued' ) );
		self::assertFalse( wp_script_is( 'fixture-bar', 'enqueued' ) );
		self::assertTrue( wp_style_is( 'fixture-screens', 'enqueued' ) );
	}

	public function test_outside_the_frame_nothing_changes(): void {
		wp_enqueue_style( 'fixture-bar', plugins_url( 'bar.css', WP_PLUGIN_DIR . '/' . self::BAR ), array(), '1' );
		set_query_var( Routes::QUERY_VAR, '' );
		Mute::unhook();
		Mute::dequeue();

		self::assertNotFalse( has_action( 'wp_footer', self::$hooked['bar_footer'] ) );
		self::assertTrue( wp_style_is( 'fixture-bar', 'enqueued' ) );

		update_option( Settings::OPTION, array( 'access' => 'everyone' ) );
		set_query_var( Routes::QUERY_VAR, 'home' );
		Mute::unhook();
		self::assertNotFalse( has_action( 'wp_footer', self::$hooked['bar_footer'] ), 'nothing chosen, nothing removed' );
	}

	public function test_a_callback_is_told_by_the_file_that_declares_it(): void {
		$here = wp_normalize_path( __FILE__ );
		self::assertSame( $here, Mute::file( static function (): void {} ) );
		self::assertSame( $here, Mute::file( array( $this, 'test_a_callback_is_told_by_the_file_that_declares_it' ) ) );
		self::assertSame( $here, Mute::file( self::class . '::fixtureCallback' ) );
		self::assertSame( wp_normalize_path( ( new \ReflectionClass( Mute::class ) )->getFileName() ), Mute::file( array( Mute::class, 'unhook' ) ) );
		self::assertSame( '', Mute::file( 'no_such_function_here' ) );
		self::assertSame( '', Mute::file( array( 'NoSuchClass', 'nope' ) ) );
		self::assertSame( '', Mute::file( 42 ) );
		self::assertSame( '', Mute::file( 'strlen' ), 'a built-in function has no file' );

		self::assertTrue( Mute::owned( static function (): void {}, array( dirname( $here ) . '/' ) ) );
		self::assertTrue( Mute::owned( static function (): void {}, array( $here ) ) );
		self::assertFalse( Mute::owned( static function (): void {}, array( dirname( $here ) ) ), 'a directory without the slash is not a prefix' );
		self::assertFalse( Mute::owned( 'strlen', array( '/' ) ) );
	}

	public function test_a_root_reached_through_a_symlink_still_owns_its_callbacks(): void {
		$here = wp_normalize_path( __FILE__ );
		$link = wp_normalize_path( get_temp_dir() ) . 'site-pwa-mute-link-' . wp_generate_password( 8, false );
		self::assertTrue( symlink( dirname( $here ), $link ), 'the test needs a symlink' );
		try {
			self::assertTrue( Mute::owned( static function (): void {}, array( $link . '/' ) ), 'a directory through a link' );
			self::assertTrue( Mute::owned( static function (): void {}, array( $link . '/' . basename( $here ) ) ), 'a single-file plugin through a link' );
			self::assertFalse( Mute::owned( static function (): void {}, array( $link ) ), 'still no prefix without the slash' );
		} finally {
			unlink( $link ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- removes the test's own link, never a file.
		}
	}

	public function test_the_screen_lists_the_plugins_that_can_be_hidden(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		SettingsPage::render();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'Plugins hidden in the app', $html );
		self::assertMatchesRegularExpression( '#value="' . preg_quote( self::BAR, '#' ) . '"\s+checked#', $html );
		self::assertStringContainsString( 'Fixture Share Bar', $html );
		self::assertStringContainsString( 'data-label-selected="Loaded in the app"', $html );
		self::assertStringNotContainsString( 'value="' . self::CONSUMER . '"', $html, 'a plugin that adds screens is never offered as a choice' );
		self::assertMatchesRegularExpression( '#<input type="checkbox" checked disabled data-pinned data-key="' . preg_quote( self::CONSUMER, '#' ) . '" data-name="Fixture Screens"#', $html, 'it stands pinned in Loaded in the app' );

		update_option( 'active_plugins', array( plugin_basename( Plugin::file() ) ) );
		ob_start();
		SettingsPage::render();
		self::assertStringContainsString( 'No other active plugin can be hidden.', (string) ob_get_clean() );
	}

	public function test_a_loaded_plugin_names_its_hide_box_as_its_switch(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		SettingsPage::render();
		$html = (string) ob_get_clean();

		$id = SettingsPage::muteId( self::BAR );
		self::assertMatchesRegularExpression( '#name="site_pwa_settings\[app_plugins\]\[\]" value="' . preg_quote( self::BAR, '#' ) . '" data-key="[^"]+" data-name="Fixture Share Bar" data-extra="' . $id . '"#', $html );
		self::assertMatchesRegularExpression( '#id="' . $id . '" name="site_pwa_settings\[muted_plugins\]\[\]" value="' . preg_quote( self::BAR, '#' ) . '"#', $html );
		self::assertSame( 1, substr_count( $html, 'id="' . $id . '"' ), 'one hide box per plugin' );
		self::assertNotSame( $id, SettingsPage::muteId( self::CONSUMER ) );
	}

	/**
	 * A static method for the string form of a callback.
	 */
	public static function fixtureCallback(): void {}
}
