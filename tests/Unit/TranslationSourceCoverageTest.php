<?php

declare(strict_types=1);

namespace SitePwa\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Every source string has a translation in each compiled catalogue. Run
 * bin/i18n.sh after changing a string, translate it in the .po, then run it
 * again. Whether the three files of a locale agree with each other is
 * TranslationCatalogueAgreementTest's question.
 *
 * @coversNothing
 */
final class TranslationSourceCoverageTest extends TestCase {

	private const ROOT = __DIR__ . '/../..';

	public function test_every_source_string_is_translated_in_every_catalogue(): void {
		$strings = $this->sourceStrings();
		self::assertNotEmpty( $strings, 'No source string was found.' );

		$catalogues = glob( self::ROOT . '/languages/*.l10n.php' ) ?: array();
		self::assertNotEmpty( $catalogues, 'No compiled catalogue was found.' );

		foreach ( $catalogues as $file ) {
			$messages = ( require $file )['messages'];
			foreach ( $strings as $string ) {
				self::assertArrayHasKey( $string, $messages, basename( $file ) . " has no translation for: {$string}" );
			}
		}
	}

	/**
	 * Literal strings passed to the translation functions in the sources.
	 *
	 * @return list<string>
	 */
	private function sourceStrings(): array {
		$files = array( self::ROOT . '/site-pwa.php' );
		foreach ( array( '/src', '/templates', '/theme' ) as $dir ) {
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( self::ROOT . $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $file ) {
				$files[] = $file->getPathname();
			}
		}
		$strings = array();
		foreach ( $files as $file ) {
			preg_match_all( "/\\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*,\\s*'site-pwa'/", (string) file_get_contents( $file ), $m );
			foreach ( $m[1] as $s ) {
				$strings[] = stripslashes( $s );
			}
		}
		return array_values( array_unique( $strings ) );
	}
}
