<?php

declare(strict_types=1);

namespace SitePwa\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SitePwa\App\IconRaster;
use SitePwa\App\Icons;
use SitePwa\App\PathReader;

/**
 * The registry's icons drawn without an SVG library (#311): the path data
 * read as a browser reads it, curves and arcs flattened, and the drawing
 * painted where the grid says.
 *
 * @covers \SitePwa\App\IconRaster
 * @covers \SitePwa\App\PathReader
 */
final class IconRasterTest extends TestCase {

	/**
	 * Every point of a shape list, flattened.
	 *
	 * @param list<array{points: list<array{0: float, 1: float}>, closed: bool}> $paths Subpaths.
	 * @return list<array{0: float, 1: float}>
	 */
	private static function points( array $paths ): array {
		return array_merge( ...array_column( $paths, 'points' ) );
	}

	/**
	 * @param array{0: float, 1: float} $expected The point.
	 * @param array{0: float, 1: float} $actual   The point read.
	 */
	private static function near( array $expected, array $actual, string $message = '' ): void {
		self::assertEqualsWithDelta( $expected[0], $actual[0], 1e-6, $message );
		self::assertEqualsWithDelta( $expected[1], $actual[1], 1e-6, $message );
	}

	/**
	 * The share of a picture's pixels that are the drawing's colour, more or
	 * less.
	 */
	private static function inked( \GdImage $img ): float {
		$size  = imagesx( $img );
		$inked = 0;
		for ( $x = 0; $x < $size; $x++ ) {
			for ( $y = 0; $y < $size; $y++ ) {
				$c = imagecolorsforindex( $img, (int) imagecolorat( $img, $x, $y ) );
				if ( $c['red'] > 128 ) {
					++$inked;
				}
			}
		}
		return $inked / ( $size * $size );
	}

	public function test_every_icon_of_the_registry_draws_on_its_ground(): void {
		foreach ( Icons::PATHS as $name => $markup ) {
			self::assertNotEmpty( IconRaster::shapes( $markup ), "{$name} yields shapes" );
			$img = IconRaster::draw( $markup, 48, 0.75, '#ffffff', '#000000' );
			self::assertInstanceOf( \GdImage::class, $img, $name );
			self::assertSame( 48, imagesx( $img ) );
			$share = self::inked( $img );
			self::assertGreaterThan( 0.02, $share, "{$name} is drawn" );
			self::assertLessThan( 0.6, $share, "{$name} is a drawing, not a filled square" );
			self::assertSame( 0, imagecolorat( $img, 0, 0 ), "{$name} leaves the corner to the ground" );
		}
	}

	public function test_the_drawing_lands_where_the_grid_says(): void {
		$img = IconRaster::draw( '<circle cx="12" cy="12" r="4" fill="currentColor" stroke="none"/>', 96, 1.0, '#ff0000', '#0000ff' );
		self::assertNotNull( $img );
		$at = static fn( int $x, int $y ): array => array_slice( imagecolorsforindex( $img, (int) imagecolorat( $img, $x, $y ) ), 0, 3 );
		self::assertSame( array( 'red' => 255, 'green' => 0, 'blue' => 0 ), $at( 48, 48 ), 'a filled circle at the centre' );
		self::assertSame( array( 'red' => 0, 'green' => 0, 'blue' => 255 ), $at( 48, 10 ), 'the ground outside it' );

		$ring = IconRaster::draw( '<circle cx="12" cy="12" r="8"/>', 96, 1.0, '#ff0000', '#0000ff' );
		self::assertNotNull( $ring );
		self::assertSame( 0, imagecolorsforindex( $ring, (int) imagecolorat( $ring, 48, 48 ) )['red'], 'a stroked circle stays empty inside' );
		self::assertSame( 255, imagecolorsforindex( $ring, (int) imagecolorat( $ring, 48, 16 ) )['red'], 'and is drawn on its radius' );
	}

	public function test_a_path_reads_absolute_and_relative_moves_lines_and_closes(): void {
		$paths = IconRaster::path( 'M2 3h4v5H1zm10 0l2 2 2-2' );
		self::assertCount( 2, $paths );
		self::assertTrue( $paths[0]['closed'] );
		self::assertSame( array( array( 2.0, 3.0 ), array( 6.0, 3.0 ), array( 6.0, 8.0 ), array( 1.0, 8.0 ) ), $paths[0]['points'] );
		self::assertFalse( $paths[1]['closed'] );
		self::assertSame( array( array( 12.0, 3.0 ), array( 14.0, 5.0 ), array( 16.0, 3.0 ) ), $paths[1]['points'], 'a relative move after a close starts from the subpath\'s start, and coordinates after it are lines' );
	}

	public function test_numbers_run_together_as_svg_allows(): void {
		self::assertSame( array( array( 1.5, 0.5 ), array( -2.0, 30.0 ), array( 0.1, 0.2 ) ), IconRaster::path( 'M1.5.5L-2,3e1 .1.2' )[0]['points'] );
	}

	public function test_curves_end_where_they_say_and_s_reflects_the_control(): void {
		$cubic = IconRaster::path( 'M0 0C0 10 10 10 10 0' )[0]['points'];
		self::near( array( 10.0, 0.0 ), $cubic[ count( $cubic ) - 1 ] );
		self::near( array( 5.0, 7.5 ), $cubic[8], 'the middle of a symmetric cubic' );

		$smooth = IconRaster::path( 'M0 0C0 10 10 10 10 0s10-10 10 0' )[0]['points'];
		self::near( array( 15.0, -7.5 ), $smooth[24], 'the reflected control mirrors the first curve' );

		$quad = IconRaster::path( 'M0 0Q5 10 10 0T20 0' )[0]['points'];
		self::near( array( 5.0, 5.0 ), $quad[8] );
		self::near( array( 15.0, -5.0 ), $quad[24], 'T reflects the quadratic control' );
	}

