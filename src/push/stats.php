<?php
/**
 * How many notifications were sent and opened, per kind and per day.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

/**
 * Aggregate counters for the App usage tab (#142), and nothing per person.
 *
 * - **Sent**: a message one or more of an account's devices took (the push
 *   service accepted it), counted once per account. The test message is not
 *   counted.
 * - **Opened**: a tap on it. Each account's copy carries an `open` address
 *   with a random id and the site's signature over the id, the kind and the
 *   day; the service worker posts to it on a tap. A valid signature and an id
 *   not seen before count one opening, so a forged or replayed tap counts
 *   nothing, and no account, endpoint or device is stored.
 *
 * Kept per UTC day for 90 days in one non-autoloaded option, deleted by
 * uninstall.php. The ids already counted are kept only for the days a tap
 * is still accepted.
 *
 * @phpstan-type Counts array{sent: int, opened: int}
 * @phpstan-type Store array{days: array<string, array<string, array{sent: int, opened: int}>>, used: array<string, array<string, true>>}
 */
final class Stats {

	/**
	 * The option.
	 */
	public const OPTION = 'site_pwa_push_stats';

	/**
	 * Days of counts kept.
	 */
	public const DAYS = 90;

	/**
	 * Days after sending a tap still counts.
	 */
	public const OPEN_DAYS = 7;

	/**
	 * The route a tap reports to, under the push namespace.
	 */
	public const ROUTE = '/push/opened';

	/**
	 * Count a message one of an account's devices took.
	 *
	 * @param string $type Its kind, or ''.
	 */
	public static function sent( string $type ): void {
		$store                          = self::load();
		$day                            = self::today();
		$type                           = sanitize_key( $type );
		$store['days'][ $day ][ $type ] = self::bump( $store['days'][ $day ][ $type ] ?? null, 'sent' );
		self::save( $store );
	}

	/**
	 * The address a tap on an account's copy reports to: a fresh id, the
	 * kind, the day and the site's signature over them.
	 *
	 * @param string $type The kind, or ''.
	 */
	public static function openUrl( string $type ): string {
		$id   = bin2hex( random_bytes( 16 ) );
		$type = sanitize_key( $type );
		$day  = self::today();
		return add_query_arg(
			array(
				'n' => $id,
				't' => $type,
				'd' => $day,
				's' => self::sign( $id, $type, $day ),
			),
			rest_url( Rest::NAMESPACE . self::ROUTE )
		);
	}

	/**
	 * Count a tap, once per id, when its signature holds and its day is
	 * recent.
	 *
	 * @param string   $id   The id.
	 * @param string   $type The kind.
	 * @param string   $day  The day it was sent, `Y-m-d` UTC.
	 * @param string   $sig  The signature.
	 * @param int|null $now  The time, for tests.
	 * @return bool Whether it counted.
	 */
	public static function opened( string $id, string $type, string $day, string $sig, ?int $now = null ): bool {
		$now = $now ?? time();
		if ( 1 !== preg_match( '/^[0-9a-f]{32}$/', $id ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) || sanitize_key( $type ) !== $type ) {
			return false;
		}
		if ( ! hash_equals( self::sign( $id, $type, $day ), $sig ) ) {
			return false;
		}
		$sent = strtotime( $day . ' 00:00:00 UTC' );
		if ( false === $sent || $sent > $now || $now - $sent > self::OPEN_DAYS * DAY_IN_SECONDS ) {
			return false;
		}
		$store = self::load();
		if ( isset( $store['used'][ $day ][ $id ] ) ) {
			return false;
		}
		$store['used'][ $day ][ $id ]   = true;
		$store['days'][ $day ][ $type ] = self::bump( $store['days'][ $day ][ $type ] ?? null, 'opened' );
		self::save( $store, $now );
		return true;
	}

	/**
	 * The totals of the last days, today included.
	 *
	 * @param int      $days How many days.
	 * @param int|null $now  The time, for tests.
	 * @return array{sent: int, opened: int}
	 */
	public static function totals( int $days, ?int $now = null ): array {
		$total = array(
			'sent'   => 0,
			'opened' => 0,
		);
		foreach ( self::byType( $days, $now ) as $counts ) {
			$total['sent']   += $counts['sent'];
			$total['opened'] += $counts['opened'];
		}
		return $total;
	}

