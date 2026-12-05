<?php

declare(strict_types=1);

namespace SitePwa\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * device.css draws the phone helpers outside the app (#251) with app.css's
 * own rules, scoped under `.site-pwa-device`: each rule must say what
 * app.css says for the same selector, and every token must carry the light
 * palette's value as its fallback, since nothing on the page defines it.
 *
 * Without this the copy drifts in silence: a change to the camera dialog in
 * app.css would reach the app and never the terminal.
 *
 * Nothing in src/ is exercised: the subject is two stylesheets.
 */
final class DeviceStylesTest extends TestCase {

	private const SCOPE = '.site-pwa-device ';

	/**
	 * The rules of a sheet, keyed by each selector of a group.
	 *
	 * @return array<string, string>
	 */
	private static function rules( string $file ): array {
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/' . $file );
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		preg_match_all( '/(?m)^([^@{}\s][^{}]*?)\s*\{([^{}]*)\}/', $css, $found, PREG_SET_ORDER );
		$rules = array();
		foreach ( $found as $rule ) {
			$body = trim( (string) preg_replace( '/\s+/', ' ', $rule[2] ) );
			foreach ( explode( ',', $rule[1] ) as $selector ) {
				$selector = trim( (string) preg_replace( '/\s+/', ' ', $selector ) );
				if ( ! isset( $rules[ $selector ] ) ) {
					$rules[ $selector ] = $body;
				}
			}
		}
		return $rules;
	}

	/**
	 * The light palette app.css declares on `:root`.
	 *
	 * @return array<string, string>
	 */
	private static function palette(): array {
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/app.css' );
		self::assertSame( 1, preg_match( '/:root \{(.*?)\n\}/s', $css, $root ) );
		preg_match_all( '/(--site-pwa-[a-z-]+):\s*([^;]+);/', $root[1], $tokens );
		return array_combine( $tokens[1], array_map( 'trim', $tokens[2] ) );
	}

	public function test_every_scoped_rule_is_app_css_rule_with_fallbacks(): void {
		$app     = self::rules( 'app.css' );
		$palette = self::palette();
		$checked = 0;

		foreach ( self::rules( 'device.css' ) as $selector => $body ) {
			if ( '.site-pwa-device' === $selector ) {
				continue;
			}
			self::assertStringStartsWith( self::SCOPE, $selector, 'every rule is scoped, so the page around it is untouched' );
			$plain = substr( $selector, strlen( self::SCOPE ) );
			self::assertArrayHasKey( $plain, $app, "app.css has no rule for {$plain}" );

			preg_match_all( '/var\((--site-pwa-[a-z-]+), ((?:[^()]|\([^()]*\))+)\)/', $body, $fallbacks, PREG_SET_ORDER );
			foreach ( $fallbacks as $fallback ) {
				self::assertSame( $palette[ $fallback[1] ] ?? null, trim( $fallback[2] ), "{$plain}: {$fallback[1]} falls back to the light palette" );
			}
			self::assertDoesNotMatchRegularExpression( '/var\(--site-pwa-[a-z-]+\)/', $body, "{$plain}: a token with no fallback" );
			self::assertSame( $app[ $plain ], (string) preg_replace( '/var\((--site-pwa-[a-z-]+), (?:[^()]|\([^()]*\))+\)/', 'var($1)', $body ), "{$plain} differs from app.css" );
			++$checked;
		}

		// The scan read the sheet: the toast, the dialog, the camera and the buttons.
		foreach ( array( '.site-pwa-toast', '.site-pwa-ask-card', '.site-pwa-scanner', '.site-pwa-button' ) as $needed ) {
			self::assertArrayHasKey( self::SCOPE . $needed, self::rules( 'device.css' ) );
		}
		self::assertGreaterThan( 20, $checked );
	}
}
