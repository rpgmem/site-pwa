<?php
/**
 * Every selector the plugin publishes names something the plugin owns.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Tests\Unit;

use SitePwa\Tests\Support\CssSelectors;
use PHPUnit\Framework\TestCase;

/**
 * The banner is a guest in the theme's page, the login in WordPress's and the
 * settings screen in wp-admin, and the frame lets other plugins' sheets in,
 * so a rule like `.card { … }` or `select { … }` reaches whatever the host
 * draws under that name on the same page. Every selector carries a
 * `site-pwa` name (`site-pwa`, `site-pwa-*` or `site_pwa_*`), as a class, an
 * id or an attribute value, which nothing but this plugin prints; Free Form
 * Certificate's `CssNamespaceAnchorTest`, under this plugin's prefix.
 *
 * A compound counts once: `.site-pwa-settings .card` is anchored by its ancestor,
 * because it matches only inside this plugin's screen. A name that must be
 * unique in the document (an id) is renamed rather than anchored, because an
 * anchor does not stop a second element with the same id.
 *
 * What it does not see: CSS printed from PHP (the look App\Identity prints)
 * and inline styles, which `InlineStyleTest` holds to its list.
 *
 * @coversNothing
 */
final class CssNamespaceAnchorTest extends TestCase {

	/**
	 * Unanchored selectors that stay, by sheet, with the reason.
	 *
	 * `:root` is how a custom property is declared; it is allowed only while
	 * every declaration in it is an `--site-pwa-*` property, which
	 * `test_a_root_block_declares_only_the_plugins_properties()` holds.
	 */
	private const ALLOWED = array(
		'app.css' => array(
			':root' => 'the app\'s palette, on the app\'s own document; every property is --site-pwa-* but color-scheme',
			'html'  => 'the frame and the pages outside it are the app\'s own document, not a guest in the theme\'s',
		),
	);

	/**
	 * Sheet => a property other than an --site-pwa-* one that its `:root`
	 * may declare, with the reason. app.css is the app's own document, so
	 * the light scheme it starts in is its to declare.
	 */
	private const ROOT_PROPERTIES = array(
		'app.css' => array( 'color-scheme' => 'the frame starts light; a scheme class turns it dark' ),
	);

	/**
	 * Whether a selector names something of the plugin's.
	 *
	 * The prefix must start a name: `#site-pwa-x`, `.site-pwa-x`, `[class*="ie-"]`
	 * and `[data-site-pwa-x]` are anchored, `.message-site-pwa-x` is not.
	 */
	private static function anchored( string $selector ): bool {
		return 1 === preg_match( '/(?:^|[^A-Za-z0-9-]|data-)site[-_]pwa(?![A-Za-z0-9])/', $selector );
	}

	/**
	 * Sheet => unanchored selector => how many times it appears.
	 *
	 * @return array<string, array<string, int>>
	 */
	private static function unanchored(): array {
		$out = array();
		foreach ( CssSelectors::sheets() as $path ) {
			foreach ( CssSelectors::of( (string) file_get_contents( $path ) ) as $selector ) {
				if ( ! self::anchored( $selector ) ) {
					$name                      = basename( $path );
					$out[ $name ][ $selector ] = ( $out[ $name ][ $selector ] ?? 0 ) + 1;
				}
			}
		}
		return $out;
	}

	public function test_every_selector_names_something_of_the_plugins(): void {
		$extra = array();
		foreach ( self::unanchored() as $sheet => $selectors ) {
			foreach ( array_keys( $selectors ) as $selector ) {
				if ( ! isset( self::ALLOWED[ $sheet ][ $selector ] ) ) {
					$extra[] = "{$sheet}: {$selector}";
				}
			}
		}

		self::assertSame( array(), $extra, 'Anchor the selector under a site-pwa class, or rename the class to site-pwa-*.' );
	}

	public function test_every_allowed_selector_is_still_there(): void {
		$found = self::unanchored();
		foreach ( self::ALLOWED as $sheet => $selectors ) {
			foreach ( $selectors as $selector => $reason ) {
				self::assertNotSame( '', trim( $reason ), "{$sheet}: {$selector} needs a reason." );
				self::assertArrayHasKey( $selector, $found[ $sheet ] ?? array(), "{$sheet}: {$selector} is gone or anchored; drop it from ALLOWED." );
			}
		}
	}

	public function test_a_root_block_declares_only_the_plugins_properties(): void {
		$read = 0;
		foreach ( CssSelectors::sheets() as $path ) {
			foreach ( CssSelectors::rules( (string) file_get_contents( $path ) ) as $rule ) {
				if ( ':root' !== trim( $rule['selector'] ) ) {
					continue;
				}
				foreach ( CssSelectors::declarations( $rule['body'] ) as list( $property ) ) {
					++$read;
					if ( isset( self::ROOT_PROPERTIES[ basename( $path ) ][ $property ] ) ) {
						continue;
					}
					self::assertStringStartsWith( '--site-pwa-', $property, basename( $path ) . ': :root reaches the whole document; declare only --site-pwa-* there.' );
				}
			}
		}
		self::assertGreaterThan( 0, $read, 'No :root declaration was read.' );
	}

	/**
	 * The scan's self-check: the selectors read are recounted by a second
	 * route, the rule openings in the sheet less its at-rules, so a parser
	 * that reads nothing fails rather than reports a clean sheet.
	 */
	public function test_the_scan_reads_every_rule_of_every_sheet(): void {
		$sheets = CssSelectors::sheets();
		$listed = (array) glob( dirname( __DIR__, 2 ) . '/assets/css/*.css' );
		$listed = array_values( array_filter( $listed, static fn( $path ): bool => ! str_ends_with( (string) $path, '.min.css' ) ) );

		self::assertNotEmpty( $sheets, 'No stylesheet was found.' );
		self::assertSame( $listed, $sheets );

		foreach ( $sheets as $path ) {
			$css      = (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( $path ) );
			// A @keyframes step is not a rule: drop each block whole first.
			$css      = (string) preg_replace( '/@keyframes[^{]*\{(?:[^{}]*\{[^{}]*\})*[^{}]*\}/', '', $css );
			$openings = substr_count( $css, '{' ) - (int) preg_match_all( '/@[\w-]+[^{;]*\{/', $css );

			self::assertGreaterThan( 0, $openings, basename( $path ) . ' has no rule.' );
			self::assertCount( $openings, CssSelectors::rules( $css ), basename( $path ) . ': the scan lost rules.' );
		}
	}

	public function test_the_anchor_rule(): void {
		foreach ( array( '.site-pwa-x', '.site-pwa-settings .card', '#site-pwa-x', '[data-site-pwa-x]', 'a[href^="#site-pwa-"]', ':root.site-pwa-dark-mode body', '.site_pwa_x', '.site-pwa' ) as $selector ) {
			self::assertTrue( self::anchored( $selector ), $selector );
		}
		foreach ( array( '.card', 'select', ':root', '.message-site-pwa-x', '.site-pwax', '.login form', 'body.wp-admin .button' ) as $selector ) {
			self::assertFalse( self::anchored( $selector ), $selector );
		}
	}

	public function test_a_list_counts_each_selector_and_a_compound_once(): void {
		self::assertSame( array( '.a.b', '.c' ), CssSelectors::of( '.a.b, .c { color: red; }' ) );
		self::assertSame( array( '.a' ), CssSelectors::of( '@media (min-width: 1px) { .a { x: y; } } @keyframes k { from { x: y; } }' ) );
		self::assertSame( array( 'img[src^="data:a;b"]' ), CssSelectors::of( 'img[src^="data:a;b"] { x: y; }' ) );
	}
}
