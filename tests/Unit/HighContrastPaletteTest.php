<?php

declare(strict_types=1);

namespace SitePwa\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SitePwa\App\Identity;

/**
 * The high-contrast palettes (#160) reach 7:1 on every pair they draw, in
 * light and in dark, and the light accent does for any colour a site picks.
 *
 * The palettes are read from app.css, never restated here, so a token
 * changed in the sheet is measured as it ships.
 *
 * @covers \SitePwa\App\Identity
 */
final class HighContrastPaletteTest extends TestCase {

	/**
	 * Text tokens and the grounds each is drawn on.
	 */
	private const PAIRS = array(
		array( 'text', 'bg' ),
		array( 'text', 'surface' ),
		array( 'text', 'neutral-bg' ),
		array( 'text', 'info-bg' ),
		array( 'muted', 'bg' ),
		array( 'muted', 'surface' ),
		array( 'accent-text', 'surface' ),
		array( 'accent-text', 'bg' ),
		array( 'accent-text', 'info-bg' ),
		array( 'on-accent', 'accent' ),
		array( 'accent-edge', 'surface' ),
		array( 'accent-edge', 'bg' ),
		array( 'success-text', 'success-bg' ),
		array( 'warning-text', 'warning-bg' ),
		array( 'danger-text', 'surface' ),
		array( 'border', 'surface' ),
	);

	/**
	 * Accents a site may pick, from very light to very dark.
	 */
	private const ACCENTS = array( '#1d5e8c', '#ffeb3b', '#00bcd4', '#ff5722', '#e91e63', '#4caf50', '#ffffff', '#000000', '#7c4dff' );

	/**
	 * The tokens of the block a selector opens in app.css.
	 *
	 * @param string $selector The block's selector.
	 * @return array<string, string> Token (without `--site-pwa-`) => value.
	 */
	private static function block( string $selector ): array {
		$css = (string) file_get_contents( __DIR__ . '/../../assets/css/app.css' );
		$at  = strpos( $css, $selector . ' {' );
		self::assertNotFalse( $at, "app.css has no block for {$selector}." );
		$body = substr( $css, $at, (int) strpos( $css, '}', $at ) - $at );
		preg_match_all( '/--site-pwa-([a-z-]+):\s*([^;]+);/', $body, $matches, PREG_SET_ORDER );
		$tokens = array();
		foreach ( $matches as $match ) {
			$tokens[ $match[1] ] = trim( $match[2] );
		}
		return $tokens;
	}

	/**
	 * `#rgb` or `#rrggbb` as `#rrggbb`.
	 *
	 * @param string $value A colour.
	 */
	private static function hex( string $value ): string {
		self::assertMatchesRegularExpression( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value, "{$value} is not a plain colour." );
		if ( 4 === strlen( $value ) ) {
			$value = '#' . $value[1] . $value[1] . $value[2] . $value[2] . $value[3] . $value[3];
		}
		return strtolower( $value );
	}

	/**
	 * Measure every pair of a palette.
	 *
	 * @param array<string, string> $tokens The palette.
	 * @param string                $name   Its name, for the message.
	 */
	private static function measure( array $tokens, string $name ): void {
		foreach ( self::PAIRS as list( $fore, $ground ) ) {
			self::assertArrayHasKey( $fore, $tokens, "{$name} sets no --site-pwa-{$fore}." );
			self::assertArrayHasKey( $ground, $tokens, "{$name} sets no --site-pwa-{$ground}." );
			$ratio = Identity::contrast( self::hex( $tokens[ $fore ] ), self::hex( $tokens[ $ground ] ) );
			self::assertGreaterThanOrEqual( Identity::HIGH_CONTRAST, $ratio, sprintf( '%s: %s on %s is %.2f:1.', $name, $fore, $ground, $ratio ) );
		}
		self::assertSame( '2px', $tokens['line'] ?? null, "{$name} keeps thin borders." );
		self::assertSame( 'none', $tokens['shadow'] ?? null, "{$name} keeps a soft shadow." );
	}

	public function test_the_dark_palette_reaches_seven_to_one_on_every_pair(): void {
		self::measure( self::block( 'html.site-pwa-contrast-high[data-site-pwa-scheme="dark"] .site-pwa-app' ), 'Dark high contrast' );
	}

	public function test_the_light_palette_reaches_seven_to_one_with_the_fallback_and_any_accent(): void {
		$tokens = self::block( 'html.site-pwa-contrast-high[data-site-pwa-scheme="light"] .site-pwa-app' );
		foreach ( array( 'accent', 'accent-text', 'accent-edge' ) as $key ) {
			self::assertMatchesRegularExpression( '/^var\(--site-pwa-accent-high, (#[0-9a-f]{6})\)$/', $tokens[ $key ], "the light {$key} is the site's accent at 7:1." );
		}
		preg_match( '/(#[0-9a-f]{6})/', $tokens['accent'], $fallback );
		self::assertSame( Identity::accentHigh( self::block( ':root' )['accent'] ), $fallback[1], 'the fallback is the default accent at 7:1' );
		$cases = array( 'fallback' => $fallback[1] );
		foreach ( self::ACCENTS as $accent ) {
			$cases[ $accent ] = Identity::accentHigh( $accent );
		}
		foreach ( $cases as $name => $shade ) {
			$tokens['accent']      = $shade;
			$tokens['accent-text'] = $shade;
			$tokens['accent-edge'] = $shade;
			self::measure( $tokens, "Light high contrast ({$name})" );
		}
	}

	public function test_the_light_accent_keeps_the_hue_and_stays_as_it_is_when_dark_enough(): void {
		self::assertSame( '#000080', Identity::accentHigh( '#000080' ), 'a dark accent is kept' );
		$shade = Identity::accentHigh( '#00bcd4' );
		self::assertSame( '00', substr( $shade, 1, 2 ), 'the hue is kept: no red appears' );
		self::assertNotSame( '#000000', $shade );
	}

	public function test_every_border_follows_the_line_token(): void {
		$css = (string) file_get_contents( __DIR__ . '/../../assets/css/app.css' );
		self::assertGreaterThan( 0, substr_count( $css, 'var(--site-pwa-line) solid var(--site-pwa-border)' ) );
		self::assertSame( 0, substr_count( $css, '1px solid var(--site-pwa-border)' ), 'a border drawn at 1px stays thin in high contrast' );
	}
}
