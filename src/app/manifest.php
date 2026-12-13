<?php
/**
 * The web app manifest.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use SitePwa\Settings;

/**
 * Builds the manifest that makes the app installable.
 */
final class Manifest {

	/**
	 * The most shortcuts the manifest lists: what Android shows on a long
	 * press of the icon.
	 */
	public const SHORTCUTS = 4;

	/**
	 * The image types a screenshot may be (#308).
	 */
	public const SCREENSHOT_TYPES = array( 'image/png', 'image/jpeg', 'image/webp' );

	/**
	 * Chrome's bounds for a screenshot it shows: each side between these, in
	 * px, and the long side at most SCREENSHOT_RATIO times the short one.
	 */
	public const SCREENSHOT_MIN = 320;

	public const SCREENSHOT_MAX = 3840;

	public const SCREENSHOT_RATIO = 2.3;

	/**
	 * The manifest, as an array for `wp_json_encode()`.
	 *
	 * @return array<string, mixed>
	 */
	public static function data(): array {
		$settings = Settings::get();
		$home     = Routes::url( 'home' );
		// Android paints the installed app's navigation bar from the manifest,
		// fixed when the app is installed or refreshed; the page's theme-color
		// meta only reaches the status bar. A dark site hands the dark ground
		// here. A site that follows the device sends no theme_color, because one
		// manifest serves both phone themes: Chrome then leaves the bar to the
		// phone's own theme.
		$scheme   = Scheme::current();
		$dark     = Scheme::DARK === $scheme;
		$manifest = array(
			'id'                   => $home,
			'name'                 => $settings['name'],
			'short_name'           => $settings['short_name'],
			'start_url'            => $home,
			'scope'                => $home,
			'display'              => 'standalone',
			// A launch on desktop (a shortcut, a link, a shared item, a file)
			// reuses the app's open window, as a notification tap does, instead of
			// opening another (#310). The window is navigated to the launch's
			// address, so the page that loads reads its own launch queue.
			'launch_handler'       => array( 'client_mode' => array( 'navigate-existing', 'auto' ) ),
			'background_color'     => $dark ? Frame::DARK_BAR : $settings['background_color'],
			'lang'                 => (string) get_bloginfo( 'language' ),
			'dir'                  => is_rtl() ? 'rtl' : 'ltr',
			'icons'                => self::icons(),
			'shortcuts'            => self::shortcuts(),
			// The app names itself, so its install page can ask the browser
			// whether it is already installed (getInstalledRelatedApps, #34).
			// It is not preferred over itself: the browser still offers it.
			'related_applications' => array(
				array(
					'platform' => 'webapp',
					'url'      => Routes::url( 'manifest' ),
				),
			),
		);
		// The phone's share sheet lists the app when a plugin names the
		// screen that receives what is shared (#247).
		$share = ShareTarget::manifest();
		if ( null !== $share ) {
			$manifest['share_target'] = $share;
		}
		// The links and files a plugin's screen opens (#249).
		$protocols = Handlers::protocols();
		if ( array() !== $protocols ) {
			$manifest['protocol_handlers'] = $protocols;
		}
		$files = Handlers::files();
		if ( array() !== $files ) {
			$manifest['file_handlers'] = $files;
		}
		// Chrome's richer install dialog on a phone (#308): the description
		// and a carousel of the app's screens. Left out when there is none.
		$description = self::description();
		if ( '' !== $description ) {
			$manifest['description'] = $description;
		}
		$screenshots = self::screenshots();
		if ( array() !== $screenshots ) {
			$manifest['screenshots'] = $screenshots;
		}
		if ( Scheme::AUTO !== $scheme ) {
			$manifest['theme_color'] = $dark ? Frame::DARK_BAR : Identity::current()['accent'];
		}
		return $manifest;
	}

	/**
	 * What the install dialog says about the app (#308): the description set
	 * on the Install tab, or the site's tagline.
	 */
	public static function description(): string {
		$own = Settings::get()['description'];
		if ( '' !== $own ) {
			return $own;
		}
		// WordPress stores the tagline escaped; the manifest is JSON, not HTML.
		$tagline = html_entity_decode( (string) get_bloginfo( 'description' ), ENT_QUOTES, 'UTF-8' );
		return mb_substr( trim( wp_strip_all_tags( $tagline, true ) ), 0, Settings::DESCRIPTION_MAX );
	}

