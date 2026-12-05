<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\App\Manifest;
use SitePwa\App\Routes;
use SitePwa\App\Screens;
use SitePwa\App\ShareTarget;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * What other apps share (#247): the manifest's `share_target` names the
 * screen a plugin chose, and what was shared survives the sign-in.
 *
 * @covers \SitePwa\App\ShareTarget
 * @covers \SitePwa\App\Manifest
 * @covers \SitePwa\App\Routes
 */
final class ShareTargetTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		update_option( Settings::OPTION, array( 'access' => 'everyone' ) );
		Screens::reset();
		add_action(
			Screens::ACTION,
			static function ( Screens $screens ): void {
				$screens->add( 'notes', array( 'label' => 'Notes', 'render' => static fn(): string => '<p>notes</p>' ) );
				$screens->add( 'staff', array( 'label' => 'Staff', 'capability' => 'edit_posts', 'render' => static fn(): string => '<p>staff</p>' ) );
				$screens->add( 'outside', array( 'label' => 'Outside', 'url' => '/contact/' ) );
			}
		);
	}

	protected function tearDown(): void {
		remove_all_actions( Screens::ACTION );
		remove_all_filters( ShareTarget::FILTER );
		Screens::reset();
		delete_option( Settings::OPTION );
		set_query_var( Routes::QUERY_VAR, '' );
		set_query_var( Routes::SCREEN_VAR, '' );
		foreach ( ShareTarget::PARAMS as $param ) {
			unset( $_GET[ $param ] );
		}
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	public function test_without_a_receiving_screen_the_app_is_not_in_the_share_sheet(): void {
		self::assertSame( '', ShareTarget::screen() );
		self::assertArrayNotHasKey( 'share_target', Manifest::data() );
	}

	public function test_the_named_screen_receives_by_get_whoever_fetches_the_manifest(): void {
		add_filter( ShareTarget::FILTER, static fn(): string => 'staff' );

		self::assertSame( 0, get_current_user_id(), 'the manifest is fetched without cookies' );
		self::assertSame(
			array(
				'action'  => home_url( '/app/s/staff/' ),
				'method'  => 'GET',
				'enctype' => 'application/x-www-form-urlencoded',
				'params'  => array(
					'title' => 'title',
					'text'  => 'text',
					'url'   => 'url',
				),
			),
			Manifest::data()['share_target'] ?? null
		);
	}

	public function test_only_a_registered_screen_with_a_page_receives(): void {
		foreach ( array( 'outside', 'missing', '', 42, array( 'notes' ) ) as $answer ) {
			remove_all_filters( ShareTarget::FILTER );
			add_filter( ShareTarget::FILTER, static fn() => $answer );
			self::assertSame( '', ShareTarget::screen(), (string) wp_json_encode( $answer ) );
			self::assertNull( ShareTarget::manifest() );
		}
	}

	public function test_what_was_shared_is_plain_and_survives_the_sign_in(): void {
		add_filter( ShareTarget::FILTER, static fn(): string => 'notes' );
		$_GET['title'] = '<b>Article</b>';
		$_GET['text']  = "Read this\nnow & later";
		$_GET['url']   = 'https://example.com/a?b=1&c=2';

		self::assertSame(
			array(
				'title' => 'Article',
				'text'  => "Read this\nnow & later",
				'url'   => 'https://example.com/a?b=1&c=2',
			),
			ShareTarget::shared()
		);

		set_query_var( Routes::QUERY_VAR, 'screen' );
		set_query_var( Routes::SCREEN_VAR, 'notes' );
		$response = Routes::response( 'screen' );
		self::assertSame( 302, $response['status'] ?? 0 );
		$back = rawurldecode( (string) $response['headers']['Location'] );
		self::assertStringContainsString( '/app/s/notes/?', $back );
		$query = array();
		wp_parse_str( (string) wp_parse_url( substr( $back, (int) strpos( $back, home_url( '/app/s/notes/' ) ) ), PHP_URL_QUERY ), $query );
		self::assertSame( 'https://example.com/a?b=1&c=2', $query['url'] ?? null, 'the shared link comes back whole' );
		self::assertSame( 'Article', $query['title'] ?? null );
	}

	public function test_another_screen_carries_nothing_shared_and_a_long_value_is_cut(): void {
		add_filter( ShareTarget::FILTER, static fn(): string => 'staff' );
		$_GET['text'] = str_repeat( 'a', ShareTarget::MAX + 10 );
		self::assertSame( ShareTarget::MAX, mb_strlen( ShareTarget::shared()['text'] ) );
		$_GET['title'] = array( 'x' );
		self::assertArrayNotHasKey( 'title', ShareTarget::shared() );

		set_query_var( Routes::QUERY_VAR, 'screen' );
		set_query_var( Routes::SCREEN_VAR, 'notes' );
		$response = Routes::response( 'screen' );
		self::assertStringNotContainsString( 'text=', rawurldecode( (string) $response['headers']['Location'] ) );
	}
}
