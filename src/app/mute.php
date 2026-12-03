<?php
/**
 * Other plugins' output, kept out of the app.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use SitePwa\Plugin;
use SitePwa\Settings;

/**
 * Plugins hidden in the app (#114).
 *
 * The frame calls wp_head(), wp_footer() and the_content so that shortcodes and
 * the screens other plugins register keep working, and that also lets in
 * widgets the app does not want: an AI panel, a floating share bar. Inside the
 * frame only, a plugin the administrator mutes loses its enqueued styles and
 * scripts (by source under its directory) and its callbacks on the hooks in
 * HOOKS (by the file that declares the callback). Outside the app nothing
 * changes, and the plugin names no other plugin: the list is the site's.
 *
 * A plugin that hooks the app's own contract (any `site_pwa_*` hook) is never
 * muted, so a consumer's screens cannot be switched off by mistake.
 */
final class Mute {

	/**
	 * The hooks a muted plugin's callbacks are removed from.
	 */
	public const HOOKS = array( 'wp_head', 'wp_body_open', 'wp_footer', 'the_content' );

	/**
	 * Wire the removal. Late on `wp`, after the query is parsed and before
	 * Routes::dispatch() renders on template_redirect; again at the very start
	 * of wp_head and wp_footer, for anything added after `wp`.
	 */
	public static function register(): void {
		add_action( 'wp', array( self::class, 'unhook' ), PHP_INT_MAX );
		add_action( 'wp_head', array( self::class, 'unhook' ), PHP_INT_MIN );
		add_action( 'wp_footer', array( self::class, 'unhook' ), PHP_INT_MIN );
		// After Frame::isolate(), which also runs at the latest priority.
		add_action( 'wp_enqueue_scripts', array( self::class, 'dequeue' ), PHP_INT_MAX );
		// A plugin that enqueues from wp_footer prints there, at priority 20.
		add_action( 'wp_footer', array( self::class, 'dequeue' ), 19 );
	}

	/**
	 * Clean a stored or posted list: plugin basenames (`dir/file.php`), never
	 * this plugin.
	 *
	 * @param mixed $value The value.
	 * @return list<string>
	 */
	public static function sanitize( $value ): array {
		$own  = plugin_basename( Plugin::file() );
		$list = array();
		foreach ( is_array( $value ) ? $value : array() as $item ) {
			$item = is_string( $item ) ? trim( $item ) : '';
			if ( 1 === preg_match( '#^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)?\.php$#', $item ) && $own !== $item ) {
				$list[] = $item;
			}
		}
		return array_values( array_unique( $list ) );
	}

	/**
	 * The plugins an administrator may mute: the active ones, without this
	 * plugin and without any that hooks the app's contract.
	 *
	 * @return array<string, string> Basename => name.
	 */
	public static function candidates(): array {
		return self::names( false );
	}

	/**
	 * The plugins that add screens to the app: the active ones that hook its
	 * contract, without this plugin. They always load in the lean app and are
	 * never muted, so Other plugins shows them pinned (#198).
	 *
	 * @return array<string, string> Basename => name.
	 */
	public static function screens(): array {
		return self::names( true );
	}

