<?php
/**
 * The settings screen's dark mode.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Admin;

use SitePwa\Plugin;

/**
 * Settings → Site PWA turns dark with Free Form Certificate's Dark Mode while
 * that plugin is active (#124), as Email Signature Generator and Total Mail
 * Queue do; nothing here requires it. Without FFC the screen stays light,
 * like WordPress's own screens.
 *
 * The mode reaches assets/js/admin-dark.js as an attribute of its tag, and
 * the script puts `site-pwa-admin-dark` on <html> before the first paint; the
 * stylesheet only redefines colour tokens under that class.
 */
final class Theme {

	/**
	 * The script handle.
	 */
	public const HANDLE = 'site-pwa-admin-dark';

	/**
	 * The modes FFC's Dark Mode setting takes.
	 */
	public const MODES = array( 'off', 'on', 'auto' );

	/**
	 * The mode: FFC's while it is active, off otherwise.
	 */
	public static function mode(): string {
		if ( ! defined( 'FFC_VERSION' ) ) {
			return 'off';
		}
		$settings = get_option( 'ffc_settings', array() );
		$mode     = is_array( $settings ) ? ( $settings['dark_mode'] ?? 'off' ) : 'off';
		return is_string( $mode ) && in_array( $mode, self::MODES, true ) ? $mode : 'off';
	}

	/**
	 * Enqueue the script in the head, so the class lands before the first
	 * paint; nothing when the mode is off.
	 */
	public static function enqueue(): void {
		if ( 'off' === self::mode() ) {
			return;
		}
		$file = Plugin::asset( 'assets/js/admin-dark.js' );
		wp_enqueue_script( self::HANDLE, Plugin::url() . $file, array(), Plugin::assetVersion( $file ), array( 'in_footer' => false ) );
		// Default priority: only this handle's tag changes.
		add_filter( 'script_loader_tag', array( self::class, 'tag' ), 10, 2 );
	}

	/**
	 * Hand the script the mode.
	 *
	 * @param string $tag    The script tag.
	 * @param string $handle Its handle.
	 */
	public static function tag( string $tag, string $handle ): string {
		if ( self::HANDLE !== $handle ) {
			return $tag;
		}
		return (string) preg_replace( '/<script\b/', '<script data-mode="' . esc_attr( self::mode() ) . '"', $tag, 1 );
	}
}
