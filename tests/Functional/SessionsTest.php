<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\App\Lock;
use SitePwa\App\Routes;
use SitePwa\App\Sessions;
use SitePwa\Settings;
use WP_Session_Tokens;
use WP_UnitTestCase;

/**
 * App sessions and another plugin's forced sign-out (#138): a sign-in from
 * the app marks its session, and only a marked session skips the known
 * plugin's check, with the app lock made mandatory for it.
 *
 * @covers \SitePwa\App\Sessions
 * @covers \SitePwa\App\Conflicts
 * @covers \SitePwa\App\Lock
 */
final class SessionsTest extends WP_UnitTestCase {

	private \WP_User $user;

	protected function setUp(): void {
		parent::setUp();
		// A test may take the main query away (#355); every test starts with it.
		$GLOBALS['wp_query'] = $GLOBALS['wp_the_query'];
		set_query_var( Routes::QUERY_VAR, '' );
		update_option( Settings::OPTION, array( 'access' => 'everyone' ) );
		$this->user = new \WP_User( self::factory()->user->create() );
		wp_set_current_user( $this->user->ID );
	}

	protected function tearDown(): void {
		unset( $_COOKIE[ LOGGED_IN_COOKIE ], $_REQUEST['redirect_to'] );
		delete_option( Settings::OPTION );
		delete_option( 'active_plugins' );
		parent::tearDown();
	}

	/**
	 * Open a session as WordPress does on sign-in, and make it the request's.
	 */
	private function signIn(): string {
		$expires = time() + DAY_IN_SECONDS;
		$token   = WP_Session_Tokens::get_instance( $this->user->ID )->create( $expires );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $this->user->ID, $expires, 'logged_in', $token );
		return $token;
	}

	private function keep( bool $on ): void {
		update_option( Settings::OPTION, array( 'access' => 'everyone', 'keep_app_sessions' => $on ) );
	}

	public function test_the_setting_is_off_until_an_administrator_turns_it_on(): void {
		self::assertFalse( Settings::defaults()['keep_app_sessions'] );
		self::assertFalse( Settings::sanitize( array() )['keep_app_sessions'] );
		self::assertTrue( Settings::sanitize( array( 'keep_app_sessions' => '1' ) )['keep_app_sessions'] );
		self::assertFalse( Settings::sanitize( array( 'keep_app_sessions' => '0' ) )['keep_app_sessions'], 'the hidden 0 unticks it' );
	}

	public function test_a_session_opened_on_the_site_carries_no_mark(): void {
		$this->signIn();
		self::assertFalse( Sessions::fromApp() );
	}

	public function test_the_apps_own_sign_in_marks_its_session(): void {
		set_query_var( Routes::QUERY_VAR, 'login' );
		$this->signIn();
		set_query_var( Routes::QUERY_VAR, '' );
		self::assertTrue( Sessions::fromApp(), 'every later request with the cookie is known' );
	}

	public function test_the_wordpress_login_returning_to_the_app_marks_its_session(): void {
		$_REQUEST['redirect_to'] = Routes::url( 'home' );
		$this->signIn();
		unset( $_REQUEST['redirect_to'] );
		self::assertTrue( Sessions::fromApp() );
	}

	/**
	 * A session opened before the main query exists (WP-CLI in its default
	 * admin context, a plugin signing someone in on `plugins_loaded`) is not
	 * the app's, and opening it must not fail (#355).
	 */
	public function test_a_session_opened_before_the_main_query_is_not_marked_and_does_not_fail(): void {
		$GLOBALS['wp_query'] = null;

		self::assertSame( '', Routes::current(), 'no main query is no app route' );
		self::assertSame( '', Routes::screen(), 'and no screen' );
		$this->signIn();
		self::assertFalse( Sessions::fromApp() );
	}

	public function test_the_wordpress_login_returning_to_the_app_marks_its_session_before_the_main_query(): void {
		$GLOBALS['wp_query']     = null;
		$_REQUEST['redirect_to'] = Routes::url( 'home' );
		$this->signIn();
		unset( $_REQUEST['redirect_to'] );
		self::assertTrue( Sessions::fromApp(), 'Login::fromApp() reads no query var' );
	}

	public function test_no_cookie_or_no_user_is_never_an_app_session(): void {
		self::assertFalse( Sessions::fromApp(), 'no cookie' );
		wp_set_current_user( 0 );
		self::assertFalse( Sessions::fromApp(), 'signed out' );
		self::assertSame( 'kept', Sessions::mark( 'kept' ), 'a session that is not an array is left alone' );
	}

	public function test_only_a_marked_session_skips_the_forced_sign_out_and_only_with_the_setting(): void {
		$last = '2026-12-01 08:00:00';

		$this->signIn();
		$this->keep( true );
		self::assertSame( $last, apply_filters( 'aios_get_last_login_time', $last ), 'a computer session keeps the rule' );

		set_query_var( Routes::QUERY_VAR, 'login' );
		$this->signIn();
		set_query_var( Routes::QUERY_VAR, '' );

		$this->keep( false );
		self::assertSame( $last, apply_filters( 'aios_get_last_login_time', $last ), 'off by default' );

		$this->keep( true );
		self::assertSame( '', apply_filters( 'aios_get_last_login_time', $last ), 'AIOS returns early on an empty value' );
		add_filter( 'aios_get_last_login_time', static fn() => $last, 999 );
		self::assertSame( '', apply_filters( 'aios_get_last_login_time', $last ), 'the answer runs last' );
	}

	public function test_a_kept_app_session_must_use_the_lock(): void {
		set_query_var( Routes::QUERY_VAR, 'login' );
		$this->signIn();
		set_query_var( Routes::QUERY_VAR, '' );

		self::assertFalse( Lock::required( $this->user ), 'the setting is off' );
		$this->keep( true );
		self::assertTrue( Lock::required( $this->user ) );
	}

	public function test_the_settings_screen_names_the_active_plugins_it_handles(): void {
		self::assertSame( array(), Sessions::active() );
		update_option( 'active_plugins', array( 'all-in-one-wp-security-and-firewall/wp-security.php' ) );
		self::assertSame( array( 'all-in-one-wp-security-and-firewall/wp-security.php' => 'All-In-One Security (AIOS)' ), Sessions::active() );
	}
}