	public function test_an_arc_goes_round_its_centre_and_reads_packed_flags(): void {
		$half = IconRaster::path( 'M2 12a10 10 0 0 1 20 0' )[0]['points'];
		self::near( array( 22.0, 12.0 ), $half[ count( $half ) - 1 ] );
		foreach ( $half as $point ) {
			self::assertEqualsWithDelta( 10.0, hypot( $point[0] - 12, $point[1] - 12 ), 1e-6, 'every point on the circle' );
			self::assertLessThanOrEqual( 12.0 + 1e-6, $point[1], 'the sweep flag picks the upper half' );
		}
		self::assertSame( $half, IconRaster::path( 'M2 12a10 10 0 0120 0' )[0]['points'], 'flags packed against the next number' );

		$scaled = IconRaster::arc( 0, 0, 1, 1, 0, false, true, 10, 0 );
		self::near( array( 5.0, -5.0 ), self::middle( $scaled ), 'radii too small are scaled up to reach the end' );
		self::assertSame( array( array( 4.0, 4.0 ) ), IconRaster::arc( 0, 0, 0, 3, 0, false, false, 4, 4 ), 'no radius is a line' );
		self::assertSame( array(), IconRaster::arc( 1, 1, 3, 3, 0, false, false, 1, 1 ), 'no distance is nothing' );
	}

	/**
	 * The point of an arc nearest its middle angle (the top of a half circle).
	 *
	 * @param list<array{0: float, 1: float}> $points The arc.
	 * @return array{0: float, 1: float}
	 */
	private static function middle( array $points ): array {
		usort( $points, static fn( array $a, array $b ): int => $a[1] <=> $b[1] );
		return $points[0];
	}

	public function test_broken_data_keeps_what_was_read(): void {
		self::assertSame( array( array( 1.0, 1.0 ), array( 5.0, 1.0 ) ), IconRaster::path( 'M1 1H5X9 9' )[0]['points'] );
		self::assertSame( array( array( 1.0, 1.0 ), array( 5.0, 1.0 ) ), IconRaster::path( 'M1 1H5a2 2 0 2 1 3 3' )[0]['points'], 'a flag other than 0 or 1 stops it' );
		self::assertSame( array(), IconRaster::path( '' ) );
		self::assertSame( array(), IconRaster::path( '12 4' ), 'numbers before any command' );
		self::assertSame( array(), IconRaster::path( 'M1' ) );
	}

	public function test_rects_circles_lines_and_polylines(): void {
		$plain = IconRaster::shapes( '<rect x="2" y="3" width="4" height="5"/>' )[0];
		self::assertSame( array( array( 2.0, 3.0 ), array( 6.0, 3.0 ), array( 6.0, 8.0 ), array( 2.0, 8.0 ) ), $plain['paths'][0]['points'] );
		self::assertTrue( $plain['stroke'] );
		self::assertFalse( $plain['fill'] );

		$round = self::points( IconRaster::shapes( '<rect x="0" y="0" width="10" height="6" rx="2"/>' )[0]['paths'] );
		foreach ( $round as $point ) {
			self::assertGreaterThanOrEqual( -1e-9, $point[0] );
			self::assertLessThanOrEqual( 10 + 1e-9, $point[0] );
		}
		self::near( array( 10.0, 2.0 ), $round[4] );
		self::assertSame( self::points( IconRaster::shapes( '<rect width="10" height="6" rx="2"/>' )[0]['paths'] ), self::points( IconRaster::shapes( '<rect width="10" height="6" ry="2"/>' )[0]['paths'] ), 'one radius stands for both' );
		self::assertSame( array(), IconRaster::shapes( '<rect x="0" y="0" width="0" height="5"/>' ) );

		$dot = IconRaster::shapes( '<circle cx="12" cy="19" r="1" fill="currentColor" stroke="none"/>' )[0];
		self::assertTrue( $dot['fill'] );
		self::assertFalse( $dot['stroke'] );
		foreach ( $dot['paths'][0]['points'] as $point ) {
			self::assertEqualsWithDelta( 1.0, hypot( $point[0] - 12, $point[1] - 19 ), 1e-9 );
		}
		self::assertSame( array(), IconRaster::shapes( '<circle cx="1" cy="1" r="0"/>' ) );

		self::assertSame( array( array( 1.0, 2.0 ), array( 3.0, 4.0 ) ), IconRaster::shapes( '<line x1="1" y1="2" x2="3" y2="4"/>' )[0]['paths'][0]['points'] );
		self::assertSame( array( array( 1.0, 1.0 ), array( 5.0, 1.0 ), array( 5.0, 5.0 ) ), IconRaster::shapes( '<polyline points="1,1 5,1 5,5"/>' )[0]['paths'][0]['points'] );
		self::assertSame( array(), IconRaster::shapes( '<ellipse cx="1" cy="1" rx="2" ry="1"/>' ), 'an element outside the vocabulary is skipped' );
	}

	public function test_the_reader_takes_commands_and_numbers_apart(): void {
		$reader = new PathReader( ' M 1,2 e' );
		self::assertSame( 'M', $reader->command() );
		self::assertNull( $reader->command(), 'a number is next' );
		self::assertSame( array( 1.0, 2.0 ), $reader->numbers( 2 ) );
		self::assertFalse( $reader->done() );
		self::assertNull( $reader->command(), 'e is an exponent, never a command' );
		self::assertNull( $reader->numbers( 1 ) );
		self::assertNull( ( new PathReader( '1 1 0 0' ) )->arc(), 'an arc missing its end' );
		self::assertTrue( ( new PathReader( ' , ' ) )->done() );
	}
}
