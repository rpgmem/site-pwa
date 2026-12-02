<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\Documentation;
use SitePwa\Admin\SettingsPage;
use WP_UnitTestCase;

/**
 * The Documentation tab (#122): every settings tab has a topic, every listed
 * topic has its file and every file is listed. It proves a topic exists,
 * never that it says the right thing: a PR that changes what an
 * administrator sees updates its topic.
 *
 * @covers \SitePwa\Admin\Documentation
 * @covers \SitePwa\Admin\SettingsPage
 */
final class DocumentationTest extends WP_UnitTestCase {

	protected function tearDown(): void {
		unset( $_GET['tab'] );
		parent::tearDown();
	}

	public function test_every_settings_tab_has_a_topic(): void {
		$documented = array_filter( array_column( Documentation::topics(), 'tab' ) );
		foreach ( array_keys( SettingsPage::tabs() ) as $tab ) {
			if ( Documentation::TAB !== $tab ) {
				self::assertContains( $tab, $documented, "The {$tab} tab has no documentation topic." );
			}
		}
		foreach ( $documented as $tab ) {
			self::assertArrayHasKey( $tab, SettingsPage::tabs(), "A topic documents {$tab}, which is not a tab." );
		}
	}

	public function test_every_topic_has_its_file_and_every_file_a_topic(): void {
		$listed = array_keys( Documentation::topics() );
		foreach ( $listed as $topic ) {
			self::assertFileExists( Documentation::file( $topic ) );
		}
		$files = array_map( static fn( string $file ): string => basename( $file, '.php' ), (array) glob( dirname( Documentation::file( 'x' ) ) . '/*.php' ) );
		self::assertNotEmpty( $files, 'the scan found the topics directory' );
		sort( $files );
		sort( $listed );
		self::assertSame( $listed, $files, 'a file in templates/docs/ that no topic lists is never shown' );
	}

	public function test_the_tab_draws_a_card_per_topic_and_the_topic_list(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET['tab'] = Documentation::TAB;
		ob_start();
		SettingsPage::render();
		$html = (string) ob_get_clean();

		self::assertSame( count( Documentation::topics() ), substr_count( $html, 'class="card site-pwa-doc"' ) );
		self::assertStringContainsString( '<div class="site-pwa-settings-panel is-active" id="site-pwa-panel-documentation"', $html );
		self::assertMatchesRegularExpression( '#data-site-pwa-only="documentation">#', $html, 'the topic list shows on this tab' );
		self::assertStringContainsString( 'href="#site-pwa-doc-notifications"', $html );
		self::assertStringContainsString( 'data-site-pwa-tab-link="notifications"', $html );
		self::assertStringContainsString( 'site_pwa_register_screens', $html );
		// The opening card, as Free Form Certificate's: the plugin, its author, its code and its licence.
		self::assertStringContainsString( '<div class="card site-pwa-doc-intro">', $html );
		self::assertStringContainsString( 'Complete Plugin Documentation', $html );
		self::assertStringContainsString( 'github.com/rpgmem/site-pwa', $html );
		self::assertStringContainsString( 'GPLv3 or later', $html );
		self::assertLessThan( strpos( $html, 'id="site-pwa-doc-how-it-works"' ), strpos( $html, 'site-pwa-doc-intro' ) );

		unset( $_GET['tab'] );
		ob_start();
		SettingsPage::render();
		self::assertMatchesRegularExpression( '#data-site-pwa-only="documentation"\s+hidden>#', (string) ob_get_clean() );
	}
}
