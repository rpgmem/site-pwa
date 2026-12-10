<?php

declare(strict_types=1);

namespace SitePwa\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SitePwa\App\Identity;

/**
 * The accent as an edge (#290): any accent a site picks shows where a
 * button or a card filled with it ends, at 3:1 on the light grounds, and
 * the stylesheet's defaults are what Identity derives for the default
 * accent.
 *
 * @covers \SitePwa\App\Identity
 */
final class AccentEdgeTest extends TestCase {

	private const ACCENTS = array( '#1d5e8c', '#ffeb3b', '#00bcd4', '#ff5722', '#e91e63', '#4caf50', '#ffffff', '#000000', '#7c4dff' );

	public function test_every_accent_gets_an_edge_that_stands_out_on_the_light_grounds(): void {
		foreach ( self::ACCENTS as $accent ) {
			$edge = Identity::accentEdge( $accent );
			foreach ( array( '#ffffff', Identity::PAGE_BACKGROUND ) as $ground ) {
				self::assertGreaterThanOrEqual( Identity::EDGE_CONTRAST, Identity::contrast( $edge, $ground ), "{$edge} on {$ground} for {$accent}" );
			}
		}
	}

	public function test_a_dark_accent_is_its_own_edge_and_a_light_one_keeps_its_hue(): void {
		self::assertSame( '#1d5e8c', Identity::accentEdge( '#1d5e8c' ) );
		self::assertSame( '#000000', Identity::accentEdge( '#000000' ) );

		$yellow = Identity::accentEdge( '#ffeb3b' );
		self::assertNotSame( '#ffeb3b', $yellow );
		self::assertGreaterThan( hexdec( substr( $yellow, 5, 2 ) ), hexdec( substr( $yellow, 1, 2 ) ), 'a yellow edge stays a gold: red above blue' );

		// Lighter than the text shade: an edge needs 3:1, text 4.5:1.
		self::assertGreaterThan( Identity::contrast( Identity::accentText( '#ffeb3b' ), '#000000' ), Identity::contrast( $yellow, '#000000' ) );
	}

	public function test_the_stylesheet_default_is_the_default_accents_edge(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/app.css' );
		self::assertSame( 1, preg_match( '/:root \{(.*?)\n\}/s', $css, $root ) );
		self::assertSame( 1, preg_match( '/--site-pwa-accent: (#[0-9a-f]{6});/', $root[1], $accent ) );
		self::assertStringContainsString( '--site-pwa-accent-edge: ' . Identity::accentEdge( $accent[1] ) . ';', $root[1] );
	}
}
