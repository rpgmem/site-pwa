<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\SettingsPage;
use SitePwa\App\Access;
use SitePwa\App\Invite;
use SitePwa\App\Pages;
use SitePwa\App\Routes;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * Who may use the app (#105): off, the testers only, or everyone. In
 * testers-only mode the app, its install page and the site banner exist for
 * the listed testers and the administrators alone; anyone else gets what an
 * unknown address gets, and no page hands them the manifest or the worker.
 *
 * @covers \SitePwa\App\Access
 * @covers \SitePwa\App\Routes
 * @covers \SitePwa\App\Invite
 * @covers \SitePwa\App\Pages
 * @covers \SitePwa\App\Frame
 * @covers \SitePwa\Settings
 * @covers \SitePwa\Admin\SettingsPage
 */
final class AccessTest extends WP_UnitTestCase {

	/**
	 * A listed tester.
	 */
	private int $tester = 0;

	/**
	 * A signed-in user who is not a tester.
	 */
	private int $other = 0;

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['wp_styles']  = null;
		$GLOBALS['wp_scripts'] = null;
		$this->tester = self::factory()->user->create( array( 'display_name' => 'Bruno Lima' ) );
		$this->other  = self::factory()->user->create();
		$this->settings( Access::TESTERS );
		wp_set_current_user( 0 );
	}

	protected function tearDown(): void {
		set_query_var( Routes::QUERY_VAR, '' );
		delete_option( Settings::OPTION );
		parent::tearDown();
	}

	private function settings( string $access ): void {
		update_option(
			Settings::OPTION,
			array(
				'access'     => $access,
				'testers'    => array( $this->tester ),
				'name'       => 'Escola Viva',
				'short_name' => 'Viva',
			)
		);
	}

	public function test_the_settings_keep_the_mode_and_read_an_old_enabled_flag(): void {
		self::assertSame( Access::OFF, Settings::defaults()['access'] );
		self::assertSame( Access::TESTERS, Settings::sanitize( array( 'access' => 'testers' ) )['access'] );
		self::assertTrue( Settings::sanitize( array( 'access' => 'testers' ) )['enabled'], 'testers only is on' );
		self::assertSame( Access::EVERYONE, Settings::sanitize( array( 'enabled' => '1' ) )['access'], 'a setting saved before the mode existed stays on for everyone' );
		self::assertSame( Access::OFF, Settings::sanitize( array( 'enabled' => '' ) )['access'] );
		self::assertSame( Access::OFF, Settings::sanitize( array( 'access' => 'nobody' ) )['access'], 'an unknown mode is off' );
		self::assertSame( array( 4, 9 ), Settings::sanitize( array( 'testers' => array( '4', '0', 'x', '9', '4' ) ) )['testers'] );
	}

	public function test_who_the_app_is_there_for_in_each_mode(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );

		self::assertFalse( Access::allows( new \WP_User( 0 ) ), 'a visitor is never a tester' );
		self::assertFalse( Access::allows( get_userdata( $this->other ) ) );
		self::assertTrue( Access::allows( get_userdata( $this->tester ) ) );
		self::assertTrue( Access::allows( get_userdata( $admin ) ), 'administrators always are' );
		self::assertTrue( Access::testing() );

		$this->settings( Access::EVERYONE );
		self::assertTrue( Access::allows( new \WP_User( 0 ) ) );
		self::assertFalse( Access::testing() );

		$this->settings( Access::OFF );
		self::assertFalse( Access::allows( get_userdata( $admin ) ) );
		self::assertFalse( Settings::enabled() );
	}

	public function test_a_visitor_gets_no_app_page_and_a_screen_sends_them_to_wordpress_s_login(): void {
		set_query_var( Routes::QUERY_VAR, 'home' );
		$home = Routes::response( 'home' );
		self::assertSame( 302, $home['status'] );
		self::assertSame( wp_login_url( Routes::url( 'home' ) ), $home['headers']['Location'], 'not the app\'s own sign-in, which would offer the install' );

		foreach ( array( 'install', 'login', 'lost-password' ) as $route ) {
			self::assertNull( Routes::response( $route ), "{$route} is an unknown address to a visitor" );
		}
		self::assertSame( 200, Routes::response( 'manifest' )['status'], 'the manifest carries nothing personal' );
		self::assertStringContainsString( 'SITE_PWA_CONFIG', Routes::response( 'sw' )['body'], 'an installed tester\'s browser still reads the worker' );

		foreach ( array( 'offline', 'unavailable' ) as $route ) {
			$page = Routes::response( $route )['body'];
			self::assertStringNotContainsString( 'rel="manifest"', $page, $route );
			self::assertStringNotContainsString( 'data-sw=', $page, "{$route}: no registration, so nothing to install" );
		}
	}

	public function test_a_signed_in_non_tester_gets_the_unknown_address(): void {
		wp_set_current_user( $this->other );
		set_query_var( Routes::QUERY_VAR, 'home' );

		foreach ( array( 'home', 'more', 'news', 'install', 'login' ) as $route ) {
			self::assertNull( Routes::response( $route ), "{$route} for a non-tester" );
		}
		self::assertStringNotContainsString( 'rel="manifest"', Pages::render( 'offline' ) );
	}

	public function test_a_tester_gets_the_app_with_the_test_strip(): void {
		wp_set_current_user( $this->tester );
		set_query_var( Routes::QUERY_VAR, 'home' );

		$home = Routes::response( 'home' );
		self::assertSame( 200, $home['status'] );
		self::assertStringContainsString( '<p class="site-pwa-testing" role="status">', $home['body'] );
		self::assertStringContainsString( 'Only testers see the app.', $home['body'] );

		$install = Routes::response( 'install' );
		self::assertSame( 200, $install['status'] );
		self::assertSame( 'private, no-store', $install['headers']['Cache-Control'], 'a tester\'s page is never cached' );
		self::assertStringContainsString( 'rel="manifest"', $install['body'] );
		self::assertStringContainsString( 'data-sw=', Pages::render( 'offline' ) );

		$this->settings( Access::EVERYONE );
		self::assertStringNotContainsString( 'site-pwa-testing', Routes::response( 'home' )['body'], 'no strip once the app is open to everyone' );
		self::assertSame( 'no-cache', Routes::response( 'install' )['headers']['Cache-Control'] );
	}

	public function test_the_site_banner_shows_only_to_testers(): void {
		$update = static function (): void {
			$settings                       = (array) get_option( Settings::OPTION );
			$settings['site_banner_guests'] = '1';
			update_option( Settings::OPTION, $settings );
		};
		$update();
		self::assertFalse( Invite::bannerWanted(), 'not to a visitor, even with the banner on for visitors' );

		wp_set_current_user( $this->other );
		self::assertFalse( Invite::bannerWanted() );

		wp_set_current_user( $this->tester );
		self::assertTrue( Invite::bannerWanted() );
	}

	public function test_the_screen_draws_the_steps_and_the_listed_testers(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ob_start();
		SettingsPage::render();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( '<span class="site-pwa-pill site-pwa-pill-testers">Testers only</span>', $html );
		self::assertSame( 3, substr_count( $html, 'data-site-pwa-access' ) );
		self::assertMatchesRegularExpression( '/value="testers" data-site-pwa-access\s+checked/', $html );
		self::assertStringContainsString( '<tr data-site-pwa-testers-row>', $html, 'shown, since testers only is chosen' );
		self::assertStringContainsString( '<strong>Bruno Lima</strong>', $html );
		self::assertStringContainsString( 'value="' . $this->tester . '"', $html );
		self::assertStringContainsString( 'aria-label="Remove Bruno Lima"', $html );
		self::assertStringContainsString( 'data-nonce="' . wp_create_nonce( 'wp_rest' ) . '"', $html );

		$this->settings( Access::EVERYONE );
		ob_start();
		SettingsPage::render();
		self::assertStringContainsString( '<tr data-site-pwa-testers-row hidden>', (string) ob_get_clean() );
		self::assertSame( array(), SettingsPage::testers( array() ) );
	}
}
