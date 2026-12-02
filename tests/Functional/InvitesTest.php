<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\InvitesPanel;
use SitePwa\Admin\SettingsPage;
use SitePwa\App\Access;
use SitePwa\App\Invites;
use SitePwa\App\Routes;
use SitePwa\Settings;
use WP_UnitTestCase;
use WPDieException;

/**
 * Invite links to the testers-only app (#106): an invite never lets anyone in
 * by itself; a signed-in account that opens an active one joins the test, and
 * anything else is the unknown address every other app page answers.
 *
 * @covers \SitePwa\App\Invites
 * @covers \SitePwa\App\Access
 * @covers \SitePwa\App\Routes
 * @covers \SitePwa\App\Pages
 * @covers \SitePwa\Admin\InvitesPanel
 * @covers \SitePwa\Admin\SettingsPage
 * @covers \SitePwa\Settings
 */
final class InvitesTest extends WP_UnitTestCase {

	/**
	 * A signed-in account that is not a tester.
	 */
	private int $person = 0;

	protected function setUp(): void {
		parent::setUp();
		$this->person = self::factory()->user->create( array( 'display_name' => 'Carla Dias' ) );
		$this->settings( true );
		wp_set_current_user( 0 );
		unset( $_GET[ Invites::QUERY ], $_GET[ InvitesPanel::DONE ] );
	}

	protected function tearDown(): void {
		unset( $_GET[ Invites::QUERY ], $_GET[ InvitesPanel::DONE ], $_POST['label'], $_POST['days'], $_POST['max'], $_POST['token'], $_POST['_wpnonce'], $_REQUEST['_wpnonce'] );
		remove_all_filters( 'wp_redirect' );
		set_query_var( Routes::QUERY_VAR, '' );
		delete_option( Settings::OPTION );
		delete_option( Invites::OPTION );
		parent::tearDown();
	}

	private function settings( bool $invites, string $access = Access::TESTERS ): void {
		update_option(
			Settings::OPTION,
			array(
				'access'  => $access,
				'invites' => $invites ? '1' : '0',
				'name'    => 'Escola Viva',
			)
		);
	}

	/**
	 * Ask the install route with this token.
	 *
	 * @return array{status: int, headers: array<string, string>, body: string}|null
	 */
	private function open( string $token ): ?array {
		$_GET[ Invites::QUERY ] = $token;
		set_query_var( Routes::QUERY_VAR, 'install' );
		return Routes::response( 'install' );
	}

