<?php
/**
 * Notices an administrator sends to the app's users by hand.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

use SitePwa\App\Access;
use SitePwa\App\Screens;
use SitePwa\App\Usage;
use SitePwa\Settings;
use WP_Error;
use WP_User;
use WP_User_Query;

/**
 * Tools → App notice (#146): a title, a text and a same-site link sent now or
 * at a chosen time, to everyone with the app, one role or the testers.
 *
 * - **Who sends.** {@see CAP}, held by whoever has `manage_options`
 *   ({@see grant()}) and grantable to any role. No second approval: the
 *   record says who sent what.
 * - **Who receives.** The accounts that use the app: those with
 *   notifications on in some device and those that opened the installed app.
 *   Delivery goes through Dispatch, so Access::allows() and the person's
 *   choice of kinds still decide per account, and every notice is kept in
 *   More → Notifications.
 * - **Never forced.** The kind {@see TYPE} can be switched off under More →
 *   Preferences like any other.
 * - **Limited.** `notices_per_day`, counted on the site's day the notice goes
 *   out, scheduled ones included.
 * - **Recorded.** The last {@see KEEP} notices, in one non-autoloaded option
 *   deleted by uninstall.php: what, when, the audience, who sent it and how
 *   many accounts it went to, never who those accounts are.
 *
 * @phpstan-type Notice array{id: string, title: string, body: string, url: string, audience: string, at: int, by: int, status: string, count: int}
 */
final class Notices {

	/**
	 * The capability that sends.
	 */
	public const CAP = 'site_pwa_send_notices';

	/**
	 * The kind of notification, which each person can turn off.
	 */
	public const TYPE = 'site_pwa_notice';

	/**
	 * The record.
	 */
	public const OPTION = 'site_pwa_notices';

	/**
	 * The cron event that sends a scheduled notice.
	 */
	public const CRON = 'site_pwa_notice_send';

	/**
	 * Notices kept in the record.
	 */
	public const KEEP = 50;

	/**
	 * Audiences: everyone with the app, the testers, or `role:` and a role.
	 */
	public const ALL     = 'all';
	public const TESTERS = 'testers';
	public const ROLE    = 'role:';

	/**
	 * Statuses.
	 */
	public const SCHEDULED = 'scheduled';
	public const SENT      = 'sent';
	public const CANCELLED = 'cancelled';

	/**
	 * Wire the capability, the kind and the scheduled sending.
	 */
	public static function register(): void {
		add_filter( 'user_has_cap', array( self::class, 'grant' ) );
		add_filter( 'site_pwa_push_types', array( self::class, 'types' ) );
		add_action( self::CRON, array( self::class, 'onCron' ) );
	}

	/**
	 * Whoever manages the site may send notices.
	 *
	 * @param mixed $caps The user's capabilities.
	 * @return array<mixed>
	 */
	public static function grant( $caps ): array {
		$caps = is_array( $caps ) ? $caps : array();
		if ( ! empty( $caps['manage_options'] ) ) {
			$caps[ self::CAP ] = true;
		}
		return $caps;
	}

	/**
	 * Declare the kind.
	 *
	 * @param mixed $types The kinds declared so far.
	 * @return array<mixed>
	 */
	public static function types( $types ): array {
		$types               = is_array( $types ) ? $types : array();
		$types[ self::TYPE ] = array(
			'label'       => __( 'Notices', 'site-pwa' ),
			'description' => __( 'A notice the site\'s team sends to everyone, such as a closure.', 'site-pwa' ),
			'default'     => true,
		);
		return $types;
	}

	/**
	 * The audiences offered: everyone, the testers while the app is for
	 * testers only, and each role.
	 *
	 * @return array<string, string> Value => label.
	 */
	public static function audiences(): array {
		$out = array( self::ALL => __( 'Everyone with the app', 'site-pwa' ) );
		if ( Access::TESTERS === Settings::get()['access'] ) {
			$out[ self::TESTERS ] = __( 'Testers', 'site-pwa' );
		}
		foreach ( wp_roles()->get_names() as $role => $name ) {
			/* translators: %s: a role's name */
			$out[ self::ROLE . $role ] = sprintf( __( 'Role: %s', 'site-pwa' ), translate_user_role( $name ) );
		}
		return $out;
	}

