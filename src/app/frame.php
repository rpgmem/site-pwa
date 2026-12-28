<?php
/**
 * The app's frame: its own document around each screen.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use SitePwa\Plugin;
use SitePwa\Settings;

/**
 * Draws a screen inside the app's own document.
 *
 * The document calls `wp_head()` and `wp_footer()`, so other plugins' assets
 * and shortcodes keep working inside it, but the active theme's stylesheets
 * and scripts are taken out: the app looks the same whatever theme the site
 * runs, and a theme cannot break its layout.
 */
final class Frame {

	/**
	 * Style and script handle of the app's own assets.
	 */
	public const HANDLE = 'site-pwa-app';

	/**
	 * Handle of the worker registration script.
	 */
	public const REGISTER_HANDLE = 'site-pwa-register';

	/**
	 * Handle of the device contract (#221): `SitePwa.api`, `supports()` and
	 * `errors`, printed in the head so it is there before any other
	 * plugin's script.
	 */
	public const DEVICE_HANDLE = 'site-pwa-device';

	/**
	 * The vendored QR decoder `SitePwa.scan()` loads on a browser without
	 * `BarcodeDetector` (#231): `libs/js/jsqr-<version>.min.js`, with its licence
	 * beside it. The path is built from this constant, so a bump that does
	 * not rename the file fails loudly instead of serving the old one. The
	 * version is declared in the main plugin file, with the other libraries.
	 */
	public const JSQR_VERSION = \SITE_PWA_JSQR_VERSION;

	/**
	 * The decoder's address.
	 */
	public static function decoderUrl(): string {
		return Plugin::url() . 'libs/js/jsqr-' . self::JSQR_VERSION . '.min.js';
	}

	/**
	 * Handle of the Share / Copy link script on a post.
	 */
	public const SHARE_HANDLE = 'site-pwa-share';

	/**
	 * Handle of the home screen's script, which hides a dismissed banner.
	 */
	public const HOME_HANDLE = 'site-pwa-home';

	/**
	 * Handle of More's script, which saves the dark theme on this device.
	 */
	public const MORE_HANDLE = 'site-pwa-more';

	/**
	 * Handle of the script that shows the loading bar and the offline
	 * notice (#149, #150).
	 */
	public const SHELL_HANDLE = 'site-pwa-shell';

	/**
	 * Where a device kept the dark theme before the three choices (#62): `1` reads as `dark`.
	 */
	public const DARK_KEY = 'site-pwa-dark';

	/**
	 * Where this device keeps its theme choice made under More: `auto`
	 * (follow the phone), `dark` or `light`. Absent, the site's scheme applies.
	 */
	public const SCHEME_KEY = 'site-pwa-scheme';

	/**
	 * Where this device keeps its text size chosen under More → Preferences
	 * (#159): `115`, `130` or `150` (per cent). Absent or anything else, 100.
	 */
	public const TEXT_KEY = 'site-pwa-text-size';

	/**
	 * The text sizes offered, per cent of the browser's own, in order.
	 */
	public const TEXT_SIZES = array( '100', '115', '130', '150' );

	/**
	 * Where this device keeps the Read aloud switch (#159): `1` shows the
	 * button. Absent, it is off.
	 */
	public const READ_ALOUD_KEY = 'site-pwa-read-aloud';

	/**
	 * Where this device keeps its contrast chosen under More → Preferences
	 * (#160): `high` or `normal`. Absent or anything else, Automatic, which
	 * follows the phone's own setting (`prefers-contrast: more`).
	 */
	public const CONTRAST_KEY = 'site-pwa-contrast';

	/**
	 * The root class of the high-contrast palette, which app.css reads.
	 */
	public const CONTRAST_CLASS = 'site-pwa-contrast-high';

	/**
	 * The script that reads a screen aloud.
	 */
	public const READ_ALOUD_HANDLE = 'site-pwa-read-aloud';

	/**
	 * A class name the dark root list accepts: what a stylesheet can select.
	 */
	public const ROOT_CLASS_PATTERN = '/^-?[A-Za-z_][A-Za-z0-9_-]*$/';

	/**
	 * The classes the app adds to `<html>` when the person turns it dark on More.
	 *
	 * Another plugin whose screens have their own dark palette names the class
	 * that switches it on, so those screens turn dark with the frame. A name
	 * that is not a plain class name is dropped.
	 *
	 * @return list<string>
	 */
	public static function darkRootClasses(): array {
		/**
		 * The root classes that turn another plugin's screens dark inside the app.
		 *
		 * @param list<string> $classes Class names.
		 */
		return self::rootClasses( apply_filters( 'site_pwa_dark_root_classes', array() ) );
	}

