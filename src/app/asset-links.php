<?php
/**
 * The Android apps this origin trusts, published as Digital Asset Links.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use SitePwa\Settings;

/**
 * Publishes `/.well-known/assetlinks.json` and prepares a Bubblewrap
 * configuration for each Android app the administrator lists (#362).
 *
 * A Trusted Web Activity APK opens the app full screen, with no address bar,
 * only while the origin names the APK's package and signing certificate
 * here. That is how a device without Google Play, which cannot mint a WebAPK,
 * gets an installed package a kiosk launcher can lock to. Android's verifier
 * follows no redirect, so the file answers at its own address, and while no
 * app is listed it does not exist at all.
 *
 * The apps live in their own option, not in the settings, so a value that
 * fails validation is refused without touching anything stored.
 *
 * @phpstan-type AndroidApp array{package: string, fingerprints: list<string>, start: string}
 */
final class AssetLinks {

	/**
	 * The option holding the apps, not autoloaded.
	 */
	public const OPTION = 'site_pwa_android_apps';

	/**
	 * The file's path under the site root.
	 */
	public const PATH = '.well-known/assetlinks.json';

	/**
	 * An Android application id: two or more segments, each opening with a letter.
	 */
	public const PACKAGE = '/^[a-zA-Z][A-Za-z0-9_]*(\.[a-zA-Z][A-Za-z0-9_]*)+$/';

	/**
	 * A SHA-256 certificate fingerprint, as `keytool` and Bubblewrap print it.
	 */
	public const FINGERPRINT = '/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/';

	/**
	 * The most apps, and the most fingerprints per app. A site needs one app
	 * per origin and a key or two per app; the caps keep the file small.
	 */
	public const MAX_APPS         = 10;
	public const MAX_FINGERPRINTS = 5;

	/**
	 * The longest start path accepted.
	 */
	public const START_MAX = 200;

	/**
	 * The Bubblewrap release the configuration was checked against; the
	 * documentation names it.
	 */
	public const BUBBLEWRAP = '1.28.1';

	/**
	 * The listed apps, in the order they were added.
	 *
	 * @return list<AndroidApp>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$apps   = array();
		foreach ( is_array( $stored ) ? $stored : array() as $app ) {
			if ( ! is_array( $app ) ) {
				continue;
			}
			$package      = self::package( (string) ( $app['package'] ?? '' ) );
			$fingerprints = self::fingerprints( implode( ' ', array_map( 'strval', (array) ( $app['fingerprints'] ?? array() ) ) ) );
			$start        = self::start( (string) ( $app['start'] ?? '' ) );
			if ( null !== $package && null !== $fingerprints && null !== $start ) {
				$apps[] = array(
					'package'      => $package,
					'fingerprints' => $fingerprints,
					'start'        => $start,
				);
			}
		}
		return $apps;
	}

	/**
	 * One listed app, by package name.
	 *
	 * @param string $package The package name.
	 * @return AndroidApp|null
	 */
	public static function find( string $package ): ?array {
		foreach ( self::all() as $app ) {
			if ( $app['package'] === $package ) {
				return $app;
			}
		}
		return null;
	}

	/**
	 * A package name, or null when it is not one.
	 *
	 * @param string $value What was typed.
	 */
	public static function package( string $value ): ?string {
		$value = trim( $value );
		return 1 === preg_match( self::PACKAGE, $value ) && strlen( $value ) <= 255 ? $value : null;
	}

	/**
	 * The fingerprints in what was typed, uppercased, or null when any of
	 * them is not one or when there are too many. They may be separated by
	 * spaces, commas or lines. None is allowed: the fingerprint exists only
	 * once the APK is built from the configuration the app's entry hands
	 * out, and an app without one is listed but not published.
	 *
	 * @param string $value What was typed.
	 * @return list<string>|null
	 */
	public static function fingerprints( string $value ): ?array {
		$parts = preg_split( '/[\s,]+/', strtoupper( trim( $value ) ), -1, PREG_SPLIT_NO_EMPTY );
		if ( false === $parts ) {
			return null;
		}
		$parts = array_values( array_unique( $parts ) );
		if ( count( $parts ) > self::MAX_FINGERPRINTS ) {
			return null;
		}
		foreach ( $parts as $part ) {
			if ( 1 !== preg_match( self::FINGERPRINT, $part ) ) {
				return null;
			}
		}
		return $parts;
	}

