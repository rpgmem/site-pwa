<?php
/**
 * The sessions the app opened, and the forced sign-outs they may skip.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use SitePwa\Settings;
use WP_Session_Tokens;

/**
 * A sign-in from the app marks its own session (#138), so every request
 * made with that cookie, a screen's AJAX and REST calls included, is known
 * to come from the app, whatever address it asks for. A session on a
 * computer carries no mark.
 *
 * Some security plugins sign every user out a fixed time after the last
 * login, which undoes the app's long sign-in (Login::SESSION_DAYS). Where
 * the administrator turns `keep_app_sessions` on, an app session answers
 * the known plugin's own filter so that plugin skips its check, and the
 * app's screen lock becomes mandatory for it, because the lock is what
 * protects the phone instead of the sign-out. Each handled plugin is listed
 * in docs/compatibility.md.
 */
final class Sessions {

	/**
	 * The key the app's mark takes in a session's stored information.
	 */
	public const MARK = 'site_pwa';

	/**
	 * Plugins that force a sign-out, main file => their name and the filter
	 * whose empty answer makes them skip the check for this request.
	 *
	 * All-In-One Security reads its last-login time through
	 * `aios_get_last_login_time` and returns before signing anyone out when
	 * the value is empty (AIOS 5.5.1, `AIOWPSecurity_User_Login::
	 * aios_force_logout_action_handler()`).
	 */
	public const FORCED_LOGOUT = array(
		'all-in-one-wp-security-and-firewall/wp-security.php' => array(
			'name'   => 'All-In-One Security (AIOS)',
			'filter' => 'aios_get_last_login_time',
		),
	);

	/**
	 * Priority of the answer to a plugin's filter: last, so another filter
	 * cannot put the value back.
	 */
	public const PRIORITY = PHP_INT_MAX;

	/**
	 * Wire the mark and the answers. The answers are hooked whether or not
	 * the setting is on, and check it when they run, so the setting takes
	 * effect without a reload of anything.
	 */
	public static function register(): void {
		add_filter( 'attach_session_information', array( self::class, 'mark' ), 10, 2 );
		foreach ( self::FORCED_LOGOUT as $plugin ) {
			add_filter( $plugin['filter'], array( self::class, 'skip' ), self::PRIORITY );
		}
	}

	/**
	 * Mark a session opened from the app: its own sign-in, or the WordPress
	 * login returning to the app.
	 *
	 * @param mixed $session What WordPress stores with the session.
	 * @param mixed $user_id The person.
	 * @return mixed
	 */
	public static function mark( $session, $user_id = 0 ) {
		unset( $user_id );
		if ( ! is_array( $session ) || ! ( 'login' === Routes::current() || Login::fromApp() ) ) {
			return $session;
		}
		$session[ self::MARK ] = true;
		return $session;
	}

	/**
	 * Whether the current request carries a session the app opened.
	 */
	public static function fromApp(): bool {
		$user_id = get_current_user_id();
		$token   = $user_id > 0 ? wp_get_session_token() : '';
		if ( '' === $token ) {
			return false;
		}
		$session = WP_Session_Tokens::get_instance( $user_id )->get( $token );
		return is_array( $session ) && ! empty( $session[ self::MARK ] );
	}

	/**
	 * Whether the current request is an app session the setting keeps past
	 * a forced sign-out.
	 */
	public static function kept(): bool {
		return Settings::get()['keep_app_sessions'] && self::fromApp();
	}

	/**
	 * A known plugin's filter: empty for a kept app session, so the plugin
	 * skips its forced sign-out; the plugin's own value otherwise.
	 *
	 * @param mixed $value What the plugin read.
	 * @return mixed
	 */
	public static function skip( $value ) {
		return self::kept() ? '' : $value;
	}

	/**
	 * The known plugins that are active, main file => name.
	 *
	 * @return array<string, string>
	 */
	public static function active(): array {
		return Conflicts::activeAmong( array_map( static fn( array $plugin ): string => $plugin['name'], self::FORCED_LOGOUT ) );
	}
}
