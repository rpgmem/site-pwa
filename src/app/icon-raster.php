<?php
/**
 * Draws an icon of the registry as a PNG.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\App;

/**
 * The registry's icons are SVG stroke drawings on a 24 × 24 grid, and GD
 * reads no SVG (#311). This draws the elements the registry allows —
 * `path` (M, L, H, V, C, S, Q, T, A and Z, absolute or relative), `rect`
 * with or without `rx` / `ry`, `circle`, `line` and `polyline` — as
 * polygons: a stroke is one quad per segment with
 * a disc at every point, which gives the round caps and joins the registry
 * asks for, and `fill="currentColor"` fills the shape. The drawing is made
 * at `SCALE` times the size and reduced, which smooths its edges.
 *
 * Anything else is skipped rather than guessed. `IconRasterTest` draws
 * every icon of the registry, so a new shape the registry gains shows up
 * there.
 */
final class IconRaster {

	/** The registry's grid. */
	public const VIEW = 24.0;

	/** The registry's stroke, on that grid. */
	public const STROKE = 1.8;

	/** How many times larger the drawing is made before it is reduced. */
	public const SCALE = 4;

	/** Segments a curve or a quarter of a circle is cut into. */
	private const STEPS = 16;

	/**
	 * The shapes of an icon's markup: each a list of subpaths, a subpath a
	 * list of points on the 24 × 24 grid and whether it closes, and whether
	 * the shape is stroked and filled.
	 *
	 * @param string $markup The registry's markup (Icons::PATHS).
	 * @return list<array{paths: list<array{points: list<array{0: float, 1: float}>, closed: bool}>, stroke: bool, fill: bool}>
	 */
	public static function shapes( string $markup ): array {
		preg_match_all( '/<(path|rect|circle|line|polyline)\b([^>]*)>/', $markup, $elements, PREG_SET_ORDER );
		$shapes = array();
		foreach ( $elements as $element ) {
			preg_match_all( '/([a-z0-9-]+)="([^"]*)"/', $element[2], $pairs, PREG_SET_ORDER );
			$attributes = array();
			foreach ( $pairs as $pair ) {
				$attributes[ $pair[1] ] = $pair[2];
			}
			$paths = match ( $element[1] ) {
				'path'     => self::path( $attributes['d'] ?? '' ),
				'rect'     => self::rect( $attributes ),
				'line'     => self::path( sprintf( 'M%s %s %s %s', $attributes['x1'] ?? '0', $attributes['y1'] ?? '0', $attributes['x2'] ?? '0', $attributes['y2'] ?? '0' ) ),
				'polyline' => self::path( 'M' . ( $attributes['points'] ?? '' ) ),
				default    => self::circle( $attributes ),
			};
			if ( array() !== $paths ) {
				$shapes[] = array(
					'paths'  => $paths,
					'stroke' => 'none' !== ( $attributes['stroke'] ?? '' ),
					'fill'   => 'currentColor' === ( $attributes['fill'] ?? '' ),
				);
			}
		}
		return $shapes;
	}

