<?php
/**
 * Quiet hours: when notifications wait for the morning.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Push;

use SitePwa\Settings;

/**
 * Quiet hours (#296). Inside the window set by `quiet_start` and `quiet_end`
 * (the site's time zone; a window may cross midnight), a message is held
 * until the window ends instead of waking a phone at night. One urgent
 * message per account per night still goes at once, because an urgent
 * message is a moment that is over in minutes; a second one that night is
 * held like any other. A held message past its `ttl` is dropped when its time
 * comes, so a call that no longer matters never arrives in the morning.
 *
 * The night an account last spent its urgent message is the one thing kept,
 * in the `site_pwa_urgent_night` user meta, as the date the night began.
 */
final class Quiet {

	/**
	 * The user meta holding the night an account's urgent message went.
	 */
	public const META = 'site_pwa_urgent_night';

	/**
	 * The default window, in the site's time zone.
	 */
	public const START = '22:00';
	public const END   = '07:00';

	/**
	 * Whether quiet hours hold at this moment.
	 *
	 * @param int $now A Unix timestamp.
	 */
	public static function active( int $now ): bool {
		$window = self::window();
		if ( null === $window ) {
			return false;
		}
		[ $start, $end ] = $window;
		$minute          = self::minute( $now );
		return $start < $end
			? $minute >= $start && $minute < $end
			: $minute >= $start || $minute < $end;
	}

	/**
	 * When the window that holds now ends: the next moment at `quiet_end`
	 * after now, in the site's time zone.
	 *
	 * @param int $now A Unix timestamp.
	 */
	public static function endsAt( int $now ): int {
		$end    = self::window()[1] ?? self::minutes( self::END );
		$moment = self::local( $now )->setTime( intdiv( $end, 60 ), $end % 60 );
		if ( $moment->getTimestamp() <= $now ) {
			$moment = $moment->modify( '+1 day' );
		}
		return $moment->getTimestamp();
	}

	/**
	 * The night a moment belongs to: the date its window began, so 23:00 and
	 * 03:00 of one night are the same night.
	 *
	 * @param int $now A Unix timestamp.
	 */
	public static function night( int $now ): string {
		$local  = self::local( $now );
		$window = self::window();
		if ( null !== $window && $window[0] > $window[1] && self::minute( $now ) < $window[1] ) {
			$local = $local->modify( '-1 day' );
		}
		return $local->format( 'Y-m-d' );
	}

	/**
	 * Take an account's urgent message for this night: true, and the night
	 * marked spent, the first time; false after that.
	 *
	 * @param int $user The account.
	 * @param int $now  A Unix timestamp.
	 */
	public static function takeUrgent( int $user, int $now ): bool {
		$night = self::night( $now );
		if ( get_user_meta( $user, self::META, true ) === $night ) {
			return false;
		}
		update_user_meta( $user, self::META, $night );
		return true;
	}

	/**
	 * The window in minutes of the day, or null while quiet hours are off or
	 * the window is empty (the same start and end).
	 *
	 * @return array{0: int, 1: int}|null
	 */
	private static function window(): ?array {
		$settings = Settings::get();
		if ( ! $settings['quiet_hours'] ) {
			return null;
		}
		$start = self::minutes( $settings['quiet_start'] );
		$end   = self::minutes( $settings['quiet_end'] );
		return $start === $end ? null : array( $start, $end );
	}

	/**
	 * `HH:MM` as minutes of the day.
	 *
	 * @param string $time A time Settings validated.
	 */
	private static function minutes( string $time ): int {
		[ $hours, $minutes ] = array_map( 'intval', explode( ':', $time ) + array( '0', '0' ) );
		return $hours * 60 + $minutes;
	}

	/**
	 * The minute of the day a moment is, in the site's time zone.
	 *
	 * @param int $now A Unix timestamp.
	 */
	private static function minute( int $now ): int {
		$local = self::local( $now );
		return (int) $local->format( 'G' ) * 60 + (int) $local->format( 'i' );
	}

	/**
	 * A moment in the site's time zone.
	 *
	 * @param int $now A Unix timestamp.
	 */
	private static function local( int $now ): \DateTimeImmutable {
		return ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( wp_timezone() );
	}
}