	public function test_an_invite_is_created_with_its_limits_and_kept_out_of_autoload(): void {
		$invite = Invites::create( '<b>Pilot</b> group', 30, 9999 );

		self::assertMatchesRegularExpression( '/^[a-f0-9]{32}$/', $invite['token'] );
		self::assertSame( 'Pilot group', $invite['label'] );
		self::assertSame( Invites::MAX_USES, $invite['max'] );
		self::assertEqualsWithDelta( time() + 30 * DAY_IN_SECONDS, $invite['expires'], 5 );
		self::assertSame( Invites::ACTIVE, Invites::state( $invite ) );
		self::assertEqualsWithDelta( 7 * DAY_IN_SECONDS, Invites::create( '', 3, 0 )['expires'] - time(), 5, 'an unknown lifetime is a week' );
		self::assertSame( 1, Invites::all()[0]['max'], 'at least one use; newest first' );
		self::assertSame( 'Invite', Invites::all()[0]['label'] );
		self::assertNotSame( $invite['token'], Invites::all()[0]['token'] );

		global $wpdb;
		self::assertSame( 'off', $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Invites::OPTION ) ) );
		self::assertSame( Invites::url( $invite ), Routes::url( 'install' ) . '?invite=' . $invite['token'] );
		self::assertFalse( Settings::defaults()['invites'], 'invite links are off until allowed' );
	}

	public function test_a_stored_list_is_read_in_its_types(): void {
		update_option(
			Invites::OPTION,
			array(
				'junk',
				array( 'token' => 'not-hex' ),
				array(
					'token'   => str_repeat( 'a', 32 ),
					'label'   => 'Old',
					'max'     => '0',
					'users'   => array( '5' => '100', '0' => '1' ),
					'revoked' => '1',
				),
			)
		);
		$all = Invites::all();
		self::assertCount( 1, $all );
		self::assertSame( array( 5 => 100 ), $all[0]['users'] );
		self::assertSame( 1, $all[0]['max'] );
		self::assertSame( Invites::REVOKED, Invites::state( $all[0] ) );
		self::assertNull( Invites::find( '' ) );
		self::assertNull( Invites::find( str_repeat( 'b', 32 ) ) );
	}

	public function test_a_visitor_with_an_active_invite_is_asked_to_sign_in(): void {
		$invite   = Invites::create( 'Pilot', 7, 2 );
		$response = $this->open( $invite['token'] );

		self::assertNotNull( $response );
		self::assertSame( 200, $response['status'] );
		self::assertSame( 'private, no-store', $response['headers']['Cache-Control'] );
		self::assertStringContainsString( 'You were invited to test the app', $response['body'] );
		self::assertStringContainsString( esc_url( wp_login_url( Invites::url( $invite ) ) ), $response['body'] );
		self::assertStringNotContainsString( 'rel="manifest"', $response['body'], 'nothing offers to install before the sign-in' );
		self::assertSame( array(), Invites::find( $invite['token'] )['users'] ?? null, 'opening the link counts no use' );
	}

	public function test_a_signed_in_account_joins_once_and_counts_one_use(): void {
		$invite = Invites::create( 'Pilot', 7, 1 );
		wp_set_current_user( $this->person );
		self::assertFalse( Access::allows() );

		$response = $this->open( $invite['token'] );
		self::assertSame( 302, $response['status'] ?? 0 );
		self::assertSame( Routes::url( 'install' ), $response['headers']['Location'] );
		self::assertTrue( Access::allows(), 'the account is a tester now' );
		self::assertNotContains( $this->person, Settings::get()['testers'], 'kept on the invite, so saving the settings cannot drop it' );
		self::assertSame( Invites::USED, Invites::state( (array) Invites::find( $invite['token'] ) ) );

		self::assertTrue( Invites::redeem( $invite['token'], $this->person ), 'joining again counts nothing' );
		self::assertCount( 1, (array) Invites::find( $invite['token'] )['users'] );

		$late = self::factory()->user->create();
		wp_set_current_user( $late );
		self::assertNull( $this->open( $invite['token'] ), 'a used-up invite is an unknown address' );
		self::assertFalse( Invites::redeem( $invite['token'], $late ) );
		self::assertFalse( Invites::redeem( $invite['token'], 0 ) );
		self::assertFalse( Invites::redeem( str_repeat( 'c', 32 ), $late ) );
	}

	public function test_revoking_ends_the_access_it_gave_and_expiry_only_stops_joining(): void {
		$invite = Invites::create( 'Pilot', 1, 5 );
		Invites::redeem( $invite['token'], $this->person );
		$person = get_userdata( $this->person );
		self::assertInstanceOf( \WP_User::class, $person );

		$stored               = get_option( Invites::OPTION );
		$stored[0]['expires'] = time() - 1;
		update_option( Invites::OPTION, $stored, false );
		self::assertSame( Invites::EXPIRED, Invites::state( Invites::all()[0] ) );
		self::assertTrue( Access::isTester( $person ), 'expiry stops new people, not those who joined' );
		wp_set_current_user( self::factory()->user->create() );
		self::assertNull( $this->open( $invite['token'] ) );

		self::assertTrue( Invites::revoke( $invite['token'] ) );
		self::assertFalse( Invites::revoke( $invite['token'] ), 'once' );
		self::assertFalse( Access::isTester( $person ) );
		self::assertFalse( Invites::redeem( $invite['token'], $this->person ) );
	}

	public function test_anything_but_an_active_allowed_invite_is_the_unknown_address(): void {
		$invite = Invites::create( 'Pilot', 7, 5 );

		self::assertNull( $this->open( 'nonsense' ), 'not a token' );
		self::assertNull( $this->open( str_repeat( 'd', 32 ) ), 'no such invite' );

		$this->settings( false );
		self::assertNull( $this->open( $invite['token'] ), 'invite links switched off' );

		$this->settings( true, Access::EVERYONE );
		self::assertFalse( Invites::enabled(), 'only in testers-only mode' );
		self::assertSame( 200, $this->open( $invite['token'] )['status'] ?? 0, 'the app is open anyway' );
		self::assertArrayNotHasKey( 'Location', (array) ( $this->open( $invite['token'] )['headers'] ?? array() ) );
	}

	public function test_the_screen_lists_invites_with_their_state_and_links(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$active  = Invites::create( 'Pilot', 7, 3 );
		$revoked = Invites::create( 'Old group', 7, 3 );
		Invites::redeem( $active['token'], $this->person );
		Invites::revoke( $revoked['token'] );
		$_GET[ InvitesPanel::DONE ] = 'created';

		ob_start();
		SettingsPage::render();
		$html = (string) ob_get_clean();

		self::assertStringContainsString( '<div class="site-pwa-settings-panel" id="site-pwa-panel-invites" data-site-pwa-panel="invites">', $html, 'its own tab, outside the settings form' );
		self::assertStringContainsString( '<div id="site-pwa-invites" class="site-pwa-invites">', $html );
		self::assertStringNotContainsString( 'notice-info inline"><p>Invite links work only', $html );
		self::assertStringContainsString( 'Invite created.', $html );
		self::assertStringNotContainsString( 'Invite links are switched off', $html );
		self::assertMatchesRegularExpression( '/name="site_pwa_settings\[invites\]" value="1"\s+checked/', $html );
		self::assertStringContainsString( 'value="' . InvitesPanel::CREATE . '"', $html );
		self::assertStringContainsString( 'value="' . esc_url( Invites::url( $active ) ) . '"', $html );
		self::assertStringNotContainsString( esc_url( Invites::url( $revoked ) ), $html, 'a revoked link is not offered' );
		self::assertStringContainsString( '<span class="site-pwa-pill site-pwa-pill-revoked">Revoked</span>', $html );
		self::assertStringContainsString( '1 of 3', $html );
		self::assertStringContainsString( 'Carla Dias', $html );
		self::assertStringContainsString( 'value="' . wp_create_nonce( InvitesPanel::NONCE ) . '"', $html );
		self::assertSame( 'Used up', InvitesPanel::stateLabel( Invites::USED ) );
		self::assertSame( 'Expired', InvitesPanel::stateLabel( Invites::EXPIRED ) );
		self::assertSame( '30 days', InvitesPanel::daysLabel( 30 ) );
		self::assertSame( '7 days', InvitesPanel::daysLabel( 3 ), 'an unknown lifetime reads as the default' );
		self::assertStringContainsString( '<option value="7"  selected=\'selected\'>', $html );

		delete_option( Invites::OPTION );
		$this->settings( false, Access::EVERYONE );
		ob_start();
		SettingsPage::render();
		$html = (string) ob_get_clean();
		self::assertStringContainsString( 'notice-info inline"><p>Invite links work only while the app is for testers only', $html );
		self::assertStringContainsString( 'No invites yet.', $html );

		$this->settings( false );
		ob_start();
		SettingsPage::render();
		self::assertStringContainsString( 'Invite links are switched off', (string) ob_get_clean() );
		self::assertStringContainsString( 'tab=invites', InvitesPanel::screenUrl( 'created' ), 'a create or revoke comes back to its tab' );
	}

	public function test_creating_and_revoking_need_the_capability_and_the_nonce(): void {
		add_filter(
			'wp_redirect',
			static function ( string $location ): string {
				throw new \RuntimeException( $location );
			}
		);

		wp_set_current_user( $this->person );
		try {
			InvitesPanel::create();
			self::fail( 'a non-administrator was let through' );
		} catch ( WPDieException $e ) {
			self::assertSame( array(), Invites::all() );
		}

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST['label'] = 'Pilot';
		try {
			InvitesPanel::create();
			self::fail( 'no nonce was let through' );
		} catch ( WPDieException $e ) {
			self::assertSame( array(), Invites::all() );
		}

		$_POST['_wpnonce']    = wp_create_nonce( InvitesPanel::NONCE );
		$_REQUEST['_wpnonce'] = $_POST['_wpnonce'];
		$_POST['days']        = '30';
		$_POST['max']         = '4';
		try {
			InvitesPanel::create();
			self::fail( 'no redirect' );
		} catch ( \RuntimeException $e ) {
			self::assertSame( InvitesPanel::screenUrl( 'created' ), $e->getMessage() );
		}
		$invite = Invites::all()[0];
		self::assertSame( 'Pilot', $invite['label'] );
		self::assertSame( 4, $invite['max'] );

		$_POST['token'] = $invite['token'];
		try {
			InvitesPanel::revoke();
			self::fail( 'no redirect' );
		} catch ( \RuntimeException $e ) {
			self::assertSame( InvitesPanel::screenUrl( 'revoked' ), $e->getMessage() );
		}
		self::assertSame( Invites::REVOKED, Invites::state( Invites::all()[0] ) );

		try {
			InvitesPanel::revoke();
			self::fail( 'no redirect' );
		} catch ( \RuntimeException $e ) {
			self::assertStringContainsString( 'site_pwa_invite=missing', $e->getMessage() );
		}
	}

	public function test_the_actions_are_registered_for_signed_in_users_only(): void {
		InvitesPanel::register();
		self::assertNotFalse( has_action( 'admin_post_' . InvitesPanel::CREATE, array( InvitesPanel::class, 'create' ) ) );
		self::assertNotFalse( has_action( 'admin_post_' . InvitesPanel::REVOKE, array( InvitesPanel::class, 'revoke' ) ) );
		self::assertFalse( has_action( 'admin_post_nopriv_' . InvitesPanel::CREATE ) );
	}
}