	/**
	 * Draw an icon centred on a square ground.
	 *
	 * @param string $markup The registry's markup.
	 * @param int    $size   The picture's side, in pixels.
	 * @phpstan-param positive-int $size
	 * @param float  $share  The share of the side the 24 × 24 grid takes.
	 * @param string $glyph  The drawing's colour, `#rrggbb`.
	 * @param string $ground The ground's colour, `#rrggbb`.
	 * @return \GdImage|null Null when GD could not make the picture.
	 */
	public static function draw( string $markup, int $size, float $share, string $glyph, string $ground ): ?\GdImage {
		$big    = $size * self::SCALE;
		$canvas = imagecreatetruecolor( $big, $big );
		$small  = imagecreatetruecolor( $size, $size );
		if ( false === $canvas || false === $small ) {
			return null;
		}
		imagefilledrectangle( $canvas, 0, 0, $big, $big, self::color( $canvas, $ground ) );
		$ink    = self::color( $canvas, $glyph );
		$side   = $big * $share;
		$k      = $side / self::VIEW;
		$offset = ( $big - $side ) / 2;
		$half   = self::STROKE * $k / 2;
		foreach ( self::shapes( $markup ) as $shape ) {
			foreach ( $shape['paths'] as $subpath ) {
				$points = array_map(
					static fn( array $p ): array => array( $offset + $p[0] * $k, $offset + $p[1] * $k ),
					$subpath['points']
				);
				if ( $shape['fill'] && count( $points ) >= 3 ) {
					self::polygon( $canvas, $points, $ink );
				}
				if ( $shape['stroke'] ) {
					self::stroke( $canvas, $points, $subpath['closed'], $half, $ink );
				}
			}
		}
		imagecopyresampled( $small, $canvas, 0, 0, 0, 0, $size, $size, $big, $big );
		imagedestroy( $canvas );
		return $small;
	}

	/**
	 * A stroke: a quad along each segment and a disc on each point.
	 *
	 * @param \GdImage                        $canvas The picture.
	 * @param list<array{0: float, 1: float}> $points Its points, in pixels.
	 * @param bool                            $closed Whether the last joins the first.
	 * @param float                           $half   Half the stroke's width.
	 * @param int                             $ink    The colour.
	 */
	private static function stroke( \GdImage $canvas, array $points, bool $closed, float $half, int $ink ): void {
		if ( $closed && count( $points ) > 1 ) {
			$points[] = $points[0];
		}
		$count    = count( $points );
		$diameter = max( 1, (int) round( 2 * $half ) );
		for ( $i = 0; $i < $count; $i++ ) {
			imagefilledellipse( $canvas, (int) round( $points[ $i ][0] ), (int) round( $points[ $i ][1] ), $diameter, $diameter, $ink );
			if ( $i + 1 >= $count ) {
				continue;
			}
			list( $x1, $y1 ) = $points[ $i ];
			list( $x2, $y2 ) = $points[ $i + 1 ];
			$length          = hypot( $x2 - $x1, $y2 - $y1 );
			if ( $length < 0.01 ) {
				continue;
			}
			$nx = -( $y2 - $y1 ) / $length * $half;
			$ny = ( $x2 - $x1 ) / $length * $half;
			self::polygon(
				$canvas,
				array( array( $x1 + $nx, $y1 + $ny ), array( $x2 + $nx, $y2 + $ny ), array( $x2 - $nx, $y2 - $ny ), array( $x1 - $nx, $y1 - $ny ) ),
				$ink
			);
		}
	}

	/**
	 * A filled polygon.
	 *
	 * @param \GdImage                        $canvas The picture.
	 * @param list<array{0: float, 1: float}> $points Its corners, in pixels.
	 * @param int                             $ink    The colour.
	 */
	private static function polygon( \GdImage $canvas, array $points, int $ink ): void {
		$flat = array();
		foreach ( $points as $point ) {
			$flat[] = (int) round( $point[0] );
			$flat[] = (int) round( $point[1] );
		}
		imagefilledpolygon( $canvas, $flat, $ink );
	}

	/**
	 * A colour of a picture.
	 *
	 * @param \GdImage $canvas The picture.
	 * @param string   $hex    `#rrggbb`.
	 */
	private static function color( \GdImage $canvas, string $hex ): int {
		$channel = static fn( int $i ): int => max( 0, min( 255, (int) hexdec( substr( $hex, 1 + 2 * $i, 2 ) ) ) );
		return (int) imagecolorallocate( $canvas, $channel( 0 ), $channel( 1 ), $channel( 2 ) );
	}

