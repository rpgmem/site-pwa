<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\App\Access;
use SitePwa\Push\Direct;
use SitePwa\Push\Ec;
use SitePwa\Push\Keys;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * The direct push channel (#375): one message to one subscription a consumer
 * keeps, for a visitor without an account, with nothing stored by Site PWA.
 *
 * @covers \SitePwa\Push\Direct
 */
final class DirectPushTest extends WP_UnitTestCase {

	private const FCM = 'https://fcm.googleapis.com/fcm/send/fake-';

	/**
	 * The posts the fake push service received.
	 *
	 * @var list<array{url: string, urgency: string, ttl: string}>
	 */
	private array $posted = array();

	/**
	 * What the fake push service answers.
	 */
	private int $answer = 201;

	/**
	 * The endpoints reported gone.
	 *
	 * @var list<string>
	 */
	private array $gone = array();

	protected function setUp(): void {
		parent::setUp();
		$this->settings( true, Access::EVERYONE );
		$this->posted = array();
		$this->gone   = array();
		$this->answer = 201;
		add_filter(
			'pre_http_request',
			function ( $pre, array $args, string $url ) {
				$this->posted[] = array(
					'url'     => $url,
					'urgency' => (string) ( $args['headers']['Urgency'] ?? '' ),
					'ttl'     => (string) ( $args['headers']['TTL'] ?? '' ),
				);
				return array(
					'headers'  => array(),
					'body'     => '',
					'response' => array( 'code' => $this->answer, 'message' => '' ),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
		add_action(
			Direct::GONE,
			function ( string $endpoint ): void {
				$this->gone[] = $endpoint;
			}
		);
	}

	protected function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		remove_all_actions( Direct::GONE );
		Direct::flush();
		delete_option( Settings::OPTION );
		delete_option( Keys::OPTION );
		wp_dequeue_script( Direct::HANDLE );
		wp_deregister_script( Direct::HANDLE );
		parent::tearDown();
	}

	private function settings( bool $push, string $access ): void {
		update_option(
			Settings::OPTION,
			array(
				'access'      => $access,
				'push'        => $push ? '1' : '0',
				'quiet_hours' => '1',
				'short_name'  => 'Viva',
			)
		);
	}

	/**
	 * A browser's subscription, as the page's subscribe() resolves it.
	 *
	 * @return array{endpoint: string, p256dh: string, auth: string}
	 */
	private static function subscription( string $name ): array {
		return array(
			'endpoint' => self::FCM . $name,
			'p256dh'   => Ec::b64url( Ec::generate()['public'] ),
			'auth'     => Ec::b64url( random_bytes( 16 ) ),
		);
	}

	/**
	 * Every option, user meta and cron event, to show nothing was kept.
	 *
	 * @return array{options: int, meta: int, cron: string}
	 */
	private static function stored(): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- counting rows in a test.
		$options = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" );
		$meta    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->usermeta}" );
		// phpcs:enable
		return array(
			'options' => $options,
			'meta'    => $meta,
			'cron'    => (string) wp_json_encode( _get_cron_array() ),
		);
	}

	public function test_a_message_goes_to_the_given_subscription_at_the_end_of_the_request_and_nothing_is_kept(): void {
		Keys::get();
		$before = self::stored();
		do_action( Direct::ACTION, self::subscription( 'ana' ), array( 'title' => 'Your ticket is called', 'url' => '/follow/', 'urgent' => true, 'badge' => 3 ) );
		do_action( Direct::ACTION, self::subscription( 'bia' ), array( 'title' => 'Two ahead of you', 'ttl' => 600 ) );
		self::assertSame( array(), $this->posted, 'Nothing is sent while the caller waits.' );
		self::assertSame( 2, Direct::pending() );
		self::assertSame( PHP_INT_MAX, has_action( 'shutdown', array( Direct::class, 'flush' ) ) );

		Direct::flush(); // What the shutdown hook runs.
		self::assertSame( array( self::FCM . 'ana', self::FCM . 'bia' ), array_column( $this->posted, 'url' ) );
		self::assertSame( array( 'high', 'normal' ), array_column( $this->posted, 'urgency' ) );
		self::assertSame( '600', $this->posted[1]['ttl'], 'The ttl travels.' );
		self::assertSame( (string) DAY_IN_SECONDS, $this->posted[0]['ttl'] );
		self::assertSame( $before, self::stored(), 'No option, meta or cron event holds the subscription.' );
		self::assertSame( 0, Direct::pending() );
		self::assertFalse( has_action( 'shutdown', array( Direct::class, 'flush' ) ) );
	}

	public function test_quiet_hours_do_not_hold_a_message_the_person_asked_for(): void {
		update_option(
			Settings::OPTION,
			array(
				'access'      => Access::EVERYONE,
				'push'        => '1',
				'quiet_hours' => '1',
				'quiet_start' => '00:00',
				'quiet_end'   => '23:59',
				'short_name'  => 'Viva',
			)
		);
		self::assertTrue( \SitePwa\Push\Quiet::active( time() ), 'The whole day is quiet.' );
		do_action( Direct::ACTION, self::subscription( 'ana' ), array( 'title' => 'Called' ) );
		Direct::flush();
		self::assertCount( 1, $this->posted );
	}

	public function test_a_gone_subscription_is_reported_to_the_consumer(): void {
		$this->answer = 410;
		do_action( Direct::ACTION, self::subscription( 'gone' ), array( 'title' => 'Called' ) );
		Direct::flush();
		self::assertSame( array( self::FCM . 'gone' ), $this->gone );

		$this->gone   = array();
		$this->answer = 500;
		do_action( Direct::ACTION, self::subscription( 'down' ), array( 'title' => 'Called' ) );
		Direct::flush();
		self::assertSame( array(), $this->gone, 'A server error is not a gone subscription.' );
	}

	/**
	 * Subscriptions and messages the channel ignores.
	 *
	 * @return array<string, array{0: mixed, 1: mixed}>
	 */
	public static function refused(): array {
		$good = array(
			'endpoint' => self::FCM . 'x',
			'p256dh'   => Ec::b64url( str_repeat( "\x04", 65 ) ),
			'auth'     => Ec::b64url( str_repeat( 'a', 16 ) ),
		);
		return array(
			'not an array'       => array( 'https://fcm.googleapis.com/x', array( 'title' => 'x' ) ),
			'another host'       => array( array( 'endpoint' => 'https://evil.example/push' ) + $good, array( 'title' => 'x' ) ),
			'plain http'         => array( array( 'endpoint' => 'http://fcm.googleapis.com/x' ) + $good, array( 'title' => 'x' ) ),
			'a short key'        => array( array( 'p256dh' => Ec::b64url( 'short' ) ) + $good, array( 'title' => 'x' ) ),
			'a short auth'       => array( array( 'auth' => Ec::b64url( 'short' ) ) + $good, array( 'title' => 'x' ) ),
			'a key not a string' => array( array( 'auth' => 16 ) + $good, array( 'title' => 'x' ) ),
			'no title'           => array( $good, array( 'body' => 'x' ) ),
		);
	}

	/**
	 * @dataProvider refused
	 *
	 * @param mixed $subscription The subscription.
	 * @param mixed $message      The message.
	 */
	public function test_an_invalid_subscription_or_message_sends_nothing( mixed $subscription, mixed $message ): void {
		do_action( Direct::ACTION, $subscription, $message );
		self::assertSame( 0, Direct::pending() );
		Direct::flush();
		self::assertSame( array(), $this->posted );
	}

	public function test_the_channel_is_closed_with_push_off_or_the_app_not_for_everyone(): void {
		foreach ( array( array( false, Access::EVERYONE ), array( true, Access::TESTERS ), array( true, Access::OFF ) ) as $case ) {
			$this->settings( $case[0], $case[1] );
			self::assertFalse( Direct::available() );
			do_action( Direct::ACTION, self::subscription( 'ana' ), array( 'title' => 'Called' ) );
			self::assertSame( 0, Direct::pending() );
			do_action( Direct::SUBSCRIBER );
			self::assertFalse( wp_script_is( Direct::HANDLE ), 'A page sees the channel is closed.' );
		}
	}

	public function test_a_request_sends_at_most_its_share(): void {
		for ( $i = 0; $i <= Direct::PER_REQUEST; $i++ ) {
			do_action( Direct::ACTION, self::subscription( 'n' . $i ), array( 'title' => 'Called' ) );
		}
		self::assertSame( Direct::PER_REQUEST, Direct::pending() );
		Direct::flush();
		self::assertCount( Direct::PER_REQUEST, $this->posted );
	}

	public function test_the_page_s_action_enqueues_the_script_with_the_key_and_the_worker_while_the_channel_is_open(): void {
		self::assertTrue( Direct::available() );
		self::assertFalse( wp_script_is( Direct::HANDLE, 'registered' ), 'Nothing is loaded until a page asks.' );
		do_action( Direct::SUBSCRIBER );
		self::assertTrue( wp_script_is( Direct::HANDLE ) );
		$before = implode( '', (array) wp_scripts()->get_data( Direct::HANDLE, 'before' ) );
		self::assertStringContainsString( 'window.SitePwaPushTo = ', $before );
		self::assertStringContainsString( Keys::publicKey(), $before );
		self::assertStringContainsString( 'site-pwa', strtolower( (string) wp_scripts()->registered[ Direct::HANDLE ]->src ) );
		self::assertFalse( has_action( 'wp_enqueue_scripts', array( Direct::class, 'script' ) ), 'No other page loads it.' );
	}
}
