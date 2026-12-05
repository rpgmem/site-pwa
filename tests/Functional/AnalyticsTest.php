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
 * only in GA4's shape, the script on app screens only and only where the
 * device agreed, other Google tags kept off, and the Preferences switch and
 * the policy sentence only while it is on.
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
		unset( $_COOKIE[ Analytics::COOKIE ] );
		parent::tearDown();
	}

	private function settings( bool $on, string $id, bool $default = true ): void {
		update_option(
			Settings::OPTION,
			array(
				'enabled'           => true,
				'analytics'         => $on,
				'analytics_id'      => $id,
				'analytics_default' => $default,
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
		self::assertFalse( $defaults['analytics_default'], 'a device that never chose is not counted' );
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

	public function test_app_screens_load_the_script_with_its_id(): void {
		$this->settings( true, 'G-ABC123' );
		$html = $this->screen( 'home' );

		self::assertMatchesRegularExpression( '#<script data-id="G-ABC123"[^>]*assets/js/analytics#', $html );
		self::assertStringNotContainsString( 'data-location', $html, 'only a post names its permalink' );
		self::assertStringNotContainsString( 'googletagmanager', $html, 'gtag.js is asked for by the script, after the consent default' );
	}

	public function test_a_post_is_named_by_its_permalink(): void {
		$this->settings( true, 'G-ABC123' );
		$post = self::factory()->post->create();
		$this->go_to( add_query_arg( 'p', $post, home_url( '/' ) ) );
		set_query_var( Routes::QUERY_VAR, 'post' );

		self::assertStringContainsString( ' data-location="' . esc_url( get_permalink( $post ) ) . '"', Analytics::attributes() );
	}

	public function test_the_device_choice_decides_and_the_default_covers_the_rest(): void {
		$this->settings( true, 'G-ABC123', false );
		self::assertFalse( Analytics::consented(), 'no choice, default off' );
		self::assertStringNotContainsString( 'assets/js/analytics', $this->screen( 'home' ), 'nothing loads where the device did not agree' );

		$_COOKIE[ Analytics::COOKIE ] = '1';
		self::assertTrue( Analytics::consented() );

		$this->settings( true, 'G-ABC123', true );
		$_COOKIE[ Analytics::COOKIE ] = '0';
		self::assertFalse( Analytics::consented(), 'a device that said no wins over the default' );
		self::assertStringNotContainsString( 'assets/js/analytics', $this->screen( 'home' ) );

		$_COOKIE[ Analytics::COOKIE ] = 'yes';
		self::assertTrue( Analytics::consented(), 'anything else is no choice' );
	}

	public function test_other_google_tags_are_kept_off_app_screens_while_it_is_on(): void {
		wp_enqueue_script( 'google_gtagjs', 'https://www.googletagmanager.com/gtag/js?id=G-OTHER1', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google's own URL, as Site Kit enqueues it.
		wp_enqueue_script( 'some-gtm', 'https://www.googletagmanager.com/gtm.js?id=GTM-ABCD', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google's own URL.
		wp_enqueue_script( 'kept', 'https://example.test/other.js', array(), '1' );
		set_query_var( Routes::QUERY_VAR, 'home' );

		$this->settings( false, 'G-ABC123' );
		Frame::isolate();
		self::assertTrue( wp_script_is( 'google_gtagjs', 'enqueued' ), 'with Statistics off the app changes nothing' );

		$this->settings( true, 'G-ABC123', false );
		Frame::isolate();
		self::assertFalse( wp_script_is( 'google_gtagjs', 'enqueued' ), 'even where this device said no' );
		self::assertFalse( wp_script_is( 'some-gtm', 'enqueued' ) );
		self::assertTrue( wp_script_is( 'kept', 'enqueued' ) );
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

	public function test_preferences_offers_the_switch_showing_this_devices_choice(): void {
		$this->settings( true, 'G-ABC123', false );
		$html = $this->screen( 'preferences' );
		self::assertStringContainsString( '<input type="checkbox" role="switch" data-site-pwa-stats-switch data-id="G-ABC123" >', $html );
		self::assertStringContainsString( 'Share usage statistics', $html );

		$_COOKIE[ Analytics::COOKIE ] = '1';
		self::assertStringContainsString( "data-site-pwa-stats-switch data-id=\"G-ABC123\"  checked='checked'", $this->screen( 'preferences' ) );
	}

	public function test_the_policy_says_it_only_while_it_is_on(): void {
		$this->settings( false, 'G-ABC123' );
		self::assertStringNotContainsString( 'Google Analytics', Usage::policyText() );
		$this->settings( true, 'G-ABC123' );
		self::assertStringContainsString( 'Google Analytics', Usage::policyText() );
	}
}
