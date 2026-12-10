<?php

declare(strict_types=1);

namespace SitePwa\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The screen components (#286): what docs/screens.md "Drawing a screen"
 * documents is what app.css declares between its markers, and the block
 * draws with tokens only, so light, dark and high contrast follow.
 *
 * The test reads files, never PHP, so it declares no class it covers.
 *
 * @coversNothing
 */
final class ComponentStylesTest extends TestCase {

	private const BEGIN = '/* screen-components:begin */';
	private const END   = '/* screen-components:end */';

	/**
	 * The stylesheet.
	 *
	 * @return string
	 */
	private static function css(): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/app.css' );
	}

	/**
	 * The components block of the stylesheet.
	 *
	 * @return string
	 */
	private static function block(): string {
		$css   = self::css();
		$start = strpos( $css, self::BEGIN );
		$end   = strpos( $css, self::END );
		self::assertIsInt( $start, 'The begin marker is missing from app.css.' );
		self::assertIsInt( $end, 'The end marker is missing from app.css.' );
		return substr( $css, $start, $end - $start );
	}

	/**
	 * The classes a stretch of CSS names in its selectors.
	 *
	 * @param string $css CSS.
	 * @return list<string>
	 */
	private static function cssClasses( string $css ): array {
		$css = (string) preg_replace( '~/\*.*?\*/~s', '', $css );
		$css = (string) preg_replace( '~\{[^{}]*\}~', '{}', $css );
		preg_match_all( '/\.(site-pwa-[a-z0-9-]+)/', $css, $m );
		$classes = array_values( array_unique( $m[1] ) );
		sort( $classes );
		return $classes;
	}

	/**
	 * The classes the documentation's markup uses, and the ones its prose names.
	 *
	 * @return list<string>
	 */
	private static function documented(): array {
		$doc   = (string) file_get_contents( dirname( __DIR__, 2 ) . '/docs/screens.md' );
		$start = strpos( $doc, '## Drawing a screen' );
		self::assertIsInt( $start, 'docs/screens.md has no "Drawing a screen" section.' );
		$next    = strpos( $doc, "\n## ", $start + 1 );
		$section = substr( $doc, $start, false === $next ? null : $next - $start );
		preg_match_all( '/class="([^"]+)"/', $section, $m );
		$classes = array();
		foreach ( $m[1] as $list ) {
			foreach ( preg_split( '/\s+/', trim( $list ) ) ?: array() as $class ) {
				$classes[] = $class;
			}
		}
		// A variant the prose names in backticks counts as documented too.
		preg_match_all( '/`(site-pwa-[a-z0-9-]+)`/', $section, $named );
		$classes = array_values( array_unique( array_merge( $classes, $named[1] ) ) );
		sort( $classes );
		return $classes;
	}

	/**
	 * The classes the sheet declares outside the components block.
	 *
	 * @return list<string>
	 */
	private static function elsewhere(): array {
		$css   = self::css();
		$start = (int) strpos( $css, self::BEGIN );
		$end   = (int) strpos( $css, self::END );
		return self::cssClasses( substr( $css, 0, $start ) . substr( $css, $end ) );
	}

	public function test_the_documented_components_are_the_ones_the_block_declares(): void {
		$elsewhere = self::elsewhere();
		$block     = array_values( array_diff( self::cssClasses( self::block() ), $elsewhere ) );
		$doc       = array_values( array_diff( self::documented(), $elsewhere ) );

		self::assertNotEmpty( $block, 'The components block declares no class: the scan read nothing.' );
		self::assertSame( $block, $doc, 'docs/screens.md "Drawing a screen" and the components block of app.css name different classes.' );
	}

	/**
	 * The class each selector of a stretch of CSS opens with: the component
	 * a rule styles, as opposed to a descendant it reaches into.
	 *
	 * @param string $css CSS.
	 * @return list<string>
	 */
	private static function rootClasses( string $css ): array {
		$css = (string) preg_replace( '~/\*.*?\*/~s', '', $css );
		$css = (string) preg_replace( '~\{[^{}]*\}~', ',', $css );
		$roots = array();
		foreach ( explode( ',', $css ) as $selector ) {
			if ( preg_match( '/^[\s>+~]*(?:html[^\s]*\s+)?(?:\.site-pwa-app\s+)?\.(site-pwa-[a-z0-9-]+)/', $selector, $m ) ) {
				$roots[] = $m[1];
			}
		}
		$roots = array_values( array_unique( $roots ) );
		sort( $roots );
		return $roots;
	}

	public function test_no_component_reuses_a_class_the_sheet_already_styles(): void {
		$css   = self::css();
		$start = (int) strpos( $css, self::BEGIN );
		$end   = (int) strpos( $css, self::END );
		$block = self::rootClasses( self::block() );
		$rest  = self::rootClasses( substr( $css, 0, $start ) . substr( $css, $end ) );

		self::assertNotEmpty( $block, 'The components block opens no rule with a class: the scan read nothing.' );
		self::assertContains( 'site-pwa-segmented', $rest, 'The scan outside the block must see the Preferences control.' );
		self::assertSame( array(), array_values( array_intersect( $block, $rest ) ), 'A component styles a class the rest of app.css already styles; its rules would change that control too.' );
	}

	public function test_every_documented_class_exists_in_the_sheet(): void {
		$all = self::cssClasses( self::css() );
		foreach ( self::documented() as $class ) {
			self::assertContains( $class, $all, "The documentation uses .{$class}, which app.css never declares." );
		}
	}

	public function test_the_block_draws_with_tokens_only(): void {
		$block = (string) preg_replace( '~/\*.*?\*/~s', '', self::block() );
		self::assertStringContainsString( 'var(--site-pwa-', $block );
		self::assertDoesNotMatchRegularExpression( '/#[0-9a-f]{3,8}\b|\b(?:rgb|rgba|hsl|hsla)\(/i', $block, 'A colour in the components block is a literal, which no scheme or contrast can redefine.' );
	}

	public function test_hidden_hides_every_component_that_sets_display(): void {
		$block = (string) preg_replace( '~/\*.*?\*/~s', '', self::block() );
		preg_match_all( '/^\.(site-pwa-[a-z0-9-]+)\s*\{([^}]*)\}/m', $block, $rules, PREG_SET_ORDER );
		$shown = array();
		foreach ( $rules as $rule ) {
			if ( preg_match( '/\bdisplay\s*:/', $rule[2] ) ) {
				$shown[] = $rule[1];
			}
		}
		self::assertContains( 'site-pwa-row', $shown, 'The scan found none of the components it must see.' );
		foreach ( $shown as $class ) {
			self::assertMatchesRegularExpression(
				'/\.' . preg_quote( $class, '/' ) . '\[hidden\][^{]*\{[^}]*display:\s*none/',
				$block,
				".{$class} sets display, which outranks the hidden attribute; add .{$class}[hidden] to the rule that hides them."
			);
		}
	}
}
