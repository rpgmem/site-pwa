<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\PushTest as AdminPushTest;
use SitePwa\Admin\SettingsPage;
use SitePwa\App\Access;
use SitePwa\App\Frame;
use SitePwa\App\Routes;
use SitePwa\App\ServiceWorker;
use SitePwa\Push\Dispatch;
use SitePwa\Push\Ec;
use SitePwa\Push\Encryption;
use SitePwa\Push\Keys;
use SitePwa\Push\Subscriptions;
use SitePwa\Push\Types;
use SitePwa\Settings;
use WP_REST_Request;
use WP_UnitTestCase;
use WPDieException;

/**
 * Push notifications in the app (#117): subscriptions per account and
 * device, the kinds a consumer declares and each person's choice, the
 * `site_pwa_push` action through cron, the REST routes the Preferences card
 * uses, the settings switch and test, and the privacy tools.
 *
 * @covers \SitePwa\Push\Subscriptions
 * @covers \SitePwa\Push\Types
 * @covers \SitePwa\Push\Dispatch
 * @covers \SitePwa\Push\Rest
 * @covers \SitePwa\Admin\PushTest
 * @covers \SitePwa\Admin\SettingsPage
 * @covers \SitePwa\App\ServiceWorker
 * @covers \SitePwa\App\Frame
 * @covers \SitePwa\Settings
 */
final class PushTest extends WP_UnitTestCase {

	private const FCM = 'https://fcm.googleapis.com/fcm/send/fake-';

	/**
	 * The posts the fake push service received.
	 *
	 * @var list<array{url: string, body: string, urgency: string}>
	 */
	private array $posted = array();

	/**
	 * What the fake push service answers.
	 */
	private int $answer = 201;