	/**
	 * The classes the app adds to `<html>` while the high-contrast palette is
	 * on (#160): its own, then those other plugins name, so screens with a
	 * high-contrast palette of their own follow it. The same shape as
	 * {@see darkRootClasses()}.
	 *
	 * @return list<string>
	 */
	public static function contrastRootClasses(): array {
		/**
		 * The root classes that turn another plugin's screens to high contrast inside the app.
		 *
		 * @param list<string> $classes Class names.
		 */
		$classes = self::rootClasses( apply_filters( 'site_pwa_contrast_root_classes', array() ) );
		return array_values( array_unique( array_merge( array( self::CONTRAST_CLASS ), $classes ) ) );
	}

	/**
	 * A filtered list of root classes, anything that is not a plain class
	 * name dropped.
	 *
	 * @param mixed $classes What a filter returned.
	 * @return list<string>
	 */
	private static function rootClasses( $classes ): array {
		if ( ! is_array( $classes ) ) {
			return array();
		}
		$valid = array_filter(
			$classes,
			static fn( $name ): bool => is_string( $name ) && 1 === preg_match( self::ROOT_CLASS_PATTERN, $name )
		);
		return array_values( array_unique( $valid ) );
	}

	/**
	 * Applies the theme to the root element before the first paint.
	 *
	 * The choice this device stored under More (`auto`, `dark` or `light`)
	 * wins; without one, the site's scheme applies. "auto" follows the
	 * phone's own setting and keeps following it while the app is open.
	 * The root then carries `data-site-pwa-scheme` (`dark` or `light`) and,
	 * when dark, the classes other plugins offered, so their screens turn
	 * dark with the frame. A stored choice also rewrites the phone's status
	 * bar colour, since the tags the server printed follow the site.
	 *
	 * A device that turned the app dark before the three choices existed
	 * kept `1` under {@see self::DARK_KEY}; it reads as `dark`.
	 */
	public static function darkScript(): string {
		return sprintf(
			"try{var r=document.documentElement,v=null;try{v=localStorage.getItem('%1\$s');if(!v&&localStorage.getItem('%2\$s')==='1'){v='dark';}}catch(e){}if(v!=='auto'&&v!=='dark'&&v!=='light'){v=null;}var m=v||'%3\$s',q=window.matchMedia?window.matchMedia('(prefers-color-scheme: dark)'):null,s=function(d){r.setAttribute('data-site-pwa-scheme',d?'dark':'light');%4\$s.forEach(function(c){r.classList.toggle(c,d);});if(v){document.querySelectorAll('meta[name=theme-color]').forEach(function(t){t.setAttribute('content',d?'%5\$s':'%6\$s');t.removeAttribute('media');});}};if(m==='auto'){if(q){s(q.matches);if(q.addEventListener){q.addEventListener('change',function(e){s(e.matches);});}}}else{s(m==='dark');}}catch(e){}",
			self::SCHEME_KEY,
			self::DARK_KEY,
			Scheme::current(),
			(string) wp_json_encode( self::darkRootClasses() ),
			self::DARK_BAR,
			Identity::current()['accent']
		);
	}

	/**
	 * Applies the text size chosen on this device before the first paint
	 * (#159): `site-pwa-text-<size>` on the root, which app.css turns into
	 * the root's `font-size`. Every size in app.css is `max(px, rem)`, the
	 * shape Free Form Certificate's tokens use, so its screens grow with it.
	 */
	public static function textScript(): string {
		$sizes = array_values( array_diff( self::TEXT_SIZES, array( '100' ) ) );
		return sprintf(
			"try{var t=localStorage.getItem('%1\$s');if(%2\$s.indexOf(t)!==-1){document.documentElement.classList.add('site-pwa-text-'+t);}}catch(e){}",
			self::TEXT_KEY,
			(string) wp_json_encode( $sizes )
		);
	}

	/**
	 * Applies the contrast chosen on this device before the first paint
	 * (#160): `high` or `normal` wins; without one, the phone's own setting
	 * decides, and keeps deciding while the app is open. High puts
	 * {@see contrastRootClasses()} on the root.
	 */
	public static function contrastScript(): string {
		return sprintf(
			"try{var r=document.documentElement,v=null;try{v=localStorage.getItem('%1\$s');}catch(e){}var c=%2\$s,s=function(h){c.forEach(function(n){r.classList.toggle(n,h);});};if(v==='high'||v==='normal'){s(v==='high');}else if(window.matchMedia){var q=window.matchMedia('(prefers-contrast: more)');s(q.matches);if(q.addEventListener){q.addEventListener('change',function(e){s(e.matches);});}}}catch(e){}",
			self::CONTRAST_KEY,
			(string) wp_json_encode( self::contrastRootClasses() )
		);
	}

