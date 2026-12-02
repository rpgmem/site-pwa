<?php
/**
 * Settings → Site PWA: send a test notification to oneself.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Admin;

use SitePwa\Push\Dispatch;

/**
 * The settings screen's "Send me a test" (#117): the administrator's own
 * devices receive the test message, now. It checks `manage_options` and its
 * nonce, and acts on the signed-in account only.
 */
final class PushTest {

	/**
	 * The admin-post action and nonce.
	 */
	public const ACTION = 'site_pwa_push_test';

	/**
	 * The query argument carrying how many devices took it.
	 */
	public const DONE = 'site_pwa_push_sent';

	/**
	 * Wire the action; only admin-post.php runs it, for a signed-in user.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'send' ) );
	}

	/**
	 * Send and go back to the screen.
	 */
	public static function send(): void {
		wp_safe_redirect( self::run() );
		exit;
	}

	/**
	 * Check the request, send, and say where to go back to.
	 */
	public static function run(): string {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to send a test notification.', 'site-pwa' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$sent = Dispatch::enabled() ? Dispatch::deliver( get_current_user_id(), Dispatch::test() ) : 0;
		return add_query_arg(
			array(
				'tab'      => 'notifications',
				self::DONE => (string) $sent,
			),
			admin_url( 'options-general.php?page=' . SettingsPage::SLUG )
		);
	}

	/**
	 * The result of the last test, from the screen's address, or null.
	 */
	public static function result(): ?int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which message to show.
		return isset( $_GET[ self::DONE ] ) ? absint( $_GET[ self::DONE ] ) : null;
	}
}
