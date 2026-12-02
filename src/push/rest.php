<?php
/**
 * The REST routes the app's Preferences screen uses for notifications.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

use SitePwa\App\Access;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `site-pwa/v1/push/…`: keep or forget this browser's subscription, send a
 * test to the signed-in account's own devices, and switch a kind on or off.
 * Every route runs as the signed-in account (cookie and REST nonce) and acts
 * on that account only: no route takes a user id. The one exception is the
 * count of a tap (#142), which the service worker sends without a session
 * and which names no account at all.
 */
final class Rest {

	/**
	 * The namespace.
	 */
	public const NAMESPACE = 'site-pwa/v1';

	/**
	 * Wire the routes.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/push/subscription',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'subscribe' ),
					'permission_callback' => array( self::class, 'mayUse' ),
					'args'                => array(
						'endpoint' => array(
							'type'     => 'string',
							'required' => true,
						),
						'keys'     => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( self::class, 'unsubscribe' ),
					'permission_callback' => 'is_user_logged_in',
					'args'                => array(
						'endpoint' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/push/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'test' ),
				'permission_callback' => array( self::class, 'mayUse' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/push/types',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'type' ),
				'permission_callback' => 'is_user_logged_in',
				'args'                => array(
					'type' => array(
						'type'     => 'string',
						'required' => true,
					),
					'on'   => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			)
		);      // A tap on a notification (#142). Public on purpose: the service worker
		// posts without a REST nonce. What it carries is signed by the site
		// and counted once, and it names no account.
		register_rest_route(
			self::NAMESPACE,
			Stats::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'opened' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'n' => array(
						'type'     => 'string',
						'required' => true,
					),
					't' => array(
						'type'    => 'string',
						'default' => '',
					),
					'd' => array(
						'type'     => 'string',
						'required' => true,
					),
					's' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Count a tap. The answer is the same whether it counted or not, so a
	 * caller learns nothing from it.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	public static function opened( WP_REST_Request $request ): WP_REST_Response {
		Stats::opened( (string) $request['n'], (string) $request['t'], (string) $request['d'], (string) $request['s'] );
		return new WP_REST_Response( null, 204 );
	}

	/**
	 * A signed-in account the app is there for, with push on.
	 */
	public static function mayUse(): bool {
		return is_user_logged_in() && Access::allows() && Dispatch::enabled();
	}

	/**
	 * Keep this browser's subscription.
	 *
	 * @param WP_REST_Request $request The request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public static function subscribe( WP_REST_Request $request ): WP_REST_Response {
		$keys = (array) $request->get_param( 'keys' );
		$kept = Subscriptions::add(
			get_current_user_id(),
			(string) $request->get_param( 'endpoint' ),
			is_string( $keys['p256dh'] ?? null ) ? $keys['p256dh'] : '',
			is_string( $keys['auth'] ?? null ) ? $keys['auth'] : ''
		);
		return new WP_REST_Response( array( 'subscribed' => $kept ), $kept ? 200 : 400 );
	}

	/**
	 * Forget this browser's subscription.
	 *
	 * @param WP_REST_Request $request The request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public static function unsubscribe( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( array( 'removed' => Subscriptions::remove( get_current_user_id(), (string) $request->get_param( 'endpoint' ) ) ), 200 );
	}

	/**
	 * Send the test message to the account's own devices, now.
	 */
	public static function test(): WP_REST_Response {
		return new WP_REST_Response( array( 'sent' => Dispatch::deliver( get_current_user_id(), Dispatch::test() ) ), 200 );
	}

	/**
	 * Switch a kind on or off for the account.
	 *
	 * @param WP_REST_Request $request The request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public static function type( WP_REST_Request $request ): WP_REST_Response {
		$kept = Types::set( get_current_user_id(), sanitize_key( (string) $request->get_param( 'type' ) ), (bool) $request->get_param( 'on' ) );
		return new WP_REST_Response( array( 'saved' => $kept ), $kept ? 200 : 400 );
	}
}