	/**
	 * Whether a screen offers the Read aloud button (#159): a post or page
	 * drawn in the app, or a registered screen that asked for it.
	 *
	 * @param string     $route  The route drawn.
	 * @param array|null $screen The registered screen drawn, if any.
	 * @phpstan-param array{read_aloud: bool}|null $screen
	 */
	public static function readsAloud( string $route, ?array $screen ): bool {
		return 'post' === $route || ( 'screen' === $route && null !== $screen && $screen['read_aloud'] );
	}

	/**
	 * The colour of the phone's status and navigation bars in the dark
	 * theme: the dark palette's ground (`--site-pwa-bg` in app.css), so the
	 * bars match the screen instead of keeping the light theme's accent.
	 */
	public const DARK_BAR = '#10161d';

	/**
	 * Wire the hooks that only act on an app screen.
	 */
	public static function register(): void {
		// Latest priority: the theme and every plugin have enqueued by then,
		// so the isolation sees the final queue.
		add_action( 'wp_enqueue_scripts', array( self::class, 'isolate' ), PHP_INT_MAX );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		// Early in wp_head, beside the charset and viewport the frame prints.
		add_action( 'wp_head', array( self::class, 'head' ), 1 );
		add_filter( 'script_loader_tag', array( self::class, 'scriptTag' ), 10, 2 );
		add_filter( 'show_admin_bar', array( self::class, 'adminBar' ) );
		add_filter( 'wp_robots', array( self::class, 'robots' ) );
		add_filter( 'pre_get_document_title', array( self::class, 'title' ) );
	}

	/**
	 * Whether the request is an app screen.
	 */
	public static function active(): bool {
		return in_array( Routes::current(), Routes::SCREENS, true );
	}

	/**
	 * Render a screen in the frame.
	 *
	 * @param string $route A screen route, or `missing` for a post or a
	 *                      screen the app cannot show.
	 */
	public static function render( string $route ): string {
		$settings = Settings::get();
		$user     = wp_get_current_user();
		$post     = 'post' === $route ? Content::current() : null;
		$screen   = 'screen' === $route ? Screens::page( Routes::screen() ) : null;
		$gated    = null !== $screen && null !== Screens::pending( $user ) && Screens::pending( $user )['id'] === $screen['id'];
		$home     = 'home' === $route ? Home::items( $user ) : null;
		$name     = '' !== (string) $user->display_name ? (string) $user->display_name : (string) $user->user_login;

		$content = self::template(
			'screen-' . $route,
			array(
				'screens'         => Screens::visible(),
				'news'            => self::news( $route ),
				'news_home'       => News::homeCount() > 0,
				'news_categories' => 'news' === $route ? News::categories() : array(),
				'news_category'   => 'news' === $route ? News::requestedCategory() : null,
				'news_page'       => News::requested(),
				'news_url'        => News::url(),
				'pages'           => 'home' === $route ? AppPages::items() : array(),
				'more'            => Screens::split()['more'],
				'profile'         => 'more' === $route ? self::profile( $user ) : null,
				'account_url'     => self::detailsUrl( $user ),
				'preferences_url' => Routes::url( 'preferences' ),
				'inbox'           => 'notifications' === $route ? \SitePwa\Push\Inbox::open( (int) $user->ID ) : array(),
				'inbox_link'      => 'more' === $route && \SitePwa\Push\Dispatch::enabled(),
				'inbox_unread'    => 'more' === $route ? \SitePwa\Push\Inbox::unread( (int) $user->ID ) : 0,
				'inbox_url'       => Routes::url( 'notifications' ),
				'pref_sections'   => 'preferences' === $route ? self::preferenceTree( self::preferenceSections( $user ) ) : array(
					'notifications' => array(),
					'sections'      => array(),
				),
				'screen'          => $screen,
				'screen_html'     => null === $screen ? '' : self::screenHtml( $screen ),
				'gated'           => $gated,
				'user'            => $user,
				'first_name'      => '' !== (string) $user->first_name ? (string) $user->first_name : (string) $user->display_name,
				'home_items'      => $home,
				'profile_url'     => get_edit_profile_url( $user->ID ),
				'logout_url'      => wp_logout_url( Routes::url( 'home' ) ),
				'home'            => Routes::url( 'home' ),
				'permalink'       => null === $post ? '' : (string) get_permalink( $post ),
				'post_title'      => null === $post ? '' : wp_strip_all_tags( get_the_title( $post ) ),
				'post_actions'    => null !== $post && self::postActions( $post ),
			)
		);

		return self::template(
			'frame',
			array(
				'name'       => $settings['name'],
				'icon'       => Manifest::touchIcon(),
				'home'       => Routes::url( 'home' ),
				'route'      => $route,
				'testing'    => Access::testing(),
				'greeting'   => Home::greeting(),
				'user_name'  => $name,
				'pending'    => null === $home ? 0 : count( $home['pending'] ),
				'back'       => self::back( $route ),
				'read_aloud' => self::readsAloud( $route, $gated ? null : $screen ),
				'language'   => str_replace( '_', '-', get_bloginfo( 'language' ) ),
				'navigation' => $gated ? array() : Navigation::items( Navigation::key( $route, Routes::screen() ) ),
				'content'    => $content,
				'lock'       => Lock::config( $user ),
			)
		);
	}

