<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\NoticesPage;
use SitePwa\Push\Dispatch;
use SitePwa\Push\Ec;
use SitePwa\Push\Keys;
use SitePwa\Push\Notices;
use SitePwa\Push\Subscriptions;
use SitePwa\Settings;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Segments other plugins offer to App notice (#172): a source answers with
 * user ids, and a notice reaches "Send to" AND any chosen segment.
 *
 * @covers \SitePwa\Push\Notices
 * @covers \SitePwa\Admin\NoticesPage
 */
final class NoticeSegmentsTest extends WP_UnitTestCase {

	private int $admin;

	/**
	 * Members of the fake source's groups.
	 *
	 * @var array<string, list<int>>
	 */
	private array $groups = array();

	protected function setUp(): void {
		parent::setUp();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
		update_option(
			Settings::OPTION,
			array(
				'access' => 'everyone',
				'push'   => '1',
			)
		);
	}

	protected function tearDown(): void {
		remove_all_filters( Notices::SEGMENTS );
		delete_option( Settings::OPTION );
		delete_option( Keys::OPTION );
		delete_option( Notices::OPTION );
		wp_unschedule_hook( Dispatch::CRON );
		wp_unschedule_hook( Notices::CRON );
		unset( $_POST['title'], $_POST['audience'], $_POST['segments'], $_POST['at'], $_REQUEST['_wpnonce'] );
		parent::tearDown();
	}

	private function user( string $role = 'subscriber' ): int {
		$user = self::factory()->user->create( array( 'role' => $role ) );
		self::assertTrue( Subscriptions::add( $user, 'https://fcm.googleapis.com/fcm/send/fake-' . $user, Ec::b64url( Ec::generate()['public'] ), Ec::b64url( random_bytes( 16 ) ) ) );
		return $user;
	}

	/**
	 * Offer the fake source, as Free Form Certificate offers its audiences.
	 */
	private function offer(): void {
		add_filter(
			Notices::SEGMENTS,
			function ( $sources ) {
				$sources['ffc_audiences'] = array(
					'label'   => 'Audiences',
					'options' => array(
						12 => 'Teachers',
						15 => 'Principals',
						18 => 'Teachers › Primary',
					),
					'users'   => function ( array $ids ): array {
						$found = array();
						foreach ( $ids as $id ) {
							$found = array_merge( $found, $this->groups[ $id ] ?? array() );
						}
						return $found;
					},
				);
				return $sources;
			}
		);
	}

	public function test_without_a_source_nothing_changes(): void {
		$ana = $this->user();
		self::assertSame( array(), Notices::sources() );
		self::assertSame( array( $ana ), Notices::recipients( Notices::ALL ) );
		ob_start();
		NoticesPage::render();
		$html = (string) ob_get_clean();
		self::assertStringNotContainsString( 'Only these groups', $html );
		self::assertStringContainsString( 'data-site-pwa-notice-count', $html );
	}

	public function test_a_malformed_source_is_left_out(): void {
		$this->offer();
		add_filter(
			Notices::SEGMENTS,
			static function ( $sources ) {
				$sources['Bad Id']    = array(
					'label'   => 'x',
					'options' => array( 1 => 'a' ),
					'users'   => '__return_empty_array',
				);
				$sources['no_label']  = array(
					'options' => array( 1 => 'a' ),
					'users'   => '__return_empty_array',
				);
				$sources['no_users']  = array(
					'label'   => 'x',
					'options' => array( 1 => 'a' ),
					'users'   => 'not_a_function_anywhere',
				);
				$sources['no_option'] = array(
					'label'   => 'x',
					'options' => array( 1 => '' ),
					'users'   => '__return_empty_array',
				);
				$sources[7]           = 'nonsense';
				return $sources;
			}
		);
		self::assertSame( array( 'ffc_audiences' ), array_keys( Notices::sources() ) );
		self::assertSame(
			array(
				'ffc_audiences:12' => 'Audiences: Teachers',
				'ffc_audiences:15' => 'Audiences: Principals',
				'ffc_audiences:18' => 'Audiences: Teachers › Primary',
			),
			Notices::segments()
		);
		self::assertSame( 'site_pwa_notice_segments', Notices::SEGMENTS, 'the filter name is the contract' );
	}

	public function test_send_to_and_any_chosen_segment(): void {
		$this->offer();
		$teacher   = $this->user();
		$principal = $this->user();
		$editor    = $this->user( 'editor' );
		$no_app    = self::factory()->user->create();
		$this->groups = array(
			'12' => array( $teacher, $editor, $no_app ),
			'15' => array( $principal, $teacher ),
		);

		self::assertSame( array( $teacher, $editor ), Notices::recipients( Notices::ALL, array( 'ffc_audiences:12' ) ), 'only people who use the app' );
		self::assertSame( array( $editor ), Notices::recipients( Notices::ROLE . 'editor', array( 'ffc_audiences:12' ) ), 'Send to AND the group' );
		self::assertSame( array( $teacher, $principal, $editor ), Notices::recipients( Notices::ALL, array( 'ffc_audiences:12', 'ffc_audiences:15' ) ), 'groups add up, with no one twice' );
		self::assertSame( array(), Notices::recipients( Notices::ALL, array( 'ffc_audiences:18' ) ), 'an empty group reaches nobody' );
		self::assertSame( array(), Notices::recipients( Notices::ALL, array( 'gone_source:1' ) ), 'a source that is gone reaches nobody, never everybody' );

		add_filter(
			Notices::SEGMENTS,
			static function ( $sources ) {
				$sources['broken'] = array(
					'label'   => 'Broken',
					'options' => array( 1 => 'a' ),
					'users'   => static function (): array {
						throw new \RuntimeException( 'fake failure' );
					},
				);
				return $sources;
			}
		);
		self::assertSame( array( $teacher, $principal ), Notices::recipients( Notices::ALL, array( 'broken:1', 'ffc_audiences:15' ) ), 'a failing source adds nobody' );
	}

	public function test_a_notice_keeps_the_groups_names_and_resolves_them_when_it_goes_out(): void {
		$this->offer();
		$teacher      = $this->user();
		$later        = $this->user();
		$this->groups = array( '12' => array( $teacher ) );

		$refused = Notices::create(
			array(
				'title'    => 'Reunião',
				'audience' => Notices::ALL,
				'segments' => array( 'ffc_audiences:99' ),
			),
			$this->admin
		);
		self::assertWPError( $refused );
		self::assertSame( 'site_pwa_notice_segment', $refused->get_error_code() );

		$now = Notices::create(
			array(
				'title'    => 'Reunião',
				'audience' => Notices::ALL,
				'segments' => array( 'ffc_audiences:12', 'ffc_audiences:12' ),
			),
			$this->admin
		);
		self::assertIsArray( $now );
		self::assertSame( 1, $now['count'] );
		self::assertSame( array( 'ffc_audiences:12' ), $now['segments'] );
		self::assertSame( array( 'Audiences: Teachers' ), $now['segment_labels'] );

		$scheduled = Notices::create(
			array(
				'title'    => 'Amanhã',
				'audience' => Notices::ALL,
				'segments' => array( 'ffc_audiences:12' ),
				'at'       => time() + HOUR_IN_SECONDS,
			),
			$this->admin
		);
		self::assertIsArray( $scheduled );
		$this->groups = array( '12' => array( $teacher, $later ) );
		self::assertSame( 2, Notices::send( $scheduled['id'] ), 'the members as they are when it goes out' );

		remove_all_filters( Notices::SEGMENTS );
		ob_start();
		NoticesPage::render();
		$html = (string) ob_get_clean();
		self::assertStringContainsString( 'Audiences: Teachers', $html, 'the record keeps the name after the source is gone' );
		self::assertStringNotContainsString( (string) get_userdata( $teacher )->user_login, $html );
	}

	public function test_the_count_route_needs_the_capability_and_matches_a_send(): void {
		$this->offer();
		$teacher      = $this->user();
		$this->user();
		$this->groups = array( '12' => array( $teacher ) );
		do_action( 'rest_api_init' );

		$request = new WP_REST_Request( 'GET', '/site-pwa/v1/notices/count' );
		$request->set_query_params(
			array(
				'audience' => Notices::ALL,
				'segments' => array( 'ffc_audiences:12', 'ffc_audiences:404' ),
			)
		);
		$response = rest_do_request( $request );
		self::assertSame( 200, $response->get_status() );
		self::assertSame( array( 'count' => 1 ), $response->get_data(), 'an unknown group is not counted as everyone' );

		$request->set_query_params( array( 'audience' => Notices::ALL ) );
		self::assertSame( array( 'count' => 2 ), rest_do_request( $request )->get_data() );

		$request->set_query_params( array( 'audience' => 'role:nobody' ) );
		self::assertSame( 400, rest_do_request( $request )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$request->set_query_params( array( 'audience' => Notices::ALL ) );
		self::assertSame( 403, rest_do_request( $request )->get_status() );
	}

	public function test_the_screen_offers_the_groups_and_sends_with_them(): void {
		$this->offer();
		$teacher      = $this->user();
		$this->user();
		$this->groups = array( '15' => array( $teacher ) );

		ob_start();
		NoticesPage::render();
		$html = (string) ob_get_clean();
		self::assertStringContainsString( 'Only these groups', $html );
		self::assertStringContainsString( '<legend>Audiences</legend>', $html );
		self::assertStringContainsString( 'name="segments[]" value="ffc_audiences:15"', $html );
		self::assertStringContainsString( 'Teachers › Primary', $html );
		self::assertStringContainsString( 'data-url="' . esc_url( rest_url( 'site-pwa/v1/notices/count' ) ) . '"', $html );

		$_POST['title']       = 'Reunião';
		$_POST['audience']    = Notices::ALL;
		$_POST['segments']    = array( 'ffc_audiences:15' );
		$_REQUEST['_wpnonce'] = wp_create_nonce( NoticesPage::SEND );
		self::assertStringContainsString( NoticesPage::DONE . '=sent', NoticesPage::send() );
		self::assertSame( 1, Notices::all()[0]['count'] );

		$_POST['segments'] = array( 'ffc_audiences:404' );
		self::assertStringContainsString( NoticesPage::DONE . '=segment', NoticesPage::send() );

		set_current_screen( 'tools_page_' . NoticesPage::SLUG );
		NoticesPage::enqueue( 'tools_page_' . NoticesPage::SLUG );
		self::assertTrue( wp_script_is( NoticesPage::SCRIPT, 'enqueued' ) );
	}
}
