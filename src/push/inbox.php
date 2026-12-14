<?php
/**
 * The notifications an account was sent, kept so a missed one can be found.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

/**
 * More → Notifications (#145) lists the last notices sent to an account,
 * newest first. Each is the same plain message the push carried (title,
 * text, a same-site link, its kind) and when it was sent, kept in one user
 * meta value at delivery time, whether or not a device received it: a person
 * without notifications on still finds what was meant for them. The time the
 * screen was last opened marks what is new.
 *
 * Both keys join the privacy export and erasure, go with the account, and are
 * deleted from every account by uninstall.php.
 *
 * @phpstan-type Entry array{title: string, body: string, url: string, type: string, at: int}
 */
final class Inbox {

	/**
	 * User meta key of the list.
	 */
	public const META = 'site_pwa_inbox';

	/**
	 * User meta key of the last opening of the screen (a Unix UTC timestamp).
	 */
	public const SEEN = 'site_pwa_inbox_seen';

	/**
	 * The most entries kept; the oldest goes first.
	 */
	public const MAX = 30;

	/**
	 * Wire the privacy tools.
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
	}

	/**
	 * Keep a delivered message for an account.
	 *
	 * @param int                  $user    The account.
	 * @param array<string, mixed> $message A message from Dispatch::message().
	 * @param string               $type    Its kind, or ''.
	 */
	public static function add( int $user, array $message, string $type = '' ): void {
		$list = self::all( $user );
		array_unshift(
			$list,
			array(
				'title' => (string) ( $message['title'] ?? '' ),
				'body'  => (string) ( $message['body'] ?? '' ),
				'url'   => (string) ( $message['url'] ?? '' ),
				'type'  => sanitize_key( $type ),
				'at'    => time(),
			)
		);
		update_user_meta( $user, self::META, array_slice( $list, 0, self::MAX ) );
	}

	/**
	 * An account's notices, newest first. Anything stored in another shape
	 * is left out.
	 *
	 * @param int $user The account.
	 * @return list<array{title: string, body: string, url: string, type: string, at: int}>
	 */
	public static function all( int $user ): array {
		$stored = get_user_meta( $user, self::META, true );
		$list   = array();
		foreach ( is_array( $stored ) ? $stored : array() as $entry ) {
			if ( ! is_array( $entry ) || ! is_string( $entry['title'] ?? null ) || '' === $entry['title'] || ! is_int( $entry['at'] ?? null ) ) {
				continue;
			}
			$list[] = array(
				'title' => $entry['title'],
				'body'  => is_string( $entry['body'] ?? null ) ? $entry['body'] : '',
				'url'   => is_string( $entry['url'] ?? null ) ? $entry['url'] : '',
				'type'  => is_string( $entry['type'] ?? null ) ? $entry['type'] : '',
				'at'    => $entry['at'],
			);
		}
		return array_slice( $list, 0, self::MAX );
	}

	/**
	 * How many notices arrived since the screen was last opened.
	 *
	 * @param int $user The account.
	 */
	public static function unread( int $user ): int {
		$seen = (int) get_user_meta( $user, self::SEEN, true );
		return count( array_filter( self::all( $user ), static fn( array $entry ): bool => $entry['at'] > $seen ) );
	}

	/**
	 * The notices as the screen shows them, each marked new or not, and the
	 * screen counted as opened, so they are read from now on.
	 *
	 * @param int $user The account.
	 * @return list<array{title: string, body: string, url: string, type: string, at: int, unread: bool}>
	 */
	public static function open( int $user ): array {
		$seen  = (int) get_user_meta( $user, self::SEEN, true );
		$items = array();
		foreach ( self::all( $user ) as $entry ) {
			$items[] = $entry + array( 'unread' => $entry['at'] > $seen );
		}
		update_user_meta( $user, self::SEEN, time() );
		return $items;
	}

	/**
	 * The privacy exporter.
	 *
	 * @param array<string, mixed> $exporters The exporters.
	 * @return array<string, mixed>
	 */
	public static function exporters( array $exporters ): array {
		$exporters['site-pwa-inbox'] = array(
			'exporter_friendly_name' => __( 'App notifications received', 'site-pwa' ),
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
		$erasers['site-pwa-inbox'] = array(
			'eraser_friendly_name' => __( 'App notifications received', 'site-pwa' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export an account's notices.
	 *
	 * @param string $email The account's email.
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public static function export( string $email ): array {
		$user = get_user_by( 'email', $email );
		$data = array();
		if ( $user instanceof \WP_User && $user->ID > 0 ) {
			foreach ( self::all( (int) $user->ID ) as $i => $entry ) {
				$data[] = array(
					'group_id'    => 'site-pwa-inbox',
					'group_label' => __( 'App notifications received', 'site-pwa' ),
					'item_id'     => 'site-pwa-inbox-' . $user->ID . '-' . $i,
					'data'        => array(
						array(
							'name'  => __( 'Sent', 'site-pwa' ),
							'value' => (string) wp_date( 'Y-m-d H:i', $entry['at'] ),
						),
						array(
							'name'  => __( 'Title', 'site-pwa' ),
							'value' => $entry['title'],
						),
						array(
							'name'  => __( 'Text', 'site-pwa' ),
							'value' => $entry['body'],
						),
						array(
							'name'  => __( 'Link', 'site-pwa' ),
							'value' => $entry['url'],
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
	 * Erase an account's notices, the mark of what was read and the night
	 * its urgent message was spent (#296).
	 *
	 * @param string $email The account's email.
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public static function erase( string $email ): array {
		$user    = get_user_by( 'email', $email );
		$removed = false;
		if ( $user instanceof \WP_User ) {
			$removed = array() !== self::all( (int) $user->ID );
			delete_user_meta( (int) $user->ID, self::META );
			delete_user_meta( (int) $user->ID, self::SEEN );
			// The night its urgent message was spent (#296).
			delete_user_meta( (int) $user->ID, Quiet::META );
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
