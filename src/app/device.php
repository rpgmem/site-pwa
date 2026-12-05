<?php
/**
 * The phone helpers on a page outside the app.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use SitePwa\Plugin;

/**
 * Lends the device library to a page the app does not draw (#251).
 *
 * The helpers on `window.SitePwa` (keeping the screen on, the display, the
 * camera, location…) were printed by the frame only, so another plugin's own
 * document, such as a check-in code on a projector or a terminal at the
 * door, had to call the browser itself and keep its own copy of each
 * fallback. A plugin now asks for them with one action, the same way it
 * registers screens, and needs no check that Site PWA is there:
 *
 *     do_action( 'site_pwa_device' );
 *
 * The action enqueues device.js and device.css and prints the markup the
 * helpers read (App\Frame prints the same partial), so a page must call it
 * before its footer scripts. It works whatever the app's access setting: the
 * library is not the app. Two filters answer the rest without a function to
 * call: `site_pwa_device_api` the contract's version (0 without the plugin),
 * and `site_pwa_device_assets` the addresses the library may load, for a
 * worker that keeps the page offline.
 */
final class Device {

	/**
	 * The action a page fires to use the helpers.
	 */
	public const ACTION = 'site_pwa_device';

	/**
	 * The filter that answers the contract's version.
	 */
	public const API_FILTER = 'site_pwa_device_api';

	/**
	 * The filter that answers the library's addresses.
	 */
	public const ASSETS_FILTER = 'site_pwa_device_assets';

	/**
	 * The contract's version, `SitePwa.api` in device.js; DeviceTest keeps
	 * the two equal.
	 */
	public const API = 1;

	/**
	 * Handle of the stylesheet. A script and a stylesheet live in separate
	 * registries, but one name for two files costs a lookup at every site.
	 */
	public const STYLE_HANDLE = 'site-pwa-device-css';

	/**
	 * Whether this request asked for the helpers.
	 *
	 * @var bool
	 */
	private static bool $requested = false;

	/**
	 * Whether the markup was printed.
	 *
	 * @var bool
	 */
	private static bool $printed = false;

	/**
	 * Hook the action and the filters.
	 */
	public static function register(): void {
		add_action( self::ACTION, array( self::class, 'request' ) );
		add_filter( self::API_FILTER, array( self::class, 'api' ) );
		add_filter( self::ASSETS_FILTER, array( self::class, 'assets' ) );
		// Before the footer scripts (priority 10 prints them), so the markup
		// is there when device.js runs: the front end's and an own document's
		// wp_print_footer_scripts(), and wp-admin's footer.
		add_action( 'wp_print_footer_scripts', array( self::class, 'footer' ), 5 );
		add_action( 'admin_print_footer_scripts', array( self::class, 'footer' ), 5 );
	}

	/**
	 * Enqueue the library for this request. Inside the app the frame
	 * already has it, so nothing is added there.
	 */
	public static function request(): void {
		if ( Frame::active() ) {
			return;
		}
		self::$requested = true;

		$script = self::script();
		$style  = self::style();
		wp_enqueue_style( self::STYLE_HANDLE, Plugin::url() . $style, array(), Plugin::assetVersion( $style ) );
		wp_enqueue_script( Frame::DEVICE_HANDLE, Plugin::url() . $script, array(), Plugin::assetVersion( $script ), array( 'in_footer' => true ) );
	}

	/**
	 * The contract's version, whatever a lower-priority callback answered.
	 *
	 * @param mixed $version What the filter carried.
	 */
	public static function api( $version ): int {
		unset( $version );
		return self::API;
	}

	/**
	 * The same-site addresses the library may load, as the page requests
	 * them: the script and the stylesheet with their `?ver=`, and the
	 * decoder, which device.js loads by the address in the markup.
	 *
	 * @param mixed $urls What the filter carried.
	 * @return list<string>
	 */
	public static function assets( $urls ): array {
		$urls   = is_array( $urls ) ? array_values( array_filter( $urls, 'is_string' ) ) : array();
		$script = self::script();
		$style  = self::style();
		return array_values(
			array_unique(
				array_merge(
					$urls,
					array(
						add_query_arg( 'ver', Plugin::assetVersion( $script ), Plugin::url() . $script ),
						add_query_arg( 'ver', Plugin::assetVersion( $style ), Plugin::url() . $style ),
						Frame::decoderUrl(),
					)
				)
			)
		);
	}

	/**
	 * Print the markup once, on a request that asked for the helpers.
	 */
	public static function footer(): void {
		if ( ! self::$requested || self::$printed ) {
			return;
		}
		self::$printed = true;
		echo self::markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the partial is built escaped.
	}

	/**
	 * The markup: the account the phone's stored data belongs to, as the
	 * frame prints it in its head, then the helpers' partial.
	 */
	public static function markup(): string {
		$owner = '';
		$user  = wp_get_current_user();
		if ( $user->exists() ) {
			$owner = sprintf( '<meta name="site-pwa-owner" content="%s">' . "\n", esc_attr( Frame::storeOwner( $user ) ) );
		}
		return $owner . '<div class="site-pwa-device">' . Frame::template( 'partial-device', array() ) . "</div>\n";
	}

	/**
	 * Forget this request's state, for the tests.
	 */
	public static function reset(): void {
		self::$requested = false;
		self::$printed   = false;
	}

	/**
	 * The script's path as it loads.
	 */
	private static function script(): string {
		return Plugin::asset( 'assets/js/device.js' );
	}

	/**
	 * The stylesheet's path as it loads.
	 */
	private static function style(): string {
		return Plugin::asset( 'assets/css/device.css' );
	}
}
