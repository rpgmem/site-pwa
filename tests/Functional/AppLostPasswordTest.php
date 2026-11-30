<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\App\AppLostPassword;
use SitePwa\App\Login;
use SitePwa\App\Routes;
use SitePwa\Settings;
use WP_Error;
use WP_UnitTestCase;

/**
 * The app's own request for a reset link at /app/lost-password/ (#99): drawn
 * inside the app's scope, asking WordPress through retrieve_password(), never
 * saying whether an account exists, and stepping aside for WordPress's form
 * where another plugin extends it. Choosing the new password stays
 * WordPress's; its confirmation leads back to the app.
 *
 * @covers \SitePwa\App\AppLostPassword
 * @covers \SitePwa\App\Login
 * @covers \SitePwa\App\Pages
 */
final class AppLostPasswordTest extends WP_UnitTestCase {

	/**
	 * The person whose password is reset.
	 */
	private int $user = 0;

	protected function setUp(): void {
		parent::setUp();
		update_option( Settings::OPTION, array( 'enabled' => true, 'name' => 'Escola Viva' ) );
		$this->user = self::factory()->user->create(
			array(
				'user_login' => 'maria',
				'user_email' => 'maria@example.org',
			)
		);
		reset_phpmailer_instance();
		wp_set_current_user( 0 );
	}

	protected function tearDown(): void {
		unset( $_SERVER['REQUEST_METHOD'] );
		$_POST    = array();
		$_REQUEST = array();
		remove_all_filters( 'site_pwa_app_lost_password' );
		remove_all_filters( 'site_pwa_app_login' );
		remove_all_filters( 'lostpassword_user_data' );
		remove_all_actions( 'lostpassword_form' );
		remove_all_actions( 'lostpassword_post' );
		reset_phpmailer_instance();
		delete_option( Settings::OPTION );
		parent::tearDown();
	}

	/**
	 * Post the form.
	 *
	 * @param array<string, string> $fields The form's fields.
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	private function post( array $fields ): array {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $fields + array(
			'_wpnonce'    => wp_create_nonce( AppLostPassword::NONCE ),
			'redirect_to' => Routes::url( 'account' ),
		);
		$_REQUEST                  = $_POST;
		return Routes::response( 'lost-password' );
	}

	/**
	 * How many e-mails went out.
	 */
	private function sent(): int {
		return count( tests_retrieve_phpmailer_instance()->mock_sent );
	}

	public function test_the_screen_is_the_apps_own_page_and_the_sign_in_leads_to_it(): void {
		$_REQUEST['redirect_to'] = Routes::url( 'news' );
		$response                = Routes::response( 'lost-password' );

		self::assertSame( 200, $response['status'] );
		self::assertSame( 'private, no-store', $response['headers']['Cache-Control'] );
		$body = $response['body'];
		self::assertStringContainsString( '<form class="site-pwa-card site-pwa-login-form" method="post" action="' . esc_url( Routes::url( 'lost-password' ) ) . '">', $body );
		self::assertStringContainsString( '<h1>Escola Viva</h1>', $body );
		self::assertStringContainsString( 'name="user_login"', $body, 'the field WordPress and its filters read' );
		self::assertStringContainsString( 'name="_wpnonce" value="' . wp_create_nonce( AppLostPassword::NONCE ) . '"', $body );
		self::assertStringContainsString( 'name="redirect_to" value="' . esc_url( Routes::url( 'news' ) ) . '"', $body );
		self::assertStringContainsString( '>Username or email</label>', $body );
		self::assertSame( home_url( '/app/lost-password/' ), Routes::url( 'lost-password' ) );
		self::assertStringStartsWith( Routes::url( 'lost-password' ) . '?redirect_to=', AppLostPassword::url( Routes::url( 'news' ) ) );
	}

	public function test_a_request_sends_the_link_and_an_unknown_account_reads_the_same(): void {
		$known = $this->post( array( 'user_login' => 'maria' ) );

		self::assertSame( 200, $known['status'] );
		self::assertStringContainsString( 'Check your email', $known['body'] );
		self::assertStringNotContainsString( '<form', $known['body'], 'the form does not ask again' );
		self::assertSame( 1, $this->sent() );
		self::assertSame( 'maria@example.org', tests_retrieve_phpmailer_instance()->get_recipient( 'to' )->address );
		self::assertStringContainsString( 'action=rp', tests_retrieve_phpmailer_instance()->get_sent()->body, 'the new password is chosen on WordPress\'s screen' );

		$unknown = $this->post( array( 'user_login' => 'nobody' ) );
		self::assertStringContainsString( 'Check your email', $unknown['body'], 'an unknown username reads the same' );

		$email = $this->post( array( 'user_login' => 'nobody@example.org' ) );
		self::assertStringContainsString( 'Check your email', $email['body'], 'an unknown e-mail reads the same' );
		self::assertSame( 1, $this->sent(), 'nothing more went out' );
	}

