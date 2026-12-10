<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\UsagePanel;
use SitePwa\App\Access;
use SitePwa\Push\Dispatch;
use SitePwa\Push\Ec;
use SitePwa\Push\Stats;
use SitePwa\Push\Subscriptions;
use SitePwa\Settings;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * The sent and opened counts (#142): per kind and UTC day, an opening
 * counted once through a signed id, nothing kept about a person, 90 days.
 *
 * @covers \SitePwa\Push\Stats
 * @covers \SitePwa\Push\Dispatch
 * @covers \SitePwa\Push\Rest
 * @covers \SitePwa\Admin\UsagePanel
 */
final class PushStatsTest extends WP_UnitTestCase {

	private int $answer = 201;

	protected function setUp(): void {
		parent::setUp();
		update_option(
			Settings::OPTION,
			array(
				'access'      => Access::EVERYONE,
				'push'        => '1',
				'quiet_hours' => '0', // The clock must not hold these messages (#296).
			)
		);
		$this->answer = 201;
		add_filter(
			'pre_http_request',
			fn() => array(
				'headers'  => array(),
				'body'     => '',
				'response' => array( 'code' => $this->answer, 'message' => '' ),
				'cookies'  => array(),
			)
		);
		do_action( 'rest_api_init' );
	}

	protected function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'site_pwa_push_types' );
		delete_option( Settings::OPTION );
		delete_option( Stats::OPTION );
		parent::tearDown();
	}

	private function subscribe( int $user ): void {
		Subscriptions::add( $user, 'https://fcm.googleapis.com/fcm/send/fake-' . $user, Ec::b64url( Ec::generate()['public'] ), Ec::b64url( random_bytes( 16 ) ) );
	}

	/**
	 * The query of a signed address.
	 *
	 * @return array<string, string>
	 */
	private static function query( string $url ): array {
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		return array_map( 'strval', $query );
	}

	public function test_a_message_a_device_took_is_counted_once_per_account_and_the_test_is_not(): void {
		$on   = self::factory()->user->create();
		$off  = self::factory()->user->create();
		$this->subscribe( $on );
		Dispatch::run( array( $on, $off ), array( 'title' => 'Call' ), 'calls' );
		Dispatch::deliver( $on, Dispatch::test() );
		self::assertSame( array( 'calls' => array( 'sent' => 1, 'opened' => 0 ) ), Stats::byType( 7 ) );

		$this->answer = 500;
		Dispatch::run( array( $on ), array( 'title' => 'Refused' ), 'calls' );
		self::assertSame( 1, Stats::totals( 7 )['sent'], 'a push service that refused is not sent' );

		$stored = (string) wp_json_encode( get_option( Stats::OPTION ) );
		self::assertStringNotContainsString( 'fcm.googleapis.com', $stored );
		self::assertStringNotContainsString( '"' . $on . '"', $stored );
	}

	public function test_a_signed_tap_counts_once_and_a_forged_or_old_one_never(): void {
		$url   = Stats::openUrl( 'calls' );
		$query = self::query( $url );
		self::assertStringContainsString( 'site-pwa/v1/push/opened', rawurldecode( $url ) );

		self::assertFalse( Stats::opened( $query['n'], 'news', $query['d'], $query['s'] ), 'another kind' );
		self::assertFalse( Stats::opened( str_repeat( 'a', 32 ), $query['t'], $query['d'], $query['s'] ), 'another id' );
		self::assertFalse( Stats::opened( 'x', $query['t'], $query['d'], $query['s'] ) );
		self::assertFalse( Stats::opened( $query['n'], $query['t'], 'yesterday', $query['s'] ) );
		self::assertTrue( Stats::opened( $query['n'], $query['t'], $query['d'], $query['s'] ) );
		self::assertFalse( Stats::opened( $query['n'], $query['t'], $query['d'], $query['s'] ), 'a replay' );
		self::assertSame( 1, Stats::totals( 1 )['opened'] );

		$late = self::query( Stats::openUrl( 'calls' ) );
		self::assertFalse( Stats::opened( $late['n'], $late['t'], $late['d'], $late['s'], time() + ( Stats::OPEN_DAYS + 1 ) * DAY_IN_SECONDS ), 'too late' );
		self::assertFalse( Stats::opened( $late['n'], $late['t'], $late['d'], $late['s'], time() - 2 * DAY_IN_SECONDS ), 'before it was sent' );
	}

	public function test_the_route_counts_a_tap_without_a_session_and_says_nothing(): void {
		wp_set_current_user( 0 );
		$query   = self::query( Stats::openUrl( '' ) );
		$request = new WP_REST_Request( 'POST', '/site-pwa/v1/push/opened' );
		$request->set_query_params( $query );
		self::assertSame( 204, rest_do_request( $request )->get_status() );
		self::assertSame( 1, Stats::totals( 1 )['opened'] );
		self::assertSame( 204, rest_do_request( $request )->get_status(), 'the replay answers the same' );
		self::assertSame( 1, Stats::totals( 1 )['opened'] );
	}

	public function test_the_payload_carries_the_address_only_when_counted(): void {
		$message = (array) Dispatch::message( array( 'title' => 'Call' ) );
		self::assertArrayNotHasKey( 'open', json_decode( Dispatch::payload( $message ), true ) );
		self::assertSame( 'https://x.test/o', json_decode( Dispatch::payload( $message, 'https://x.test/o' ), true )['open'] );
	}

	public function test_days_past_ninety_are_dropped_and_a_broken_option_reads_empty(): void {
		$old = gmdate( 'Y-m-d', time() - ( Stats::DAYS + 5 ) * DAY_IN_SECONDS );
		update_option(
			Stats::OPTION,
			array(
				'days' => array(
					$old            => array( 'calls' => array( 'sent' => 9, 'opened' => 9 ) ),
					gmdate( 'Y-m-d' ) => array( 'calls' => array( 'sent' => 2, 'opened' => 0 ), 'x' => 'broken' ),
				),
				'used' => array( $old => array( 'abc' => true ) ),
			)
		);
		Stats::sent( 'calls' );
		$stored = get_option( Stats::OPTION );
		self::assertArrayNotHasKey( $old, $stored['days'] );
		self::assertArrayNotHasKey( $old, $stored['used'] );
		self::assertSame( array( 'sent' => 3, 'opened' => 0 ), Stats::totals( 90 ) );

		update_option( Stats::OPTION, 'broken' );
		self::assertSame( array( 'sent' => 0, 'opened' => 0 ), Stats::totals( 90 ) );
		self::assertNull( Stats::rate( array( 'sent' => 0, 'opened' => 0 ) ) );
		self::assertSame( 50, Stats::rate( array( 'sent' => 4, 'opened' => 2 ) ) );
	}

	public function test_the_usage_tab_shows_the_counts_per_period_and_kind(): void {
		add_filter( 'site_pwa_push_types', static fn(): array => array( 'calls' => array( 'label' => 'Recruitment calls' ) ) );
		Stats::sent( 'calls' );
		Stats::sent( 'calls' );
		Stats::sent( '' );
		$query = self::query( Stats::openUrl( 'calls' ) );
		Stats::opened( $query['n'], $query['t'], $query['d'], $query['s'] );

		ob_start();
		UsagePanel::render();
		$html = (string) ob_get_clean();
		self::assertStringContainsString( 'Notifications sent and opened', $html );
		self::assertStringContainsString( 'Recruitment calls', $html );
		self::assertStringContainsString( 'Without a kind', $html );
		self::assertStringContainsString( '1 (50%)', $html );
		self::assertStringContainsString( '1 (33%)', $html );

		update_option( Settings::OPTION, array( 'access' => Access::EVERYONE, 'push' => '0' ) );
		delete_option( Stats::OPTION );
		ob_start();
		UsagePanel::render();
		self::assertStringNotContainsString( 'Notifications sent and opened', (string) ob_get_clean() );
	}
}
