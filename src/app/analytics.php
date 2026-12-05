<?php
/**
 * Google Analytics on the app's screens.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use SitePwa\Plugin;
use SitePwa\Settings;

/**
 * Counts the app's screens in the site's GA4 property (#216).
 *
 * The frame never loads the site's analytics plugin on its own screens, so
 * with the setting on and a GA4 measurement ID the app measures itself:
 *
 * - Nothing loads unless this device agreed. The choice is the
 *   `site_pwa_stats` cookie ('1' or '0'), written by the Preferences switch;
 *   a device that never chose follows the administrator's default. The
 *   cookie is read on the server, so a device that said no gets no script
 *   and no request to Google at all. App pages are never cached, which is
 *   what makes a per-device answer safe.
 * - Google receives no user id, the screen's address (a post's permalink
 *   for a post, so site and app add up on one row) and `surface: app`;
 *   every advertising consent stays denied.
 * - While the setting is on, another plugin's Google tag is taken off the
 *   app's screens (a post in the app loads every plugin), so a page is never
 *   counted twice and a device that said no is not measured by someone else.
 */
final class Analytics {

	/**
	 * The script's handle.
	 */
	public const HANDLE = 'site-pwa-analytics';

	/**
	 * The cookie that keeps this device's choice.
	 */
	public const COOKIE = 'site_pwa_stats';

	/**
	 * The shape of a GA4 measurement ID.
	 */
	private const ID_PATTERN = '/^G-[A-Z0-9]{4,20}$/';

	/**
	 * Script sources that send to Google Analytics: gtag.js, Tag Manager and
	 * the retired analytics.js.
	 */
	private const GOOGLE_TAG = '#//(www\.)?(googletagmanager\.com/(gtag/js|gtm\.js)|google-analytics\.com/(analytics|ga)\.js)#i';

	/**
	 * A measurement ID in GA4's shape, upper-cased, or '' for anything else.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function id( $value ): string {
		$id = strtoupper( trim( is_scalar( $value ) ? (string) $value : '' ) );
		return 1 === preg_match( self::ID_PATTERN, $id ) ? $id : '';
	}

	/**
	 * The measurement ID in use: '' while the setting is off or has no ID.
	 */
	public static function measurementId(): string {
		$settings = Settings::get();
		return $settings['analytics'] ? $settings['analytics_id'] : '';
	}

	/**
	 * Whether the app's screens are measured at all.
	 */
	public static function enabled(): bool {
		return '' !== self::measurementId();
	}

	/**
	 * Whether this device agreed: its own choice, else the default.
	 */
	public static function consented(): bool {
		$choice = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( wp_unslash( (string) $_COOKIE[ self::COOKIE ] ) ) : '';
		if ( '1' === $choice || '0' === $choice ) {
			return '1' === $choice;
		}
		return Settings::get()['analytics_default'];
	}

	/**
	 * Take other Google tags off an app screen; Frame::isolate() calls it.
	 */
	public static function isolate(): void {
		if ( ! self::enabled() ) {
			return;
		}
		$scripts = wp_scripts();
		foreach ( $scripts->queue as $handle ) {
			$dependency = $scripts->registered[ $handle ] ?? null;
			if ( null !== $dependency && 1 === preg_match( self::GOOGLE_TAG, (string) $dependency->src ) ) {
				$scripts->dequeue( $handle );
			}
		}
	}

	/**
	 * Enqueue the script on an app screen, only where this device agreed;
	 * Frame::enqueue() calls it only there.
	 */
	public static function enqueue(): void {
		if ( ! self::enabled() || ! self::consented() ) {
			return;
		}
		$js = Plugin::asset( 'assets/js/analytics.js' );
		wp_enqueue_script(
			self::HANDLE,
			Plugin::url() . $js,
			array(),
			Plugin::assetVersion( $js ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * The script's attributes: the measurement ID and, for a post, its
	 * permalink.
	 */
	public static function attributes(): string {
		$post     = 'post' === Routes::current() ? Content::current() : null;
		$location = null === $post ? '' : (string) get_permalink( $post );
		return sprintf(
			' data-id="%s"%s',
			esc_attr( self::measurementId() ),
			'' === $location ? '' : sprintf( ' data-location="%s"', esc_url( $location ) )
		);
	}
}
