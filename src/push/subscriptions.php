<?php
/**
 * Push subscriptions, per account and device.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

use WP_User_Query;

/**
 * The browsers an account turned notifications on in, kept in one user meta
 * value: the push service endpoint and the two keys RFC 8291 needs, and when
 * it was added. A browser is a device, so an account has a few at most.
 *
 * An endpoint belongs to one account: a phone that signs in as someone else
 * and turns notifications on moves its endpoint to the new account, so the
 * first one's notifications never reach the second person.
 *
 * @phpstan-type Subscription array{endpoint: string, p256dh: string, auth: string, created: int}
 */
final class Subscriptions {

	/**
	 * User meta key. Deleted from every account by uninstall.php.
	 */
	public const META = 'site_pwa_push';

	/**
	 * The most devices kept per account; the oldest goes first.
	 */
	public const MAX = 10;

	/**
	 * Wire the privacy tools. Default priority: WordPress lists exporters and
	 * erasers only on its privacy screens.
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
	}

	/**
	 * The privacy exporter.
	 *
	 * @param array<string, mixed> $exporters The exporters.
	 * @return array<string, mixed>
	 */
	public static function exporters( array $exporters ): array {
		$exporters['site-pwa-push'] = array(
			'exporter_friendly_name' => __( 'App notifications', 'site-pwa' ),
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
		$erasers['site-pwa-push'] = array(
			'eraser_friendly_name' => __( 'App notifications', 'site-pwa' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export an account's devices: when each turned notifications on, and its
	 * push service. The endpoint and keys are not exported: they are the
	 * device's address for notifications, which a copy should not carry.
	 *
	 * @param string $email The account's email.
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public static function export( string $email ): array {
		$user = get_user_by( 'email', $email );
		$data = array();
		if ( $user instanceof \WP_User && $user->ID > 0 ) {
			foreach ( self::all( (int) $user->ID ) as $i => $item ) {
				$data[] = array(
					'group_id'    => 'site-pwa-push',
					'group_label' => __( 'App notifications', 'site-pwa' ),
					'item_id'     => 'site-pwa-push-' . $user->ID . '-' . $i,
					'data'        => array(
						array(
							'name'  => __( 'Turned on', 'site-pwa' ),
							'value' => (string) wp_date( 'Y-m-d H:i', $item['created'] ),
						),
						array(
							'name'  => __( 'Push service', 'site-pwa' ),
							'value' => (string) wp_parse_url( $item['endpoint'], PHP_URL_HOST ),
						),
					),
				);
			}
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erase an account's devices and its choice of kinds.
	 *
	 * @param string $email The account's email.
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public static function erase( string $email ): array {
		$user    = get_user_by( 'email', $email );
		$removed = false;
		if ( $user instanceof \WP_User ) {
			$removed = array() !== self::all( (int) $user->ID ) || '' !== get_user_meta( (int) $user->ID, Types::META, true );
			delete_user_meta( (int) $user->ID, self::META );
			delete_user_meta( (int) $user->ID, Types::META );
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * An account's subscriptions.
	 *
	 * @param int $user The account.
	 * @return list<array{endpoint: string, p256dh: string, auth: string, created: int}>
	 */
	public static function all( int $user ): array {
		$stored = get_user_meta( $user, self::META, true );
		$list   = array();
		foreach ( is_array( $stored ) ? $stored : array() as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['endpoint'], $item['p256dh'], $item['auth'] ) ) {
				continue;
			}
			$list[] = array(
				'endpoint' => (string) $item['endpoint'],
				'p256dh'   => (string) $item['p256dh'],
				'auth'     => (string) $item['auth'],
				'created'  => (int) ( $item['created'] ?? 0 ),
			);
		}
		return $list;
	}

	/**
	 * Keep a browser's subscription for an account.
	 *
	 * @param int    $user     The account.
	 * @param string $endpoint The push service endpoint.
	 * @param string $p256dh   The browser's public key, base64url.
	 * @param string $auth     The browser's auth secret, base64url.
	 * @return bool Whether it is valid and kept.
	 */
	public static function add( int $user, string $endpoint, string $p256dh, string $auth ): bool {
		if ( $user <= 0 || ! Sender::allowed( $endpoint ) || 65 !== strlen( Ec::unb64url( $p256dh ) ) || 16 !== strlen( Ec::unb64url( $auth ) ) ) {
			return false;
		}
		foreach ( self::holders( $endpoint ) as $other ) {
			if ( $other !== $user ) {
				self::remove( $other, $endpoint );
			}
		}
		$list   = array_values( array_filter( self::all( $user ), static fn( array $item ): bool => $item['endpoint'] !== $endpoint ) );
		$list[] = array(
			'endpoint' => $endpoint,
			'p256dh'   => $p256dh,
			'auth'     => $auth,
			'created'  => time(),
		);
		update_user_meta( $user, self::META, array_slice( $list, -self::MAX ) );
		return true;
	}

	/**
	 * Forget a browser's subscription.
	 *
	 * @param int    $user     The account.
	 * @param string $endpoint The endpoint.
	 * @return bool Whether one was there.
	 */
	public static function remove( int $user, string $endpoint ): bool {
		if ( $user < 1 ) {
			return false;
		}
		$list = self::all( $user );
		$kept = array_values( array_filter( $list, static fn( array $item ): bool => $item['endpoint'] !== $endpoint ) );
		if ( count( $kept ) === count( $list ) ) {
			return false;
		}
		if ( array() === $kept ) {
			delete_user_meta( $user, self::META );
		} else {
			update_user_meta( $user, self::META, $kept );
		}
		return true;
	}

	/**
	 * How many accounts have notifications on in at least one browser.
	 */
	public static function accounts(): int {
		$query = new WP_User_Query(
			array(
				'fields'      => 'ID',
				'number'      => 1,
				'count_total' => true,
				'meta_key'    => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- an admin screen's count, on the plugin's own key.
			)
		);
		return (int) $query->get_total();
	}

	/**
	 * The accounts with notifications on in at least one browser (#140).
	 *
	 * @return list<int>
	 */
	public static function accountIds(): array {
		$query = new WP_User_Query(
			array(
				'fields'   => 'ID',
				'number'   => -1,
				'meta_key' => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- once per announced post, on the plugin's own key.
			)
		);
		return array_values( array_map( 'intval', (array) $query->get_results() ) );
	}

	/**
	 * The accounts that hold an endpoint.
	 *
	 * @param string $endpoint The endpoint.
	 * @return list<int>
	 */
	private static function holders( string $endpoint ): array {
		$query = new WP_User_Query(
			array(
				'fields'     => 'ID',
				'number'     => -1,
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only when a browser turns notifications on.
					array(
						'key'     => self::META,
						'value'   => $endpoint,
						'compare' => 'LIKE',
					),
				),
			)
		);
		return array_values( array_map( 'intval', (array) $query->get_results() ) );
	}
}