	// Free Form Certificate resolves a CPF or an RF on lostpassword_user_data
	// and reads WordPress's own field; it works here with no change (#99).
	public function test_a_plugin_that_resolves_another_identifier_works_unchanged(): void {
		$user = $this->user;
		add_filter(
			'lostpassword_user_data',
			static function ( $data ) use ( $user ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing -- reads what the form posted, as the plugin does.
				$typed = isset( $_POST['user_login'] ) ? (string) $_POST['user_login'] : '';
				return '52998224725' === $typed ? get_userdata( $user ) : $data;
			}
		);

		$response = $this->post( array( 'user_login' => '52998224725' ) );

		self::assertStringContainsString( 'Check your email', $response['body'] );
		self::assertSame( 1, $this->sent() );
	}

	public function test_a_plugin_s_refusal_is_shown_as_it_is_and_keeps_what_was_typed(): void {
		add_action(
			'lostpassword_post',
			static function ( WP_Error $errors ): void {
				$errors->add( 'ffc_identifier_ambiguous', 'This CPF or RF belongs to more than one account. <b>Ask</b> an administrator.' );
			}
		);

		$response = $this->post( array( 'user_login' => '52998224725' ) );

		self::assertStringContainsString( '<p class="site-pwa-login-error" role="alert">This CPF or RF belongs to more than one account. Ask an administrator.</p>', $response['body'] );
		self::assertStringContainsString( 'name="user_login" value="52998224725"', $response['body'] );
		self::assertSame( 0, $this->sent() );
	}

	public function test_an_expired_page_or_an_empty_field_is_refused_before_any_request(): void {
		$expired = $this->post(
			array(
				'user_login' => 'maria',
				'_wpnonce'   => 'fake-nonce',
			)
		);
		self::assertStringContainsString( 'This page expired. Try again.', $expired['body'] );

		$empty = $this->post( array( 'user_login' => '' ) );
		self::assertStringContainsString( 'Type what identifies your account.', $empty['body'] );
		self::assertSame( 0, $this->sent() );
	}

	public function test_a_signed_in_person_goes_straight_back(): void {
		wp_set_current_user( $this->user );
		$_REQUEST['redirect_to'] = Routes::url( 'more' );
		$response                = Routes::response( 'lost-password' );

		self::assertSame( 302, $response['status'] );
		self::assertSame( Routes::url( 'more' ), $response['headers']['Location'] );
	}

	public function test_an_extended_form_or_wordpress_s_sign_in_keeps_wordpress_s_form(): void {
		self::assertTrue( AppLostPassword::enabled() );

		$captcha = static function (): void {
			echo '<input name="fake-captcha">';
		};
		add_action( 'lostpassword_form', $captcha );
		self::assertFalse( AppLostPassword::enabled(), 'a field this screen does not draw would refuse every request' );
		self::assertSame( wp_lostpassword_url( Routes::url( 'news' ) ), AppLostPassword::url( Routes::url( 'news' ) ) );
		$_REQUEST['redirect_to'] = Routes::url( 'account' );
		$response                = Routes::response( 'lost-password' );
		self::assertSame( 302, $response['status'] );
		self::assertSame( wp_lostpassword_url( Routes::url( 'account' ) ), $response['headers']['Location'] );

		add_filter( 'site_pwa_app_lost_password', '__return_true' );
		self::assertTrue( AppLostPassword::enabled(), 'the filter decides either way' );
		remove_all_filters( 'site_pwa_app_lost_password' );
		remove_action( 'lostpassword_form', $captcha );

		add_filter( 'site_pwa_app_login', '__return_false' );
		self::assertFalse( AppLostPassword::enabled(), 'it follows the sign-in' );
	}

	public function test_the_reset_confirmation_leads_back_to_the_app(): void {
		self::assertSame( 'Reset.', Login::backToApp( 'Reset.' ), 'nothing before a password is saved' );

		reset_password( get_userdata( $this->user ), 'fake-new-password' );
		$message = Login::backToApp( 'Reset.' );
		self::assertStringStartsWith( 'Reset.<p class="message site-pwa-reset-app">', $message );
		self::assertStringContainsString( 'Sign in to Escola Viva', $message );
		self::assertStringContainsString( esc_url( Routes::url( 'login' ) ), $message );

		update_option( Settings::OPTION, array( 'enabled' => false ) );
		self::assertSame( 'Reset.', Login::backToApp( 'Reset.' ), 'nothing while the app is off' );
	}

	public function test_the_screen_answers_nothing_while_the_app_is_off(): void {
		update_option( Settings::OPTION, array( 'enabled' => false ) );
		self::assertNull( Routes::response( 'lost-password' ) );
	}
}