	/**
	 * The screenshots the install dialog shows (#308), from the Media
	 * Library images chosen on the Install tab, in their order.
	 *
	 * An image the browser would not show is left out: one that is gone, of
	 * another type, on another site, or outside Chrome's bounds. A taller
	 * image is a phone screen (`narrow`), a wider one a computer's (`wide`).
	 * The label is the image's alternative text, or its title.
	 *
	 * @return list<array{src: string, sizes: string, type: string, form_factor: string, label: string}>
	 */
	public static function screenshots(): array {
		$shots = array();
		foreach ( Settings::get()['screenshots'] as $id ) {
			$type = (string) get_post_mime_type( $id );
			$full = wp_attachment_is_image( $id ) ? wp_get_attachment_image_src( $id, 'full' ) : false;
			if ( ! is_array( $full ) || ! in_array( $type, self::SCREENSHOT_TYPES, true ) ) {
				continue;
			}
			$src    = Screens::sameSite( $full[0] );
			$width  = (int) $full[1];
			$height = (int) $full[2];
			if ( '' === $src || ! self::fits( $width, $height ) ) {
				continue;
			}
			$label   = trim( wp_strip_all_tags( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) );
			$label   = '' !== $label ? $label : trim( wp_strip_all_tags( get_the_title( $id ) ) );
			$shots[] = array(
				'src'         => $src,
				'sizes'       => $width . 'x' . $height,
				'type'        => $type,
				'form_factor' => $width > $height ? 'wide' : 'narrow',
				'label'       => $label,
			);
		}
		return $shots;
	}

	/**
	 * Whether a screenshot's sides are inside Chrome's bounds.
	 *
	 * @param int $width  Width in px.
	 * @param int $height Height in px.
	 */
	public static function fits( int $width, int $height ): bool {
		$short = min( $width, $height );
		$long  = max( $width, $height );
		return $short >= self::SCREENSHOT_MIN && $long <= self::SCREENSHOT_MAX && $long <= $short * self::SCREENSHOT_RATIO;
	}

	/**
	 * The shortcuts a long press on the installed app's icon offers (#141):
	 * the `nav` screens anyone signed in may open, by position, then News.
	 *
	 * One manifest serves every visitor, and the browser fetches it without
	 * the person's cookies, so a shortcut cannot depend on who holds the
	 * phone: a screen that needs more than `read`, or one a person must
	 * complete first, is left out, and a shortcut that leaves the app's
	 * scope would be ignored by the browser. Home is not listed: the icon
	 * itself opens it.
	 *
	 * Each carries its screen's icon, drawn on the app's accent (#311), once
	 * the picture is on disk; until then, or on a site without GD, it goes
	 * without one and the browser shows the app's icon.
	 *
	 * @return list<array{name: string, short_name: string, url: string, icons?: list<array{src: string, sizes: string, type: string}>}>
	 */
	public static function shortcuts(): array {
		$shortcuts = array();
		foreach ( self::shortcutTargets() as $target ) {
			$shortcut = array(
				'name'       => $target['name'],
				'short_name' => $target['name'],
				'url'        => $target['url'],
			);
			$picture  = ShortcutIcons::url( $target['icon'] );
			if ( null !== $picture ) {
				$shortcut['icons'] = array(
					array(
						'src'   => $picture,
						'sizes' => ShortcutIcons::SIZE . 'x' . ShortcutIcons::SIZE,
						'type'  => 'image/png',
					),
				);
			}
			$shortcuts[] = $shortcut;
		}
		return $shortcuts;
	}

	/**
	 * The icons the shortcuts show, which ShortcutIcons draws.
	 *
	 * @return list<string>
	 */
	public static function shortcutIcons(): array {
		return array_values( array_unique( array_column( self::shortcutTargets(), 'icon' ) ) );
	}

	/**
	 * What the shortcuts open: each screen's label, address and icon, then
	 * News, `SHORTCUTS` at most.
	 *
	 * @return list<array{name: string, url: string, icon: string}>
	 */
	private static function shortcutTargets(): array {
		$scope   = Routes::url( 'home' );
		$screens = array_filter(
			Screens::all(),
			static fn( array $screen ): bool => 'nav' === $screen['place'] && 'read' === $screen['capability'] && null === $screen['required']
		);
		usort(
			$screens,
			static fn( array $a, array $b ): int => array( $a['position'], $a['label'] ) <=> array( $b['position'], $b['label'] )
		);
		$targets = array();
		foreach ( $screens as $screen ) {
			$url = Screens::link( $screen );
			if ( str_starts_with( $url, $scope ) ) {
				$targets[] = array(
					'name' => $screen['label'],
					'url'  => $url,
					'icon' => $screen['icon'],
				);
			}
		}
		$targets[] = array(
			'name' => __( 'News', 'site-pwa' ),
			'url'  => Routes::url( 'news' ),
			'icon' => 'news',
		);
		return array_slice( $targets, 0, self::SHORTCUTS );
	}

	/**
	 * The app's icons, from the source chosen in the settings (AppIcon).
	 *
	 * @return list<array{src: string, sizes: string, type: string, purpose: string}>
	 */
	public static function icons(): array {
		return AppIcon::icons();
	}

	/**
	 * The icon a home screen on iOS reads (`apple-touch-icon`): the one the
	 * site drew on the chosen ground when there is one (#164), so iOS fills
	 * no transparent corner with black.
	 */
	public static function touchIcon(): string {
		return IconGround::touch() ?? self::icons()[0]['src'];
	}
}
