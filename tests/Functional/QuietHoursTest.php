<?php
/**
 * Quiet hours: messages wait for the morning, one urgent message a night.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\App\Access;
use SitePwa\Push\Dispatch;
use SitePwa\Push\Ec;
use SitePwa\Push\Inbox;
use SitePwa\Push\Keys;
use SitePwa\Push\Quiet;
use SitePwa\Push\Sender;
use SitePwa\Push\Subscriptions;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * @covers \SitePwa\Push\Quiet
 * @covers \SitePwa\Push\Dispatch
 * @covers \SitePwa\Push\Sender
 */
final class QuietHoursTest extends WP_UnitTestCase {

	private const FCM = 'https://fcm.googleapis.com/fcm/send/fake-';

	/**
	 * What the fake push service received.
	 *
	 * @var list<array{url: string, ttl: string, urgency: string}>
	 */
	private array $posted = array();

	protected function setUp(): void {
		parent::setUp();
		update_option( 'timezone_string', 'America/Sao_Paulo' );
		Keys::get();
		add_filter(
			'pre_http_request',
			function ( $pre, array $args, string $url ) {
				$this->posted[] = array(
					'url'     => $url,
					'ttl'     => (string) ( $args['headers']['TTL'] ?? '' ),
					'urgency' => (string) ( $args['headers']['Urgency'] ?? '' ),
				);
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array(
						'code'    => 201,
						'message' => 'Created',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
	}

	protected function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		delete_option( Settings::OPTION );
		delete_option( Keys::OPTION );
		delete_option( 'timezone_string' );
		wp_clear_scheduled_hook( Dispatch::CRON );
		Dispatch::flush();
		parent::tearDown();
	}

	/**
	 * Push on, with quiet hours set as given.
	 *
	 * @param bool   $quiet Whether quiet hours are on.
	 * @param string $start Their start.
	 * @param string $end   Their end.
	 */
	private function settings( bool $quiet, string $start = '22:00', string $end = '07:00' ): void {
		update_option(
			Settings::OPTION,
			array(
				'access'      => Access::EVERYONE,
				'push'        => '1',
				'quiet_hours' => $quiet ? '1' : '0',
				'quiet_start' => $start,
				'quiet_end'   => $end,
			)
		);
	}

	/**
	 * A window that holds now: from an hour ago to an hour ahead, local time.
	 */
	private function quietNow(): void {
		$now = new \DateTimeImmutable( 'now', wp_timezone() );
		$this->settings( true, $now->modify( '-1 hour' )->format( 'H:i' ), $now->modify( '+1 hour' )->format( 'H:i' ) );
	}

	/**
	 * A Unix timestamp for a local date and time.
	 *
	 * @param string $local `Y-m-d H:i`.
	 */
	private static function local( string $local ): int {
		return ( new \DateTimeImmutable( $local, wp_timezone() ) )->getTimestamp();
	}

	private function subscribe( int $user, string $name ): void {
		$keys = array(
			'p256dh' => Ec::b64url( Ec::generate()['public'] ),
			'auth'   => Ec::b64url( random_bytes( 16 ) ),
		);
		self::assertTrue( Subscriptions::add( $user, self::FCM . $name, $keys['p256dh'], $keys['auth'] ) );
	}

	/**
	 * Every queued delivery: when, and its arguments.
	 *
	 * @return list<array{0: int, 1: array<int, mixed>}>
	 */
	private static function queued(): array {
		$found = array();
		foreach ( _get_cron_array() as $when => $hooks ) {
			foreach ( $hooks[ Dispatch::CRON ] ?? array() as $job ) {
				$found[] = array( (int) $when, $job['args'] );
			}
		}
		return $found;
	}

	public function test_the_window_crosses_midnight_in_the_site_time_zone(): void {
		$this->settings( true );
		self::assertFalse( Quiet::active( self::local( '2026-12-10 21:59' ) ) );
		self::assertTrue( Quiet::active( self::local( '2026-12-10 22:00' ) ) );
		self::assertTrue( Quiet::active( self::local( '2026-12-11 03:00' ) ) );
		self::assertFalse( Quiet::active( self::local( '2026-12-11 07:00' ) ) );

		self::assertSame( self::local( '2026-12-11 07:00' ), Quiet::endsAt( self::local( '2026-12-10 23:00' ) ), 'tomorrow morning' );
		self::assertSame( self::local( '2026-12-11 07:00' ), Quiet::endsAt( self::local( '2026-12-11 03:00' ) ), 'this morning' );
		self::assertSame( '2026-12-10', Quiet::night( self::local( '2026-12-10 23:00' ) ) );
		self::assertSame( '2026-12-10', Quiet::night( self::local( '2026-12-11 03:00' ) ), 'one night across midnight' );

		$this->settings( true, '01:00', '05:00' );
		self::assertTrue( Quiet::active( self::local( '2026-12-11 02:00' ) ) );
		self::assertFalse( Quiet::active( self::local( '2026-12-11 23:00' ) ) );
		self::assertSame( '2026-12-11', Quiet::night( self::local( '2026-12-11 02:00' ) ) );

		$this->settings( true, '07:00', '07:00' );
		self::assertFalse( Quiet::active( self::local( '2026-12-11 07:00' ) ), 'an empty window holds nothing' );
		$this->settings( false );
		self::assertFalse( Quiet::active( self::local( '2026-12-11 03:00' ) ), 'off' );
	}

	public function test_one_urgent_message_a_night_for_each_account(): void {
		$this->settings( true );
		$ana   = self::factory()->user->create();
		$night = self::local( '2026-12-10 23:00' );
		self::assertTrue( Quiet::takeUrgent( $ana, $night ) );
		self::assertFalse( Quiet::takeUrgent( $ana, self::local( '2026-12-11 03:00' ) ), 'the same night' );
		self::assertTrue( Quiet::takeUrgent( $ana, self::local( '2026-12-11 23:00' ) ), 'the next night' );
		self::assertTrue( Quiet::takeUrgent( self::factory()->user->create(), $night ), 'per account' );

		Inbox::erase( (string) get_userdata( $ana )->user_email );
		self::assertSame( '', get_user_meta( $ana, Quiet::META, true ), 'erased with the inbox' );
	}

	public function test_in_quiet_hours_messages_wait_and_only_the_first_urgent_goes(): void {
		$this->quietNow();
		$ana = self::factory()->user->create();
		$bia = self::factory()->user->create();
		$this->subscribe( $ana, 'ana' );
		$this->subscribe( $bia, 'bia' );
		update_user_meta( $bia, Quiet::META, Quiet::night( time() ) );

		self::assertTrue( Dispatch::queue( array( $ana, $bia ), array( 'title' => 'Your ticket was called', 'urgent' => true, 'ttl' => 600 ) ) );
		self::assertSame( 1, Dispatch::pending(), 'Ana\'s goes now' );
		$queued = self::queued();
		self::assertCount( 1, $queued, 'Bia\'s waits' );
		self::assertSame( Quiet::endsAt( time() ), $queued[0][0], 'until the window ends' );
		self::assertSame( array( $bia ), $queued[0][1][0] );
		self::assertArrayNotHasKey( 'urgent', $queued[0][1][1] );

		Dispatch::flush();
		self::assertSame( array( self::FCM . 'ana' ), array_column( $this->posted, 'url' ) );
		self::assertSame( 'high', $this->posted[0]['urgency'] );
		self::assertLessThanOrEqual( 600, (int) $this->posted[0]['ttl'] );
		self::assertGreaterThan( 590, (int) $this->posted[0]['ttl'], 'the time it has left' );

		self::assertTrue( Dispatch::queue( $ana, array( 'title' => 'Called again', 'urgent' => true ) ) );
		self::assertSame( 0, Dispatch::pending(), 'a second urgent message that night waits' );
		self::assertCount( 2, self::queued() );

		wp_clear_scheduled_hook( Dispatch::CRON );
		self::assertTrue( Dispatch::queue( $ana, array( 'title' => 'News' ) ) );
		self::assertSame( Quiet::endsAt( time() ), self::queued()[0][0], 'an ordinary message waits too' );
	}

	public function test_a_held_message_past_its_ttl_is_dropped(): void {
		$this->settings( false );
		$ana = self::factory()->user->create();
		$this->subscribe( $ana, 'ana' );

		Dispatch::run( array( $ana ), array( 'title' => 'Stale', 'ttl' => 600, 'expires' => time() - 1 ), '' );
		self::assertSame( array(), $this->posted, 'never sent' );
		self::assertSame( array(), Inbox::all( $ana ), 'never kept' );

		Dispatch::run( array( $ana ), array( 'title' => 'Fresh', 'ttl' => 600, 'expires' => time() + 300 ), '' );
		self::assertCount( 1, $this->posted );
		self::assertLessThanOrEqual( 300, (int) $this->posted[0]['ttl'] );
		self::assertGreaterThan( 290, (int) $this->posted[0]['ttl'] );

		$this->posted = array();
		Dispatch::run( array( $ana ), array( 'title' => 'Plain' ), '' );
		self::assertSame( (string) Sender::TTL, $this->posted[0]['ttl'], 'without ttl the push service keeps it a day' );
	}

	public function test_off_sends_at_once_and_ttl_is_bounded(): void {
		$this->settings( false );
		$ana = self::factory()->user->create();
		self::assertTrue( Dispatch::queue( $ana, array( 'title' => 'Now', 'ttl' => 60 ) ) );
		$queued = self::queued();
		self::assertLessThanOrEqual( time(), $queued[0][0] );
		self::assertSame( 60, $queued[0][1][1]['ttl'] );
		self::assertIsInt( $queued[0][1][1]['expires'] );

		self::assertSame( Dispatch::TTL_MAX, Dispatch::message( array( 'title' => 'x', 'ttl' => PHP_INT_MAX ) )['ttl'] ?? null );
		self::assertArrayNotHasKey( 'ttl', (array) Dispatch::message( array( 'title' => 'x', 'ttl' => 0 ) ) );
		self::assertArrayNotHasKey( 'ttl', (array) Dispatch::message( array( 'title' => 'x', 'ttl' => '600' ) ) );
		self::assertStringNotContainsString( 'ttl', Dispatch::payload( (array) Dispatch::message( array( 'title' => 'x', 'ttl' => 60 ) ) ), 'the device never sees it' );
	}

	public function test_settings_keep_a_valid_time(): void {
		$clean = Settings::sanitize( array( 'quiet_start' => '25:00', 'quiet_end' => '06:30' ) );
		self::assertSame( Quiet::START, $clean['quiet_start'] );
		self::assertSame( '06:30', $clean['quiet_end'] );
		self::assertTrue( $clean['quiet_hours'], 'on unless turned off' );
		self::assertFalse( Settings::sanitize( array( 'quiet_hours' => '0' ) )['quiet_hours'] );
	}
}
