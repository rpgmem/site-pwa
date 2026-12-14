<?php
/**
 * Ratchet on CSS written outside a stylesheet.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Tests\Unit;

use SitePwa\Tests\Support\InlineStyles;
use PHPUnit\Framework\TestCase;

/**
 * Free Form Certificate's `InlineStyleTest`, under this plugin's prefix.
 *
 * CSS lives in `assets/css` (CLAUDE.md "Code"). What stays inline is frozen
 * here, per file, with the reason, and the register holds both ways: a new
 * occurrence fails (move it to the screen's sheet, or argue it in here), and
 * one that vanished fails too, so the win is locked in.
 *
 * It sees presence, never truth: a wrong reason passes.
 *
 * @coversNothing
 */
final class InlineStyleTest extends TestCase {

	/**
	 * File => why it writes CSS inline, and every occurrence it is allowed.
	 *
	 * @var array<string, array{reason: string, found: array<string, int>}>
	 */
	private const ALLOWED = array(
		'assets/js/admin-icon.js'     => array(
			'reason' => 'the icon preview\'s ground and scale, the values the administrator is choosing',
			'found'  => array(
				".style.setProperty: .style.setProperty( '--site-pwa-icon-ground', ground.value" => 1,
				".style.setProperty: .style.setProperty( '--site-pwa-icon-scale', String( percent" => 1,
			),
		),
		'assets/js/admin-transfer.js' => array(
			'reason' => 'a group\'s colour and depth in the transfer list, read from the data another plugin offers',
			'found'  => array(
				".style.setProperty: .style.setProperty( '--site-pwa-transfer-color', group.color" => 1,
				".style.setProperty: .style.setProperty( '--site-pwa-transfer-depth', String( group.depth" => 1,
			),
		),
		'assets/js/device.js'         => array(
			'reason' => 'the selection-copy fallback\'s off-screen buffer, made and removed in one call on any page device.js runs on, whichever sheets that page has',
			'found'  => array(
				".style.x =: .style.opacity = '0'" => 1,
				".style.x =: .style.position = 'fixed'" => 1,
				".style.x =: .style.top = '-1000px'" => 1,
			),
		),
		'assets/js/shell.js'          => array(
			'reason' => 'how far the finger pulled the refresh sign, a value read on every touch move',
			'found'  => array(
				".style.setProperty: .style.setProperty( '--site-pwa-pull', moved + 'px'" => 1,
			),
		),
		'src/app/frame.php'           => array(
			'reason' => 'the configured look (App\\Identity) as --site-pwa-* properties beside app.css',
			'found'  => array(
				'wp_add_inline_style: wp_add_inline_style( self::HANDLE' => 1,
			),
		),
		'src/app/invite.php'          => array(
			'reason' => 'the configured accent as --site-pwa-* properties on the banner',
			'found'  => array(
				'wp_add_inline_style: wp_add_inline_style( self::BANNER_STYLE' => 1,
			),
		),
		'src/app/login.php'           => array(
			'reason' => 'the app\'s icon and look as --site-pwa-* properties beside login.css',
			'found'  => array(
				'wp_add_inline_style: wp_add_inline_style( self::HANDLE' => 1,
			),
		),
		'templates/head.php'          => array(
			'reason' => 'the configured look on the pages printed without wp_head() (offline, install, sign-in), which the worker may keep',
			'found'  => array(
				'<style>: <style' => 1,
			),
		),
	);

	public function test_no_new_inline_style(): void {
		$extra = array();
		foreach ( InlineStyles::found() as $file => $occurrences ) {
			foreach ( $occurrences as $key => $count ) {
				$allowed = self::ALLOWED[ $file ]['found'][ $key ] ?? 0;
				if ( $count > $allowed ) {
					$extra[] = "{$file}: {$key} ({$count}, allowed {$allowed})";
				}
			}
		}

		self::assertSame( array(), $extra, 'Move the CSS to the screen\'s stylesheet, or add it to ALLOWED with its reason.' );
	}

	public function test_the_register_only_shrinks(): void {
		$found = InlineStyles::found();
		$gone  = array();
		foreach ( self::ALLOWED as $file => $entry ) {
			foreach ( $entry['found'] as $key => $count ) {
				if ( ( $found[ $file ][ $key ] ?? 0 ) < $count ) {
					$gone[] = "{$file}: {$key}";
				}
			}
		}

		self::assertSame( array(), $gone, 'An allowed occurrence left: lower its count, or drop it from ALLOWED.' );
	}

	public function test_every_reason_says_something(): void {
		foreach ( self::ALLOWED as $file => $entry ) {
			self::assertGreaterThan( 20, strlen( $entry['reason'] ), "{$file} needs a reason." );
		}
	}

	public function test_the_patterns_on_synthetic_source(): void {
		$php = InlineStyles::phpCode( "<?php\n// style=\"a: b\" in a comment\n/** <style> in a docblock */\nconst STYLE = 'x';\necho '<p style=\"margin: 0\">';\nwp_add_inline_style( 'h', \$rule );\necho '<i data-site-pwa-style=\"x\">';\n" );
		self::assertSame(
			array(
				'style=: style="margin: 0' => 1,
				'wp_add_inline_style: wp_add_inline_style( \'h\'' => 1,
			),
			InlineStyles::inCode( $php, true )
		);

		$js = InlineStyles::jsCode( "// el.style.color = 'red';\n/* <style> */\nel.style.display = 'none';\nel.style.color = c;\nel.style.setProperty( '--x', v );\nvar s = '<b style=\"x: y\">// not a comment</b>';\n" );
		self::assertSame(
			array(
				'.style.setProperty: .style.setProperty( \'--x\', v' => 1,
				'.style.x =: .style.color = c' => 1,
				'style=: style="x: y' => 1,
			),
			InlineStyles::inCode( $js, false )
		);
	}

	/**
	 * The scan's self-check: the files it reads are recounted by another
	 * route, and it finds the occurrences the register expects somewhere, so
	 * a scan that reads nothing fails rather than reports a clean tree.
	 */
	public function test_the_scan_cannot_collapse_in_silence(): void {
		$php = (int) shell_exec( 'find ' . escapeshellarg( InlineStyles::root() ) . '/src ' . escapeshellarg( InlineStyles::root() ) . '/bin ' . escapeshellarg( InlineStyles::root() ) . '/templates -name "*.php" | wc -l' ) + 1;
		$js  = count( array_filter( (array) glob( InlineStyles::root() . '/assets/js/*.js' ), static fn( $path ): bool => ! str_ends_with( (string) $path, '.min.js' ) ) );

		self::assertCount( $php, InlineStyles::phpFiles(), 'The PHP walk lost files.' );
		self::assertCount( $js, InlineStyles::jsFiles(), 'The script listing lost files.' );
		self::assertGreaterThan( 0, $js );
		self::assertNotEmpty( InlineStyles::found(), 'The scan found nothing at all.' );
	}
}
