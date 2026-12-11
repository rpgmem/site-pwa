<?php

declare(strict_types=1);

namespace SitePwa\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Zoom stays the person's (#303): a double tap does not zoom, a form field
 * is never small enough for Safari to zoom on focus, and no viewport the app
 * prints takes pinch zoom away.
 *
 * The test reads files, never PHP, so it declares no class it covers.
 *
 * @coversNothing
 */
final class ZoomTest extends TestCase {

	/**
	 * The stylesheet with comments taken out and whitespace collapsed.
	 *
	 * @return string
	 */
	private static function css(): string {
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/app.css' );
		$css = (string) preg_replace( '~/\*.*?\*/~s', '', $css );
		return (string) preg_replace( '/\s+/', ' ', $css );
	}

	public function test_a_double_tap_does_not_zoom(): void {
		$this->assertMatchesRegularExpression( '/(?:^|\})\s*html\s*\{\s*touch-action: manipulation;\s*\}/', self::css() );
	}

	public function test_form_fields_on_a_screen_are_at_least_16px(): void {
		$found = preg_match( '/\.site-pwa-app \.site-pwa-main :where\(\s*input:not\(([^)]*)\), select, textarea \)\s*\{([^}]*)\}/', self::css(), $m );
		$this->assertSame( 1, $found, 'app.css has no minimum size for form fields.' );
		$this->assertStringContainsString( 'font-size: max(16px, 1rem)', $m[2] );
		foreach ( array( 'checkbox', 'radio', 'range', 'hidden' ) as $type ) {
			$this->assertStringContainsString( '[type="' . $type . '"]', $m[1] );
		}
	}

	public function test_no_viewport_takes_pinch_zoom_away(): void {
		$files = glob( dirname( __DIR__, 2 ) . '/templates/*.php' );
		$this->assertIsArray( $files );
		$seen = 0;
		foreach ( $files as $file ) {
			$text = (string) file_get_contents( $file );
			if ( ! preg_match_all( '/<meta name="viewport" content="([^"]*)"/', $text, $m ) ) {
				continue;
			}
			foreach ( $m[1] as $content ) {
				++$seen;
				$this->assertStringNotContainsString( 'user-scalable', $content, basename( $file ) );
				$this->assertStringNotContainsString( 'maximum-scale', $content, basename( $file ) );
			}
		}
		$this->assertGreaterThanOrEqual( 2, $seen, 'The scan found no viewport.' );
	}
}