	/**
	 * Whether a post drawn in the app ends with Share, Copy link and Open on
	 * the site. A plugin turns them off through the `site_pwa_post_actions`
	 * filter for a page whose address means nothing to someone else, such as
	 * one that reads a personal token from the fragment.
	 *
	 * @param \WP_Post $post The post drawn.
	 */
	public static function postActions( \WP_Post $post ): bool {
		/**
		 * Whether the post's Share, Copy link and Open on the site are shown.
		 *
		 * @param bool     $show True to show them.
		 * @param \WP_Post $post The post drawn.
		 */
		return (bool) apply_filters( 'site_pwa_post_actions', true, $post );
	}

	/**
	 * Where More's "My details" leads: the screen a plugin names through the
	 * `site_pwa_details_screen` filter, when this user may open it, or the
	 * app's own account screen.
	 *
	 * @param \WP_User $user The person.
	 */
	public static function detailsUrl( \WP_User $user ): string {
		/**
		 * The id of a registered screen that holds the person's details.
		 *
		 * @param string   $id   A screen id, or '' for the app's own account screen.
		 * @param \WP_User $user The person.
		 */
		$id     = apply_filters( 'site_pwa_details_screen', '', $user );
		$screen = is_string( $id ) && '' !== $id ? Screens::find( $id ) : null;
		return null === $screen ? Routes::url( 'account' ) : Screens::link( $screen );
	}

	/**
	 * The profile card on More: the person's initials, name and one line
	 * about them. The line is empty unless a plugin gives one through the
	 * `site_pwa_profile_line` filter, such as a masked registration number
	 * and a role; it is shown as plain text.
	 *
	 * @param \WP_User $user The signed-in user.
	 * @return array{initials: string, name: string, line: string}
	 */
	public static function profile( \WP_User $user ): array {
		$name = '' !== (string) $user->display_name ? (string) $user->display_name : (string) $user->user_login;
		/**
		 * One line under the person's name on More.
		 *
		 * @param string   $line Empty by default.
		 * @param \WP_User $user The signed-in user.
		 */
		$line = apply_filters( 'site_pwa_profile_line', '', $user );
		return array(
			'initials' => self::initials( $name ),
			'name'     => $name,
			'line'     => is_string( $line ) ? trim( wp_strip_all_tags( $line ) ) : '',
		);
	}

	/**
	 * The first letters of the first and the last word of a name.
	 *
	 * @param string $name A name.
	 */
	public static function initials( string $name ): string {
		$words = preg_split( '/\s+/u', trim( $name ), -1, PREG_SPLIT_NO_EMPTY );
		if ( false === $words || array() === $words ) {
			return '';
		}
		$first = mb_substr( $words[0], 0, 1 );
		$last  = count( $words ) > 1 ? mb_substr( (string) end( $words ), 0, 1 ) : '';
		return mb_strtoupper( $first . $last );
	}

	/**
	 * Where a screen's back arrow leads, or '' for a screen the navigation
	 * reaches directly (#44): the app screen the person came from, or Home
	 * when they arrived from outside the app (a link, a notification, a
	 * reload of a page reached that way).
	 *
	 * @param string $route The route being drawn.
	 */
	public static function back( string $route ): string {
		if ( ! in_array( $route, array( 'post', 'account', 'preferences', 'news', 'notifications' ), true ) ) {
			return '';
		}
		$previous = self::previous();
		return '' === $previous ? Routes::url( 'home' ) : $previous;
	}

