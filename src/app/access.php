<?php
/**
 * Who may use the app: nobody, the testers, or everyone.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use SitePwa\Settings;
use WP_User;

/**
 * The app's audience (#105).
 *
 * `access` is an ordered scale: off, testers only, everyone. Off and
 * everyone are the old unchecked and checked "Turn the app on". In testers
 * only, the app, its install page and the site banner exist only for the
 * accounts in the `testers` setting and for administrators; everyone else
 * gets what an unknown address gets, so the app cannot be installed by
 * someone who reaches its URL by accident.
 */
final class Access {

	/**
	 * Nobody: the app is off.
	 */
	public const OFF = 'off';

	/**
	 * The testers and the administrators.
	 */
	public const TESTERS = 'testers';

	/**
	 * Every user of the site.
	 */
	public const EVERYONE = 'everyone';

	/**
	 * The modes, in order.
	 */
	public const MODES = array( self::OFF, self::TESTERS, self::EVERYONE );

	/**
	 * The capability that always counts as a tester.
	 */
	public const ADMIN_CAPABILITY = 'manage_options';

	/**
	 * The stored mode, whether or not the app can run (see Settings::enabled()).
	 */
	public static function mode(): string {
		return Settings::get()['access'];
	}

	/**
	 * Whether the app runs in testers-only mode.
	 */
	public static function testing(): bool {
		return Settings::enabled() && self::TESTERS === self::mode();
	}

	/**
	 * Whether an account is a tester: listed, joined through an invite still
	 * in force (#106), or an administrator.
	 *
	 * @param WP_User $user The account.
	 */
	public static function isTester( WP_User $user ): bool {
		if ( ! $user->exists() ) {
			return false;
		}
		return user_can( $user, self::ADMIN_CAPABILITY )
			|| in_array( (int) $user->ID, Settings::get()['testers'], true )
			|| Invites::joined( $user );
	}

	/**
	 * Whether the app is there for a person: it runs, and it is open to
	 * everyone or the person is a tester. A visitor who is not signed in is
	 * never a tester.
	 *
	 * @param WP_User|null $user The person; the current one when null.
	 */
	public static function allows( ?WP_User $user = null ): bool {
		if ( ! Settings::enabled() ) {
			return false;
		}
		if ( self::EVERYONE === self::mode() ) {
			return true;
		}
		return self::isTester( $user ?? wp_get_current_user() );
	}
}
