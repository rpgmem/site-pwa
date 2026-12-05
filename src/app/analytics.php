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
 * The frame loads only this plugin and its consumers, so the site's own
 * analytics plugin never runs inside the app. With the setting on and a GA4
 * measurement ID, every app screen loads assets/js/analytics.js, which loads
 * gtag.js under Consent Mode v2: analytics storage is denied until the person
 * turns on "Share usage statistics" on this device, so until then Google
 * receives cookieless pings only, and every advertising consent stays denied.
 * No user id is sent, and the page location is the app path alone.
 */
final class Analytics {

	/**
	 * The script's handle.
	 */
	public const HANDLE = 'site-pwa-analytics';

	/**
	 * The localStorage key of the person's choice on this device.
	 */
	public const CONSENT_KEY = 'site-pwa-stats';

	/**
	 * The shape of a GA4 measurement ID.
	 */
	private const ID_PATTERN = '/^G-[A-Z0-9]{4,20}$/';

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
	 * Whether the app's screens are measured.
	 */
	public static function enabled(): bool {
		return '' !== self::measurementId();
	}

	/**
	 * Enqueue the script on an app screen; Frame::enqueue() calls it only
	 * there.
	 */
	public static function enqueue(): void {
		if ( ! self::enabled() ) {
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
	 * The script's attributes: the measurement ID and the consent key.
	 */
	public static function attributes(): string {
		return sprintf(
			' data-id="%s" data-key="%s"',
			esc_attr( self::measurementId() ),
			esc_attr( self::CONSENT_KEY )
		);
	}
}
