<?php
/**
 * Who opens the installed app, and when.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use WP_REST_Request;
use WP_REST_Response;
use WP_User;
use WP_User_Query;

/**
 * Records the last opening of the installed app per account (#112).
 *
 * A phone never tells the site that the app was removed, and nothing runs
 * while the app is closed, so installs cannot be counted. What can be is who
 * opened the installed app, and when: assets/js/usage.js posts to the REST
 * route at most once a day, only when the page runs installed.
 *
 * Per account the site keeps the time of the last opening and the kind of
 * device, in two user meta keys, and nothing else: no history, IP, model or
 * device identifier. WordPress deletes them with the account; they join the
 * personal data export and erasure, and uninstall.php deletes them.
 */
final class Usage {

	/**
	 * User meta: the last opening of the installed app (Unix UTC seconds).
	 */
	public const META_AT = 'site_pwa_seen_at';

	/**
	 * User meta: the kind of device of that opening.
	 */
	public const META_PLATFORM = 'site_pwa_seen_platform';

	/**
	 * The kinds of device.
	 */
	public const ANDROID  = 'android';
	public const IOS      = 'ios';
	public const DESKTOP  = 'desktop';
	public const PLATFORM = array( self::ANDROID, self::IOS, self::DESKTOP );

	/**
	 * The REST namespace and route.
	 */
	public const REST_NAMESPACE = 'site-pwa/v1';
	public const REST_ROUTE     = '/seen';

	/**
	 * The periods the screen filters by, in days, and the one beyond them.
	 */
	public const PERIODS = array( 7, 30, 90 );
	public const STALE   = 'stale';

	/**
	 * The script handle.
	 */
	public const HANDLE = 'site-pwa-usage';

