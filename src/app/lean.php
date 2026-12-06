<?php
/**
 * The lean app: app screens load only the plugins the app needs, on a
 * minimal theme.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use SitePwa\Plugin;

/**
 * A lean environment for the app's screens (#192).
 *
 * WordPress loads every active plugin before it knows which page it serves, so
 * an app screen pays for the whole site's plugin set even though it shows none
 * of it; hiding a plugin's output (Mute, #114) does not remove that cost. By
 * decision, the app is a lean environment of its own, built for phones: its
 * screens load Site PWA, the plugins that integrate with it (a callback on any
 * `site_pwa_*` hook) and the ones an administrator adds to "Also load in the
 * app". This is independent of the theme and plugins of ordinary browsing.
 *
 * The site's theme does not load there either (#195): the app draws its own
 * frame, so the theme only cost its functions.php on every screen, and the
 * app's speed depended on whichever theme the site uses. A lean request runs
 * on THEME, shipped in the plugin's theme/ directory, through the template,
 * stylesheet and theme-root filters, for that request only. Anything the app
 * needs therefore lives in a plugin, never in a theme, and there is no hook
 * for themes: a theme's code does not run there.
 *
 * The choice has to be made before any plugin loads, so a small mu-plugin
 * (LOADER) calls early(). Everything early() needs is read from options, never
 * from another class or a filter: the app prefix, the home path and the
 * integrating plugins are stored by refresh() whenever the admin loads or the
 * settings are saved. With nothing stored, or the switch off, every plugin
 * loads as before.
 *
 * Everything loads on the routes where it matters: the app's sign-in and
 * lost-password pages (login protections), the install page, a post or page
 * opened in the app (its shortcodes), and everything outside the app prefix,
 * the REST API and admin-ajax included.
 *
 * This file is required by the loader before the plugin's autoloader exists:
 * it must not use any other class of the plugin in early() or what it calls.
 */
final class Lean {

	/**
	 * The mu-plugin file Site PWA writes.
	 */
	public const LOADER = 'site-pwa-lean.php';

	/**
	 * A marker in the loader, so only Site PWA's own file is ever replaced or
	 * removed. The number is the loader's format: change it when the loader's
	 * text changes, and every install rewrites its copy.
	 */
	public const MARKER = 'site-pwa-lean-loader: 1';

	/**
	 * What early() needs, stored by refresh(): the app prefix, the home path
	 * and the plugins that integrate with the app. Autoloaded, because it is
	 * read on every request. Deleted by uninstall.php.
	 */
	public const STATE_OPTION = 'site_pwa_lean';

	/**
	 * The settings option, read raw (Settings is not loaded yet in early()).
	 */
	private const SETTINGS_OPTION = 'site_pwa_settings';

	/**
	 * The minimal theme a lean request runs on, in the plugin's theme/
	 * directory.
	 */
	public const THEME = 'site-pwa-app';

	/**
	 * App routes that load every plugin: sign-in and lost password keep the
	 * site's login protections, and the install page signs people in too.
	 */
	public const FULL_ROUTES = array( 'login', 'lost-password', 'install' );

	/**
	 * Query arguments that make a request show site content (a post, a page,
	 * a preview), whose shortcodes need their plugins.
	 */
	public const CONTENT_ARGS = array( 'p', 'page_id', 'preview', 'preview_id' );

	/**
	 * Whether this request is running lean.
	 *
	 * @var bool
	 */
	private static bool $running = false;

	/**
	 * Wire the parts that run with the plugin loaded.
	 */
	public static function register(): void {
		// admin_init: every plugin has loaded and hooked, so the integrating
		// ones can be told; it is also where a plugin was just activated. It
		// fires on every admin request, admin-ajax and Heartbeat included, so
		// it refreshes only a stale state (#208).
		add_action( 'admin_init', array( self::class, 'maybeRefresh' ) );
		// A change to the plugins changes who integrates, but those hooks fire
		// before the changed plugin has hooked: mark the state for the next
		// admin_init, with one write, and keep running on it until then.
		add_action( 'update_option_active_plugins', array( self::class, 'invalidate' ) );
		add_action( 'update_site_option_active_sitewide_plugins', array( self::class, 'invalidate' ) );
		add_action( 'upgrader_process_complete', array( self::class, 'invalidate' ) );
		add_action( 'add_option_' . self::SETTINGS_OPTION, array( self::class, 'refresh' ) );
		add_action( 'update_option_' . self::SETTINGS_OPTION, array( self::class, 'refresh' ) );
	}

