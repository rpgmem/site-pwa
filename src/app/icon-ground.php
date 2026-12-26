<?php
/**
 * The pictures the site draws from the app's icon: a maskable icon on a
 * chosen ground, the iOS touch icon on that ground, and the iOS startup images.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

use SitePwa\Plugin;
use SitePwa\Settings;

/**
 * Icon background and startup images (#164).
 *
 * - **The ground.** With `icon_ground` set, the site draws the site icon or
 *   the custom one over that colour: a 512 px maskable icon, the drawing
 *   inside Android's safe zone, and a 180 px touch icon, so neither Android's
 *   white circle nor iOS's black corners appear. The plugin's icon is already
 *   shaped for both and is never redrawn.
 * - **Startup images.** iOS shows an `apple-touch-startup-image` while the
 *   installed app opens, and only one whose size matches the device, so one
 *   picture per common iPhone and iPad, the icon centred on the background
 *   colour.
 * - **Files.** Under `uploads/site-pwa/`, every name carrying a hash of the
 *   icon file and both colours, so a change makes new files and the old ones
 *   are deleted; uninstall.php deletes the folder. A settings save, a site
 *   icon change or a front-end request that finds the set missing schedules
 *   a build in cron, so no save or page waits for the drawing; the settings
 *   screen, where a wait is expected, draws a missing set at once.
 * - **GD.** Bundled with PHP; without it nothing is drawn and nothing
 *   changes, which Diagnostics and the setting say.
 */
final class IconGround {

	/**
	 * The folder under uploads.
	 */
	public const DIR = 'site-pwa';

	/**
	 * The cron event that builds a missing set.
	 */
	public const CRON = 'site_pwa_icon_build';

	/**
	 * Raise when the drawing changes, so every install draws again. 2: a
	 * picture that is not square keeps its proportions (#384). 3: the set
	 * holds the square icons the manifest lists (#386).
	 */
	public const REVISION = 3;

	/**
	 * The maskable icon's side.
	 */
	public const MASKABLE = 512;

	/**
	 * The share of the maskable icon the drawing takes, in percent, as the
	 * administrator sets it under Drawing size (#200). A launcher keeps the
	 * circle across the central 80%: a square drawing fits in it whole up to
	 * about 56%, and a round one up to 80%. 60 was the fixed share before.
	 */
	public const SCALE_MIN     = 50;
	public const SCALE_MAX     = 80;
	public const SCALE_DEFAULT = 60;

	/**
	 * The touch icon's side, and the share the drawing takes: iOS only rounds
	 * the corners.
	 */
	public const TOUCH       = 180;
	public const TOUCH_SHARE = 0.8;

	/**
	 * The share of a startup image's shorter side the icon takes.
	 */
	public const STARTUP_SHARE = 0.3;

	/**
	 * The screens of iPhones and iPads, portrait: width and height in CSS px, and the
	 * pixel ratio. iOS shows a startup image only when all three match.
	 */
	public const DEVICES = array(
		array( 440, 956, 3 ),
		array( 430, 932, 3 ),
		array( 428, 926, 3 ),
		array( 414, 896, 3 ),
		array( 414, 896, 2 ),
		array( 402, 874, 3 ),
		array( 393, 852, 3 ),
		array( 390, 844, 3 ),
		array( 375, 812, 3 ),
		array( 414, 736, 3 ),
		array( 375, 667, 2 ),
		array( 1024, 1366, 2 ),
		array( 834, 1194, 2 ),
		array( 820, 1180, 2 ),
		array( 834, 1112, 2 ),
		array( 768, 1024, 2 ),
	);

	/**
	 * Wire the builds.
	 */
	public static function register(): void {
		add_action( 'add_option_' . Settings::OPTION, array( self::class, 'schedule' ) );
		add_action( 'update_option_' . Settings::OPTION, array( self::class, 'schedule' ) );
		add_action( 'update_option_site_icon', array( self::class, 'schedule' ) );
		add_action( self::CRON, array( self::class, 'onChange' ) );
	}