	protected function setUp(): void {
		parent::setUp();
		$this->settings( true );
		wp_set_current_user( 0 );
		do_action( 'rest_api_init' );
		$this->posted = array();
		$this->answer = 201;
		add_filter(
			'pre_http_request',
			function ( $pre, array $args, string $url ) {
				$this->posted[] = array(
					'url'     => $url,
					'body'    => (string) $args['body'],
					'urgency' => (string) ( $args['headers']['Urgency'] ?? '' ),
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
	}

	protected function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'site_pwa_push_types' );
		set_query_var( Routes::QUERY_VAR, '' );
		unset( $_GET[ AdminPushTest::DONE ], $_REQUEST['_wpnonce'] );
		delete_option( Settings::OPTION );
		delete_option( Keys::OPTION );
		wp_clear_scheduled_hook( Dispatch::CRON );
		Dispatch::flush();
		parent::tearDown();
	}

	private function settings( bool $push, string $access = Access::EVERYONE ): void {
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
	 * A browser's subscription keys.
	 *
	 * @return array{p256dh: string, auth: string}
	 */
	private static function keys(): array {
		return array(
			'p256dh' => Ec::b64url( Ec::generate()['public'] ),
			'auth'   => Ec::b64url( random_bytes( 16 ) ),
		);
	}

	private function subscribe( int $user, string $name ): void {
		$keys = self::keys();
		self::assertTrue( Subscriptions::add( $user, self::FCM . $name, $keys['p256dh'], $keys['auth'] ) );
	}

	private function types(): void {
		add_filter(
			'site_pwa_push_types',
			static fn(): array => array(
				'calls'  => array(
					'label'       => 'Recruitment calls',
					'description' => 'When you are called.',
				),
				'news'   => array(
					'label'   => 'News',
					'default' => false,
				),
				'broken' => array( 'description' => 'no label' ),
			)
		);
	}

	public function test_push_is_off_until_turned_on_and_needs_the_app(): void {
		self::assertFalse( Settings::defaults()['push'] );
		self::assertTrue( Dispatch::enabled() );
		$this->settings( false );
		self::assertFalse( Dispatch::enabled() );
		update_option( Settings::OPTION, array( 'access' => Access::OFF, 'push' => '1' ) );
		self::assertFalse( Dispatch::enabled(), 'not while the app is off' );
	}

	public function test_a_subscription_is_kept_per_device_and_moves_with_the_endpoint(): void {
		$ana  = self::factory()->user->create();
		$bia  = self::factory()->user->create();
		$keys = self::keys();

		self::assertFalse( Subscriptions::add( $ana, 'https://evil.example.org/x', $keys['p256dh'], $keys['auth'] ), 'not a push service' );
		self::assertFalse( Subscriptions::add( $ana, self::FCM . 'a', 'short', $keys['auth'] ) );
		self::assertFalse( Subscriptions::add( $ana, self::FCM . 'a', $keys['p256dh'], 'short' ) );
		self::assertFalse( Subscriptions::add( 0, self::FCM . 'a', $keys['p256dh'], $keys['auth'] ) );

		$this->subscribe( $ana, 'phone' );
		$this->subscribe( $ana, 'laptop' );
		$this->subscribe( $ana, 'phone' );
		self::assertSame( array( self::FCM . 'laptop', self::FCM . 'phone' ), array_column( Subscriptions::all( $ana ), 'endpoint' ), 'one entry per device, the renewed one last' );

		$this->subscribe( $bia, 'phone' );
		self::assertSame( array( self::FCM . 'laptop' ), array_column( Subscriptions::all( $ana ), 'endpoint' ), 'a phone that signs in as someone else leaves the first account' );
		self::assertSame( 2, Subscriptions::accounts() );

		self::assertTrue( Subscriptions::remove( $ana, self::FCM . 'laptop' ) );
		self::assertFalse( Subscriptions::remove( $ana, self::FCM . 'laptop' ) );
		self::assertSame( '', get_user_meta( $ana, Subscriptions::META, true ), 'the last one takes the meta with it' );

		for ( $i = 0; $i < Subscriptions::MAX + 2; $i++ ) {
			$this->subscribe( $ana, 'device-' . $i );
		}
		self::assertCount( Subscriptions::MAX, Subscriptions::all( $ana ) );
		self::assertSame( self::FCM . 'device-2', Subscriptions::all( $ana )[0]['endpoint'], 'the oldest went first' );

		update_user_meta( $ana, Subscriptions::META, array( 'junk', array( 'endpoint' => 'x' ) ) );
		self::assertSame( array(), Subscriptions::all( $ana ) );
	}

	public function test_kinds_are_declared_by_consumers_and_chosen_by_each_person(): void {
		$this->types();
		$user = self::factory()->user->create();

		self::assertSame( array( 'calls', 'news' ), array_keys( Types::all() ), 'a kind without a label is dropped' );
		self::assertTrue( Types::wants( $user, 'calls' ) );
		self::assertFalse( Types::wants( $user, 'news' ), 'off by default when the consumer says so' );
		self::assertTrue( Types::wants( $user, '' ), 'a test has no kind' );
		self::assertTrue( Types::wants( $user, 'undeclared' ) );

		self::assertTrue( Types::set( $user, 'calls', false ) );
		self::assertTrue( Types::set( $user, 'news', true ) );
		self::assertFalse( Types::wants( $user, 'calls' ) );
		self::assertTrue( Types::wants( $user, 'news' ) );
		self::assertFalse( Types::set( $user, 'undeclared', false ) );
		self::assertFalse( Types::set( 0, 'calls', false ) );
	}

	public function test_a_message_is_made_plain_short_and_same_site(): void {
		self::assertNull( Dispatch::message( 'text' ) );
		self::assertNull( Dispatch::message( array( 'body' => 'no title' ) ) );
		$message = Dispatch::message(
			array(
				'title' => '<b>' . str_repeat( 'T', 100 ) . '</b>',
				'body'  => str_repeat( 'b', 300 ),
				'url'   => 'https://elsewhere.example.com/phish',
				'tag'   => 'Call 7!',
			)
		);
		self::assertNotNull( $message );
		self::assertSame( Dispatch::TITLE_MAX, mb_strlen( $message['title'] ) );
		self::assertStringNotContainsString( '<b>', $message['title'] );
		self::assertSame( Dispatch::BODY_MAX, mb_strlen( $message['body'] ) );
		self::assertSame( Routes::url( 'home' ), $message['url'], 'another site becomes the app\'s home' );
		self::assertSame( 'call7', $message['tag'] );
		self::assertSame( home_url( '/app/s/calls/' ), Dispatch::message( array( 'title' => 'x', 'url' => '/app/s/calls/' ) )['url'] ?? '' );
	}

	public function test_a_message_carries_a_picture_from_this_site_only(): void {
		$here = Dispatch::message( array( 'title' => 'x', 'image' => '/wp-content/uploads/a.jpg' ) );
		self::assertSame( home_url( '/wp-content/uploads/a.jpg' ), $here['image'] ?? '' );
		foreach ( array( 'https://cdn.example.com/a.jpg', '//evil.example.com/a.jpg', 'javascript:alert(1)', 42, '' ) as $image ) {
			self::assertArrayNotHasKey( 'image', (array) Dispatch::message( array( 'title' => 'x', 'image' => $image ) ), 'dropped, never sent: ' . wp_json_encode( $image ) );
		}
		self::assertArrayNotHasKey( 'image', (array) Dispatch::message( array( 'title' => 'x' ) ) );
	}

	public function test_a_message_carries_up_to_two_buttons_with_a_plain_title_and_a_same_site_url(): void {
		$sent = Dispatch::message(
			array(
				'title'   => 'x',
				'actions' => array(
					array( 'title' => '<b>Confirm</b>', 'url' => '/app/s/calls/?confirm=1' ),
					'not an action',
					array( 'title' => 'Elsewhere', 'url' => 'https://evil.example.com/' ),
					array( 'title' => '', 'url' => '/app/' ),
					array( 'title' => array( 'x' ), 'url' => '/app/' ),
					array( 'title' => str_repeat( 'a', 60 ), 'url' => '/app/news/' ),
					array( 'title' => 'Third', 'url' => '/app/' ),
				),
			)
		);

		self::assertSame(
			array(
				array( 'title' => 'Confirm', 'url' => home_url( '/app/s/calls/?confirm=1' ) ),
				array( 'title' => str_repeat( 'a', Dispatch::ACTION_TITLE_MAX ), 'url' => home_url( '/app/news/' ) ),
			),
			$sent['actions'] ?? null,
			'the first two valid ones, plain and cut'
		);
		$payload = json_decode( Dispatch::payload( $sent ), true );
		self::assertSame( $sent['actions'], $payload['actions'] ?? null, 'the device receives them' );
		self::assertArrayNotHasKey( 'actions', json_decode( Dispatch::payload( (array) Dispatch::message( array( 'title' => 'x' ) ) ), true ) );
		self::assertSame( $sent['actions'], Dispatch::message( $sent )['actions'] ?? null, 'the cron, which cleans the message again, keeps them' );
		self::assertArrayNotHasKey( 'actions', (array) Dispatch::message( array( 'title' => 'x', 'actions' => 'nope' ) ) );
		self::assertArrayNotHasKey( 'actions', (array) Dispatch::message( array( 'title' => 'x', 'actions' => array( array( 'title' => 'Off', 'url' => '//evil.example.com/' ) ) ) ), 'no valid button, no key, the message still goes' );
	}

	public function test_a_message_also_travels_as_a_declarative_push_message(): void {
		$sent = (array) Dispatch::message(
			array(
				'title'   => 'Call',
				'body'    => 'Open the app.',
				'url'     => '/app/s/calls/',
				'tag'     => 'call',
				'image'   => '/p.jpg',
				'badge'   => 3,
				'actions' => array( array( 'title' => 'Confirm', 'url' => '/app/s/calls/?confirm=1' ) ),
			)
		);
		$payload = json_decode( Dispatch::payload( $sent, 'https://x.test/o' ), true );

		self::assertSame( 'Call', $payload['title'], 'the worker\'s fields stay for every other browser' );
		self::assertSame( home_url( '/app/s/calls/' ), $payload['url'] );
		self::assertSame( 8030, $payload['web_push'] );
		self::assertTrue( $payload['mutable'], 'the worker stays in charge where it runs' );
		self::assertSame(
			array(
				'title'     => 'Call',
				'body'      => 'Open the app.',
				'navigate'  => home_url( '/app/s/calls/' ),
				'icon'      => $payload['icon'],
				'tag'       => 'call',
				'image'     => home_url( '/p.jpg' ),
				'app_badge' => '3',
				'actions'   => array(
					array(
						'action'   => 'a0',
						'title'    => 'Confirm',
						'navigate' => home_url( '/app/s/calls/?confirm=1' ),
					),
				),
				'data'      => array(
					'badge' => 3,
					'open'  => 'https://x.test/o',
				),
			),
			$payload['notification']
		);

		$plain = json_decode( Dispatch::payload( (array) Dispatch::message( array( 'title' => 'x' ) ) ), true )['notification'];
		self::assertSame( array( 'title', 'body', 'navigate', 'icon' ), array_keys( $plain ), 'no tag, picture, count, buttons or data when the message has none' );

		$long  = (array) Dispatch::message(
			array(
				'title'   => str_repeat( '€', Dispatch::TITLE_MAX ),
				'body'    => str_repeat( '€', Dispatch::BODY_MAX ),
				'url'     => '/app/s/' . str_repeat( 'a', 600 ) . '/',
				'actions' => array( array( 'title' => 'x', 'url' => '/app/' . str_repeat( 'b', 600 ) ) ),
			)
		);
		$alone = Dispatch::payload( $long );
		self::assertLessThanOrEqual( Encryption::MAX_PAYLOAD, strlen( $alone ) );
		self::assertArrayNotHasKey( 'web_push', json_decode( $alone, true ), 'two shapes that do not fit leave the worker\'s alone' );
	}

	public function test_the_action_queues_and_the_cron_delivers_to_those_who_want_it(): void {
		$this->types();
		$ana = self::factory()->user->create();
		$bia = self::factory()->user->create();
		$this->subscribe( $ana, 'ana' );
		$this->subscribe( $bia, 'bia' );
		Types::set( $bia, 'calls', false );

		do_action( Dispatch::ACTION, array( $ana, $bia, 0, $ana ), array( 'title' => 'New call', 'url' => '/app/' ), 'calls' );
		self::assertSame( array(), $this->posted, 'nothing is sent while the caller waits' );
		$crons = _get_cron_array();
		$found = array();
		foreach ( $crons as $hooks ) {
			foreach ( $hooks[ Dispatch::CRON ] ?? array() as $job ) {
				$found[] = $job['args'];
			}
		}
		self::assertCount( 1, $found );
		self::assertSame( array( $ana, $bia ), $found[0][0], 'ids are cleaned and unique' );
		self::assertSame( 'calls', $found[0][2] );

		Dispatch::run( ...$found[0] );
		self::assertSame( array( self::FCM . 'ana' ), array_column( $this->posted, 'url' ), 'Bia turned calls off' );

		self::assertFalse( Dispatch::queue( array(), array( 'title' => 'x' ) ) );
		self::assertFalse( Dispatch::queue( $ana, array() ) );
		$this->settings( false );
		self::assertFalse( Dispatch::queue( $ana, array( 'title' => 'x' ) ), 'push off' );
		$this->posted = array();
		Dispatch::run( array( $ana ), array( 'title' => 'x' ), '' );
		self::assertSame( array(), $this->posted, 'a queued message is not sent once push is off' );
	}

	public function test_an_urgent_message_for_a_few_accounts_skips_the_queue_and_goes_at_the_end_of_the_request(): void {
		$this->types();
		$ana = self::factory()->user->create();
		$bia = self::factory()->user->create();
		$this->subscribe( $ana, 'ana' );
		$this->subscribe( $bia, 'bia' );
		Types::set( $bia, 'calls', false );

		do_action( Dispatch::ACTION, array( $ana, $bia ), array( 'title' => 'Your ticket was called', 'url' => '/app/', 'urgent' => true ), 'calls' );
		do_action( Dispatch::ACTION, $ana, array( 'title' => 'Second call', 'urgent' => true ), 'calls' );
		self::assertSame( array(), $this->posted, 'nothing is sent while the caller waits' );
		self::assertSame( array(), self::cronArgs(), 'no cron event' );
		self::assertSame( 2, Dispatch::pending() );
		self::assertSame( PHP_INT_MAX, has_action( 'shutdown', array( Dispatch::class, 'flush' ) ), 'one shutdown callback, last' );

		Dispatch::flush(); // What the shutdown hook runs; the whole hook would close PHPUnit's output buffer.
		self::assertSame( array( self::FCM . 'ana', self::FCM . 'ana' ), array_column( $this->posted, 'url' ), 'Bia turned calls off' );
		self::assertSame( array( 'high', 'high' ), array_column( $this->posted, 'urgency' ) );
		self::assertSame( 0, Dispatch::pending() );
		self::assertFalse( has_action( 'shutdown', array( Dispatch::class, 'flush' ) ) );
		self::assertCount( 2, \SitePwa\Push\Inbox::all( $ana ), 'kept in the account\'s list like any other' );

		$this->posted = array();
		Dispatch::flush(); // What the shutdown hook runs; the whole hook would close PHPUnit's output buffer.
		self::assertSame( array(), $this->posted, 'sent once' );
	}

	public function test_urgent_is_dropped_for_a_broadcast_and_for_anything_but_true(): void {
		$ids = array();
		for ( $i = 0; $i <= Dispatch::URGENT_MAX; $i++ ) {
			$ids[] = self::factory()->user->create();
		}
		self::assertTrue( Dispatch::queue( $ids, array( 'title' => 'To everyone', 'urgent' => true ) ) );
		self::assertSame( 0, Dispatch::pending(), 'too many accounts for the end of a request' );
		$args = self::cronArgs();
		self::assertCount( 1, $args );
		self::assertArrayNotHasKey( 'urgent', $args[0][1], 'a queued broadcast is not urgent' );

		self::assertArrayNotHasKey( 'urgent', (array) Dispatch::message( array( 'title' => 'x', 'urgent' => 'yes' ) ) );
		self::assertArrayNotHasKey( 'urgent', (array) Dispatch::message( array( 'title' => 'x', 'urgent' => 1 ) ) );
		self::assertTrue( Dispatch::message( array( 'title' => 'x', 'urgent' => true ) )['urgent'] ?? false );
		self::assertStringNotContainsString( 'urgent', Dispatch::payload( (array) Dispatch::message( array( 'title' => 'x', 'urgent' => true ) ) ), 'the device never sees the mark' );

		$ana = self::factory()->user->create();
		$this->subscribe( $ana, 'ana' );
		Dispatch::deliver( $ana, Dispatch::test() );
		self::assertSame( 'normal', $this->posted[0]['urgency'] ?? '', 'an ordinary message keeps the normal urgency' );

		$this->settings( false );
		self::assertFalse( Dispatch::queue( $ana, array( 'title' => 'x', 'urgent' => true ) ), 'push off' );
		self::assertSame( 0, Dispatch::pending() );
	}

	/**
	 * The arguments of every queued delivery.
	 *
	 * @return list<array<int, mixed>>
	 */
	private static function cronArgs(): array {
		$found = array();
		foreach ( _get_cron_array() as $hooks ) {
			foreach ( $hooks[ Dispatch::CRON ] ?? array() as $job ) {
				$found[] = $job['args'];
			}
		}
		return $found;
	}

	public function test_delivery_prunes_a_gone_device_and_skips_who_the_app_is_not_for(): void {
		$ana = self::factory()->user->create();
		$this->subscribe( $ana, 'one' );
		$this->subscribe( $ana, 'two' );
		$message = Dispatch::test();

		self::assertSame( 2, Dispatch::deliver( $ana, $message ) );
		$this->answer = 410;
		self::assertSame( 0, Dispatch::deliver( $ana, $message ) );
		self::assertSame( array(), Subscriptions::all( $ana ), 'both devices were gone' );

		$this->subscribe( $ana, 'three' );
		$this->answer = 500;
		self::assertSame( 0, Dispatch::deliver( $ana, $message ) );
		self::assertCount( 1, Subscriptions::all( $ana ), 'a server error keeps the device' );

		$this->answer = 201;
		$this->settings( true, Access::TESTERS );
		$this->posted = array();
		self::assertSame( 0, Dispatch::deliver( $ana, $message ), 'not a tester' );
		self::assertSame( array(), $this->posted );
		self::assertSame( 0, Dispatch::deliver( 999999, $message ), 'no such account' );
	}

	public function test_the_rest_routes_act_on_the_signed_in_account_only(): void {
		$this->types();
		$keys    = self::keys();
		$request = static function ( string $method, string $path, array $params = array() ): \WP_REST_Response {
			$request = new WP_REST_Request( $method, '/site-pwa/v1/push/' . $path );
			foreach ( $params as $key => $value ) {
				$request->set_param( $key, $value );
			}
			return rest_get_server()->dispatch( $request );
		};
		$subscription = array(
			'endpoint' => self::FCM . 'rest',
			'keys'     => $keys,
		);

		self::assertSame( 401, $request( 'POST', 'subscription', $subscription )->get_status() );
		self::assertSame( 401, $request( 'POST', 'test' )->get_status() );

		$user = self::factory()->user->create();
		wp_set_current_user( $user );
		self::assertSame( array( 'subscribed' => true ), $request( 'POST', 'subscription', $subscription )->get_data() );
		self::assertSame( 400, $request( 'POST', 'subscription', array( 'endpoint' => 'https://evil.example.org/x' ) + $subscription )->get_status() );
		self::assertSame( array( 'sent' => 1 ), $request( 'POST', 'test' )->get_data() );
		self::assertSame( array( 'saved' => true ), $request( 'POST', 'types', array( 'type' => 'calls', 'on' => false ) )->get_data() );
		self::assertFalse( Types::wants( $user, 'calls' ) );
		self::assertSame( 400, $request( 'POST', 'types', array( 'type' => 'nope', 'on' => true ) )->get_status() );
		self::assertSame( array( 'removed' => true ), $request( 'DELETE', 'subscription', array( 'endpoint' => self::FCM . 'rest' ) )->get_data() );

		$this->settings( false );
		self::assertSame( 403, $request( 'POST', 'subscription', $subscription )->get_status(), 'push off' );
		self::assertSame( 200, $request( 'DELETE', 'subscription', array( 'endpoint' => 'x' ) )->get_status(), 'turning off always works' );
	}

	public function test_preferences_offer_the_card_and_the_kinds_only_with_push_on(): void {
		$this->types();
		wp_set_current_user( self::factory()->user->create() );
		set_query_var( Routes::QUERY_VAR, 'preferences' );

		$html = Frame::render( 'preferences' );
		self::assertStringContainsString( 'data-site-pwa-push', $html );
		self::assertStringContainsString( 'data-key="' . Keys::publicKey() . '"', $html );
		self::assertStringContainsString( 'data-rest="' . esc_url( rest_url( 'site-pwa/v1/push/' ) ) . '"', $html );
		self::assertStringContainsString( 'Recruitment calls', $html );
		self::assertMatchesRegularExpression( '/data-push-type="calls"\s+checked/', $html );
		self::assertDoesNotMatchRegularExpression( '/data-push-type="news"\s+checked/', $html );
		self::assertStringContainsString( 'Emails keep arriving either way.', $html );
		self::assertStringContainsString( '<h3 class="site-pwa-pref-block" id="site-pwa-pref-push">App notifications</h3>', $html );
		self::assertStringContainsString( '<section class="site-pwa-section" aria-labelledby="site-pwa-pref-notifications">', $html, 'with push on, the section shows by itself' );
		self::assertLessThan( strpos( $html, 'data-site-pwa-notify-switch' ), strpos( $html, 'data-site-pwa-push' ), 'the app notifications come before the screens switch (#299)' );

		$this->settings( false );
		self::assertStringNotContainsString( 'data-site-pwa-push', Frame::render( 'preferences' ) );
	}

	public function test_the_home_screen_prints_the_invite_hidden_only_with_push_on(): void {
		wp_set_current_user( self::factory()->user->create() );
		set_query_var( Routes::QUERY_VAR, 'home' );

		$html = Frame::render( 'home' );
		self::assertMatchesRegularExpression( '/<section class="site-pwa-card site-pwa-push-invite" data-site-pwa-push-invite [^>]*hidden>/', $html );
		self::assertStringContainsString( 'data-key="' . Keys::publicKey() . '"', $html );
		self::assertStringContainsString( 'Receive notices on this phone?', $html );
		Frame::enqueue();
		self::assertTrue( wp_script_is( 'site-pwa-push', 'enqueued' ) );

		$this->settings( false );
		wp_dequeue_script( 'site-pwa-push' );
		self::assertStringNotContainsString( 'data-site-pwa-push-invite', Frame::render( 'home' ) );
		Frame::enqueue();
		self::assertFalse( wp_script_is( 'site-pwa-push', 'enqueued' ) );
	}

	public function test_the_worker_carries_the_fallback_title_and_icon(): void {
		$config = ServiceWorker::config();
		self::assertSame( 'Viva', $config['name'] );
		self::assertNotSame( '', $config['icon'] );
	}

	public function test_the_settings_switch_and_the_administrator_s_test(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		SettingsPage::render();
		$html = (string) ob_get_clean();
		self::assertMatchesRegularExpression( '/name="site_pwa_settings\[push\]" value="1"\s+checked/', $html );
		self::assertStringContainsString( 'action=' . AdminPushTest::ACTION, $html );

		$_GET[ AdminPushTest::DONE ] = '0';
		ob_start();
		SettingsPage::render();
		self::assertStringContainsString( 'No device received the test.', (string) ob_get_clean() );
		$_GET[ AdminPushTest::DONE ] = '3';
		ob_start();
		SettingsPage::render();
		self::assertStringContainsString( 'The test went to 3 devices.', (string) ob_get_clean() );

		$this->subscribe( get_current_user_id(), 'admin' );
		$_REQUEST['_wpnonce'] = wp_create_nonce( AdminPushTest::ACTION );
		self::assertStringContainsString( AdminPushTest::DONE . '=1', AdminPushTest::run() );

		unset( $_REQUEST['_wpnonce'] );
		try {
			AdminPushTest::run();
			self::fail( 'no nonce was let through' );
		} catch ( WPDieException $e ) {
			self::assertInstanceOf( WPDieException::class, $e );
		}
		wp_set_current_user( self::factory()->user->create() );
		try {
			AdminPushTest::run();
			self::fail( 'a non-administrator was let through' );
		} catch ( WPDieException $e ) {
			self::assertStringContainsString( 'not allowed', $e->getMessage() );
		}
	}

	public function test_devices_and_choices_are_exported_and_erased(): void {
		$this->types();
		$user = self::factory()->user->create( array( 'user_email' => 'ana@example.org' ) );
		$this->subscribe( $user, 'ana' );
		Types::set( $user, 'calls', false );

		self::assertArrayHasKey( 'site-pwa-push', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		self::assertArrayHasKey( 'site-pwa-push', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );
		$export = Subscriptions::export( 'ana@example.org' );
		self::assertSame( 'fcm.googleapis.com', $export['data'][0]['data'][1]['value'] ?? '' );
		self::assertStringNotContainsString( 'fake-ana', (string) wp_json_encode( $export ), 'the device address is not copied out' );

		self::assertTrue( Subscriptions::erase( 'ana@example.org' )['items_removed'] );
		self::assertSame( array(), Subscriptions::all( $user ) );
		self::assertSame( '', get_user_meta( $user, Types::META, true ) );
		self::assertFalse( Subscriptions::erase( 'ana@example.org' )['items_removed'] );
		self::assertSame( array(), Subscriptions::export( 'nobody@example.org' )['data'] );
	}
}