	/**
	 * The app screen the request came from, read from the referrer: on this
	 * host, under the app's prefix, and not the page being drawn. Anything
	 * else (another site, a site page outside the app, the login, none) is ''.
	 */
	private static function previous(): string {
		$referer = wp_get_raw_referer();
		if ( ! is_string( $referer ) || '' === $referer ) {
			return '';
		}
		$from = wp_parse_url( $referer );
		$home = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $from ) || ! is_array( $home ) || strtolower( (string) ( $from['host'] ?? '' ) ) !== strtolower( (string) ( $home['host'] ?? '' ) ) ) {
			return '';
		}
		$app  = Routes::scope() . Routes::prefix() . '/';
		$path = (string) ( $from['path'] ?? '' );
		if ( 0 !== strpos( trailingslashit( $path ), $app ) ) {
			return '';
		}
		$current = add_query_arg( array() );
		$here    = wp_parse_url( is_string( $current ) ? $current : '' );
		$same    = is_array( $here ) && ( $here['path'] ?? '' ) === $path && ( $here['query'] ?? '' ) === ( $from['query'] ?? '' );
		return $same ? '' : esc_url_raw( $referer );
	}

	/**
	 * Take the active theme's stylesheets and scripts out of an app screen.
	 * Core's block styles stay, because posts drawn in the app need them;
	 * the theme's global styles (theme.json) go with the theme.
	 */
	public static function isolate(): void {
		if ( ! self::active() ) {
			return;
		}
		$roots = array_unique( array( get_template_directory_uri(), get_stylesheet_directory_uri() ) );
		foreach ( array( wp_styles(), wp_scripts() ) as $registry ) {
			foreach ( $registry->queue as $handle ) {
				$dependency = $registry->registered[ $handle ] ?? null;
				$src        = null === $dependency ? '' : (string) $dependency->src;
				foreach ( $roots as $root ) {
					if ( '' !== $src && 0 === strpos( $src, $root ) ) {
						$registry->dequeue( $handle );
					}
				}
			}
		}
		wp_dequeue_style( 'global-styles' );
		wp_dequeue_style( 'classic-theme-styles' );
		// Another plugin's Google tag, while the app measures itself (#216).
		Analytics::isolate();
	}

	/**
	 * Enqueue the app's stylesheet and the worker registration.
	 */
	public static function enqueue(): void {
		if ( ! self::active() ) {
			return;
		}
		$css = Plugin::asset( 'assets/css/app.css' );
		$js  = Plugin::asset( 'assets/js/register.js' );
		wp_enqueue_style( self::HANDLE, Plugin::url() . $css, array(), Plugin::assetVersion( $css ) );
		wp_add_inline_style( self::HANDLE, Identity::css() );
		$device = Plugin::asset( 'assets/js/device.js' );
		wp_enqueue_script( self::DEVICE_HANDLE, Plugin::url() . $device, array(), Plugin::assetVersion( $device ), array( 'in_footer' => false ) );
		wp_enqueue_script(
			self::REGISTER_HANDLE,
			Plugin::url() . $js,
			array(),
			Plugin::assetVersion( $js ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		Lock::enqueue( wp_get_current_user() );
		// Who opens the installed app (#112): the script posts only when the
		// page runs installed, at most once a day.
		$usage = Plugin::asset( 'assets/js/usage.js' );
		wp_enqueue_script(
			Usage::HANDLE,
			Plugin::url() . $usage,
			array(),
			Plugin::assetVersion( $usage ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		// The site's GA4 property, when the setting is on (#216).
		Analytics::enqueue();
		// The count on the installed app's icon (#141), asked on opening and
		// on every return.
		$badge = Plugin::asset( 'assets/js/badge.js' );
		wp_enqueue_script(
			Badge::HANDLE,
			Plugin::url() . $badge,
			array(),
			Plugin::assetVersion( $badge ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		// The loading bar and the offline notice (#149, #150), both printed
		// hidden by the frame.
		$shell = Plugin::asset( 'assets/js/shell.js' );
		wp_enqueue_script(
			self::SHELL_HANDLE,
			Plugin::url() . $shell,
			array(),
			Plugin::assetVersion( $shell ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		if ( 'home' === Routes::current() ) {
			$home = Plugin::asset( 'assets/js/home.js' );
			wp_enqueue_script(
				self::HOME_HANDLE,
				Plugin::url() . $home,
				array(),
				Plugin::assetVersion( $home ),
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
		if ( in_array( Routes::current(), array( 'preferences', 'home' ), true ) && \SitePwa\Push\Dispatch::enabled() ) {
			// Notifications on this device (#117), and the invite on the home screen (#143).
			$push = Plugin::asset( 'assets/js/push.js' );
			wp_enqueue_script(
				'site-pwa-push',
				Plugin::url() . $push,
				array(),
				Plugin::assetVersion( $push ),
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
		if ( 'preferences' === Routes::current() ) {
			$more = Plugin::asset( 'assets/js/more.js' );
			wp_enqueue_script(
				self::MORE_HANDLE,
				Plugin::url() . $more,
				array(),
				Plugin::assetVersion( $more ),
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
		// Read aloud (#159): only where the frame prints its button; the script
		// shows it once the device turned it on and has a voice.
		$screen = 'screen' === Routes::current() ? Screens::page( Routes::screen() ) : null;
		if ( self::readsAloud( Routes::current(), $screen ) ) {
			$read = Plugin::asset( 'assets/js/read-aloud.js' );
			wp_enqueue_script(
				self::READ_ALOUD_HANDLE,
				Plugin::url() . $read,
				array(),
				Plugin::assetVersion( $read ),
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
		$current = 'post' === Routes::current() ? Content::current() : null;
		if ( null !== $current && self::postActions( $current ) ) {
			$share = Plugin::asset( 'assets/js/share.js' );
			wp_enqueue_script(
				self::SHARE_HANDLE,
				Plugin::url() . $share,
				array(),
				Plugin::assetVersion( $share ),
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
	}

	/**
	 * The title, the manifest, the theme colour and the home-screen icon.
	 *
	 * WordPress prints the title only for a theme that declares `title-tag`,
	 * and a block theme declares it only while it renders its own template,
	 * which the frame never does: without this line the app has no title.
	 */
	public static function head(): void {
		if ( ! self::active() ) {
			return;
		}
		if ( ! current_theme_supports( 'title-tag' ) ) {
			printf( '<title>%s</title>' . "\n", esc_html( wp_get_document_title() ) );
		}
		printf( '<link rel="manifest" href="%s">' . "\n", esc_url( Routes::url( 'manifest' ) ) );
		// Whose data SitePwa.store() keeps (#241), read by device.js, printed
		// before it: empty for a visitor, whose load clears every stored key.
		printf( '<meta name="site-pwa-owner" content="%s">' . "\n", esc_attr( self::storeOwner( wp_get_current_user() ) ) );
		echo self::themeColorTags(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped inside themeColorTags().
		printf( '<link rel="apple-touch-icon" href="%s">' . "\n", esc_url( Manifest::touchIcon() ) );
		echo IconGround::startupTags(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped inside startupTags().
		// The dark theme chosen on More, on this device only (#23), applied
		// before the first paint, with the root classes other plugins name so
		// the screens they draw inside the frame turn dark with it (#48).
		wp_print_inline_script_tag( self::darkScript() );
		// The text size chosen on this device (#159), for the same reason.
		wp_print_inline_script_tag( self::textScript() );
		// The contrast chosen on this device (#160), for the same reason.
		wp_print_inline_script_tag( self::contrastScript() );
		// The app lock (#38), also before the first paint: a locked app
		// shows nothing until the phone is unlocked.
		wp_print_inline_script_tag( Lock::headScript( wp_get_current_user() ) );
	}

	/**
	 * Whose data `SitePwa.store()` keeps on this phone (#241): a keyed hash of
	 * the account, never its id, the shape of `Lock::key()`. device.js writes
	 * every key under it and removes the keys of any other owner, so what one
	 * account stored is gone before the next one reads. Empty for a visitor.
	 *
	 * @param \WP_User $user The current user, ID 0 for a visitor.
	 */
	public static function storeOwner( \WP_User $user ): string {
		return $user->ID > 0 ? substr( wp_hash( 'site-pwa-store|' . $user->ID ), 0, 16 ) : '';
	}

	/**
	 * The phone's status and navigation bars: the accent in the light theme,
	 * the dark ground in the dark one, and both, by the device's setting,
	 * when the theme follows the device. The dark theme chosen on More turns
	 * them dark too (darkScript(), more.js).
	 */
	public static function themeColorTags(): string {
		$accent = Identity::current()['accent'];
		$scheme = Scheme::current();
		if ( Scheme::DARK === $scheme ) {
			return sprintf( '<meta name="theme-color" content="%s">' . "\n", esc_attr( self::DARK_BAR ) );
		}
		if ( Scheme::AUTO === $scheme ) {
			return sprintf( '<meta name="theme-color" content="%s" media="(prefers-color-scheme: light)">' . "\n", esc_attr( $accent ) )
				. sprintf( '<meta name="theme-color" content="%s" media="(prefers-color-scheme: dark)">' . "\n", esc_attr( self::DARK_BAR ) );
		}
		return sprintf( '<meta name="theme-color" content="%s">' . "\n", esc_attr( $accent ) );
	}

	/**
	 * Hand the registration script the worker's URL and scope, and the
	 * release this page was built for, which a return to the app compares
	 * with the worker's (#84); and the usage script its route and the REST
	 * nonce (#112), as the badge script its own (#141) and the analytics
	 * script its measurement ID (#216).
	 *
	 * @param string $tag    The script tag.
	 * @param string $handle Its handle.
	 */
	public static function scriptTag( string $tag, string $handle ): string {
		if ( Usage::HANDLE === $handle ) {
			return (string) preg_replace( '/<script\b/', '<script' . Usage::attributes(), $tag, 1 );
		}
		if ( Badge::HANDLE === $handle ) {
			return (string) preg_replace( '/<script\b/', '<script' . Badge::attributes(), $tag, 1 );
		}
		if ( Analytics::HANDLE === $handle ) {
			return (string) preg_replace( '/<script\b/', '<script' . Analytics::attributes(), $tag, 1 );
		}
		if ( self::REGISTER_HANDLE !== $handle ) {
			return $tag;
		}
		$attributes = sprintf( ' data-sw="%s" data-scope="%s" data-release="%s"', esc_url( Routes::url( 'sw' ) ), esc_attr( Routes::scope() ), esc_attr( ServiceWorker::config()['cache'] ) );
		return (string) preg_replace( '/<script\b/', '<script' . $attributes, $tag, 1 );
	}

	/**
	 * No admin bar inside the app.
	 *
	 * @param bool $show Whether WordPress would show it.
	 */
	public static function adminBar( bool $show ): bool {
		return self::active() ? false : $show;
	}

	/**
	 * Keep the app's screens out of search engines.
	 *
	 * @param array<string, bool|string> $robots Robots directives.
	 * @return array<string, bool|string>
	 */
	public static function robots( array $robots ): array {
		if ( self::active() ) {
			$robots['noindex'] = true;
		}
		return $robots;
	}

	/**
	 * The document title: the screen, then the app's name.
	 *
	 * @param string $title The title WordPress would print.
	 */
	public static function title( string $title ): string {
		if ( ! self::active() ) {
			return $title;
		}
		return self::label( Routes::current() ) . ' – ' . Settings::get()['name'];
	}

	/**
	 * The name of what a route shows, for the document title.
	 *
	 * @param string $route A screen route.
	 */
	private static function label( string $route ): string {
		switch ( $route ) {
			case 'account':
				return __( 'Account', 'site-pwa' );
			case 'more':
				return __( 'More', 'site-pwa' );
			case 'preferences':
				return __( 'Preferences', 'site-pwa' );
			case 'news':
				return __( 'News', 'site-pwa' );
			case 'notifications':
				return __( 'Notifications', 'site-pwa' );
			case 'post':
				$post = Content::current();
				return null === $post ? __( 'Not available', 'site-pwa' ) : wp_strip_all_tags( get_the_title( $post ) );
			case 'screen':
				$screen = Screens::page( Routes::screen() );
				return null === $screen ? __( 'Not available', 'site-pwa' ) : $screen['label'];
			default:
				return __( 'Home', 'site-pwa' );
		}
	}

	/**
	 * A registered screen's HTML: what its callback prints, then what it
	 * returns. It is the consumer's markup, drawn as the consumer wrote it;
	 * escaping it is the consumer's job, as with a shortcode.
	 *
	 * @param array{render: callable|null} $screen The screen.
	 */
	/**
	 * The Preferences section the app owns for notifications (#131): its own
	 * push panel comes first in it, and a plugin's block joins it by naming
	 * this id as its `parent`.
	 */
	public const NOTIFICATIONS_SECTION = 'notifications';

	/**
	 * The sections other plugins add to Preferences, through the
	 * `site_pwa_preference_sections` filter: by id, a `label` and a `render`
	 * callable that prints or returns the section's markup. An entry without
	 * a label or a callable, or under an id that is not a slug, is dropped.
	 *
	 * An entry may name a `parent` (#131): the id of the section it belongs
	 * in, the app's own `notifications` or another plugin's, where it is
	 * drawn as a block with its own heading, ordered by `position` (10 when
	 * absent). A parent that is not there leaves the entry a section of its
	 * own, so nothing is lost. An entry registered under the id
	 * `notifications` without a parent, as consumers did before `parent`
	 * existed, joins the app's section as a block.
	 *
	 * @param \WP_User $user The person.
	 * @return list<array{id: string, label: string, html: string, parent: string, position: int}>
	 */
	public static function preferenceSections( \WP_User $user ): array {
		/**
		 * Sections a plugin adds to the app's Preferences screen.
		 *
		 * @param array<string, array{label: string, render: callable, parent?: string, position?: int}> $sections By id.
		 * @param \WP_User                                                                                 $user     The person.
		 */
		$sections = apply_filters( 'site_pwa_preference_sections', array(), $user );
		if ( ! is_array( $sections ) ) {
			return array();
		}
		$out = array();
		foreach ( $sections as $id => $section ) {
			if ( ! is_string( $id ) || 1 !== preg_match( '/^[a-z0-9-]+$/', $id ) || ! is_array( $section ) ) {
				continue;
			}
			$label  = isset( $section['label'] ) && is_string( $section['label'] ) ? trim( wp_strip_all_tags( $section['label'] ) ) : '';
			$render = $section['render'] ?? null;
			if ( '' === $label || ! is_callable( $render ) ) {
				continue;
			}
			$html = self::screenHtml( array( 'render' => $render ) );
			if ( '' === trim( $html ) ) {
				continue;
			}
			$parent = isset( $section['parent'] ) && is_string( $section['parent'] ) && 1 === preg_match( '/^[a-z0-9-]+$/', $section['parent'] ) && $id !== $section['parent'] ? $section['parent'] : '';
			if ( '' === $parent && self::NOTIFICATIONS_SECTION === $id ) {
				$parent = self::NOTIFICATIONS_SECTION;
			}
			$out[] = array(
				'id'       => $id,
				'label'    => $label,
				'html'     => $html,
				'parent'   => $parent,
				'position' => isset( $section['position'] ) && is_numeric( $section['position'] ) ? (int) $section['position'] : 10,
			);
		}
		return $out;
	}

	/**
	 * Arrange the sections for the screen: the app's notifications blocks,
	 * then each top-level section with the blocks that name it.
	 *
	 * @param list<array{id: string, label: string, html: string, parent: string, position: int}> $sections From preferenceSections().
	 * @return array{notifications: list<array{id: string, label: string, html: string, parent: string, position: int}>, sections: list<array{section: array{id: string, label: string, html: string, parent: string, position: int}, children: list<array{id: string, label: string, html: string, parent: string, position: int}>}>}
	 */
	public static function preferenceTree( array $sections ): array {
		$top = array();
		foreach ( $sections as $section ) {
			if ( '' === $section['parent'] ) {
				$top[ $section['id'] ] = true;
			}
		}
		$children = array();
		$tree     = array(
			'notifications' => array(),
			'sections'      => array(),
		);
		foreach ( $sections as $section ) {
			$parent = $section['parent'];
			if ( self::NOTIFICATIONS_SECTION === $parent ) {
				$tree['notifications'][] = $section;
			} elseif ( '' !== $parent && isset( $top[ $parent ] ) ) {
				$children[ $parent ][] = $section;
			}
		}
		foreach ( $sections as $section ) {
			$parent = $section['parent'];
			if ( '' === $parent || ( self::NOTIFICATIONS_SECTION !== $parent && ! isset( $top[ $parent ] ) ) ) {
				$tree['sections'][] = array(
					'section'  => $section,
					'children' => self::byPosition( $children[ $section['id'] ] ?? array() ),
				);
			}
		}
		$tree['notifications'] = self::byPosition( $tree['notifications'] );
		return $tree;
	}

	/**
	 * Order blocks by `position`, keeping the filter's order between equals.
	 *
	 * @param list<array{id: string, label: string, html: string, parent: string, position: int}> $blocks Blocks.
	 * @return list<array{id: string, label: string, html: string, parent: string, position: int}>
	 */
	private static function byPosition( array $blocks ): array {
		$order = array_keys( $blocks );
		usort(
			$order,
			static fn( int $a, int $b ): int => array( $blocks[ $a ]['position'], $a ) <=> array( $blocks[ $b ]['position'], $b )
		);
		return array_map( static fn( int $i ): array => $blocks[ $i ], $order );
	}

	/**
	 * Print or return what a render callable draws.
	 *
	 * @param array{render: callable|null} $screen The screen, or any array carrying a render callable.
	 */
	private static function screenHtml( array $screen ): string {
		if ( null === $screen['render'] ) {
			return '';
		}
		ob_start();
		$returned = call_user_func( $screen['render'] );
		$printed  = (string) ob_get_clean();
		return $printed . ( is_string( $returned ) ? $returned : '' );
	}

	/**
	 * The news a route shows: the home screen's latest, at the count the
	 * settings ask for (none at 0, #101), or a page of the News screen.
	 *
	 * @param string $route The route.
	 * @return array{items: list<array{id: int, title: string, excerpt: string, date: string, category: string, image: string, url: string}>, pages: int}|null
	 */
	private static function news( string $route ): ?array {
		if ( 'home' === $route ) {
			$count = News::homeCount();
			return $count > 0 ? News::page( 1, $count ) : array(
				'items' => array(),
				'pages' => 0,
			);
		}
		if ( 'news' === $route ) {
			return News::page( News::requested(), News::perPage(), (int) ( News::requestedCategory()['id'] ?? 0 ) );
		}
		return null;
	}

	/**
	 * Render a template of `templates/` with its values.
	 *
	 * @param string               $name   Template name, without `.php`.
	 * @param array<string, mixed> $values What the template reads as `$site_pwa`.
	 */
	public static function template( string $name, array $values ): string {
		ob_start();
		( static function ( string $site_pwa_file, array $site_pwa ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- the included template reads $site_pwa.
			include $site_pwa_file;
		} )( Plugin::dir() . 'templates/' . $name . '.php', $values );
		return (string) ob_get_clean();
	}
}