	/**
	 * A rectangle, its corners rounded by `rx`.
	 *
	 * @param array<string, string> $attributes The element's attributes.
	 * @return list<array{points: list<array{0: float, 1: float}>, closed: bool}>
	 */
	private static function rect( array $attributes ): array {
		$x = (float) ( $attributes['x'] ?? 0 );
		$y = (float) ( $attributes['y'] ?? 0 );
		$w = (float) ( $attributes['width'] ?? 0 );
		$h = (float) ( $attributes['height'] ?? 0 );
		if ( $w <= 0 || $h <= 0 ) {
			return array();
		}
		// One radius given stands for both, as SVG says.
		$rx = (float) ( $attributes['rx'] ?? $attributes['ry'] ?? 0 );
		$ry = (float) ( $attributes['ry'] ?? $attributes['rx'] ?? 0 );
		$rx = min( $rx, $w / 2 );
		$ry = min( $ry, $h / 2 );
		if ( $rx <= 0 || $ry <= 0 ) {
			return array(
				array(
					'points' => array( array( $x, $y ), array( $x + $w, $y ), array( $x + $w, $y + $h ), array( $x, $y + $h ) ),
					'closed' => true,
				),
			);
		}
		$points  = array();
		$corners = array(
			array( $x + $w - $rx, $y + $ry, -M_PI / 2 ),
			array( $x + $w - $rx, $y + $h - $ry, 0.0 ),
			array( $x + $rx, $y + $h - $ry, M_PI / 2 ),
			array( $x + $rx, $y + $ry, M_PI ),
		);
		foreach ( $corners as list( $cx, $cy, $start ) ) {
			for ( $i = 0; $i <= self::STEPS / 4; $i++ ) {
				$angle    = $start + ( M_PI / 2 ) * $i / ( self::STEPS / 4 );
				$points[] = array( $cx + $rx * cos( $angle ), $cy + $ry * sin( $angle ) );
			}
		}
		return array(
			array(
				'points' => $points,
				'closed' => true,
			),
		);
	}

	/**
	 * A circle.
	 *
	 * @param array<string, string> $attributes The element's attributes.
	 * @return list<array{points: list<array{0: float, 1: float}>, closed: bool}>
	 */
	private static function circle( array $attributes ): array {
		$r = (float) ( $attributes['r'] ?? 0 );
		if ( $r <= 0 ) {
			return array();
		}
		$cx     = (float) ( $attributes['cx'] ?? 0 );
		$cy     = (float) ( $attributes['cy'] ?? 0 );
		$points = array();
		for ( $i = 0; $i < self::STEPS * 2; $i++ ) {
			$angle    = 2 * M_PI * $i / ( self::STEPS * 2 );
			$points[] = array( $cx + $r * cos( $angle ), $cy + $r * sin( $angle ) );
		}
		return array(
			array(
				'points' => $points,
				'closed' => true,
			),
		);
	}

