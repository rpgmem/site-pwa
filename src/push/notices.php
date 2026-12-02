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
 * - **Segments from other plugins** (#172). A plugin offers groups of its own
 *   through {@see SEGMENTS} (Free Form Certificate's audiences, for one);
 *   the notice then reaches the accounts in "Send to" AND in any chosen
 *   segment. This plugin never reads another plugin's data: the source
 *   answers with user ids.
 * - **Recorded.** The last {@see KEEP} notices, in one non-autoloaded option
 *   deleted by uninstall.php: what, when, the audience and the segments'
 *   names, who sent it and how many accounts it went to, never who those
 *   accounts are.
 *
 * @phpstan-type Notice array{id: string, title: string, body: string, url: string, audience: string, segments: list<string>, segment_labels: list<string>, at: int, by: int, status: string, count: int}
 * @phpstan-type Source array{label: string, options: array<string, string>, users: callable}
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
	 * The filter through which a plugin offers segments: source id =>
	 * `label`, `options` (id => label, in the order shown) and `users`, a
	 * callable that takes the chosen ids and returns the user ids in any of
	 * them; optionally `details` (id => `name`, `color`, `count`, `parent`),
	 * which draw the picker (#174). See docs/screens.md "Segments for App notice".
	 */
	public const SEGMENTS = 'site_pwa_notice_segments';

	/**
	 * A source id: plain, so a segment's key is `source:option`.
	 */
	public const SOURCE_PATTERN = '/^[a-z0-9_]{1,64}$/';

	/**
	 * How deep the picker indents a group under its parents (#174).
	 */
	public const MAX_DEPTH = 5;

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
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register `GET site-pwa/v1/notices/count`, which the screen asks as the
	 * choices change (#172): a number, never who.
	 */
	public static function routes(): void {
		register_rest_route(
			Rest::NAMESPACE,
			'/notices/count',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'countRoute' ),
				'permission_callback' => static fn(): bool => current_user_can( self::CAP ),
				'args'                => array(
					'audience' => array(
						'type'     => 'string',
						'required' => true,
					),
					'segments' => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'string' ),
						'default' => array(),
					),
				),
			)
		);
	}

	/**
	 * How many accounts a choice reaches now.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @phpstan-param \WP_REST_Request<array<string, mixed>> $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function countRoute( \WP_REST_Request $request ) {
		$audience = (string) $request->get_param( 'audience' );
		$offered  = self::segments();
		$segments = array_values( array_filter( (array) $request->get_param( 'segments' ), static fn( $segment ): bool => is_string( $segment ) && isset( $offered[ $segment ] ) ) );
		if ( ! array_key_exists( $audience, self::audiences() ) ) {
			return new WP_Error( 'site_pwa_notice_audience', __( 'Choose who receives the notice.', 'site-pwa' ), array( 'status' => 400 ) );
		}
		return new \WP_REST_Response( array( 'count' => count( self::recipients( $audience, $segments ) ) ) );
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
	 * The segment sources other plugins offer, anything malformed left out.
	 * Each option's details (#174) carry what the picker draws: a short name
	 * under its parent, a colour, the number of people the group holds, and
	 * its parent among the same source's options with the depth that gives,
	 * a malformed detail left out on its own.
	 *
	 * @return array<string, array{label: string, options: array<string, string>, users: callable, details: array<string, array{name: string, color: string, count: ?int, parent: string, depth: int}>}>
	 */
	public static function sources(): array {
		$offered = apply_filters( 'site_pwa_notice_segments', array() );
		$out     = array();
		foreach ( is_array( $offered ) ? $offered : array() as $id => $source ) {
			if ( ! is_string( $id ) || 1 !== preg_match( self::SOURCE_PATTERN, $id ) || ! is_array( $source ) ) {
				continue;
			}
			$label = $source['label'] ?? null;
			$users = $source['users'] ?? null;
			if ( ! is_string( $label ) || '' === trim( $label ) || ! is_callable( $users ) || ! is_array( $source['options'] ?? null ) ) {
				continue;
			}
			$options = array();
			foreach ( $source['options'] as $key => $name ) {
				if ( '' !== (string) $key && is_string( $name ) && '' !== trim( $name ) ) {
					$options[ (string) $key ] = $name;
				}
			}
			if ( array() !== $options ) {
				$out[ $id ] = array(
					'label'   => $label,
					'options' => $options,
					'users'   => $users,
					'details' => self::details( $options, is_array( $source['details'] ?? null ) ? $source['details'] : array() ),
				);
			}
		}
		return $out;
	}

	/**
	 * The details of a source's options (#174), one per option: the name the
	 * picker draws (the option's label unless the source gives a shorter
	 * one, which the indentation under a parent makes enough), a `#rrggbb`
	 * colour or '', a count of people or null, and a parent that is another
	 * option of the same source or '', with the depth it gives. A parent
	 * chain that loops or runs deeper than MAX_DEPTH stops there, so a bad
	 * source cannot hang the screen.
	 *
	 * @param array<string, string> $options The source's options.
	 * @param array<mixed>          $offered What the source passed as `details`.
	 * @return array<string, array{name: string, color: string, count: ?int, parent: string, depth: int}>
	 */
	private static function details( array $options, array $offered ): array {
		$parents = array();
		$out     = array();
		foreach ( $options as $key => $label ) {
			$detail = $offered[ $key ] ?? null;
			$detail = is_array( $detail ) ? $detail : array();
			$color  = is_string( $detail['color'] ?? null ) ? sanitize_hex_color( $detail['color'] ) : '';
			$count  = $detail['count'] ?? null;
			$parent = is_scalar( $detail['parent'] ?? null ) ? (string) $detail['parent'] : '';
			$name   = is_string( $detail['name'] ?? null ) ? trim( $detail['name'] ) : '';

			$parents[ $key ] = '' !== $parent && $parent !== (string) $key && isset( $options[ $parent ] ) ? $parent : '';
			$out[ $key ]     = array(
				'name'   => '' !== $name ? $name : $label,
				'color'  => is_string( $color ) && 7 === strlen( $color ) ? strtolower( $color ) : '',
				'count'  => is_int( $count ) && $count >= 0 ? $count : null,
				'parent' => $parents[ $key ],
				'depth'  => 0,
			);
		}
		foreach ( array_keys( $out ) as $key ) {
			$depth = 0;
			$at    = $parents[ $key ];
			while ( '' !== $at && $depth < self::MAX_DEPTH ) {
				++$depth;
				$at = $parents[ $at ];
			}
			if ( '' !== $at ) {
				// A loop or a chain past the limit: the option stands alone.
				$out[ $key ]['parent'] = '';
				$depth                 = 0;
			}
			$out[ $key ]['depth'] = $depth;
		}
		return $out;
	}

	/**
	 * Every segment offered: `source:option` => "Source: option".
	 *
	 * @return array<string, string>
	 */
	public static function segments(): array {
		$out = array();
		foreach ( self::sources() as $id => $source ) {
			foreach ( $source['options'] as $key => $name ) {
				$out[ $id . ':' . $key ] = $source['label'] . ': ' . $name;
			}
		}
		return $out;
	}

	/**
	 * The accounts in any of the chosen segments, or null when none was
	 * chosen. A source that is gone, or that fails, adds nobody: a notice
	 * never reaches more people than were chosen.
	 *
	 * @param string[] $segments Keys from segments().
	 * @phpstan-param list<string> $segments
	 * @return list<int>|null
	 */
	private static function inSegments( array $segments ): ?array {
		if ( array() === $segments ) {
			return null;
		}
		$chosen = array();
		foreach ( $segments as $segment ) {
			$parts = explode( ':', $segment, 2 );
			if ( 2 === count( $parts ) ) {
				$chosen[ $parts[0] ][] = $parts[1];
			}
		}
		$sources = self::sources();
		$ids     = array();
		foreach ( $chosen as $id => $options ) {
			if ( ! isset( $sources[ $id ] ) ) {
				continue;
			}
			try {
				$found = call_user_func( $sources[ $id ]['users'], $options );
			} catch ( \Throwable $e ) {
				$found = array();
			}
			foreach ( is_array( $found ) ? $found : array() as $user ) {
				if ( is_numeric( $user ) && (int) $user > 0 ) {
					$ids[ (int) $user ] = true;
				}
			}
		}
		return array_keys( $ids );
	}

	/**
	 * The accounts an audience reaches now: those that use the app, narrowed
	 * to the role or the testers, and to the chosen segments (#172).
	 *
	 * @param string   $audience An audience.
	 * @param string[] $segments Keys from segments(); none means no narrowing.
	 * @phpstan-param list<string> $segments
	 * @return list<int>
	 */
	public static function recipients( string $audience, array $segments = array() ): array {
		$seen = new WP_User_Query(
			array(
				'fields'   => 'ID',
				'number'   => -1,
				'meta_key' => Usage::META_AT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- once per notice, on the plugin's own key.
			)
		);
		$ids  = array_values( array_unique( array_merge( Subscriptions::accountIds(), array_map( 'intval', (array) $seen->get_results() ) ) ) );
		sort( $ids );
		$members = self::inSegments( $segments );
		if ( null !== $members ) {
			$ids = array_values( array_intersect( $ids, $members ) );
		}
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
	 * @param array<string, mixed> $input `title`, `body`, `url`, `audience`, `segments` (keys from segments()), and `at` (a Unix UTC timestamp, 0 for now).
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
		$offered  = self::segments();
		$segments = array();
		foreach ( (array) ( $input['segments'] ?? array() ) as $segment ) {
			if ( ! is_string( $segment ) || ! isset( $offered[ $segment ] ) ) {
				return new WP_Error( 'site_pwa_notice_segment', __( 'A group chosen is no longer offered. Choose again.', 'site-pwa' ) );
			}
			$segments[] = $segment;
		}
		$segments = array_values( array_unique( $segments ) );
		$at       = (int) ( $input['at'] ?? 0 );
		if ( $at > 0 && $at < $now - MINUTE_IN_SECONDS ) {
			return new WP_Error( 'site_pwa_notice_past', __( 'The date and time chosen have passed.', 'site-pwa' ) );
		}
		$at = max( $at, $now );
		if ( self::left( $at ) <= 0 ) {
			return new WP_Error( 'site_pwa_notice_limit', __( 'The limit of notices for that day is reached. It can be changed under Settings → Site PWA → Notifications.', 'site-pwa' ) );
		}

		$notice = array(
			'id'             => wp_generate_uuid4(),
			'title'          => $title,
			'body'           => mb_substr( sanitize_text_field( (string) ( $input['body'] ?? '' ) ), 0, Dispatch::BODY_MAX ),
			'url'            => $url,
			'audience'       => $audience,
			'segments'       => $segments,
			'segment_labels' => array_map( static fn( string $segment ): string => $offered[ $segment ], $segments ),
			'at'             => $at,
			'by'             => $by,
			'status'         => self::SCHEDULED,
			'count'          => 0,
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
		$accounts = self::recipients( $notice['audience'], $notice['segments'] );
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
	 * @return list<array{id: string, title: string, body: string, url: string, audience: string, segments: list<string>, segment_labels: list<string>, at: int, by: int, status: string, count: int}>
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
				'id'             => $entry['id'],
				'title'          => $entry['title'],
				'body'           => (string) ( $entry['body'] ?? '' ),
				'url'            => (string) ( $entry['url'] ?? '' ),
				'audience'       => (string) ( $entry['audience'] ?? '' ),
				'segments'       => self::strings( $entry['segments'] ?? array() ),
				'segment_labels' => self::strings( $entry['segment_labels'] ?? array() ),
				'at'             => $entry['at'],
				'by'             => (int) ( $entry['by'] ?? 0 ),
				'status'         => in_array( $status, array( self::SCHEDULED, self::SENT, self::CANCELLED ), true ) ? $status : self::SENT,
				'count'          => (int) ( $entry['count'] ?? 0 ),
			);
		}
		return $list;
	}

	/**
	 * The strings of a stored list.
	 *
	 * @param mixed $value A stored value.
	 * @return list<string>
	 */
	private static function strings( $value ): array {
		return array_values( array_filter( is_array( $value ) ? $value : array(), 'is_string' ) );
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
