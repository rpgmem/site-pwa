<?php

declare(strict_types=1);

namespace SitePwa\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SitePwa\App\Icons;

/**
 * The app's icons are Free Form Certificate's registry, copied (#124). The
 * copy is checked against FFC in ffc-integration.yml, where both checkouts
 * exist; here, every drawing keeps to the closed vocabulary FFC allows, and
 * every alias names a drawing.
 *
 * @covers \SitePwa\App\Icons
 */
final class IconsTest extends TestCase {

	public function test_every_drawing_uses_only_the_allowed_elements_and_attributes(): void {
		self::assertGreaterThan( 100, count( Icons::PATHS ), 'the whole registry was copied' );
		foreach ( Icons::PATHS as $name => $markup ) {
			preg_match_all( '/<([a-z]+)\b([^>]*)\/?>/', $markup, $tags, PREG_SET_ORDER );
			self::assertNotEmpty( $tags, "{$name} draws nothing" );
			foreach ( $tags as $tag ) {
				self::assertContains( $tag[1], array( 'path', 'circle', 'rect', 'line', 'polyline' ), "{$name} uses <{$tag[1]}>" );
				preg_match_all( '/([a-z-]+)="([^"]*)"/', $tag[2], $attrs, PREG_SET_ORDER );
				foreach ( $attrs as $attr ) {
					self::assertContains( $attr[1], array( 'd', 'cx', 'cy', 'r', 'x', 'y', 'width', 'height', 'rx', 'ry', 'x1', 'y1', 'x2', 'y2', 'points', 'fill', 'stroke' ), "{$name} carries {$attr[1]}" );
					if ( in_array( $attr[1], array( 'fill', 'stroke' ), true ) ) {
						self::assertContains( $attr[2], array( 'none', 'currentColor' ), "{$name} brings a colour of its own" );
					}
				}
			}
			self::assertStringNotContainsString( 'script', strtolower( $markup ) );
		}
	}

	public function test_the_generated_block_is_marked_and_every_alias_draws(): void {
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/app/icons.php' );
		self::assertSame( 1, substr_count( $source, '// ffc-icons:begin' ) );
		self::assertSame( 1, substr_count( $source, '// ffc-icons:end' ) );
		foreach ( Icons::ALIASES as $alias => $name ) {
			self::assertArrayHasKey( $name, Icons::PATHS, "{$alias} names {$name}, which is not drawn" );
			self::assertArrayNotHasKey( $alias, Icons::PATHS, "{$alias} is both a drawing and an alias" );
			self::assertSame( $name, Icons::name( $alias ) );
		}
		self::assertNull( Icons::name( 'nonsense' ) );
		self::assertFalse( Icons::has( 'nonsense' ) );
		self::assertTrue( Icons::has( 'close' ) );
		self::assertSame( 'event', Icons::name( 'calendar' ), 'the calendar the FFC screens name draws the FFC event' );
		foreach ( array( 'home', 'bell', 'news', 'more', 'share', 'event', 'phone', 'wrench', 'palette', 'settings', 'book', 'code', 'shield' ) as $needed ) {
			self::assertArrayHasKey( $needed, Icons::PATHS, "the app and its consumers draw {$needed}" );
		}
	}

	public function test_no_drawing_is_carried_under_two_names(): void {
		$names = array();
		foreach ( Icons::PATHS as $name => $markup ) {
			$names[ $markup ][] = $name;
		}
		$twice = array_filter( $names, static fn ( array $list ): bool => count( $list ) > 1 );
		self::assertSame( array(), array_values( $twice ), 'one meaning, one name: an alias goes in Icons::ALIASES' );
	}
}
