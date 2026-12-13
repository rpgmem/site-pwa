<?php
/**
 * The pictures of the manifest's shortcuts.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

/**
 * Each shortcut on the installed app's icon shows its screen's icon (#311)
 * rather than the app's own, drawn by IconRaster on the app's accent at
 * 96 px, the size Android and desktop ask for. The files live in
 * IconGround's folder, named by a hash of the drawing and the colours, so a
 * new accent or a changed drawing makes a new file; they are drawn by the
 * same cron event, kept out of IconGround's pruning, pruned here, and
 * deleted with the folder by `uninstall.php`.
 *
 * Nothing is drawn while a manifest is served: a missing picture schedules
 * the build and the shortcut goes without one until it is there, as it
 * does on a site without GD.
 */
final class ShortcutIcons {

	/** The picture's side, in pixels. */
	public const SIZE = 96;

	/**
	 * The share of the side the drawing's grid takes, so it stays clear of
	 * the circle a launcher cuts the picture to.
	 */
	public const SHARE = 0.6;

	/** Every file of these starts with it. */
	public const PREFIX = 'shortcut-';

	/** Bump to redraw every install's pictures. */
	public const REVISION = 1;

	/**
	 * The drawing's colour and the ground's: the accent, with black or white
	 * on it, whichever reads better.
	 *
	 * @return array{glyph: string, ground: string}
	 */
	public static function colors(): array {
		$accent = Identity::current()['accent'];
		return array(
			'glyph'  => Identity::onAccent( $accent ),
			'ground' => $accent,
		);
	}

	/**
	 * The file a registry icon is drawn into, or null for a name the registry
	 * does not know.
	 *
	 * @param string $icon An icon name, or an alias.
	 */
	public static function file( string $icon ): ?string {
		$name = Icons::name( $icon );
		if ( null === $name ) {
			return null;
		}
		$colors = self::colors();
		return self::PREFIX . substr( md5( implode( '|', array( self::REVISION, $name, Icons::PATHS[ $name ], $colors['glyph'], $colors['ground'] ) ) ), 0, 12 ) . '.png';
	}

	/**
	 * Whether this PHP can draw them.
	 */
	public static function available(): bool {
		return IconGround::available() && function_exists( 'imagefilledpolygon' ) && function_exists( 'imagefilledellipse' );
	}

	/**
	 * A shortcut's picture: its address when the file is there; otherwise
	 * the build is scheduled and the answer is null.
	 *
	 * @param string $icon An icon name.
	 */
	public static function url( string $icon ): ?string {
		$file = self::available() ? self::file( $icon ) : null;
		if ( null === $file ) {
			return null;
		}
		$folder = IconGround::folder();
		if ( ! file_exists( $folder['path'] . '/' . $file ) ) {
			IconGround::schedule();
			return null;
		}
		return $folder['url'] . '/' . $file;
	}

	/**
	 * Draw the pictures the shortcuts need that are missing, and delete the
	 * shortcut pictures no shortcut uses.
	 *
	 * @return int How many were drawn.
	 */
	public static function refresh(): int {
		if ( ! self::available() ) {
			return 0;
		}
		$dir    = IconGround::folder()['path'];
		$colors = self::colors();
		$wanted = array();
		$drawn  = 0;
		foreach ( Manifest::shortcutIcons() as $icon ) {
			$file = self::file( $icon );
			if ( null === $file ) {
				continue;
			}
			$wanted[ $file ] = true;
			if ( file_exists( "{$dir}/{$file}" ) || ! wp_mkdir_p( $dir ) ) {
				continue;
			}
			$name    = (string) Icons::name( $icon );
			$picture = IconRaster::draw( Icons::PATHS[ $name ], self::SIZE, self::SHARE, $colors['glyph'], $colors['ground'] );
			if ( null !== $picture && imagepng( $picture, "{$dir}/{$file}", 6 ) ) {
				++$drawn;
			}
		}
		foreach ( (array) glob( $dir . '/' . self::PREFIX . '*' ) as $path ) {
			if ( is_string( $path ) && ! isset( $wanted[ basename( $path ) ] ) ) {
				wp_delete_file( $path );
			}
		}
		return $drawn;
	}
}
