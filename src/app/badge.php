<?php
/**
 * The count on the installed app's icon.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use WP_REST_Response;
use WP_User;

/**
 * Plugins put a number on the installed app's icon (#141): what is waiting
 * for the person, such as a call to answer. Each consumer adds its own count
 * under its own key, and the app shows the sum.
 *
 * Example:
 *     add_filter( 'site_pwa_badge', static function ( array $counts, WP_User $user, int $api ): array {
 *         $counts['my-plugin'] = my_plugin_pending_count( $user->ID );
 *         return $counts;
 *     }, 10, 3 );
 *
 * The app asks when the installed app opens and when it comes back
 * (`assets/js/badge.js`), through `GET site-pwa/v1/badge`, and a push may
 * carry the new count while the app is closed. A key per consumer, rather
 * than a list, keeps one plugin from counting twice when a filter runs twice.
 * It is not part of `site_pwa_home`, which builds the whole home screen: the
 * badge is asked on every return, so it asks for nothing else.
 */
final class Badge {

	/**
	 * The filter consumers hook.
	 */
	public const FILTER = 'site_pwa_badge';

	/**
	 * The contract's version, passed as the filter's third argument.
	 */
	public const API_VERSION = 1;

	/**
	 * The REST route that answers the count.
	 */
	public const REST_ROUTE = '/badge';

	/**
	 * Script handle.
	 */
	public const HANDLE = 'site-pwa-icon-badge';

	/**
	 * The highest count shown: the icon has no room for more.
	 */
	public const MAX = 999;

	/**
	 * Wire the route.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'route' ) );
	}

	/**
	 * Register `GET site-pwa/v1/badge`.
	 */
	public static function route(): void {
		register_rest_route(
			Usage::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'answer' ),
				'permission_callback' => array( Usage::class, 'allowed' ),
			)
		);
	}

	/**
	 * The current account's count.
	 */
	public static function answer(): WP_REST_Response {
		$response = new WP_REST_Response( array( 'count' => self::count( wp_get_current_user() ) ), 200 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * The sum of the consumers' counts for an account, from 0 to MAX. A count
	 * that is not a whole number of zero or more is left out.
	 *
	 * @param WP_User $user The account.
	 */
	public static function count( WP_User $user ): int {
		if ( $user->ID <= 0 ) {
			return 0;
		}
		/**
		 * Put a count on the installed app's icon.
		 *
		 * @param array   $counts Consumer key => count.
		 * @param WP_User $user   The signed-in user.
		 * @param int     $api    The contract's version.
		 */
		$counts = apply_filters( 'site_pwa_badge', array(), $user, self::API_VERSION );
		$total  = 0;
		foreach ( is_array( $counts ) ? $counts : array() as $count ) {
			if ( is_int( $count ) && $count > 0 ) {
				$total += $count;
			}
		}
		return min( $total, self::MAX );
	}

	/**
	 * The script's attributes: the route and the REST nonce.
	 */
	public static function attributes(): string {
		return sprintf(
			' data-url="%s" data-nonce="%s"',
			esc_url( rest_url( Usage::REST_NAMESPACE . self::REST_ROUTE ) ),
			esc_attr( wp_create_nonce( 'wp_rest' ) )
		);
	}
}
