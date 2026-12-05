<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\App\Analytics;
use SitePwa\App\Frame;
use SitePwa\App\Routes;
use SitePwa\App\Usage;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * Google Analytics on the app's screens (#216): off by default, an ID kept
 * only in GA4's shape, the script on app screens only, and the Preferences
 * switch and the policy sentence only while it is on.
 *
 * @covers \SitePwa\App\Analytics
 * @covers \SitePwa\App\Frame
 * @covers \SitePwa\Settings
 * @covers \SitePwa\App\Usage
 */
final class AnalyticsTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['wp_styles']  = null;
		$GLOBALS['wp_scripts'] = null;
		wp_set_current_user( self::factory()->user->create() );
	}

	protected function tearDown(): void {
		set_query_var( Routes::QUERY_VAR, '' );
		delete_option( Settings::OPTION );
		parent::tearDown();
	}

	private function settings( bool $on, string $id ): void {
		update_option(
			Settings::OPTION,
			array(
				'enabled'      => true,
				'analytics'    => $on,
				'analytics_id' => $id,
			)
		);
	}

	private function screen( string $route ): string {
		set_query_var( Routes::QUERY_VAR, $route );
		return Frame::render( $route );
	}

	public function test_it_is_off_by_default_with_no_id(): void {
		$defaults = Settings::defaults();
		self::assertFalse( $defaults['analytics'] );
		self::assertSame( '', $defaults['analytics_id'] );
		self::assertFalse( Analytics::enabled() );
	}

	public function test_only_an_id_in_ga4_shape_is_kept_upper_cased(): void {
		self::assertSame( 'G-ABC123XYZ9', Analytics::id( ' g-abc123xyz9 ' ) );
		self::assertSame( '', Analytics::id( 'UA-12345-1' ), 'Universal Analytics is gone' );
		self::assertSame( '', Analytics::id( 'G-AB' ), 'too short' );
		self::assertSame( '', Analytics::id( 'G-ABC123"><script>' ) );
		self::assertSame( '', Analytics::id( array( 'G-ABC123' ) ) );
		self::assertSame( '', Settings::sanitize( array( 'analytics_id' => 'GTM-ABC123' ) )['analytics_id'] );
	}

	public function test_the_switch_posts_a_hidden_zero_so_unticking_is_a_real_false(): void {
		self::assertTrue( Settings::sanitize( array( 'analytics' => '1' ) )['analytics'] );
		self::assertFalse( Settings::sanitize( array( 'analytics' => '0' ) )['analytics'] );
		self::assertFalse( Settings::sanitize( array() )['analytics'] );
	}

	public function test_on_without_a_valid_id_nothing_is_measured(): void {
		$this->settings( true, 'nonsense' );
		self::assertFalse( Analytics::enabled() );
		$this->settings( false, 'G-ABC123' );
		self::assertSame( '', Analytics::measurementId(), 'an ID alone does not turn it on' );
	}

	public function test_app_screens_load_the_script_with_its_id_and_consent_key(): void {
		$this->settings( true, 'G-ABC123' );
		$html = $this->screen( 'home' );

		self::assertMatchesRegularExpression( '#<script data-id="G-ABC123" data-key="' . Analytics::CONSENT_KEY . '"[^>]*assets/js/analytics#', $html );
		self::assertStringNotContainsString( 'googletagmanager', $html, 'gtag.js is asked for by the script, after the consent default' );
	}

	public function test_without_the_setting_no_screen_loads_it(): void {
		$this->settings( false, 'G-ABC123' );
		self::assertStringNotContainsString( 'assets/js/analytics', $this->screen( 'home' ) );
		self::assertStringNotContainsString( 'data-site-pwa-stats-switch', $this->screen( 'preferences' ) );
	}

	public function test_outside_the_app_nothing_is_enqueued(): void {
		$this->settings( true, 'G-ABC123' );
		Frame::enqueue();
		self::assertFalse( wp_script_is( Analytics::HANDLE, 'enqueued' ) );
	}

	public function test_preferences_offers_the_switch_while_it_is_on(): void {
		$this->settings( true, 'G-ABC123' );
		$html = $this->screen( 'preferences' );
		self::assertStringContainsString( '<input type="checkbox" role="switch" data-site-pwa-stats-switch>', $html );
		self::assertStringContainsString( 'Share usage statistics', $html );
		self::assertStringNotContainsString( 'checked', substr( $html, (int) strpos( $html, 'data-site-pwa-stats-switch' ) - 40, 80 ), 'the device decides, the server never ticks it' );
	}

	public function test_the_policy_says_it_only_while_it_is_on(): void {
		$this->settings( false, 'G-ABC123' );
		self::assertStringNotContainsString( 'Google Analytics', Usage::policyText() );
		$this->settings( true, 'G-ABC123' );
		self::assertStringContainsString( 'Google Analytics', Usage::policyText() );
	}
}
