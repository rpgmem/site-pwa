<?php
/**
 * Settings → Site PWA → Diagnostics (#152).
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\Diagnostics;
use SitePwa\Admin\SettingsPage;
use SitePwa\App\Access;
use SitePwa\App\Routes;
use SitePwa\Push\Dispatch;
use SitePwa\Settings;
use WP_UnitTestCase;
use WPDieException;

/**
 * Each check passes and fails as the site's state says; the on-demand fetch
 * reaches only this site's two files, through admin-post.php with
 * `manage_options` and a nonce, and stores nothing.
 */
final class DiagnosticsTest extends WP_UnitTestCase {

	/**
	 * Every URL the fetch asked for.
	 *
	 * @var list<string>
	 */
	private array $asked = array();

	/**
	 * What the fake HTTP answers, URL => response or WP_Error.
	 *
	 * @var array<string, mixed>
	 */
	private array $answers = array();

	protected function setUp(): void {
		parent::setUp();
		add_filter( 'pre_http_request', array( $this, 'fakeHttp' ), 10, 3 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fakeHttp' ), 10 );
		unset( $_GET[ Diagnostics::RESULT ], $_REQUEST['_wpnonce'] );
		delete_option( Settings::OPTION );
		wp_unschedule_hook( Dispatch::CRON );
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

	private function settings( bool $push = false, string $access = Access::EVERYONE ): void {
		update_option(
			Settings::OPTION,
			array(
				'access'      => $access,
				'push'        => $push ? '1' : '0',
				'quiet_hours' => '0', // The clock must not hold these messages (#296).
				'short_name'  => 'Viva',
			)
		);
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

	private function goodAnswers(): void {
		$this->answers = array(
			Routes::url( 'manifest' ) => self::answer( 200, (string) wp_json_encode( array( 'start_url' => Routes::url( 'home' ), 'icons' => array( array( 'sizes' => '192x192' ), array( 'sizes' => '512x512' ) ) ) ) ),
			Routes::url( 'sw' )       => self::answer(
				200,
				'self.SITE_PWA_CONFIG = {};',
				array(
					'content-type'           => 'application/javascript; charset=utf-8',
					'service-worker-allowed' => Routes::scope(),
				)
			),
		);
	}

	/**
	 * Run the fetch as the administrator, through the request's nonce.
	 *
	 * @return array<string, string> What the redirect carries back.
	 */
	private function fetch(): array {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( Diagnostics::ACTION );
		$url                  = Diagnostics::run();
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		self::assertSame( Diagnostics::TAB, $query['tab'] );
		$_GET[ Diagnostics::RESULT ] = $query[ Diagnostics::RESULT ];
		return Diagnostics::reported();
	}

	/**
	 * One check's status, by id.
	 *
	 * @param string $id The check.
	 */
	private static function status( string $id ): string {
		foreach ( Diagnostics::checks() as $check ) {
			if ( $id === $check['id'] ) {
				return $check['status'];
			}
		}
		self::fail( "no check {$id}" );
	}

	public function test_the_tab_sits_before_the_documentation_and_lists_every_check(): void {
		$tabs = array_keys( SettingsPage::tabs() );
		self::assertSame( array_search( 'documentation', $tabs, true ) - 1, array_search( Diagnostics::TAB, $tabs, true ) );

		$this->settings();
		ob_start();
		Diagnostics::render();
		$html = (string) ob_get_clean();
		foreach ( array( 'access', 'https', 'permalinks', 'conflicts', 'lean', 'manifest', 'worker', 'openssl', 'cron' ) as $id ) {
			self::assertStringContainsString( 'id="site-pwa-check-' . $id . '"', $html );
		}
		self::assertStringContainsString( 'action=' . Diagnostics::ACTION, $html );
		self::assertStringContainsString( '_wpnonce=', $html );
	}

	public function test_the_lean_check_follows_the_switch_and_the_loader(): void {
		self::assertSame( Diagnostics::PASS, Diagnostics::lean( 'current' )['status'] );
		self::assertSame( Diagnostics::WARNING, Diagnostics::lean( 'missing' )['status'] );
		self::assertStringContainsString( 'could not write', Diagnostics::lean( 'missing' )['detail'] );
		self::assertStringContainsString( 'Another file', Diagnostics::lean( 'foreign' )['detail'] );
		update_option( Settings::OPTION, array( 'lean' => false ) );
		self::assertSame( Diagnostics::SKIP, Diagnostics::lean( 'missing' )['status'] );
		delete_option( Settings::OPTION );
	}

	public function test_the_app_being_off_warns_and_hides_the_fetch(): void {
		self::assertSame( Diagnostics::WARNING, Diagnostics::access()['status'] );
		ob_start();
		Diagnostics::render();
		self::assertStringNotContainsString( 'action=' . Diagnostics::ACTION, (string) ob_get_clean() );

		$this->settings();
		self::assertSame( Diagnostics::PASS, Diagnostics::access()['status'] );
	}

	public function test_https_passes_only_on_an_https_address(): void {
		update_option( 'home', 'http://example.org' );
		self::assertSame( Diagnostics::FAIL, Diagnostics::https()['status'] );
		update_option( 'home', 'https://example.org' );
		self::assertSame( Diagnostics::PASS, Diagnostics::https()['status'] );
	}

	public function test_plain_permalinks_and_stale_rules_fail_and_current_rules_pass(): void {
		$this->set_permalink_structure( '' );
		self::assertSame( Diagnostics::FAIL, Diagnostics::permalinks()['status'] );
		self::assertStringContainsString( 'plain permalinks', Diagnostics::permalinks()['detail'] );

		$this->set_permalink_structure( '/%postname%/' );
		update_option( Routes::REVISION_OPTION, 'old' );
		self::assertSame( Diagnostics::FAIL, Diagnostics::permalinks()['status'] );

		Routes::addRules();
		flush_rewrite_rules( false );
		update_option( Routes::REVISION_OPTION, Routes::REVISION . '|' . Routes::prefix() );
		self::assertSame( Diagnostics::PASS, Diagnostics::permalinks()['status'] );
	}

	public function test_a_plugin_that_takes_the_worker_fails_and_a_handled_one_is_named(): void {
		self::assertSame( Diagnostics::PASS, Diagnostics::conflicts()['status'] );

		update_option( 'active_plugins', array( 'all-in-one-wp-security-and-firewall/wp-security.php' ) );
		self::assertSame( Diagnostics::PASS, Diagnostics::conflicts()['status'] );
		self::assertStringContainsString( 'All-In-One Security', Diagnostics::conflicts()['detail'] );

		update_option( 'active_plugins', array( 'super-progressive-web-apps/superpwa.php' ) );
		self::assertSame( Diagnostics::FAIL, Diagnostics::conflicts()['status'] );
		self::assertStringContainsString( 'SuperPWA', Diagnostics::conflicts()['detail'] );
		update_option( 'active_plugins', array() );
	}

	public function test_the_push_checks_are_skipped_while_notifications_are_off(): void {
		$this->settings( false );
		self::assertSame( Diagnostics::SKIP, Diagnostics::openssl()['status'] );
		self::assertSame( Diagnostics::SKIP, Diagnostics::cron()['status'] );

		$this->settings( true );
		self::assertSame( Diagnostics::PASS, Diagnostics::openssl()['status'], 'this PHP has P-256' );
	}

	public function test_cron_warns_when_a_notification_waits_too_long(): void {
		$this->settings( true );
		$now = time();
		self::assertSame( Diagnostics::PASS, Diagnostics::cron( $now, false )['status'] );

		wp_schedule_single_event( $now - 60, Dispatch::CRON, array( array( 1 ), array( 'title' => 'a' ), '' ) );
		self::assertSame( Diagnostics::PASS, Diagnostics::cron( $now, false )['status'], 'a minute is a quiet site, not a stopped cron' );

		wp_schedule_single_event( $now - Diagnostics::LATE - 120, Dispatch::CRON, array( array( 2 ), array( 'title' => 'b' ), '' ) );
		$check = Diagnostics::cron( $now, false );
		self::assertSame( Diagnostics::WARNING, $check['status'] );
		self::assertStringContainsString( '12 minutes ago', $check['detail'], 'the oldest one counts' );
	}

	public function test_cron_switched_off_warns_that_the_server_must_call_it(): void {
		$this->settings( true );
		$check = Diagnostics::cron( time(), true );
		self::assertSame( Diagnostics::WARNING, $check['status'] );
		self::assertStringContainsString( 'DISABLE_WP_CRON is set', $check['detail'] );
	}

	public function test_the_fetch_reads_the_apps_files_and_asks_nothing_outside_the_site(): void {
		$this->settings();
		$this->goodAnswers();

		self::assertSame(
			array(
				'manifest' => 'ok',
				'worker'   => 'ok',
			),
			$this->fetch()
		);
		self::assertSame( Diagnostics::PASS, self::status( 'manifest' ) );
		self::assertSame( Diagnostics::PASS, self::status( 'worker' ) );
		self::assertSame( array( Routes::url( 'manifest' ), Routes::url( 'sw' ) ), $this->asked );
		foreach ( $this->asked as $url ) {
			self::assertSame( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( $url, PHP_URL_HOST ) );
		}
	}

	public function test_an_answer_that_is_not_the_apps_file_fails_as_invalid(): void {
		$this->settings();
		$this->goodAnswers();
		$this->answers[ Routes::url( 'manifest' ) ] = self::answer( 200, '{"start_url":"/app/","icons":[{"sizes":"192x192"}]}' );
		$this->answers[ Routes::url( 'sw' ) ]       = self::answer( 200, '<html>cached page</html>', array( 'content-type' => 'text/html' ) );

		self::assertSame(
			array(
				'manifest' => 'invalid',
				'worker'   => 'invalid',
			),
			$this->fetch()
		);
		self::assertSame( Diagnostics::FAIL, self::status( 'manifest' ) );
		self::assertStringContainsString( '512 px', Diagnostics::manifest( 'invalid' )['detail'] );
	}

	public function test_a_blocked_or_unreachable_file_fails_with_its_status(): void {
		$this->settings();
		$this->answers = array( Routes::url( 'manifest' ) => self::answer( 403, 'Forbidden' ) );

		self::assertSame(
			array(
				'manifest' => '403',
				'worker'   => '0',
			),
			$this->fetch()
		);
		self::assertStringContainsString( 'HTTP 403', Diagnostics::manifest( '403' )['detail'] );
		self::assertStringContainsString( 'could not reach itself', Diagnostics::worker( '0' )['detail'] );
	}

	public function test_before_the_fetch_the_two_lines_are_not_checked(): void {
		$this->settings();
		self::assertSame( Diagnostics::SKIP, self::status( 'manifest' ) );
		self::assertSame( Diagnostics::SKIP, self::status( 'worker' ) );
	}

	public function test_the_address_carries_only_known_result_codes(): void {
		$_GET[ Diagnostics::RESULT ] = array(
			'manifest' => '<script>',
			'worker'   => '1234',
			'other'    => 'ok',
		);
		self::assertSame( array(), Diagnostics::reported() );
		$_GET[ Diagnostics::RESULT ] = 'ok';
		self::assertSame( array(), Diagnostics::reported() );
	}

	public function test_the_fetch_needs_a_nonce_and_manage_options(): void {
		$this->settings();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		try {
			Diagnostics::run();
			self::fail( 'no nonce was let through' );
		} catch ( WPDieException $e ) {
			self::assertInstanceOf( WPDieException::class, $e );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( Diagnostics::ACTION );
		try {
			Diagnostics::run();
			self::fail( 'a non-administrator was let through' );
		} catch ( WPDieException $e ) {
			self::assertStringContainsString( 'not allowed', $e->getMessage() );
		}
		self::assertSame( array(), $this->asked, 'nothing was fetched for a refused request' );
	}
}
