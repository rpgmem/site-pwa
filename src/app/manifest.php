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
		if ( Scheme::AUTO !== $scheme ) {
			$manifest['theme_color'] = $dark ? Frame::DARK_BAR : Identity::current()['accent'];
		}
		return $manifest;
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
	 * @return list<array{name: string, short_name: string, url: string}>
	 */
	public static function shortcuts(): array {
		$scope   = Routes::url( 'home' );
		$screens = array_filter(
			Screens::all(),
			static fn( array $screen ): bool => 'nav' === $screen['place'] && 'read' === $screen['capability'] && null === $screen['required']
		);
		usort(
			$screens,
			static fn( array $a, array $b ): int => array( $a['position'], $a['label'] ) <=> array( $b['position'], $b['label'] )
		);
		$shortcuts = array();
		foreach ( $screens as $screen ) {
			$url = Screens::link( $screen );
			if ( str_starts_with( $url, $scope ) ) {
				$shortcuts[] = self::shortcut( $screen['label'], $url );
			}
		}
		$shortcuts[] = self::shortcut( __( 'News', 'site-pwa' ), Routes::url( 'news' ) );
		return array_slice( $shortcuts, 0, self::SHORTCUTS );
	}

	/**
	 * One shortcut.
	 *
	 * @param string $name Its name.
	 * @param string $url  Where it opens.
	 * @return array{name: string, short_name: string, url: string}
	 */
	private static function shortcut( string $name, string $url ): array {
		return array(
			'name'       => $name,
			'short_name' => $name,
			'url'        => $url,
		);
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
