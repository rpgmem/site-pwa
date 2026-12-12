<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\App\Access;
use SitePwa\App\Frame;
use SitePwa\App\Routes;
use SitePwa\Push\Dispatch;
use SitePwa\Push\Inbox;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * More → Notifications (#145): what was sent to an account is kept at
 * delivery, at most 30, newest first; opening the screen marks it read; the
 * privacy tools and uninstall reach it.
 *
 * @covers \SitePwa\Push\Inbox
 * @covers \SitePwa\Push\Dispatch
 * @covers \SitePwa\App\Frame
 * @covers \SitePwa\App\Routes
 */
final class InboxTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		$this->settings( true );
		add_filter( 'pre_http_request', static fn() => array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => 201, 'message' => '' ), 'cookies' => array() ) );
	}

	protected function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'site_pwa_push_types' );
		set_query_var( Routes::QUERY_VAR, '' );
		delete_option( Settings::OPTION );
		parent::tearDown();
	}

	private function settings( bool $push, string $access = Access::EVERYONE ): void {
		update_option(
			Settings::OPTION,
			array(
				'access'      => $access,
				'push'        => $push ? '1' : '0',
				'quiet_hours' => '0', // The clock must not hold these messages (#296).
			)
		);
	}

	/**
	 * A message as the cron receives it.
	 *
	 * @return array<string, string>
	 */
	private static function message( string $title ): array {
		return array(
			'title' => $title,
			'body'  => 'Open the app to answer it.',
			'url'   => home_url( '/app/s/calls/' ),
		);
	}

	public function test_delivery_keeps_the_notice_for_those_it_reaches_even_without_a_device(): void {
		$wants   = self::factory()->user->create();
		$opted   = self::factory()->user->create();
		$outside = self::factory()->user->create();
		add_filter( 'site_pwa_push_types', static fn(): array => array( 'calls' => array( 'label' => 'Calls' ) ) );
		update_user_meta( $opted, 'site_pwa_push_types', array( 'calls' => false ) );

		Dispatch::run( array( $wants, $opted ), self::message( 'New call' ), 'calls' );
		$this->settings( true, Access::TESTERS );
		Dispatch::run( array( $outside ), self::message( 'Not for you' ), 'calls' );

		$kept = Inbox::all( $wants );
		self::assertCount( 1, $kept );
		self::assertSame( 'New call', $kept[0]['title'] );
		self::assertSame( 'Open the app to answer it.', $kept[0]['body'] );
		self::assertSame( home_url( '/app/s/calls/' ), $kept[0]['url'] );
		self::assertSame( 'calls', $kept[0]['type'] );
		self::assertSame( array(), Inbox::all( $opted ), 'a kind turned off is not kept' );
		self::assertSame( array(), Inbox::all( $outside ), 'the app is not there for this account' );
	}

	public function test_the_test_message_is_not_kept_and_push_off_keeps_nothing(): void {
		$user = self::factory()->user->create();
		Dispatch::deliver( $user, Dispatch::test() );
		$this->settings( false );
		Dispatch::run( array( $user ), self::message( 'Off' ) );
		self::assertSame( array(), Inbox::all( $user ) );
	}

	public function test_at_most_thirty_newest_first_and_a_broken_entry_is_left_out(): void {
		$user = self::factory()->user->create();
		for ( $i = 1; $i <= Inbox::MAX + 2; $i++ ) {
			Inbox::add( $user, self::message( 'Notice ' . $i ) );
		}
		$all = Inbox::all( $user );
		self::assertCount( Inbox::MAX, $all );
		self::assertSame( 'Notice 32', $all[0]['title'] );
		self::assertSame( 'Notice 3', $all[ Inbox::MAX - 1 ]['title'] );

		update_user_meta( $user, Inbox::META, array( 'x', array( 'title' => '' ), array( 'title' => 'Kept', 'at' => 5 ) ) );
		self::assertSame( array( array( 'title' => 'Kept', 'body' => '', 'url' => '', 'type' => '', 'at' => 5 ) ), Inbox::all( $user ) );
	}

	public function test_opening_the_screen_marks_the_notices_read(): void {
		$user = self::factory()->user->create();
		wp_set_current_user( $user );
		update_user_meta( $user, Inbox::META, array( array( 'title' => 'New call', 'body' => 'Answer it.', 'url' => home_url( '/app/s/calls/' ), 'type' => '', 'at' => time() - 60 ) ) );
		update_user_meta( $user, Inbox::SEEN, time() - 3600 );
		self::assertSame( 1, Inbox::unread( $user ) );

		set_query_var( Routes::QUERY_VAR, 'more' );
		$more = Frame::render( 'more' );
		self::assertStringContainsString( 'href="' . esc_url( Routes::url( 'notifications' ) ) . '"', $more );
		self::assertMatchesRegularExpression( '/What the app sent you.*?<span class="site-pwa-badge-text">1<\/span>/s', $more );

		set_query_var( Routes::QUERY_VAR, 'notifications' );
		$html = Frame::render( 'notifications' );
		self::assertStringContainsString( '<li class="site-pwa-inbox-unread">', $html );
		self::assertStringContainsString( 'New call', $html );
		self::assertStringContainsString( 'Answer it.', $html );
		self::assertSame( 0, Inbox::unread( $user ) );
		self::assertStringNotContainsString( 'site-pwa-inbox-unread', Frame::render( 'notifications' ) );
		self::assertSame( Routes::url( 'home' ), Frame::back( 'notifications' ) );

		delete_user_meta( $user, Inbox::META );
		self::assertStringContainsString( 'No notifications yet.', Frame::render( 'notifications' ) );

		$this->settings( false );
		set_query_var( Routes::QUERY_VAR, 'more' );
		self::assertStringNotContainsString( 'What the app sent you', Frame::render( 'more' ) );
	}

	public function test_export_and_erasure(): void {
		$user  = self::factory()->user->create( array( 'user_email' => 'fake-inbox@example.org' ) );
		$other = self::factory()->user->create();
		Inbox::add( $user, self::message( 'New call' ) );
		Inbox::add( $other, self::message( 'Someone else' ) );
		Inbox::open( $user );

		self::assertArrayHasKey( 'site-pwa-inbox', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		self::assertArrayHasKey( 'site-pwa-inbox', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );
		$export = Inbox::export( 'fake-inbox@example.org' );
		self::assertCount( 1, $export['data'] );
		self::assertSame( 'New call', $export['data'][0]['data'][1]['value'] );
		self::assertSame( array(), Inbox::export( 'fake-nobody@example.org' )['data'] );

		self::assertTrue( Inbox::erase( 'fake-inbox@example.org' )['items_removed'] );
		self::assertSame( array(), Inbox::all( $user ) );
		self::assertSame( '', get_user_meta( $user, Inbox::SEEN, true ) );
		self::assertFalse( Inbox::erase( 'fake-inbox@example.org' )['items_removed'] );
		self::assertCount( 1, Inbox::all( $other ) );
	}

	public function test_the_device_receives_the_image(): void {
		$message = Dispatch::message( self::message( 'Picture' ) + array( 'image' => home_url( '/wp-content/uploads/a.jpg' ) ) );
		self::assertNotNull( $message );
		$data = json_decode( Dispatch::payload( $message ), true );
		self::assertSame( home_url( '/wp-content/uploads/a.jpg' ), $data['image'] );
		self::assertArrayNotHasKey( 'image', json_decode( Dispatch::payload( (array) Dispatch::message( self::message( 'Plain' ) ) ), true ) );
	}
}