	/**
	 * An audience's label, the stored value for one that is gone.
	 *
	 * @param string $audience An audience.
	 */
	public static function audienceLabel( string $audience ): string {
		return self::audiences()[ $audience ] ?? ( self::TESTERS === $audience ? __( 'Testers', 'site-pwa' ) : $audience );
	}

	/**
	 * The accounts an audience reaches now: those that use the app, narrowed
	 * to the role or the testers.
	 *
	 * @param string $audience An audience.
	 * @return list<int>
	 */
	public static function recipients( string $audience ): array {
		$seen = new WP_User_Query(
			array(
				'fields'   => 'ID',
				'number'   => -1,
				'meta_key' => Usage::META_AT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- once per notice, on the plugin's own key.
			)
		);
		$ids  = array_values( array_unique( array_merge( Subscriptions::accountIds(), array_map( 'intval', (array) $seen->get_results() ) ) ) );
		sort( $ids );
		if ( self::ALL === $audience ) {
			return $ids;
		}
		$out = array();
		foreach ( $ids as $id ) {
			$user = get_userdata( $id );
			if ( ! $user instanceof WP_User ) {
				continue;
			}
			if ( self::TESTERS === $audience ? Access::isTester( $user ) : in_array( substr( $audience, strlen( self::ROLE ) ), (array) $user->roles, true ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * How many notices go out on the site's day of a moment, cancelled ones
	 * left out.
	 *
	 * @param int $at A Unix UTC timestamp.
	 */
	public static function onDay( int $at ): int {
		$day = wp_date( 'Y-m-d', $at );
		return count( array_filter( self::all(), static fn( array $notice ): bool => self::CANCELLED !== $notice['status'] && wp_date( 'Y-m-d', $notice['at'] ) === $day ) );
	}

	/**
	 * How many more notices may go out on the day of a moment.
	 *
	 * @param int $at A Unix UTC timestamp.
	 */
	public static function left( int $at ): int {
		return max( 0, Settings::get()['notices_per_day'] - self::onDay( $at ) );
	}

	/**
	 * Record a notice and send it now, or schedule it.
	 *
	 * @param array<string, mixed> $input `title`, `body`, `url`, `audience`, and `at` (a Unix UTC timestamp, 0 for now).
	 * @param int                  $by    The sender.
	 * @param int|null             $now   The time, for tests.
	 * @return array<string, mixed>|WP_Error The notice, or why it was refused.
	 * @phpstan-return Notice|WP_Error
	 */
	public static function create( array $input, int $by, ?int $now = null ) {
		$now = $now ?? time();
		if ( ! Dispatch::enabled() ) {
			return new WP_Error( 'site_pwa_notice_off', __( 'Notifications are switched off under Settings → Site PWA → Notifications.', 'site-pwa' ) );
		}
		$title = mb_substr( sanitize_text_field( (string) ( $input['title'] ?? '' ) ), 0, Dispatch::TITLE_MAX );
		if ( '' === $title ) {
			return new WP_Error( 'site_pwa_notice_title', __( 'The notice needs a title.', 'site-pwa' ) );
		}
		$raw = trim( (string) ( $input['url'] ?? '' ) );
		$url = '' === $raw ? '' : Screens::sameSite( $raw );
		if ( '' !== $raw && '' === $url ) {
			return new WP_Error( 'site_pwa_notice_url', __( 'The link must be a page on this site.', 'site-pwa' ) );
		}
		$audience = (string) ( $input['audience'] ?? '' );
		if ( ! array_key_exists( $audience, self::audiences() ) ) {
			return new WP_Error( 'site_pwa_notice_audience', __( 'Choose who receives the notice.', 'site-pwa' ) );
		}
		$at = (int) ( $input['at'] ?? 0 );
		if ( $at > 0 && $at < $now - MINUTE_IN_SECONDS ) {
			return new WP_Error( 'site_pwa_notice_past', __( 'The date and time chosen have passed.', 'site-pwa' ) );
		}
		$at = max( $at, $now );
		if ( self::left( $at ) <= 0 ) {
			return new WP_Error( 'site_pwa_notice_limit', __( 'The limit of notices for that day is reached. It can be changed under Settings → Site PWA → Notifications.', 'site-pwa' ) );
		}

		$notice = array(
			'id'       => wp_generate_uuid4(),
			'title'    => $title,
			'body'     => mb_substr( sanitize_text_field( (string) ( $input['body'] ?? '' ) ), 0, Dispatch::BODY_MAX ),
			'url'      => $url,
			'audience' => $audience,
			'at'       => $at,
			'by'       => $by,
			'status'   => self::SCHEDULED,
			'count'    => 0,
		);
		$list   = self::all();
		array_unshift( $list, $notice );
		self::save( $list );

		if ( $at <= $now ) {
			self::send( $notice['id'] );
			return self::find( $notice['id'] ) ?? $notice;
		}
		wp_schedule_single_event( $at, self::CRON, array( $notice['id'] ) );
		return $notice;
	}

	/**
	 * The cron event of a scheduled notice.
	 *
	 * @param mixed $id The notice's id.
	 */
	public static function onCron( $id ): void {
		self::send( $id );
	}

	/**
	 * Send a recorded notice that is still scheduled.
	 *
	 * @param mixed $id The notice's id.
	 * @return int How many accounts it was queued for.
	 */
	public static function send( $id ): int {
		$notice = self::find( (string) $id );
		if ( null === $notice || self::SCHEDULED !== $notice['status'] ) {
			return 0;
		}
		$accounts = self::recipients( $notice['audience'] );
		$message  = array(
			'title' => $notice['title'],
			'body'  => $notice['body'],
			'url'   => $notice['url'],
			'tag'   => 'site-pwa-notice-' . substr( $notice['id'], 0, 8 ),
		);
		$queued   = 0;
		foreach ( array_chunk( $accounts, NewPosts::BATCH ) as $batch ) {
			if ( Dispatch::queue( $batch, $message, self::TYPE ) ) {
				$queued += count( $batch );
			}
		}
		self::update(
			$notice['id'],
			array(
				'status' => self::SENT,
				'count'  => $queued,
			)
		);
		return $queued;
	}

	/**
	 * Cancel a notice that has not gone out.
	 *
	 * @param string $id The notice's id.
	 * @return bool Whether it was cancelled.
	 */
	public static function cancel( string $id ): bool {
		$notice = self::find( $id );
		if ( null === $notice || self::SCHEDULED !== $notice['status'] ) {
			return false;
		}
		wp_clear_scheduled_hook( self::CRON, array( $id ) );
		self::update( $id, array( 'status' => self::CANCELLED ) );
		return true;
	}

	/**
	 * One recorded notice, or null.
	 *
	 * @param string $id The id.
	 * @phpstan-return Notice|null
	 */
	public static function find( string $id ): ?array {
		foreach ( self::all() as $notice ) {
			if ( $notice['id'] === $id ) {
				return $notice;
			}
		}
		return null;
	}

	/**
	 * The record, newest first, anything in another shape left out.
	 *
	 * @return list<array{id: string, title: string, body: string, url: string, audience: string, at: int, by: int, status: string, count: int}>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$list   = array();
		foreach ( is_array( $stored ) ? $stored : array() as $entry ) {
			if ( ! is_array( $entry ) || ! is_string( $entry['id'] ?? null ) || ! is_string( $entry['title'] ?? null ) || ! is_int( $entry['at'] ?? null ) ) {
				continue;
			}
			$status = (string) ( $entry['status'] ?? '' );
			$list[] = array(
				'id'       => $entry['id'],
				'title'    => $entry['title'],
				'body'     => (string) ( $entry['body'] ?? '' ),
				'url'      => (string) ( $entry['url'] ?? '' ),
				'audience' => (string) ( $entry['audience'] ?? '' ),
				'at'       => $entry['at'],
				'by'       => (int) ( $entry['by'] ?? 0 ),
				'status'   => in_array( $status, array( self::SCHEDULED, self::SENT, self::CANCELLED ), true ) ? $status : self::SENT,
				'count'    => (int) ( $entry['count'] ?? 0 ),
			);
		}
		return $list;
	}

	/**
	 * Change fields of a recorded notice.
	 *
	 * @param string               $id     The id.
	 * @param array<string, mixed> $fields The fields.
	 */
	private static function update( string $id, array $fields ): void {
		$list = self::all();
		foreach ( $list as $i => $notice ) {
			if ( $notice['id'] === $id ) {
				$list[ $i ] = array_merge( $notice, $fields );
			}
		}
		self::save( $list );
	}

	/**
	 * Store the record, the newest {@see KEEP} kept.
	 *
	 * @param array<int, array<string, mixed>> $notices The notices, newest first.
	 */
	private static function save( array $notices ): void {
		update_option( self::OPTION, array_slice( array_values( $notices ), 0, self::KEEP ), false );
	}
}