	/**
	 * Called by the loader, before any plugin loads: on a lean request, keep
	 * only the plugins the app needs, on the minimal theme.
	 *
	 * @param string $basename This plugin's basename, as the loader names it.
	 */
	public static function early( string $basename ): void {
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_installing() || wp_doing_cron() ) {
			return;
		}
		$settings = get_option( self::SETTINGS_OPTION, array() );
		$settings = is_array( $settings ) ? $settings : array();
		$state    = self::state( get_option( self::STATE_OPTION, null ) );
		$uri      = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared against fixed paths, never printed or stored.
		if ( ! self::on( $settings ) || ! self::appOn( $settings ) || null === $state || ! self::applies( $uri, $state ) ) {
			return;
		}
		$keep = array_merge( array( $basename ), $state['keep'], self::extra( $settings ) );
		if ( ! in_array( $basename, (array) get_option( 'active_plugins', array() ), true ) && ! self::networkActive( $basename ) ) {
			return;
		}
		self::$running = true;
		add_filter(
			'option_active_plugins',
			static fn( $plugins ) => self::keep( $plugins, $keep ),
			PHP_INT_MAX
		);
		add_filter(
			'site_option_active_sitewide_plugins',
			static fn( $plugins ) => self::keepNetwork( $plugins, $keep ),
			PHP_INT_MAX
		);
		$theme = static fn(): string => self::THEME;
		add_filter( 'template', $theme, PHP_INT_MAX );
		add_filter( 'stylesheet', $theme, PHP_INT_MAX );
		add_filter( 'theme_root', array( self::class, 'themeRoot' ), PHP_INT_MAX );
		add_filter( 'theme_root_uri', array( self::class, 'themeRootUri' ), PHP_INT_MAX );
	}

	/**
	 * The directory that holds THEME.
	 */
	public static function themeRoot(): string {
		return wp_normalize_path( dirname( __DIR__, 2 ) . '/theme' );
	}

	/**
	 * The URL of the directory that holds THEME.
	 */
	public static function themeRootUri(): string {
		return plugins_url( 'theme', dirname( __DIR__, 2 ) . '/site-pwa.php' );
	}

	/**
	 * Whether the app is on in these settings, read raw like Settings does:
	 * `access`, or `enabled` where a setting predates it. Nothing runs lean
	 * while the app is off.
	 *
	 * @param array<mixed> $settings The stored settings, raw.
	 */
	public static function appOn( array $settings ): bool {
		$access = $settings['access'] ?? null;
		if ( is_string( $access ) && in_array( $access, array( 'off', 'testers', 'everyone' ), true ) ) {
			return 'off' !== $access;
		}
		return ! empty( $settings['enabled'] );
	}

	/**
	 * Whether this request runs lean.
	 */
	public static function running(): bool {
		return self::$running;
	}

	/**
	 * Whether the lean app is on in these settings: on unless turned off.
	 *
	 * @param array<mixed> $settings The stored settings, raw.
	 */
	public static function on( array $settings ): bool {
		return ! array_key_exists( 'lean', $settings ) || ! empty( $settings['lean'] );
	}

	/**
	 * The plugins an administrator moved to "Loaded in the app", raw.
	 *
	 * @param array<mixed> $settings The stored settings, raw.
	 * @return list<string>
	 */
	private static function extra( array $settings ): array {
		$list = array();
		foreach ( (array) ( $settings['app_plugins'] ?? array() ) as $item ) {
			if ( is_string( $item ) && '' !== $item ) {
				$list[] = $item;
			}
		}
		return $list;
	}

	/**
	 * A stored state in its shape, or null when it is missing or broken.
	 *
	 * @param mixed $value The stored value.
	 * @return array{prefix: string, home: string, sw: string, keep: list<string>}|null
	 */
	public static function state( $value ): ?array {
		if ( ! is_array( $value ) || ! is_string( $value['prefix'] ?? null ) || '' === $value['prefix'] || ! is_string( $value['home'] ?? null ) || ! is_string( $value['sw'] ?? null ) || ! is_array( $value['keep'] ?? null ) ) {
			return null;
		}
		return array(
			'prefix' => $value['prefix'],
			'home'   => $value['home'],
			'sw'     => $value['sw'],
			'keep'   => array_values( array_filter( $value['keep'], 'is_string' ) ),
		);
	}

	/**
	 * Whether a request runs lean: an app screen, the app's manifest or the
	 * service worker; never the routes in FULL_ROUTES, site content or
	 * anything outside the app.
	 *
	 * @param string                                                              $uri   The request URI.
	 * @param array{prefix: string, home: string, sw: string, keep: list<string>} $state The stored state.
	 */
	public static function applies( string $uri, array $state ): bool {
		$path  = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$query = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		$home  = '/' . trim( $state['home'], '/' ) . '/';
		$home  = '//' === $home ? '/' : $home;
		if ( 0 !== strpos( $path, $home ) ) {
			return false;
		}
		$relative = substr( $path, strlen( $home ) );
		if ( $relative === $state['sw'] ) {
			return true;
		}
		$prefix = $state['prefix'];
		if ( $relative !== $prefix && 0 !== strpos( $relative, $prefix . '/' ) ) {
			return false;
		}
		$route = explode( '/', trim( substr( $relative, strlen( $prefix ) ), '/' ) )[0];
		if ( in_array( $route, self::FULL_ROUTES, true ) ) {
			return false;
		}
		parse_str( $query, $args );
		foreach ( self::CONTENT_ARGS as $arg ) {
			if ( isset( $args[ $arg ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The active plugins reduced to the ones to keep, in their order.
	 *
	 * @param mixed    $plugins The active plugins.
	 * @param string[] $keep    The basenames to keep.
	 * @return list<string>
	 */
	public static function keep( $plugins, array $keep ): array {
		return array_values( array_filter( (array) $plugins, static fn( $plugin ) => in_array( $plugin, $keep, true ) ) );
	}

	/**
	 * The network-active plugins (basename => time) reduced the same way.
	 *
	 * @param mixed    $plugins The network-active plugins.
	 * @param string[] $keep    The basenames to keep.
	 * @return array<string, mixed>
	 */
	public static function keepNetwork( $plugins, array $keep ): array {
		$kept = array();
		foreach ( (array) $plugins as $plugin => $time ) {
			if ( in_array( (string) $plugin, $keep, true ) ) {
				$kept[ (string) $plugin ] = $time;
			}
		}
		return $kept;
	}

	/**
	 * Whether a plugin is network-active, read raw.
	 *
	 * @param string $plugin The basename.
	 */
	private static function networkActive( string $plugin ): bool {
		return is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $plugin ] );
	}

	/**
	 * Refresh the state when it is stale: missing, written by another version
	 * of this plugin, marked by invalidate(), naming another prefix or home
	 * path, or taken from another set of `site_pwa_*` callbacks. Otherwise one
	 * autoloaded read and a pass over the hook names, so an admin request with
	 * nothing to do neither walks the plugins nor reads the loader file (#208).
	 *
	 * The hooks' signature catches what no event reports: an active plugin
	 * that gains or loses an integration through a deploy that bypasses the
	 * upgrader (rsync, git pull), which would otherwise stay out of the kept
	 * list, its app screens "not available", until the settings were saved
	 * (#265).
	 */
	public static function maybeRefresh(): void {
		$stored = get_option( self::STATE_OPTION );
		if ( is_array( $stored )
			&& ( $stored['version'] ?? null ) === Plugin::VERSION
			&& ( $stored['prefix'] ?? null ) === Routes::prefix()
			&& ( $stored['home'] ?? null ) === self::homePath()
			&& ( $stored['hooks'] ?? null ) === self::hooksSignature() ) {
			return;
		}
		self::refresh();
	}

	/**
	 * A signature of the callbacks on `site_pwa_*` hooks: each hook's name
	 * with how many callbacks it holds, hashed. It reads `$wp_filter` only,
	 * without Reflection, so it is cheap enough for every admin request; who
	 * owns each callback is worked out by refresh(), when it changes.
	 */
	public static function hooksSignature(): string {
		global $wp_filter;
		$counts = array();
		foreach ( (array) $wp_filter as $hook => $handlers ) {
			if ( ! str_starts_with( (string) $hook, 'site_pwa_' ) || ! $handlers instanceof \WP_Hook ) {
				continue;
			}
			$count = 0;
			foreach ( $handlers->callbacks as $callbacks ) {
				$count += count( $callbacks );
			}
			if ( $count > 0 ) {
				$counts[ (string) $hook ] = $count;
			}
		}
		ksort( $counts );
		return md5( (string) wp_json_encode( $counts ) );
	}

	/**
	 * Mark the stored state stale, keeping it in use until the next
	 * admin_init refreshes it.
	 */
	public static function invalidate(): void {
		$stored = get_option( self::STATE_OPTION );
		if ( is_array( $stored ) && '' !== ( $stored['version'] ?? '' ) ) {
			$stored['version'] = '';
			update_option( self::STATE_OPTION, $stored, true );
		}
	}

	/**
	 * The path of the site's home, as the state stores it.
	 */
	private static function homePath(): string {
		return (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	}

	/**
	 * Store what early() needs and keep the loader in step with the switch.
	 * Runs with every plugin loaded (a stale state on admin_init, a settings
	 * save).
	 */
	public static function refresh(): void {
		$state = array(
			'prefix'  => Routes::prefix(),
			'home'    => self::homePath(),
			'sw'      => Routes::SW_FILE,
			'keep'    => Mute::protectedPlugins(),
			'hooks'   => self::hooksSignature(),
			'version' => Plugin::VERSION,
		);
		if ( get_option( self::STATE_OPTION ) !== $state ) {
			update_option( self::STATE_OPTION, $state, true );
		}
		$settings = get_option( self::SETTINGS_OPTION, array() );
		if ( self::on( is_array( $settings ) ? $settings : array() ) ) {
			self::install();
		} else {
			self::remove();
		}
	}

	/**
	 * The loader's path.
	 */
	public static function loaderPath(): string {
		return wp_normalize_path( WPMU_PLUGIN_DIR ) . '/' . self::LOADER;
	}

	/**
	 * The loader's text, naming this plugin's file and basename.
	 */
	public static function loader(): string {
		$file = wp_normalize_path( \SitePwa\Plugin::dir() . 'src/app/lean.php' );
		$self = plugin_basename( \SitePwa\Plugin::file() );
		return "<?php\n"
			. "/**\n"
			. " * Plugin Name: Site PWA lean app\n"
			. " * Description: Written by Site PWA. App screens load only the plugins and the theme the app needs. Site PWA rewrites this file when needed and removes it when it is deactivated or the lean app is turned off.\n"
			. " *\n"
			. ' * ' . self::MARKER . "\n"
			. " *\n"
			. " * @package SitePwa\n"
			. " */\n\n"
			. 'if ( is_file( ' . var_export( $file, true ) . " ) ) {\n" // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- writes a PHP string literal into the loader.
			. "\trequire_once " . var_export( $file, true ) . ";\n" // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- writes a PHP string literal into the loader.
			. "\t\\SitePwa\\App\\Lean::early( " . var_export( $self, true ) . " );\n" // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- writes a PHP string literal into the loader.
			. "}\n";
	}

	/**
	 * Where the loader stands: `current`, `outdated` (another version of ours),
	 * `missing`, or `foreign` (a file of that name that is not ours).
	 */
	public static function status(): string {
		$path = self::loaderPath();
		if ( ! is_file( $path ) ) {
			return 'missing';
		}
		$text = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file in mu-plugins.
		if ( ! str_contains( $text, 'site-pwa-lean-loader:' ) ) {
			return 'foreign';
		}
		return self::loader() === $text ? 'current' : 'outdated';
	}

	/**
	 * Write the loader when it is missing or outdated. A file of that name
	 * that is not ours is left alone.
	 *
	 * @return bool Whether the current loader is in place.
	 */
	public static function install(): bool {
		$status = self::status();
		if ( 'current' === $status ) {
			return true;
		}
		if ( 'foreign' === $status ) {
			return false;
		}
		$dir = wp_normalize_path( WPMU_PLUGIN_DIR );
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! wp_is_writable( $dir ) ) {
			return false;
		}
		// WP_Filesystem may need credentials, which a page load cannot ask for;
		// the loader is a small file in a directory WordPress itself reads.
		$written = @file_put_contents( self::loaderPath(), self::loader(), LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- see above; a failure is reported by status().
		return false !== $written && 'current' === self::status();
	}

	/**
	 * Remove the loader if it is ours.
	 */
	public static function remove(): void {
		if ( in_array( self::status(), array( 'current', 'outdated' ), true ) ) {
			wp_delete_file( self::loaderPath() );
		}
	}
}
