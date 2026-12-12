<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\NoticesPage;
use SitePwa\App\Usage;
use SitePwa\Push\Dispatch;
use SitePwa\Push\Ec;
use SitePwa\Push\Keys;
use SitePwa\Push\Notices;
use SitePwa\Push\Subscriptions;
use SitePwa\Push\Types;
use SitePwa\Settings;
use WP_Error;
use WP_UnitTestCase;
use WPDieException;

/**
 * Manual notices (#146): sent by hand to everyone, a role or the testers,
 * now or later, as a kind each person can turn off, within a daily limit,
 * with a record that names the sender and never the recipients.
 *
 * @covers \SitePwa\Push\Notices
 * @covers \SitePwa\Admin\NoticesPage
 * @covers \SitePwa\Settings
 */
final class NoticesTest extends WP_UnitTestCase {

	private int $admin;

	protected function setUp(): void {
		parent::setUp();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
		$this->settings();
	}

	protected function tearDown(): void {
		delete_option( Settings::OPTION );
		delete_option( Keys::OPTION );
		delete_option( Notices::OPTION );
		wp_unschedule_hook( Dispatch::CRON );
		wp_unschedule_hook( Notices::CRON );
		unset( $_POST['title'], $_POST['body'], $_POST['url'], $_POST['audience'], $_POST['at'], $_POST['notice'], $_REQUEST['_wpnonce'], $_GET[ NoticesPage::DONE ] );
		parent::tearDown();
	}

	/**
	 * @param array<string, mixed> $extra More settings.
	 */
	private function settings( array $extra = array() ): void {
		update_option(
			Settings::OPTION,
			array_merge(
				array(
					'access'      => 'everyone',
					'push'        => '1',
					'quiet_hours' => '0', // The clock must not hold these messages (#296).
				),
				$extra
			)
		);
	}

	private function subscriber( string $role = 'subscriber' ): int {
		$user = self::factory()->user->create( array( 'role' => $role ) );
		self::assertTrue( Subscriptions::add( $user, 'https://fcm.googleapis.com/fcm/send/fake-' . $user, Ec::b64url( Ec::generate()['public'] ), Ec::b64url( random_bytes( 16 ) ) ) );
		return $user;
	}

	/**
	 * The queued deliveries.
	 *
	 * @return list<array<int, mixed>>
	 */
	private function queued(): array {
		$found = array();
		foreach ( _get_cron_array() as $hooks ) {
			foreach ( $hooks[ Dispatch::CRON ] ?? array() as $job ) {
				$found[] = $job['args'];
			}
		}
		return $found;
	}

	/**
	 * @param array<string, mixed> $input The notice.
	 * @return array<string, mixed>
	 */
	private function notice( array $input = array() ): array {
		$notice = Notices::create(
			array_merge(
				array(
					'title'    => 'Escola fechada amanhã',
					'body'     => 'Falta de água.',
					'audience' => Notices::ALL,
				),
				$input
			),
			$this->admin
		);
		self::assertIsArray( $notice );
		return $notice;
	}

	public function test_the_capability_comes_with_managing_the_site(): void {
		self::assertTrue( current_user_can( Notices::CAP ) );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		self::assertFalse( user_can( $editor, Notices::CAP ) );
		get_role( 'editor' )->add_cap( Notices::CAP );
		self::assertTrue( user_can( $editor, Notices::CAP ), 'any role can be given it' );
		get_role( 'editor' )->remove_cap( Notices::CAP );
	}

	public function test_a_notice_goes_now_to_everyone_who_uses_the_app(): void {
		$ana = $this->subscriber();
		$bia = self::factory()->user->create();
		update_user_meta( $bia, Usage::META_AT, time() );
		self::factory()->user->create();

		$notice = $this->notice( array( 'url' => home_url( '/avisos/' ) ) );
		self::assertSame( Notices::SENT, $notice['status'] );
		self::assertSame( 2, $notice['count'] );
		$queued = $this->queued();
		self::assertCount( 1, $queued );
		$expected = array( $ana, $bia );
		sort( $expected );
		self::assertSame( $expected, $queued[0][0], 'notifications on, or the installed app opened' );
		self::assertSame( 'Escola fechada amanhã', $queued[0][1]['title'] );
		self::assertSame( home_url( '/avisos/' ), $queued[0][1]['url'] );
		self::assertSame( Notices::TYPE, $queued[0][2] );
	}