	/**
	 * The counts of the last days per kind, the most sent first.
	 *
	 * @param int      $days How many days.
	 * @param int|null $now  The time, for tests.
	 * @return array<string, array{sent: int, opened: int}>
	 */
	public static function byType( int $days, ?int $now = null ): array {
		$from = gmdate( 'Y-m-d', ( $now ?? time() ) - ( $days - 1 ) * DAY_IN_SECONDS );
		$out  = array();
		foreach ( self::load()['days'] as $day => $types ) {
			if ( $day < $from ) {
				continue;
			}
			foreach ( $types as $type => $counts ) {
				$out[ $type ] = array(
					'sent'   => ( $out[ $type ]['sent'] ?? 0 ) + $counts['sent'],
					'opened' => ( $out[ $type ]['opened'] ?? 0 ) + $counts['opened'],
				);
			}
		}
		uasort( $out, static fn( array $a, array $b ): int => $b['sent'] <=> $a['sent'] );
		return $out;
	}

	/**
	 * The share of sent messages opened, as a whole percentage, or null when
	 * nothing was sent.
	 *
	 * @param array{sent: int, opened: int} $counts The counts.
	 */
	public static function rate( array $counts ): ?int {
		return $counts['sent'] > 0 ? (int) round( 100 * min( $counts['opened'], $counts['sent'] ) / $counts['sent'] ) : null;
	}

	/**
	 * The signature over a tap's id, kind and day.
	 *
	 * @param string $id   The id.
	 * @param string $type The kind.
	 * @param string $day  The day.
	 */
	private static function sign( string $id, string $type, string $day ): string {
		return hash_hmac( 'sha256', $id . '|' . $type . '|' . $day, wp_salt( 'nonce' ) );
	}

	/**
	 * Add one to a counter.
	 *
	 * @param mixed  $counts The stored counts.
	 * @param string $key    `sent` or `opened`.
	 * @phpstan-param 'sent'|'opened' $key
	 * @return array{sent: int, opened: int}
	 */
	private static function bump( $counts, string $key ): array {
		$sent   = is_array( $counts ) ? (int) ( $counts['sent'] ?? 0 ) : 0;
		$opened = is_array( $counts ) ? (int) ( $counts['opened'] ?? 0 ) : 0;
		return array(
			'sent'   => 'sent' === $key ? $sent + 1 : $sent,
			'opened' => 'opened' === $key ? $opened + 1 : $opened,
		);
	}

	/**
	 * Today, UTC.
	 */
	private static function today(): string {
		return gmdate( 'Y-m-d' );
	}

	/**
	 * The stored counts, anything in another shape left out.
	 *
	 * @return array{days: array<string, array<string, array{sent: int, opened: int}>>, used: array<string, array<string, true>>}
	 */
	private static function load(): array {
		$stored = get_option( self::OPTION, array() );
		$store  = array(
			'days' => array(),
			'used' => array(),
		);
		if ( ! is_array( $stored ) ) {
			return $store;
		}
		foreach ( is_array( $stored['days'] ?? null ) ? $stored['days'] : array() as $day => $types ) {
			if ( ! is_string( $day ) || ! is_array( $types ) ) {
				continue;
			}
			foreach ( $types as $type => $counts ) {
				if ( is_array( $counts ) ) {
					$store['days'][ $day ][ (string) $type ] = array(
						'sent'   => (int) ( $counts['sent'] ?? 0 ),
						'opened' => (int) ( $counts['opened'] ?? 0 ),
					);
				}
			}
		}
		foreach ( is_array( $stored['used'] ?? null ) ? $stored['used'] : array() as $day => $ids ) {
			if ( is_string( $day ) && is_array( $ids ) ) {
				foreach ( array_keys( $ids ) as $id ) {
					$store['used'][ $day ][ (string) $id ] = true;
				}
			}
		}
		return $store;
	}

	/**
	 * Store the counts, dropping the days past keeping.
	 *
	 * @param array<string, mixed> $store The counts.
	 * @param int|null             $now   The time, for tests.
	 * @phpstan-param Store $store
	 */
	private static function save( array $store, ?int $now = null ): void {
		$now           = $now ?? time();
		$keep          = gmdate( 'Y-m-d', $now - ( self::DAYS - 1 ) * DAY_IN_SECONDS );
		$open          = gmdate( 'Y-m-d', $now - self::OPEN_DAYS * DAY_IN_SECONDS );
		$store['days'] = array_filter( $store['days'], static fn( $day ): bool => (string) $day >= $keep, ARRAY_FILTER_USE_KEY );
		$store['used'] = array_filter( $store['used'], static fn( $day ): bool => (string) $day >= $open, ARRAY_FILTER_USE_KEY );
		ksort( $store['days'] );
		update_option( self::OPTION, $store, false );
	}
}