	/**
	 * A path's subpaths. Reading stops at the first thing it does not know,
	 * keeping what it read, as a browser does with a broken `d`.
	 *
	 * @param string $d The path's data.
	 * @return list<array{points: list<array{0: float, 1: float}>, closed: bool}>
	 */
	public static function path( string $d ): array {
		$reader  = new PathReader( $d );
		$paths   = array();
		$points  = array();
		$x       = 0.0;
		$y       = 0.0;
		$startx  = 0.0;
		$starty  = 0.0;
		$control = null;
		$quad    = null;
		$command = '';
		$flush   = static function ( bool $closed ) use ( &$paths, &$points ): void {
			if ( count( $points ) > 1 ) {
				$paths[] = array(
					'points' => $points,
					'closed' => $closed,
				);
			}
			$points = array();
		};
		while ( ! $reader->done() ) {
			$letter = $reader->command();
			if ( null !== $letter ) {
				$command = $letter;
			} elseif ( '' === $command || 'z' === strtolower( $command ) ) {
				break;
			}
			$relative = ctype_lower( $command );
			$dx       = $relative ? $x : 0.0;
			$dy       = $relative ? $y : 0.0;
			$next     = null;
			$nextquad = null;
			switch ( strtolower( $command ) ) {
				case 'm':
					$a = $reader->numbers( 2 );
					if ( null === $a ) {
						break 2;
					}
					$flush( false );
					$x        = $a[0] + $dx;
					$y        = $a[1] + $dy;
					$startx   = $x;
					$starty   = $y;
					$points[] = array( $x, $y );
					// Coordinates after a moveto are linetos.
					$command = $relative ? 'l' : 'L';
					break;
				case 'l':
					$a = $reader->numbers( 2 );
					if ( null === $a ) {
						break 2;
					}
					$x        = $a[0] + $dx;
					$y        = $a[1] + $dy;
					$points[] = array( $x, $y );
					break;
				case 'h':
					$a = $reader->numbers( 1 );
					if ( null === $a ) {
						break 2;
					}
					$x        = $a[0] + $dx;
					$points[] = array( $x, $y );
					break;
				case 'v':
					$a = $reader->numbers( 1 );
					if ( null === $a ) {
						break 2;
					}
					$y        = $a[0] + $dy;
					$points[] = array( $x, $y );
					break;
				case 'c':
				case 's':
					$smooth = 's' === strtolower( $command );
					$a      = $reader->numbers( $smooth ? 4 : 6 );
					if ( null === $a ) {
						break 2;
					}
					if ( $smooth ) {
						$c1 = null === $control ? array( $x, $y ) : array( 2 * $x - $control[0], 2 * $y - $control[1] );
						$c2 = array( $a[0] + $dx, $a[1] + $dy );
						$to = array( $a[2] + $dx, $a[3] + $dy );
					} else {
						$c1 = array( $a[0] + $dx, $a[1] + $dy );
						$c2 = array( $a[2] + $dx, $a[3] + $dy );
						$to = array( $a[4] + $dx, $a[5] + $dy );
					}
					for ( $i = 1; $i <= self::STEPS; $i++ ) {
						$t        = $i / self::STEPS;
						$u        = 1 - $t;
						$points[] = array(
							$u ** 3 * $x + 3 * $u ** 2 * $t * $c1[0] + 3 * $u * $t ** 2 * $c2[0] + $t ** 3 * $to[0],
							$u ** 3 * $y + 3 * $u ** 2 * $t * $c1[1] + 3 * $u * $t ** 2 * $c2[1] + $t ** 3 * $to[1],
						);
					}
					$next = $c2;
					$x    = $to[0];
					$y    = $to[1];
					break;
				case 'q':
				case 't':
					$smooth = 't' === strtolower( $command );
					$a      = $reader->numbers( $smooth ? 2 : 4 );
					if ( null === $a ) {
						break 2;
					}
					if ( $smooth ) {
						$c  = null === $quad ? array( $x, $y ) : array( 2 * $x - $quad[0], 2 * $y - $quad[1] );
						$to = array( $a[0] + $dx, $a[1] + $dy );
					} else {
						$c  = array( $a[0] + $dx, $a[1] + $dy );
						$to = array( $a[2] + $dx, $a[3] + $dy );
					}
					for ( $i = 1; $i <= self::STEPS; $i++ ) {
						$t        = $i / self::STEPS;
						$u        = 1 - $t;
						$points[] = array( $u ** 2 * $x + 2 * $u * $t * $c[0] + $t ** 2 * $to[0], $u ** 2 * $y + 2 * $u * $t * $c[1] + $t ** 2 * $to[1] );
					}
					$nextquad = $c;
					$x        = $to[0];
					$y        = $to[1];
					break;
				case 'a':
					$a = $reader->arc();
					if ( null === $a ) {
						break 2;
					}
					$to = array( $a[5] + $dx, $a[6] + $dy );
					foreach ( self::arc( $x, $y, $a[0], $a[1], $a[2], (bool) $a[3], (bool) $a[4], $to[0], $to[1] ) as $point ) {
						$points[] = $point;
					}
					$x = $to[0];
					$y = $to[1];
					break;
				case 'z':
					$flush( true );
					$x        = $startx;
					$y        = $starty;
					$points[] = array( $x, $y );
					break;
				default:
					break 2;
			}
			$control = $next;
			$quad    = $nextquad;
		}
		$flush( false );
		return $paths;
	}