	/**
	 * The page the APK opens on, as a path on this site: '' for the app's
	 * own start, a path, or a full address on this site turned into its
	 * path. Null for anything that could leave the site.
	 *
	 * @param string $value What was typed.
	 */
	public static function start( string $value ): ?string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( strlen( $value ) > self::START_MAX || 1 === preg_match( '/[\s\\\\]/', $value ) ) {
			return null;
		}
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ) {
			return null;
		}
		if ( isset( $parts['scheme'] ) || isset( $parts['host'] ) ) {
			$home = wp_parse_url( home_url( '/' ) );
			if ( ! is_array( $home ) || ( $parts['scheme'] ?? '' ) !== ( $home['scheme'] ?? '' ) || strtolower( $parts['host'] ?? '' ) !== strtolower( $home['host'] ?? '' ) || ( $parts['port'] ?? null ) !== ( $home['port'] ?? null ) ) {
				return null;
			}
		} elseif ( ! str_starts_with( $value, '/' ) ) {
			// A `//host` address carries a host, so it was judged above.
			return null;
		}
		$path = $parts['path'] ?? '/';
		if ( '' === $path || ! str_starts_with( $path, '/' ) ) {
			$path = '/' . $path;
		}
		return $path . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	}

	/**
	 * Add an app, or replace the one with the same package name.
	 *
	 * @param string $package      Typed package name.
	 * @param string $fingerprints Typed fingerprints.
	 * @param string $start        Typed start page.
	 * @return string '' when stored, otherwise which value was refused:
	 *                `package`, `fingerprints`, `start` or `full`.
	 */
	public static function save( string $package, string $fingerprints, string $start ): string {
		$clean_package = self::package( $package );
		if ( null === $clean_package ) {
			return 'package';
		}
		$clean_fingerprints = self::fingerprints( $fingerprints );
		if ( null === $clean_fingerprints ) {
			return 'fingerprints';
		}
		$clean_start = self::start( $start );
		if ( null === $clean_start ) {
			return 'start';
		}
		$apps     = self::all();
		$replaced = false;
		$app      = array(
			'package'      => $clean_package,
			'fingerprints' => $clean_fingerprints,
			'start'        => $clean_start,
		);
		foreach ( $apps as $index => $listed ) {
			if ( $listed['package'] === $clean_package ) {
				$apps[ $index ] = $app;
				$replaced       = true;
			}
		}
		if ( ! $replaced ) {
			if ( count( $apps ) >= self::MAX_APPS ) {
				return 'full';
			}
			$apps[] = $app;
		}
		update_option( self::OPTION, $apps, false );
		return '';
	}

	/**
	 * Remove an app.
	 *
	 * @param string $package The package name.
	 * @return bool Whether it was listed.
	 */
	public static function remove( string $package ): bool {
		$apps = self::all();
		$kept = array_values(
			array_filter(
				$apps,
				static function ( array $app ) use ( $package ): bool {
					return $app['package'] !== $package;
				}
			)
		);
		if ( count( $kept ) === count( $apps ) ) {
			return false;
		}
		if ( array() === $kept ) {
			delete_option( self::OPTION );
		} else {
			update_option( self::OPTION, $kept, false );
		}
		return true;
	}

	/**
	 * The statements the file publishes, one per app with a fingerprint.
	 *
	 * @return list<array{relation: list<string>, target: array{namespace: string, package_name: string, sha256_cert_fingerprints: list<string>}}>
	 */
	public static function statements(): array {
		$statements = array();
		foreach ( self::all() as $app ) {
			if ( array() === $app['fingerprints'] ) {
				continue;
			}
			$statements[] = array(
				'relation' => array( 'delegate_permission/common.handle_all_urls' ),
				'target'   => array(
					'namespace'                => 'android_app',
					'package_name'             => $app['package'],
					'sha256_cert_fingerprints' => $app['fingerprints'],
				),
			);
		}
		return $statements;
	}

	/**
	 * The file's answer, or null while no app is published (a 404).
	 *
	 * @return array{status: int, headers: array<string, string>, body: string}|null
	 */
	public static function response(): ?array {
		$statements = self::statements();
		if ( array() === $statements ) {
			return null;
		}
		return array(
			'status'  => 200,
			'headers' => array(
				'Content-Type'                => 'application/json; charset=utf-8',
				'Cache-Control'               => 'public, max-age=300',
				'X-Content-Type-Options'      => 'nosniff',
				// Android reads it from its own process, never a page, but a
				// browser tool that checks it from another origin needs this.
				'Access-Control-Allow-Origin' => '*',
			),
			'body'    => (string) wp_json_encode( $statements, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ),
		);
	}

	/**
	 * The file's address. Android reads it at the origin's root only.
	 */
	public static function url(): string {
		$home = wp_parse_url( home_url( '/' ) );
		$port = is_array( $home ) && isset( $home['port'] ) ? ':' . $home['port'] : '';
		return ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ) . $port . '/' . self::PATH;
	}

	/**
	 * Whether WordPress answers at the origin's root, which a site installed
	 * in a subdirectory does not: its rules start below the root.
	 */
	public static function atRoot(): bool {
		$path = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return '/' === ( is_string( $path ) ? $path : '/' );
	}

	/**
	 * A Bubblewrap `twa-manifest.json` for one app, from the app's manifest:
	 * what `bubblewrap init` would ask, already answered. It holds public
	 * values only, and the signing key as a placeholder path and alias that
	 * Bubblewrap creates on its first build.
	 *
	 * @param array<string, mixed> $app One of {@see self::all()}.
	 * @phpstan-param AndroidApp $app
	 * @return array<string, mixed>
	 */
	public static function twaManifest( array $app ): array {
		$manifest = Manifest::data();
		$host     = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$start    = '' === $app['start'] ? self::path( (string) $manifest['start_url'] ) : $app['start'];
		$accent   = isset( $manifest['theme_color'] ) ? (string) $manifest['theme_color'] : Identity::current()['accent'];
		$name     = (string) $manifest['name'];
		$twa      = array(
			'packageId'                   => $app['package'],
			'host'                        => $host,
			'name'                        => $name,
			'launcherName'                => (string) $manifest['short_name'],
			'display'                     => (string) $manifest['display'],
			'orientation'                 => 'default',
			'themeColor'                  => $accent,
			'navigationColor'             => (string) $manifest['background_color'],
			'navigationColorDark'         => '#000000',
			'navigationDividerColor'      => '#00000000',
			'navigationDividerColorDark'  => '#00000000',
			'backgroundColor'             => (string) $manifest['background_color'],
			'enableNotifications'         => true,
			'startUrl'                    => $start,
			'iconUrl'                     => self::icon( $manifest['icons'], 'any' ),
			'splashScreenFadeOutDuration' => 300,
			'signingKey'                  => array(
				'path'  => './android.keystore',
				'alias' => 'android',
			),
			'appVersionCode'              => 1,
			'appVersion'                  => '1.0.0',
			'webManifestUrl'              => Routes::url( 'manifest' ),
			'fullScopeUrl'                => (string) $manifest['scope'],
			'fallbackType'                => 'customtabs',
			'enableSiteSettingsShortcut'  => true,
			'generatorApp'                => 'site-pwa',
		);
		$maskable = self::icon( $manifest['icons'], 'maskable' );
		if ( '' !== $maskable ) {
			$twa['maskableIconUrl'] = $maskable;
		}
		$shortcuts = self::shortcuts( $manifest['shortcuts'] );
		if ( array() !== $shortcuts ) {
			$twa['shortcuts'] = $shortcuts;
		}
		return $twa;
	}

	/**
	 * The file name a download gets: the package name, so two apps' files
	 * do not overwrite each other in a downloads folder.
	 *
	 * @param string $package The package name.
	 */
	public static function fileName( string $package ): string {
		return 'twa-manifest-' . $package . '.json';
	}

	/**
	 * The manifest's shortcuts as Bubblewrap writes them: only those with an
	 * icon, which Android's launcher needs, and four at most.
	 *
	 * @param mixed $shortcuts The manifest's shortcuts.
	 * @return list<array{name: string, shortName: string, url: string, chosenIconUrl: string}>
	 */
	private static function shortcuts( $shortcuts ): array {
		$out = array();
		foreach ( is_array( $shortcuts ) ? $shortcuts : array() as $shortcut ) {
			$icon = is_array( $shortcut ) ? (string) ( $shortcut['icons'][0]['src'] ?? '' ) : '';
			if ( '' === $icon || count( $out ) >= 4 ) {
				continue;
			}
			$out[] = array(
				'name'          => (string) $shortcut['name'],
				'shortName'     => (string) $shortcut['short_name'],
				'url'           => (string) $shortcut['url'],
				'chosenIconUrl' => $icon,
			);
		}
		return $out;
	}

	/**
	 * The path and query of an address.
	 *
	 * @param string $url The address.
	 */
	private static function path( string $url ): string {
		$path  = wp_parse_url( $url, PHP_URL_PATH );
		$query = wp_parse_url( $url, PHP_URL_QUERY );
		return ( is_string( $path ) && '' !== $path ? $path : '/' ) . ( is_string( $query ) ? '?' . $query : '' );
	}

	/**
	 * The largest icon of one purpose, or ''.
	 *
	 * @param mixed  $icons   The manifest's icons.
	 * @param string $purpose `any` or `maskable`.
	 */
	private static function icon( $icons, string $purpose ): string {
		$best = '';
		$size = 0;
		foreach ( is_array( $icons ) ? $icons : array() as $icon ) {
			if ( ! is_array( $icon ) || ! in_array( $purpose, explode( ' ', (string) ( $icon['purpose'] ?? 'any' ) ), true ) ) {
				continue;
			}
			$width = (int) strtok( (string) ( $icon['sizes'] ?? '0' ), 'x' );
			if ( $width > $size ) {
				$size = $width;
				$best = (string) $icon['src'];
			}
		}
		return $best;
	}
}
