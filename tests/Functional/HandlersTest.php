<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\App\Handlers;
use SitePwa\App\Manifest;
use SitePwa\App\Routes;
use SitePwa\App\Screens;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * The links and files the installed app opens (#249): the manifest names
 * the screens a plugin chose, and an opened link survives the sign-in.
 *
 * @covers \SitePwa\App\Handlers
 * @covers \SitePwa\App\Manifest
 * @covers \SitePwa\App\Routes
 */
final class HandlersTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		update_option( Settings::OPTION, array( 'access' => 'everyone' ) );
		Screens::reset();
		add_action(
			Screens::ACTION,
			static function ( Screens $screens ): void {
				$screens->add( 'verify', array( 'label' => 'Verify', 'render' => static fn(): string => '<p>verify</p>' ) );
				$screens->add( 'import', array( 'label' => 'Import', 'capability' => 'edit_posts', 'render' => static fn(): string => '<p>import</p>' ) );
				$screens->add( 'outside', array( 'label' => 'Outside', 'url' => '/contact/' ) );
			}
		);
	}

	protected function tearDown(): void {
		remove_all_actions( Screens::ACTION );
		remove_all_filters( Handlers::PROTOCOLS );
		remove_all_filters( Handlers::FILES );
		Screens::reset();
		delete_option( Settings::OPTION );
		set_query_var( Routes::QUERY_VAR, '' );
		set_query_var( Routes::SCREEN_VAR, '' );
		unset( $_GET[ Handlers::LINK ] );
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	public function test_without_handlers_the_manifest_names_none(): void {
		$manifest = Manifest::data();
		self::assertArrayNotHasKey( 'protocol_handlers', $manifest );
		self::assertArrayNotHasKey( 'file_handlers', $manifest );
	}

	public function test_a_valid_protocol_opens_its_screen_with_the_link(): void {
		add_filter(
			Handlers::PROTOCOLS,
			static fn(): array => array(
				'web+FFC'    => 'verify',
				'mailto'     => 'import',
				'web+'       => 'verify',
				'web+ffc2'   => 'verify',
				'http'       => 'verify',
				'javascript' => 'verify',
				'web+other'  => 'outside',
				'web+lost'   => 'missing',
				'web+num'    => 42,
				7            => 'verify',
			)
		);

		self::assertSame( 0, get_current_user_id(), 'the manifest is fetched without cookies' );
		self::assertSame(
			array(
				array(
					'protocol' => 'web+ffc',
					'url'      => home_url( '/app/s/verify/?link=%s' ),
				),
				array(
					'protocol' => 'mailto',
					'url'      => home_url( '/app/s/import/?link=%s' ),
				),
			),
			Manifest::data()['protocol_handlers'] ?? null
		);
	}

	public function test_a_file_handler_keeps_only_valid_types_and_extensions(): void {
		add_filter(
			Handlers::FILES,
			static fn(): array => array(
				'import'  => array(
					'text/CSV'         => array( '.CSV', 'csv', '.c sv', '.csv' ),
					'application/json' => '.json',
					'not a type'       => array( '.x' ),
					'text/plain'       => array( 'txt' ),
					5                  => array( '.y' ),
				),
				'verify'  => array( 'nonsense' => array( '.z' ) ),
				'outside' => array( 'text/plain' => array( '.txt' ) ),
				'missing' => array( 'text/plain' => array( '.txt' ) ),
				'bad'     => 'text/plain',
			)
		);

		self::assertSame(
			array(
				array(
					'action' => home_url( '/app/s/import/' ),
					'accept' => array(
						'text/csv'         => array( '.csv' ),
						'application/json' => array( '.json' ),
					),
				),
			),
			Manifest::data()['file_handlers'] ?? null
		);
	}

	public function test_a_filter_that_answers_something_else_adds_nothing(): void {
		add_filter( Handlers::PROTOCOLS, static fn(): string => 'web+ffc' );
		add_filter( Handlers::FILES, static fn(): string => 'import' );
		self::assertSame( array(), Handlers::protocols() );
		self::assertSame( array(), Handlers::files() );
		self::assertSame( array(), Handlers::carried( 'verify' ) );
	}

	public function test_the_opened_link_is_plain_and_survives_the_sign_in(): void {
		add_filter( Handlers::PROTOCOLS, static fn(): array => array( 'web+ffc' => 'verify' ) );
		$_GET[ Handlers::LINK ] = 'web+ffc:<b>abc</b>?x=1&y=2';

		self::assertSame( array( Handlers::LINK => 'web+ffc:abc?x=1&y=2' ), Handlers::carried( 'verify' ) );

		set_query_var( Routes::QUERY_VAR, 'screen' );
		set_query_var( Routes::SCREEN_VAR, 'verify' );
		$response = Routes::response( 'screen' );
		self::assertSame( 302, $response['status'] ?? 0 );
		$back = rawurldecode( (string) $response['headers']['Location'] );
		$query = array();
		wp_parse_str( (string) wp_parse_url( substr( $back, (int) strpos( $back, home_url( '/app/s/verify/' ) ) ), PHP_URL_QUERY ), $query );
		self::assertSame( 'web+ffc:abc?x=1&y=2', $query[ Handlers::LINK ] ?? null, 'the opened link comes back whole' );
	}

	public function test_another_screen_carries_no_link_and_a_long_one_is_cut(): void {
		add_filter( Handlers::PROTOCOLS, static fn(): array => array( 'web+ffc' => 'verify' ) );
		$_GET[ Handlers::LINK ] = 'web+ffc:' . str_repeat( 'a', Handlers::MAX );
		self::assertSame( Handlers::MAX, mb_strlen( Handlers::carried( 'verify' )[ Handlers::LINK ] ) );
		self::assertSame( array(), Handlers::carried( 'import' ) );

		$_GET[ Handlers::LINK ] = array( 'x' );
		self::assertSame( array(), Handlers::carried( 'verify' ) );

		set_query_var( Routes::QUERY_VAR, 'screen' );
		set_query_var( Routes::SCREEN_VAR, 'import' );
		$response = Routes::response( 'screen' );
		self::assertStringNotContainsString( 'link=', rawurldecode( (string) $response['headers']['Location'] ) );
	}
}