	/**
	 * The points of an elliptical arc after its start, by the endpoint to
	 * centre conversion of SVG 1.1, appendix F.6.
	 *
	 * @param float $x1    Start x.
	 * @param float $y1    Start y.
	 * @param float $rx    Radius x.
	 * @param float $ry    Radius y.
	 * @param float $angle Rotation, in degrees.
	 * @param bool  $large The large-arc flag.
	 * @param bool  $sweep The sweep flag.
	 * @param float $x2    End x.
	 * @param float $y2    End y.
	 * @return list<array{0: float, 1: float}>
	 */
	public static function arc( float $x1, float $y1, float $rx, float $ry, float $angle, bool $large, bool $sweep, float $x2, float $y2 ): array {
		$rx = abs( $rx );
		$ry = abs( $ry );
		if ( ( abs( $x1 - $x2 ) < 1e-9 && abs( $y1 - $y2 ) < 1e-9 ) ) {
			return array();
		}
		if ( $rx < 1e-9 || $ry < 1e-9 ) {
			return array( array( $x2, $y2 ) );
		}
		$phi = deg2rad( fmod( $angle, 360.0 ) );
		$cos = cos( $phi );
		$sin = sin( $phi );
		$dx  = ( $x1 - $x2 ) / 2;
		$dy  = ( $y1 - $y2 ) / 2;
		$x1p = $cos * $dx + $sin * $dy;
		$y1p = -$sin * $dx + $cos * $dy;
		// Radii too small to reach the end are scaled up, as the spec says.
		$lambda = ( $x1p ** 2 ) / ( $rx ** 2 ) + ( $y1p ** 2 ) / ( $ry ** 2 );
		if ( $lambda > 1 ) {
			$rx *= sqrt( $lambda );
			$ry *= sqrt( $lambda );
		}
		$numerator   = $rx ** 2 * $ry ** 2 - $rx ** 2 * $y1p ** 2 - $ry ** 2 * $x1p ** 2;
		$denominator = $rx ** 2 * $y1p ** 2 + $ry ** 2 * $x1p ** 2;
		$factor      = sqrt( max( 0.0, $numerator / $denominator ) ) * ( $large === $sweep ? -1 : 1 );
		$cxp         = $factor * $rx * $y1p / $ry;
		$cyp         = -$factor * $ry * $x1p / $rx;
		$cx          = $cos * $cxp - $sin * $cyp + ( $x1 + $x2 ) / 2;
		$cy          = $sin * $cxp + $cos * $cyp + ( $y1 + $y2 ) / 2;
		$theta       = atan2( ( $y1p - $cyp ) / $ry, ( $x1p - $cxp ) / $rx );
		$delta       = atan2( ( -$y1p - $cyp ) / $ry, ( -$x1p - $cxp ) / $rx ) - $theta;
		if ( $sweep && $delta < 0 ) {
			$delta += 2 * M_PI;
		} elseif ( ! $sweep && $delta > 0 ) {
			$delta -= 2 * M_PI;
		}
		$steps  = max( 2, (int) ceil( abs( $delta ) / ( M_PI / 2 ) * ( self::STEPS / 2 ) ) );
		$points = array();
		for ( $i = 1; $i < $steps; $i++ ) {
			$t        = $theta + $delta * $i / $steps;
			$ex       = $rx * cos( $t );
			$ey       = $ry * sin( $t );
			$points[] = array( $cos * $ex - $sin * $ey + $cx, $sin * $ex + $cos * $ey + $cy );
		}
		$points[] = array( $x2, $y2 );
		return $points;
	}
}