	public function test_the_kind_is_declared_and_can_be_turned_off(): void {
		$types = Types::all();
		self::assertArrayHasKey( Notices::TYPE, $types );
		$ana = $this->subscriber();
		Types::set( $ana, Notices::TYPE, false );
		self::assertFalse( Types::wants( $ana, Notices::TYPE ), 'a notice is never forced' );
	}

	public function test_a_role_or_the_testers_narrow_the_audience(): void {
		$this->subscriber();
		$editor = $this->subscriber( 'editor' );
		self::assertSame( array( $editor ), Notices::recipients( Notices::ROLE . 'editor' ) );
		self::assertArrayNotHasKey( Notices::TESTERS, Notices::audiences(), 'testers only while the app is for testers' );

		$this->settings(
			array(
				'access'  => 'testers',
				'testers' => array( $editor ),
			)
		);
		self::assertArrayHasKey( Notices::TESTERS, Notices::audiences() );
		self::assertSame( array( $editor ), Notices::recipients( Notices::TESTERS ) );
	}

	public function test_a_notice_is_refused_with_a_reason(): void {
		$cases = array(
			'site_pwa_notice_title'    => array( 'title' => '' ),
			'site_pwa_notice_url'      => array( 'url' => 'https://example.com/fora' ),
			'site_pwa_notice_audience' => array( 'audience' => 'role:nobody' ),
			'site_pwa_notice_past'     => array( 'at' => time() - DAY_IN_SECONDS ),
		);
		foreach ( $cases as $code => $input ) {
			$result = Notices::create( array_merge( array( 'title' => 'Aviso', 'audience' => Notices::ALL ), $input ), $this->admin );
			self::assertInstanceOf( WP_Error::class, $result );
			self::assertSame( $code, $result->get_error_code() );
		}
		$this->settings( array( 'push' => '0' ) );
		$off = Notices::create( array( 'title' => 'Aviso', 'audience' => Notices::ALL ), $this->admin );
		self::assertInstanceOf( WP_Error::class, $off );
		self::assertSame( 'site_pwa_notice_off', $off->get_error_code() );
		self::assertSame( array(), Notices::all() );
	}

	public function test_the_daily_limit_counts_scheduled_notices_and_not_cancelled_ones(): void {
		$this->settings( array( 'notices_per_day' => 2 ) );
		$this->notice();
		$later = $this->notice( array( 'at' => time() + 60 ) );
		self::assertSame( Notices::SCHEDULED, $later['status'] );
		self::assertSame( 0, Notices::left( time() ) );

		$refused = Notices::create( array( 'title' => 'Mais um', 'audience' => Notices::ALL ), $this->admin );
		self::assertInstanceOf( WP_Error::class, $refused );
		self::assertSame( 'site_pwa_notice_limit', $refused->get_error_code() );

		self::assertTrue( Notices::cancel( $later['id'] ) );
		self::assertSame( 1, Notices::left( time() ) );
		self::assertIsArray( Notices::create( array( 'title' => 'Mais um', 'audience' => Notices::ALL ), $this->admin ) );
	}

	public function test_a_scheduled_notice_waits_goes_out_once_and_can_be_cancelled(): void {
		$this->subscriber();
		$at     = time() + HOUR_IN_SECONDS;
		$notice = $this->notice( array( 'at' => $at ) );
		self::assertSame( $at, wp_next_scheduled( Notices::CRON, array( $notice['id'] ) ) );
		self::assertSame( array(), $this->queued(), 'nothing goes before its time' );

		do_action( Notices::CRON, $notice['id'] );
		self::assertSame( Notices::SENT, Notices::find( $notice['id'] )['status'] ?? null );
		self::assertSame( 1, Notices::find( $notice['id'] )['count'] ?? null, 'the cron event sends it' );
		self::assertSame( 0, Notices::send( $notice['id'] ), 'never twice' );
		self::assertFalse( Notices::cancel( $notice['id'] ), 'a sent notice cannot be cancelled' );

		$other = $this->notice( array( 'at' => $at ) );
		self::assertTrue( Notices::cancel( $other['id'] ) );
		self::assertFalse( wp_next_scheduled( Notices::CRON, array( $other['id'] ) ) );
		self::assertSame( 0, Notices::send( $other['id'] ), 'a cancelled notice never goes' );
	}

