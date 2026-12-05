<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\App\Device;
use SitePwa\App\Frame;
use SitePwa\App\Routes;
use SitePwa\Plugin;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * The phone helpers on a page the app does not draw (#251): one action
 * enqueues them and prints what they read, two filters answer the version
 * and the addresses, and none of it depends on the app being switched on.
 *
 * @covers \SitePwa\App\Device
 */
final class DeviceTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['wp_styles']  = null;
		$GLOBALS['wp_scripts'] = null;
		Device::reset();
		// The app is off: the library is not the app.
		update_option( Settings::OPTION, array( 'enabled' => false ) );
	}

	protected function tearDown(): void {
		set_query_var( Routes::QUERY_VAR, '' );
		delete_option( Settings::OPTION );
		Device::reset();
		parent::tearDown();
	}

	private function footer(): string {
		ob_start();
		wp_print_footer_scripts();
		return (string) ob_get_clean();
	}

	public function test_the_action_prints_the_helpers_before_their_script_once(): void {
		$user = self::factory()->user->create();
		wp_set_current_user( $user );

		do_action( Device::ACTION );
		do_action( Device::ACTION );

		self::assertTrue( wp_script_is( Frame::DEVICE_HANDLE, 'enqueued' ) );
		self::assertTrue( wp_style_is( Device::STYLE_HANDLE, 'enqueued' ) );

		$html = $this->footer();
		self::assertSame( 1, substr_count( $html, 'class="site-pwa-device"' ) );
		foreach ( array( 'data-site-pwa-toast', 'data-site-pwa-scanner data-decoder="' . esc_url( Frame::decoderUrl() ) . '"', 'data-site-pwa-locate' ) as $needed ) {
			self::assertStringContainsString( $needed, $html );
		}
		self::assertStringContainsString( '<meta name="site-pwa-owner" content="' . esc_attr( Frame::storeOwner( get_userdata( $user ) ) ) . '">', $html );

		$markup = strpos( $html, 'class="site-pwa-device"' );
		$script = strpos( $html, 'assets/js/device' );
		self::assertNotFalse( $script );
		self::assertLessThan( $script, $markup, 'the markup is there when device.js runs' );
		self::assertStringContainsString( 'assets/css/device', $html, 'a stylesheet asked for after the head prints in the footer' );

		// A second footer (wp-admin prints its own) adds nothing.
		ob_start();
		Device::footer();
		self::assertSame( '', ob_get_clean() );
	}

	public function test_a_visitor_gets_no_owner_so_nothing_is_kept_for_them(): void {
		wp_set_current_user( 0 );
		self::assertStringNotContainsString( 'site-pwa-owner', Device::markup() );
		self::assertStringContainsString( 'data-site-pwa-scanner', Device::markup() );
	}

	public function test_nothing_is_printed_where_nobody_asked(): void {
		self::assertStringNotContainsString( 'site-pwa-device', $this->footer() );
		self::assertFalse( wp_script_is( Frame::DEVICE_HANDLE, 'enqueued' ) );
	}

	public function test_inside_the_app_the_frame_already_has_it(): void {
		update_option( Settings::OPTION, array( 'enabled' => true ) );
		set_query_var( Routes::QUERY_VAR, 'account' );
		self::assertTrue( Frame::active() );

		do_action( Device::ACTION );

		self::assertFalse( wp_style_is( Device::STYLE_HANDLE, 'enqueued' ) );
		ob_start();
		Device::footer();
		self::assertSame( '', ob_get_clean() );
	}

	public function test_the_version_answers_whatever_the_app_setting_and_matches_device_js(): void {
		self::assertSame( Device::API, apply_filters( Device::API_FILTER, 0 ) );
		update_option( Settings::OPTION, array( 'access' => 'testers' ) );
		self::assertSame( Device::API, apply_filters( Device::API_FILTER, 0 ) );

		$js = (string) file_get_contents( Plugin::dir() . 'assets/js/device.js' );
		self::assertSame( 1, preg_match( '/\bvar API = (\d+);/', $js, $found ) );
		self::assertSame( (int) $found[1], Device::API, 'SitePwa.api and the filter are one version' );
	}

	public function test_the_addresses_are_what_the_page_requests(): void {
		$urls   = apply_filters( Device::ASSETS_FILTER, array( 'https://example.test/other.js', 7 ) );
		$script = Plugin::asset( 'assets/js/device.js' );
		$style  = Plugin::asset( 'assets/css/device.css' );

		self::assertSame(
			array(
				'https://example.test/other.js',
				Plugin::url() . $script . '?ver=' . Plugin::assetVersion( $script ),
				Plugin::url() . $style . '?ver=' . Plugin::assetVersion( $style ),
				Frame::decoderUrl(),
			),
			$urls
		);
		self::assertSame( 3, count( Device::assets( 'not a list' ) ) );

		// The same address the enqueued script prints, so a worker caching
		// this list answers the page offline.
		do_action( Device::ACTION );
		self::assertStringContainsString( esc_url( $urls[1] ), $this->footer() );
	}
}