	/**
	 * After a change, draw the set from cron rather than during the save;
	 * the settings screen the save returns to draws it at once anyway.
	 */
	public static function schedule(): void {
		if ( false === wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time(), self::CRON );
		}
	}

	/**
	 * Draw the set and the shortcuts' pictures, from the cron event.
	 */
	public static function onChange(): void {
		self::refresh();
		ShortcutIcons::refresh();
	}

	/**
	 * Whether this PHP can draw the pictures.
	 */
	public static function available(): bool {
		return function_exists( 'imagecreatefromstring' ) && function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagepng' ) && function_exists( 'imagecopyresampled' );
	}

	/**
	 * The icon file the pictures are drawn from, whether it gets the ground,
	 * and whether it is the plugin's own icon, which needs no square copies.
	 *
	 * @return array{file: string, ground: bool, own: bool}|null Null when there is no readable file.
	 */
	public static function source(): ?array {
		$settings = Settings::get();
		$file     = '';
		$own      = false;
		if ( AppIcon::CUSTOM === $settings['icon_source'] && null === AppIcon::problem( $settings['icon_id'] ) ) {
			$file = (string) get_attached_file( $settings['icon_id'] );
		} elseif ( AppIcon::SITE === $settings['icon_source'] && has_site_icon() ) {
			$file = (string) get_attached_file( (int) get_option( 'site_icon' ) );
		} else {
			$file = Plugin::dir() . 'assets/img/brand/icon-512.png';
			$own  = true;
		}
		if ( '' === $file || ! is_readable( $file ) ) {
			return null;
		}
		return array(
			'file'   => $file,
			'ground' => ! $own && '' !== $settings['icon_ground'],
			'own'    => $own,
		);
	}

	/**
	 * The hash every file of the current set carries, or null when nothing
	 * can be drawn.
	 */
	public static function hash(): ?string {
		$source = self::available() ? self::source() : null;
		if ( null === $source ) {
			return null;
		}
		$settings = Settings::get();
		return substr( md5( implode( '|', array( self::REVISION, $source['file'], (string) filemtime( $source['file'] ), (string) filesize( $source['file'] ), $source['ground'] ? $settings['icon_ground'] . '@' . $settings['icon_scale'] : '', $settings['background_color'] ) ) ), 0, 12 );
	}

	/**
	 * The folder's path and address.
	 *
	 * @return array{path: string, url: string}
	 */
	public static function folder(): array {
		$uploads = wp_upload_dir( null, false );
		return array(
			'path' => trailingslashit( (string) $uploads['basedir'] ) . self::DIR,
			'url'  => trailingslashit( (string) $uploads['baseurl'] ) . self::DIR,
		);
	}

	/**
	 * The name of a startup image.
	 *
	 * @param string $hash   The set's hash.
	 * @param int    $width  Device px.
	 * @param int    $height Device px.
	 */
	private static function startupName( string $hash, int $width, int $height ): string {
		return "startup-{$hash}-{$width}x{$height}.png";
	}

	/**
	 * The set that should be on disk, by name, and whether it is.
	 *
	 * @return array{hash: string, ground: bool, own: bool, ready: bool}|null
	 */
	private static function state(): ?array {
		$hash   = self::hash();
		$source = null === $hash ? null : self::source();
		if ( null === $hash || null === $source ) {
			return null;
		}
		return array(
			'hash'   => $hash,
			'ground' => $source['ground'],
			'own'    => $source['own'],
			'ready'  => file_exists( self::folder()['path'] . "/ready-{$hash}" ),
		);
	}

	/**
	 * Whether the current set is on disk; when it is not and nothing is
	 * scheduled, schedule a build instead of drawing during this request.
	 */
	public static function ready(): bool {
		$state = self::state();
		if ( null === $state ) {
			return false;
		}
		if ( ! $state['ready'] ) {
			self::schedule();
		}
		return $state['ready'];
	}

	/**
	 * The maskable icon on its ground, when there is one.
	 */
	public static function maskable(): ?string {
		$state = self::state();
		if ( null === $state || ! $state['ground'] || ! self::ready() ) {
			return null;
		}
		return self::folder()['url'] . "/icon-{$state['hash']}.png";
	}

	/**
	 * The square icons the manifest lists for a site or custom icon, drawn
	 * transparent with the picture's longer side filling them, so a picture
	 * that is not square is neither stretched nor sent at its full size
	 * (#386). Null until they are on disk, and for the plugin's own icon.
	 *
	 * @return list<array{src: string, sizes: string, type: string, purpose: string}>|null
	 */
	public static function squares(): ?array {
		$state = self::state();
		if ( null === $state || $state['own'] || ! self::ready() ) {
			return null;
		}
		$icons = array();
		foreach ( AppIcon::SIZES as $size ) {
			$icons[] = array(
				'src'     => self::folder()['url'] . '/' . self::squareName( $state['hash'], $size ),
				'sizes'   => $size . 'x' . $size,
				'type'    => 'image/png',
				'purpose' => 'any',
			);
		}
		return $icons;
	}

	/**
	 * The name of a square icon.
	 *
	 * @param string $hash The set's hash.
	 * @param int    $size Its side in px.
	 */
	private static function squareName( string $hash, int $size ): string {
		return "square-{$hash}-{$size}.png";
	}

	/**
	 * The touch icon on its ground, when there is one.
	 */
	public static function touch(): ?string {
		$state = self::state();
		if ( null === $state || ! $state['ground'] || ! self::ready() ) {
			return null;
		}
		return self::folder()['url'] . "/touch-{$state['hash']}.png";
	}

	/**
	 * The startup images with the media query each one answers.
	 *
	 * @return list<array{href: string, media: string}>
	 */
	public static function startup(): array {
		$state = self::state();
		if ( null === $state || ! self::ready() ) {
			return array();
		}
		$url = self::folder()['url'];
		$out = array();
		foreach ( self::DEVICES as list( $width, $height, $ratio ) ) {
			$out[] = array(
				'href'  => $url . '/' . self::startupName( $state['hash'], $width * $ratio, $height * $ratio ),
				'media' => sprintf( '(device-width: %1$dpx) and (device-height: %2$dpx) and (-webkit-device-pixel-ratio: %3$d) and (orientation: portrait)', $width, $height, $ratio ),
			);
		}
		return $out;
	}

	/**
	 * The startup image links, for a page's head.
	 */
	public static function startupTags(): string {
		$out = '';
		foreach ( self::startup() as $image ) {
			$out .= sprintf( '<link rel="apple-touch-startup-image" href="%1$s" media="%2$s">' . "\n", esc_url( $image['href'] ), esc_attr( $image['media'] ) );
		}
		return $out;
	}

	/**
	 * Draw the current set when it is missing, and delete every other file
	 * in the folder.
	 *
	 * @return bool Whether the current set is on disk.
	 */
	public static function refresh(): bool {
		$state  = self::state();
		$source = self::source();
		if ( null === $state || null === $source ) {
			return false;
		}
		if ( ! $state['ready'] && ! self::build( $state['hash'], $source ) ) {
			return false;
		}
		self::prune( $state['hash'] );
		return true;
	}

	/**
	 * Draw every picture of a set; the `ready-` marker goes last.
	 *
	 * @param string                                       $hash   The set's hash.
	 * @param array{file: string, ground: bool, own: bool} $source The icon file.
	 */
	private static function build( string $hash, array $source ): bool {
		$dir = self::folder()['path'];
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$data = (string) file_get_contents( $source['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file from the Media Library or the plugin.
		$icon = '' === $data ? false : imagecreatefromstring( $data );
		if ( false === $icon ) {
			return false;
		}
		$settings = Settings::get();
		$ok       = true;
		if ( $source['ground'] ) {
			$ok = self::draw( $icon, self::MASKABLE, self::MASKABLE, $settings['icon_ground'], self::MASKABLE * $settings['icon_scale'] / 100, "{$dir}/icon-{$hash}.png" )
				&& self::draw( $icon, self::TOUCH, self::TOUCH, $settings['icon_ground'], self::TOUCH * self::TOUCH_SHARE, "{$dir}/touch-{$hash}.png" );
		}
		if ( ! $source['own'] ) {
			foreach ( AppIcon::SIZES as $size ) {
				$ok = $ok && self::draw( $icon, $size, $size, null, $size, "{$dir}/" . self::squareName( $hash, $size ) );
			}
		}
		foreach ( self::DEVICES as list( $width, $height, $ratio ) ) {
			if ( ! $ok ) {
				break;
			}
			$w  = $width * $ratio;
			$h  = $height * $ratio;
			$ok = self::draw( $icon, $w, $h, $settings['background_color'], min( $w, $h ) * self::STARTUP_SHARE, $dir . '/' . self::startupName( $hash, $w, $h ) );
		}
		imagedestroy( $icon );
		return $ok && false !== file_put_contents( "{$dir}/ready-{$hash}", '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- an empty marker in the plugin's own uploads folder.
	}

	/**
	 * Draw the icon centred on a ground, or on nothing, and save it as a PNG.
	 *
	 * @param \GdImage $icon   The icon.
	 * @param int      $width  The picture's width.
	 * @param int      $height The picture's height.
	 * @phpstan-param positive-int $width
	 * @phpstan-param positive-int $height
	 * @param ?string  $ground `#rrggbb`, or null for a transparent ground.
	 * @param float    $side   The icon's longer side in the picture.
	 * @param string   $path   Where to save it.
	 */
	private static function draw( \GdImage $icon, int $width, int $height, ?string $ground, float $side, string $path ): bool {
		$canvas = imagecreatetruecolor( $width, $height );
		if ( false === $canvas ) {
			return false;
		}
		if ( null === $ground ) {
			imagealphablending( $canvas, false );
			imagesavealpha( $canvas, true );
			$color = imagecolorallocatealpha( $canvas, 0, 0, 0, 127 );
		} else {
			$color = imagecolorallocate( $canvas, self::channel( $ground, 0 ), self::channel( $ground, 1 ), self::channel( $ground, 2 ) );
		}
		imagefilledrectangle( $canvas, 0, 0, $width, $height, (int) $color );
		imagealphablending( $canvas, true );
		// The longer side takes `$side` and the other keeps the proportion,
		// so a picture that is not square is reduced, never stretched (#384).
		$source_w = imagesx( $icon );
		$source_h = imagesy( $icon );
		$scale    = $side / max( $source_w, $source_h );
		$draw_w   = max( 1, (int) round( $source_w * $scale ) );
		$draw_h   = max( 1, (int) round( $source_h * $scale ) );
		imagecopyresampled( $canvas, $icon, intdiv( $width - $draw_w, 2 ), intdiv( $height - $draw_h, 2 ), 0, 0, $draw_w, $draw_h, $source_w, $source_h );
		$saved = imagepng( $canvas, $path, 6 );
		imagedestroy( $canvas );
		return $saved;
	}

	/**
	 * One channel of a `#rrggbb` colour.
	 *
	 * @param string $hex   The colour.
	 * @param int    $index 0 for red, 1 for green, 2 for blue.
	 * @return int<0, 255>
	 */
	private static function channel( string $hex, int $index ): int {
		return max( 0, min( 255, (int) hexdec( substr( $hex, 1 + 2 * $index, 2 ) ) ) );
	}

	/**
	 * Delete every file of another set.
	 *
	 * @param string $hash The current set's hash.
	 */
	private static function prune( string $hash ): void {
		foreach ( (array) glob( self::folder()['path'] . '/*' ) as $file ) {
			// The shortcuts' pictures are pruned by ShortcutIcons (#311).
			if ( is_string( $file ) && false === strpos( basename( $file ), $hash ) && ! str_starts_with( basename( $file ), ShortcutIcons::PREFIX ) ) {
				wp_delete_file( $file );
			}
		}
	}
}