	public function test_the_record_keeps_the_last_notices_without_the_recipients(): void {
		for ( $i = 0; $i < Notices::KEEP + 2; $i++ ) {
			update_option(
				Notices::OPTION,
				array_merge(
					array(
						array(
							'id'     => 'fake-' . $i,
							'title'  => 'Aviso ' . $i,
							'at'     => time() - DAY_IN_SECONDS * 2,
							'status' => Notices::SENT,
						),
					),
					(array) get_option( Notices::OPTION, array() )
				)
			);
		}
		update_option( Notices::OPTION, array_merge( array( 'not a notice' ), (array) get_option( Notices::OPTION ) ) );
		$this->notice();
		$all = Notices::all();
		self::assertCount( Notices::KEEP, $all );
		self::assertSame( 'Escola fechada amanhã', $all[0]['title'] );
		self::assertSame( array( 'id', 'title', 'body', 'url', 'audience', 'segments', 'segment_labels', 'at', 'by', 'status', 'count' ), array_keys( $all[0] ) );
		self::assertSame( $this->admin, $all[0]['by'] );
	}

	public function test_the_screen_sends_and_cancels_with_the_capability_and_a_nonce(): void {
		$_POST['title']       = 'Reunião';
		$_POST['audience']    = Notices::ALL;
		$_POST['at']          = wp_date( 'Y-m-d\TH:i', time() + DAY_IN_SECONDS );
		$_REQUEST['_wpnonce'] = wp_create_nonce( NoticesPage::SEND );
		self::assertStringContainsString( NoticesPage::DONE . '=scheduled', NoticesPage::send() );
		$id = Notices::all()[0]['id'];

		$_POST['at'] = 'amanhã';
		self::assertStringContainsString( NoticesPage::DONE . '=invalid', NoticesPage::send() );
		$_POST['at']    = '';
		$_POST['title'] = '';
		self::assertStringContainsString( NoticesPage::DONE . '=title', NoticesPage::send() );

		$_POST['notice']      = $id;
		$_REQUEST['_wpnonce'] = wp_create_nonce( NoticesPage::CANCEL );
		self::assertStringContainsString( NoticesPage::DONE . '=cancelled', NoticesPage::cancel() );
		self::assertStringContainsString( NoticesPage::DONE . '=gone', NoticesPage::cancel() );

		$_GET[ NoticesPage::DONE ] = 'cancelled';
		ob_start();
		NoticesPage::render();
		$html = (string) ob_get_clean();
		self::assertStringContainsString( 'Notice cancelled.', $html );
		self::assertStringContainsString( 'Reunião', $html );
		self::assertStringContainsString( 'Notices left today', $html );

		unset( $_REQUEST['_wpnonce'] );
		try {
			NoticesPage::cancel();
			self::fail( 'no nonce was let through' );
		} catch ( WPDieException $e ) {
			self::assertInstanceOf( WPDieException::class, $e );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		try {
			NoticesPage::send();
			self::fail( 'a user without the capability was let through' );
		} catch ( WPDieException $e ) {
			self::assertStringContainsString( 'not allowed', $e->getMessage() );
		}
		ob_start();
		NoticesPage::render();
		self::assertSame( '', (string) ob_get_clean() );
	}

	public function test_the_daily_limit_setting_is_bounded(): void {
		self::assertSame( Settings::NOTICES_PER_DAY, Settings::sanitize( array( 'notices_per_day' => '' ) )['notices_per_day'] );
		self::assertSame( Settings::NOTICES_PER_DAY_MAX, Settings::sanitize( array( 'notices_per_day' => '999' ) )['notices_per_day'] );
		self::assertSame( Settings::NOTICES_PER_DAY_MIN, Settings::sanitize( array( 'notices_per_day' => '0' ) )['notices_per_day'] );
	}
}
