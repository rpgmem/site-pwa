<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\App\Badge;
use SitePwa\App\IconGround;
use SitePwa\App\Manifest;
use SitePwa\App\ShortcutIcons;
use SitePwa\App\Routes;
use SitePwa\App\Screens;
use SitePwa\Push\Dispatch;
use SitePwa\Settings;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * The installed app's icon (#141): the shortcuts a long press offers and
 * the count plugins put on it.
 *
 * @covers \SitePwa\App\Manifest
 * @covers \SitePwa\App\Badge
 * @covers \SitePwa\Push\Dispatch
 */
final class BadgeShortcutsTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		// The shortcuts' pictures (#311) are ShortcutIconsTest's subject; none
		// here, whatever an earlier test drew.
		foreach ( (array) glob( IconGround::folder()['path'] . '/' . ShortcutIcons::PREFIX . '*' ) as $file ) {
			unlink( (string) $file );
		}
		update_option( Settings::OPTION, array( 'access' => 'everyone', 'push' => '1', 'quiet_hours' => '0' ) );
		Screens::reset();
		do_action( 'rest_api_init' );
	}

	protected function tearDown(): void {
		remove_all_actions( Screens::ACTION );
		remove_all_filters( Badge::FILTER );
		Screens::reset();
		delete_option( Settings::OPTION );
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	private function screens(): void {
		add_action(
			Screens::ACTION,
			static function ( Screens $screens ): void {
				$render = static fn(): string => '<p>x</p>';
				$screens->add( 'calls', array( 'label' => 'Calls', 'place' => 'nav', 'position' => 2, 'render' => $render ) );
				$screens->add( 'bookings', array( 'label' => 'Bookings', 'place' => 'nav', 'position' => 1, 'render' => $render ) );
				$screens->add( 'staff', array( 'label' => 'Staff', 'place' => 'nav', 'capability' => 'edit_posts', 'render' => $render ) );
				$screens->add( 'terms', array( 'label' => 'Terms', 'place' => 'nav', 'render' => $render, 'required' => static fn(): bool => true ) );
				$screens->add( 'help', array( 'label' => 'Help', 'render' => $render ) );
				$screens->add( 'outside', array( 'label' => 'Outside', 'place' => 'nav', 'url' => '/contact/' ) );
				$screens->add( 'forms', array( 'label' => 'Forms', 'place' => 'nav', 'position' => 3, 'render' => $render ) );
				$screens->add( 'more-one', array( 'label' => 'Later', 'place' => 'nav', 'position' => 9, 'render' => $render ) );
			}
		);
	}

	public function test_the_shortcuts_are_the_screens_anyone_signed_in_may_open_then_news(): void {
		$this->screens();
		$shortcuts = Manifest::data()['shortcuts'];
		self::assertSame( array( 'Bookings', 'Calls', 'Forms', 'Later' ), array_column( $shortcuts, 'name' ), 'by position, at most four' );
		self::assertSame( home_url( '/app/s/bookings/' ), $shortcuts[0]['url'] );
		self::assertSame( 'Bookings', $shortcuts[0]['short_name'] );
		foreach ( $shortcuts as $shortcut ) {
			self::assertStringStartsWith( Routes::url( 'home' ), $shortcut['url'], 'inside the app\'s scope' );
		}
	}

	public function test_without_screens_the_shortcut_is_news(): void {
		self::assertSame(
			array(
				array(
					'name'       => 'News',
					'short_name' => 'News',
					'url'        => Routes::url( 'news' ),
				),
			),
			Manifest::shortcuts()
		);
	}

	public function test_the_badge_is_the_sum_of_the_consumers_counts(): void {
		$user = new \WP_User( self::factory()->user->create() );
		self::assertSame( 0, Badge::count( $user ) );

		add_filter(
			Badge::FILTER,
			static function ( array $counts, \WP_User $who, int $api ) use ( $user ): array {
				self::assertSame( $user->ID, $who->ID );
				self::assertSame( Badge::API_VERSION, $api );
				$counts['calls']    = 2;
				$counts['bookings'] = 3;
				$counts['broken']   = '4';
				$counts['negative'] = -5;
				return $counts;
			},
			10,
			3
		);
		self::assertSame( 5, Badge::count( $user ) );
		self::assertSame( 0, Badge::count( new \WP_User( 0 ) ), 'no one signed in' );

		add_filter( Badge::FILTER, static fn(): array => array( 'many' => 5000 ), 20 );
		self::assertSame( Badge::MAX, Badge::count( $user ) );
		add_filter( Badge::FILTER, static fn() => 'nonsense', 30 );
		self::assertSame( 0, Badge::count( $user ) );
	}

	public function test_the_route_answers_the_signed_in_account_only(): void {
		add_filter( Badge::FILTER, static fn( array $counts, \WP_User $user ): array => array( 'mine' => $user->ID > 0 ? 7 : 0 ), 10, 2 );
		$request = new WP_REST_Request( 'GET', '/site-pwa/v1/badge' );
		self::assertSame( 401, rest_get_server()->dispatch( $request )->get_status() );

		wp_set_current_user( self::factory()->user->create() );
		$response = rest_get_server()->dispatch( $request );
		self::assertSame( 200, $response->get_status() );
		self::assertSame( array( 'count' => 7 ), $response->get_data() );
		self::assertSame( 'no-store', $response->get_headers()['Cache-Control'] );

		update_option( Settings::OPTION, array( 'access' => 'off' ) );
		self::assertSame( 403, rest_get_server()->dispatch( $request )->get_status(), 'not while the app is not for this account' );
	}

	public function test_a_push_may_carry_the_new_count(): void {
		self::assertSame( 4, Dispatch::message( array( 'title' => 'x', 'badge' => 4 ) )['badge'] ?? null );
		self::assertSame( 0, Dispatch::message( array( 'title' => 'x', 'badge' => 0 ) )['badge'] ?? null );
		self::assertSame( Badge::MAX, Dispatch::message( array( 'title' => 'x', 'badge' => 5000 ) )['badge'] ?? null );
		self::assertArrayNotHasKey( 'badge', (array) Dispatch::message( array( 'title' => 'x', 'badge' => '4' ) ) );
		self::assertArrayNotHasKey( 'badge', (array) Dispatch::message( array( 'title' => 'x', 'badge' => -1 ) ) );
		self::assertArrayNotHasKey( 'badge', (array) Dispatch::message( array( 'title' => 'x' ) ) );
	}

	public function test_the_frame_hands_the_script_its_route_and_nonce(): void {
		$tag = \SitePwa\App\Frame::scriptTag( '<script src="badge.js"></script>', Badge::HANDLE );
		self::assertStringContainsString( 'data-url="' . esc_url( rest_url( 'site-pwa/v1/badge' ) ) . '"', $tag );
		self::assertStringContainsString( 'data-nonce="', $tag );
	}
}
