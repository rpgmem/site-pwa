<?php
/**
 * The app's own request for a password reset link, inside the app's scope.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use WP_Error;

/**
 * `/app/lost-password/`: asks for the reset link without leaving the app for
 * WordPress's form, which sits outside the app's scope and opens under the
 * browser's own bar (#99).
 *
 * The request goes through `retrieve_password()`, so `lostpassword_user_data`,
 * `lostpassword_post`, `lostpassword_errors` and the e-mail filters run as on
 * WordPress's form: a plugin that resolves another identifier there works
 * here with no change on its side. Only the request lives in the app; the
 * link arrives by e-mail and opens in the browser, so choosing the new
 * password stays WordPress's.
 *
 * The screen follows the sign-in: where the app does not sign people in, or
 * another plugin draws on WordPress's lost-password form (a captcha this
 * screen would not draw), WordPress's form answers instead.
 * `site_pwa_app_lost_password` decides either way.
 *
 * @phpstan-import-type Response from Routes
 */
final class AppLostPassword {

	/**
	 * Nonce action of the request form.
	 */
	public const NONCE = 'site_pwa_app_lost_password';

	/**
	 * WordPress's own refusals that say whether an account exists. The
	 * screen answers them as it answers a sent link, so nobody learns which
	 * accounts the site holds; any other refusal, from a plugin (an
	 * identifier shared by two accounts) or from the site (the e-mail could
	 * not be sent), says what the person can do and is shown as it is.
	 */
	private const SILENT_ERRORS = array( 'invalid_email', 'invalidcombo', 'no_password_reset' );

	/**
	 * Whether the app asks for reset links on its own screen.
	 */
	public static function enabled(): bool {
		$default = AppLogin::enabled() && ! self::formExtended();
		/**
		 * Whether the app asks for reset links on its own screen, at
		 * /app/lost-password/, instead of WordPress's form.
		 *
		 * @param bool $enabled True while the app signs people in and no
		 *                      other plugin extends the lost-password form.
		 */
		return (bool) apply_filters( 'site_pwa_app_lost_password', $default );
	}

	/**
	 * Whether another plugin draws something on WordPress's lost-password
	 * form, which this screen would not.
	 */
	private static function formExtended(): bool {
		return (bool) has_action( 'lostpassword_form' );
	}

	/**
	 * Where "Forgot your password?" leads: this screen while it is on,
	 * WordPress's form otherwise.
	 *
	 * @param string $back Where a sign-in returns afterwards.
	 */
	public static function url( string $back = '' ): string {
		$back = AppLogin::target( $back );
		if ( ! self::enabled() ) {
			return wp_lostpassword_url( $back );
		}
		return add_query_arg( 'redirect_to', rawurlencode( $back ), Routes::url( 'lost-password' ) );
	}

	/**
	 * What `/app/lost-password/` answers: the form, the result of a request,
	 * or a redirect when there is nothing to ask for here.
	 *
	 * @return Response
	 */
	public static function response(): array {
		$headers = array(
			'Content-Type'  => 'text/html; charset=utf-8',
			'Cache-Control' => 'private, no-store',
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the address to return to, checked by AppLogin::target(); the request itself checks the nonce.
		$back = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( (string) $_REQUEST['redirect_to'] ) ) : '';
		$back = AppLogin::target( $back );

		if ( is_user_logged_in() ) {
			return self::redirect( $back, $headers );
		}
		if ( ! self::enabled() ) {
			return self::redirect( wp_lostpassword_url( $back ), $headers );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'POST' !== $method ) {
			return self::page( $headers, self::render( $back, '', '', false ) );
		}

		$result = self::request();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in request(); read again only to refill the field.
		$login = isset( $_POST['user_login'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['user_login'] ) ) : '';
		if ( true === $result ) {
			return self::page( $headers, self::render( $back, $login, '', true ) );
		}
		return self::page( $headers, self::render( $back, $login, $result->get_error_message(), false ) );
	}

	/**
	 * Ask WordPress for the reset link. True when the link went out, or when
	 * WordPress refused in a way that would say whether the account exists.
	 *
	 * @return true|WP_Error
	 */
	private static function request() {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			return new WP_Error( 'site_pwa_expired', __( 'This page expired. Try again.', 'site-pwa' ) );
		}
		$login = isset( $_POST['user_login'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['user_login'] ) ) : '';
		if ( '' === $login ) {
			return new WP_Error( 'site_pwa_empty', __( 'Type what identifies your account.', 'site-pwa' ) );
		}

		$result = retrieve_password( $login );
		if ( true === $result ) {
			return true;
		}
		foreach ( $result->get_error_codes() as $code ) {
			if ( in_array( $code, self::SILENT_ERRORS, true ) ) {
				continue;
			}
			$message = trim( wp_strip_all_tags( (string) $result->get_error_message( $code ) ) );
			if ( '' !== $message ) {
				return new WP_Error( (string) $code, $message );
			}
		}
		return true;
	}

	/**
	 * The screen.
	 *
	 * @param string $back  Where a sign-in returns.
	 * @param string $login What was typed, to refill.
	 * @param string $error The message of a refused request, or ''.
	 * @param bool   $sent  Whether the request went through.
	 */
	private static function render( string $back, string $login, string $error, bool $sent ): string {
		return Pages::render(
			'lost-password',
			array(
				'action'     => Routes::url( 'lost-password' ),
				'back'       => $back,
				'login'      => $sent ? '' : $login,
				'error'      => $error,
				'sent'       => $sent,
				'nonce'      => wp_create_nonce( self::NONCE ),
				'sign_in'    => AppLogin::url( $back ),
				'user_label' => AppLogin::usernameLabel(),
				'tagline'    => trim( wp_strip_all_tags( (string) get_bloginfo( 'description' ) ) ),
			)
		);
	}

	/**
	 * A page answer.
	 *
	 * @param array<string, string> $headers Headers of the answer.
	 * @param string                $body    The page.
	 * @return Response
	 */
	private static function page( array $headers, string $body ): array {
		return array(
			'status'  => 200,
			'headers' => $headers,
			'body'    => $body,
		);
	}

	/**
	 * A redirect answer.
	 *
	 * @param string                $to      Where to.
	 * @param array<string, string> $headers Headers of the answer.
	 * @return Response
	 */
	private static function redirect( string $to, array $headers ): array {
		return array(
			'status'  => 302,
			'headers' => $headers + array( 'Location' => $to ),
			'body'    => '',
		);
	}
}
