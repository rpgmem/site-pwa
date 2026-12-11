<?php

declare(strict_types=1);

namespace SitePwa\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Interface text starts at the start edge, and a post's body is justified
 * (#301): the frame lets other plugins' stylesheets in, so the app states
 * both alignments itself instead of inheriting one.
 *
 * The test reads the stylesheet, never PHP, so it declares no class it covers.
 *
 * @coversNothing
 */
final class TextAlignmentTest extends TestCase {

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

	/**
	 * The declarations of the rule whose selector list is exactly the given one.
	 *
	 * @param string $selector The selector list, as written with single spaces.
	 * @return string
	 */
	private static function rule( string $selector ): string {
		$found = preg_match( '/(?:^|\})\s*' . preg_quote( $selector, '/' ) . '\s*\{([^}]*)\}/', self::css(), $m );
		self::assertSame( 1, $found, 'app.css has no rule for ' . $selector . '.' );
		return $m[1];
	}

	public function test_screens_align_interface_text_to_the_start_edge(): void {
		$rule = self::rule( '.site-pwa-main, .site-pwa-main :where(p, li, dd, dt, label, figcaption, h1, h2, h3, h4, h5, h6)' );
		$this->assertStringContainsString( 'text-align: start', $rule );
	}

	public function test_a_post_body_is_justified_with_hyphenation_unless_aligned_in_the_editor(): void {
		$rule = self::rule( '.site-pwa-content :where(p, li):not([class*="has-text-align-"])' );
		$this->assertStringContainsString( 'text-align: justify', $rule );
		$this->assertStringContainsString( 'hyphens: auto', $rule );
	}

	public function test_no_other_rule_justifies_text(): void {
		$this->assertSame( 1, substr_count( self::css(), 'text-align: justify' ), 'Only a post body is justified.' );
	}
}