	/**
	 * Wire the route and the privacy tools.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'route' ) );
		// Default priority: WordPress lists the exporters and erasers only
		// on the privacy screens and their AJAX requests.
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
		// admin_init is where WordPress collects the policy guide's texts.
		add_action( 'admin_init', array( self::class, 'policy' ) );
	}

	/**
	 * Register `POST site-pwa/v1/seen`.
	 */
	public static function route(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'seen' ),
				'permission_callback' => array( self::class, 'allowed' ),
				'args'                => array(
					'platform' => array(
						'type'     => 'string',
						'enum'     => self::PLATFORM,
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Only a signed-in account the app is there for records an opening. The
	 * REST API's cookie authentication has checked the nonce by then: without
	 * it the request runs as a visitor.
	 */
	public static function allowed(): bool {
		return is_user_logged_in() && Access::allows();
	}

	/**
	 * Record the current account's opening.
	 *
	 * @param WP_REST_Request $request The request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public static function seen( WP_REST_Request $request ): WP_REST_Response {
		$recorded = self::record( get_current_user_id(), (string) $request->get_param( 'platform' ) );
		return new WP_REST_Response( array( 'recorded' => $recorded ), 200 );
	}

	/**
	 * Keep an account's last opening. Written at most once per UTC day and
	 * kind of device, so the script's own once-a-day limit is not the only one.
	 *
	 * @param int      $user     The account.
	 * @param string   $platform One of PLATFORM.
	 * @param int|null $now    The time, for tests.
	 * @return bool Whether anything was written.
	 */
	public static function record( int $user, string $platform, ?int $now = null ): bool {
		if ( $user <= 0 || ! in_array( $platform, self::PLATFORM, true ) ) {
			return false;
		}
		$now  = $now ?? time();
		$last = self::last( $user );
		if ( null !== $last && gmdate( 'Y-m-d', $last['at'] ) === gmdate( 'Y-m-d', $now ) && $last['platform'] === $platform ) {
			return false;
		}
		update_user_meta( $user, self::META_AT, $now );
		update_user_meta( $user, self::META_PLATFORM, $platform );
		return true;
	}

	/**
	 * An account's last opening, or null when it never opened the app.
	 *
	 * @param int $user The account.
	 * @return array{at: int, platform: string}|null
	 */
	public static function last( int $user ): ?array {
		$at = (int) get_user_meta( $user, self::META_AT, true );
		if ( $at <= 0 ) {
			return null;
		}
		$platform = (string) get_user_meta( $user, self::META_PLATFORM, true );
		return array(
			'at'       => $at,
			'platform' => in_array( $platform, self::PLATFORM, true ) ? $platform : self::DESKTOP,
		);
	}

	/**
	 * How many accounts opened the app in the last `$days` days, optionally
	 * on one kind of device.
	 *
	 * @param int         $days     The period.
	 * @param string|null $platform One of PLATFORM, or null for all.
	 * @param int|null    $now      The time, for tests.
	 */
	public static function count( int $days, ?string $platform = null, ?int $now = null ): int {
		$query = new WP_User_Query(
			array(
				'fields'      => 'ID',
				'number'      => 1,
				'count_total' => true,
				'meta_query'  => self::metaQuery( (string) $days, $platform, $now ?? time() ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an admin screen's count, on keys only this plugin writes.
			)
		);
		return (int) $query->get_total();
	}

	/**
	 * One page of the accounts that opened the app in a period, the most
	 * recent first.
	 *
	 * @param string   $period One of PERIODS as a string, or STALE.
	 * @param string   $search A name, login or email, or ''.
	 * @param int      $page   The page, from 1.
	 * @param int      $per    Rows per page; 0 for all (the CSV).
	 * @param int|null $now    The time, for tests.
	 * @return array{total: int, rows: list<array{user: WP_User, at: int, platform: string}>}
	 */
	public static function people( string $period, string $search = '', int $page = 1, int $per = 20, ?int $now = null ): array {
		$args   = array(
			'meta_key'    => self::META_AT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- sorts by the plugin's own key, on an admin screen.
			'orderby'     => 'meta_value_num',
			'order'       => 'DESC',
			'number'      => $per > 0 ? $per : -1,
			'paged'       => max( 1, $page ),
			'count_total' => true,
			'meta_query'  => self::metaQuery( self::period( $period ), null, $now ?? time() ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an admin screen's list, on keys only this plugin writes.
		);
		$search = trim( $search );
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}
		$query = new WP_User_Query( $args );
		$rows  = array();
		foreach ( (array) $query->get_results() as $user ) {
			if ( ! $user instanceof WP_User ) {
				continue;
			}
			$last = self::last( (int) $user->ID );
			if ( null !== $last ) {
				$rows[] = array( 'user' => $user ) + $last;
			}
		}
		return array(
			'total' => (int) $query->get_total(),
			'rows'  => $rows,
		);
	}

	/**
	 * A period as the screen accepts it: one of PERIODS, or STALE; anything
	 * else is 30 days.
	 *
	 * @param string $period The requested period.
	 */
	public static function period( string $period ): string {
		if ( self::STALE === $period || in_array( (int) $period, self::PERIODS, true ) ) {
			return self::STALE === $period ? self::STALE : (string) (int) $period;
		}
		return '30';
	}

	/**
	 * The meta query for a period.
	 *
	 * @param string      $period Days as a string, or STALE.
	 * @param string|null $platform One of PLATFORM, or null for all.
	 * @param int         $now    The time.
	 * @return array<int|string, mixed>
	 */
	private static function metaQuery( string $period, ?string $platform, int $now ): array {
		$days  = self::STALE === $period ? 90 : max( 1, (int) $period );
		$query = array(
			'relation' => 'AND',
			array(
				'key'     => self::META_AT,
				'value'   => $now - $days * DAY_IN_SECONDS,
				'compare' => self::STALE === $period ? '<' : '>=',
				'type'    => 'NUMERIC',
			),
		);
		if ( null !== $platform ) {
			$query[] = array(
				'key'   => self::META_PLATFORM,
				'value' => $platform,
			);
		}
		return $query;
	}

	/**
	 * The script's URL and nonce, as attributes of its tag.
	 */
	public static function attributes(): string {
		return sprintf(
			' data-url="%s" data-nonce="%s"',
			esc_url( rest_url( self::REST_NAMESPACE . self::REST_ROUTE ) ),
			esc_attr( wp_create_nonce( 'wp_rest' ) )
		);
	}

	/**
	 * The privacy exporter.
	 *
	 * @param array<string, mixed> $exporters The exporters.
	 * @return array<string, mixed>
	 */
	public static function exporters( array $exporters ): array {
		$exporters['site-pwa-usage'] = array(
			'exporter_friendly_name' => __( 'App usage', 'site-pwa' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * The privacy eraser.
	 *
	 * @param array<string, mixed> $erasers The erasers.
	 * @return array<string, mixed>
	 */
	public static function erasers( array $erasers ): array {
		$erasers['site-pwa-usage'] = array(
			'eraser_friendly_name' => __( 'App usage', 'site-pwa' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export an account's last opening.
	 *
	 * @param string $email The account's email.
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public static function export( string $email ): array {
		$user = get_user_by( 'email', $email );
		$last = $user instanceof WP_User ? self::last( (int) $user->ID ) : null;
		if ( null === $last || ! $user instanceof WP_User ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		return array(
			'data' => array(
				array(
					'group_id'    => 'site-pwa-usage',
					'group_label' => __( 'App usage', 'site-pwa' ),
					'item_id'     => 'site-pwa-usage-' . $user->ID,
					'data'        => array(
						array(
							'name'  => __( 'Last opening of the installed app', 'site-pwa' ),
							'value' => wp_date( 'Y-m-d H:i', $last['at'] ),
						),
						array(
							'name'  => __( 'Kind of device', 'site-pwa' ),
							'value' => self::platformLabel( $last['platform'] ),
						),
					),
				),
			),
			'done' => true,
		);
	}

	/**
	 * Erase an account's last opening.
	 *
	 * @param string $email The account's email.
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public static function erase( string $email ): array {
		$user    = get_user_by( 'email', $email );
		$removed = false;
		if ( $user instanceof WP_User && $user->ID > 0 && null !== self::last( (int) $user->ID ) ) {
			delete_user_meta( (int) $user->ID, self::META_AT );
			delete_user_meta( (int) $user->ID, self::META_PLATFORM );
			$removed = true;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Suggest a paragraph for the privacy policy.
	 */
	public static function policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Site PWA', 'site-pwa' ),
			wp_kses_post( wpautop( self::policyText() ) )
		);
	}

	/**
	 * The suggested policy, with the statistics sentence only while the
	 * app's screens are measured (#216).
	 */
	public static function policyText(): string {
		$text = __( 'When you open this site\'s app installed on your phone or computer, the site records the date of that opening and the kind of device (Android, iPhone or computer), keeping only the most recent. It stores no IP address, device model or device identifier. The record is part of your personal data export and erasure, and it is deleted with your account.', 'site-pwa' );
		if ( Analytics::enabled() ) {
			$text .= "\n\n" . __( 'The app\'s screens can be counted with Google Analytics. On a device that shares usage statistics, Google receives the address of the screen opened and technical data from the browser, such as its IP address, and sets its analytics cookies; it does not receive your account, name or e-mail. You can turn this off on the app\'s Preferences, under "Share usage statistics"; a device that does not share them loads nothing from Google. The choice is kept in the site_pwa_stats cookie. Advertising features are off.', 'site-pwa' );
		}
		return $text;
	}

	/**
	 * The name of a kind of device.
	 *
	 * @param string $platform One of PLATFORM.
	 */
	public static function platformLabel( string $platform ): string {
		$labels = array(
			self::ANDROID => __( 'Android', 'site-pwa' ),
			self::IOS     => __( 'iPhone', 'site-pwa' ),
			self::DESKTOP => __( 'Computer', 'site-pwa' ),
		);
		return $labels[ $platform ] ?? $labels[ self::DESKTOP ];
	}
}
