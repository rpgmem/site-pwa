<?php

declare(strict_types=1);

namespace SitePwa\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SitePwa\App\Frame;

/**
 * The code the plugin ships from someone else (#231) lives in `libs/js/`,
 * named `<library>-<version>.<ext>` with its licence beside it, and nothing
 * Dependabot can see: a vulnerability there is noticed by a person, so what
 * is shipped has to be readable off the tree. This freezes the directory and
 * the bytes, so a bundle cannot change without somebody saying so; it cannot
 * see a published vulnerability.
 *
 * @covers \SitePwa\App\Frame
 */
final class VendoredBundleInventoryTest extends TestCase {

	/**
	 * Every file in `libs/js/` and its SHA-256. jsQR publishes no minified
	 * build, so `jsqr-1.4.0.min.js` is made here (#388) from jsqr@1.4.0's
	 * `dist/jsQR.js` on npm, whose SHA-256 is {@see UPSTREAM}, with
	 * `npx terser dist/jsQR.js --compress --mangle -o jsqr-1.4.0.min.js`
	 * (terser 5.51.4), which gives the same bytes every time; the licence is
	 * the package's `LICENSE`. `tests/js/jsqr-bundle.test.js` reads a code
	 * with the shipped file.
	 */
	private const FILES = array(
		'jsqr-1.4.0.min.js'      => '41fdad3e08b3a5d181aec269ed222b09df000266bec31125e1a918824c091e1e',
		'jsqr-1.4.0.LICENSE.txt' => 'c6596eb7be8581c18be736c846fb9173b69eccf6ef94c5135893ec56bd92ba08',
	);

	/**
	 * The upstream file each made bundle was built from, by its SHA-256.
	 */
	public const UPSTREAM = array(
		'jsqr-1.4.0.min.js' => 'bc40c8a15196236b2314db0856f72ca0b49980cd5413b8c852a7349f5fee0859',
	);

	private static function dir(): string {
		return dirname( __DIR__, 2 ) . '/libs/js';
	}

	public function test_the_directory_holds_exactly_the_listed_files_with_their_upstream_bytes(): void {
		$found = array_values( array_diff( (array) scandir( self::dir() ), array( '.', '..' ) ) );
		sort( $found );
		$listed = array_keys( self::FILES );
		sort( $listed );
		self::assertSame( $listed, $found, 'a file joined or left libs/js without this list' );
		self::assertCount( count( self::FILES ), (array) glob( self::dir() . '/*' ), 'a second count by another route agrees' );
		foreach ( self::FILES as $file => $hash ) {
			self::assertSame( $hash, hash_file( 'sha256', self::dir() . '/' . $file ), "{$file} is no longer the upstream copy" );
		}
	}

	public function test_every_bundle_carries_its_licence_and_the_decoder_path_follows_the_constant(): void {
		foreach ( array_keys( self::FILES ) as $file ) {
			if ( str_ends_with( $file, '.js' ) ) {
				self::assertArrayHasKey( preg_replace( '/(\\.min)?\\.js$/', '', $file ) . '.LICENSE.txt', self::FILES, "{$file} ships without its licence" );
			}
		}
		self::assertFileExists( self::dir() . '/jsqr-' . Frame::JSQR_VERSION . '.min.js', 'a bumped version needs the renamed file' );
		$distignore = (string) file_get_contents( dirname( __DIR__, 2 ) . '/.distignore' );
		self::assertDoesNotMatchRegularExpression( '#^/?libs#m', $distignore, 'the bundles ship in the zip' );
	}

	public function test_the_main_plugin_file_declares_every_bundle_s_version(): void {
		$main = (string) file_get_contents( dirname( __DIR__, 2 ) . '/site-pwa.php' );
		$seen = 0;
		foreach ( array_keys( self::FILES ) as $file ) {
			if ( 1 !== preg_match( '/^([a-z0-9-]+)-(\d+(?:\.\d+)+)(?:\.min)?\.js$/', $file, $m ) ) {
				continue;
			}
			++$seen;
			$constant = 'SITE_PWA_' . strtoupper( str_replace( '-', '_', $m[1] ) ) . '_VERSION';
			self::assertMatchesRegularExpression( "/^define\\( '{$constant}', '" . preg_quote( $m[2], '/' ) . "' \\); \\/\\/ .+ - https:\\/\\/\S+ \\(.+\\)/m", $main, "{$file} has no version constant, with its upstream and licence, in the main plugin file (#389)" );
		}
		self::assertSame( count( preg_grep( '/\.js$/', array_keys( self::FILES ) ) ), $seen, 'every bundle was read' );
		self::assertSame( \SITE_PWA_JSQR_VERSION, Frame::JSQR_VERSION, 'the class reads the main file\'s constant' );
	}
}