	/**
	 * The active plugins other than this one, protected or not, by name.
	 *
	 * @param bool $guarded The protected ones, or the others.
	 * @return array<string, string> Basename => name.
	 */
	private static function names( bool $guarded ): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$shield = self::protectedPlugins();
		$own    = plugin_basename( Plugin::file() );
		$names  = array();
		foreach ( get_plugins() as $basename => $data ) {
			if ( $own === $basename || ! in_array( $basename, self::activePlugins(), true ) || in_array( $basename, $shield, true ) !== $guarded ) {
				continue;
			}
			$names[ $basename ] = '' === (string) $data['Name'] ? $basename : (string) $data['Name'];
		}
		asort( $names, SORT_NATURAL | SORT_FLAG_CASE );
		return $names;
	}

	/**
	 * The plugins muted now: chosen, active and not protected.
	 *
	 * @return list<string>
	 */
	public static function muted(): array {
		$chosen = Settings::get()['muted_plugins'];
		if ( array() === $chosen ) {
			return array();
		}
		return array_values( array_diff( array_intersect( $chosen, self::activePlugins() ), self::protectedPlugins() ) );
	}

	/**
	 * Remove the muted plugins' callbacks from HOOKS, inside the frame.
	 */
	public static function unhook(): void {
		$roots = self::roots();
		if ( array() === $roots || ! Frame::active() ) {
			return;
		}
		global $wp_filter;
		foreach ( self::HOOKS as $hook ) {
			if ( ! isset( $wp_filter[ $hook ] ) ) {
				continue;
			}
			foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $entry ) {
					if ( self::owned( $entry['function'], $roots ) ) {
						remove_filter( $hook, $entry['function'], (int) $priority );
					}
				}
			}
		}
	}

	/**
	 * Dequeue the muted plugins' styles and scripts, inside the frame.
	 */
	public static function dequeue(): void {
		if ( ! Frame::active() ) {
			return;
		}
		$paths = array();
		foreach ( self::muted() as $basename ) {
			// A plugin that is a single file in the plugins directory has no
			// directory of its own to tell its assets by, so only its hooks go.
			if ( str_contains( $basename, '/' ) ) {
				$paths[] = self::urlPath( plugins_url( '', WP_PLUGIN_DIR . '/' . $basename ) ) . '/';
			}
		}
		if ( array() === $paths ) {
			return;
		}
		foreach ( array( wp_styles(), wp_scripts() ) as $registry ) {
			foreach ( $registry->queue as $handle ) {
				$dependency = $registry->registered[ $handle ] ?? null;
				$src        = null === $dependency ? '' : self::urlPath( (string) $dependency->src );
				foreach ( $paths as $path ) {
					if ( '' !== $src && 0 === strpos( $src, $path ) ) {
						$registry->dequeue( $handle );
					}
				}
			}
		}
	}

	/**
	 * Whether a callback is declared in a file under one of the roots.
	 *
	 * @param mixed    $callback The callback.
	 * @param string[] $roots    Directories (ending in a slash) or files.
	 */
	public static function owned( $callback, array $roots ): bool {
		$file = self::file( $callback );
		if ( '' === $file ) {
			return false;
		}
		foreach ( $roots as $root ) {
			// The root as WordPress names it and as the disk resolves it: PHP
			// reports a declaring file by its real path, while WP_PLUGIN_DIR
			// may run through a symlink (a host whose public_html is a link),
			// and then no callback ever matched (#185).
			foreach ( array_unique( array( $root, self::real( $root ) ) ) as $path ) {
				if ( $file === $path || ( str_ends_with( $path, '/' ) && 0 === strpos( $file, $path ) ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * A path with its symlinks resolved, keeping a directory's final slash;
	 * the path itself when it does not exist.
	 *
	 * @param string $path A directory ending in a slash, or a file.
	 */
	private static function real( string $path ): string {
		$real = realpath( $path );
		if ( false === $real ) {
			return $path;
		}
		$real = wp_normalize_path( $real );
		return str_ends_with( $path, '/' ) ? rtrim( $real, '/' ) . '/' : $real;
	}

	/**
	 * The file that declares a callback, or '' when it cannot be told.
	 *
	 * @param mixed $callback The callback.
	 */
	public static function file( $callback ): string {
		try {
			if ( $callback instanceof \Closure || ( is_string( $callback ) && ! str_contains( $callback, '::' ) && function_exists( $callback ) ) ) {
				$reflection = new \ReflectionFunction( $callback );
			} elseif ( is_array( $callback ) && 2 === count( $callback ) && is_string( $callback[1] ) && ( is_object( $callback[0] ) || is_string( $callback[0] ) ) ) {
				$reflection = new \ReflectionMethod( $callback[0], $callback[1] );
			} elseif ( is_string( $callback ) && str_contains( $callback, '::' ) ) {
				$reflection = new \ReflectionMethod( $callback );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$reflection = new \ReflectionMethod( $callback, '__invoke' );
			} else {
				return '';
			}
		} catch ( \ReflectionException $e ) {
			return '';
		}
		$file = $reflection->getFileName();
		return false === $file ? '' : wp_normalize_path( $file );
	}

	/**
	 * Where the muted plugins live: a directory, or the file of a plugin that
	 * is a single file in the plugins directory.
	 *
	 * @return list<string>
	 */
	private static function roots(): array {
		$roots = array();
		foreach ( self::muted() as $basename ) {
			$roots[] = str_contains( $basename, '/' )
				? wp_normalize_path( WP_PLUGIN_DIR . '/' . dirname( $basename ) ) . '/'
				: wp_normalize_path( WP_PLUGIN_DIR . '/' . $basename );
		}
		return $roots;
	}

	/**
	 * The plugins that hook the app's contract: a callback on any
	 * `site_pwa_*` hook declared in their files. This plugin is one of them.
	 * The lean app (#192) always loads them.
	 *
	 * @return list<string>
	 */
	public static function protectedPlugins(): array {
		global $wp_filter;
		$protected = array( plugin_basename( Plugin::file() ) );
		foreach ( self::activePlugins() as $basename ) {
			$root = str_contains( $basename, '/' )
				? wp_normalize_path( WP_PLUGIN_DIR . '/' . dirname( $basename ) ) . '/'
				: wp_normalize_path( WP_PLUGIN_DIR . '/' . $basename );
			foreach ( (array) $wp_filter as $hook => $handlers ) {
				if ( ! str_starts_with( (string) $hook, 'site_pwa_' ) ) {
					continue;
				}
				foreach ( $handlers->callbacks as $callbacks ) {
					foreach ( $callbacks as $entry ) {
						if ( self::owned( $entry['function'], array( $root ) ) ) {
							$protected[] = $basename;
							continue 4;
						}
					}
				}
			}
		}
		return array_values( array_unique( $protected ) );
	}

	/**
	 * The active plugins, network-wide ones included.
	 *
	 * @return list<string>
	 */
	private static function activePlugins(): array {
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return array_values( array_unique( array_map( 'strval', $active ) ) );
	}

	/**
	 * A URL's path, so a full URL and a root-relative one compare alike.
	 *
	 * @param string $url The URL.
	 */
	private static function urlPath( string $url ): string {
		$path = wp_parse_url( $url, PHP_URL_PATH );
		return is_string( $path ) ? $path : '';
	}
}
