<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\App\IconGround;
use SitePwa\App\Icons;
use SitePwa\App\Manifest;
use SitePwa\App\Screens;
use SitePwa\App\ShortcutIcons;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * The shortcuts' own pictures (#311): each screen's icon drawn on the
 * accent at 96 px, once per hash, pruned when no shortcut uses it, and
 * left out of the manifest until it is on disk.
 *
 * @covers \SitePwa\App\ShortcutIcons
 * @covers \SitePwa\App\IconRaster
 * @covers \SitePwa\App\PathReader
 * @covers \SitePwa\App\Manifest
 * @covers \SitePwa\App\IconGround
 */
final class ShortcutIconsTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		// Any test that renders the settings screen draws the pictures; start
		// from none.
		foreach ( (array) glob( IconGround::folder()['path'] . '/' . ShortcutIcons::PREFIX . '*' ) as $file ) {
			unlink( (string) $file );
		}
		update_option( Settings::OPTION, array( 'access' => 'everyone', 'theme_color' => '#1d4ed8' ) );
		Screens::reset();
		add_action(
			Screens::ACTION,
			static function ( Screens $screens ): void {
				$render = static fn(): string => '<p>x</p>';
				$screens->add( 'calls', array( 'label' => 'Calls', 'place' => 'nav', 'position' => 1, 'icon' => 'phone', 'render' => $render ) );
				$screens->add( 'forms', array( 'label' => 'Forms', 'place' => 'nav', 'position' => 2, 'icon' => 'phone', 'render' => $render ) );
				$screens->add( 'staff', array( 'label' => 'Staff', 'place' => 'nav', 'capability' => 'edit_posts', 'icon' => 'lock', 'render' => $render ) );
			}
		);
	}

	protected function tearDown(): void {
		foreach ( (array) glob( IconGround::folder()['path'] . '/*' ) as $file ) {
			if ( is_string( $file ) ) {
				unlink( $file );
			}
		}
		remove_all_actions( Screens::ACTION );
		Screens::reset();
		delete_option( Settings::OPTION );
		wp_unschedule_hook( IconGround::CRON );
		parent::tearDown();
	}

	/**
	 * The shortcut pictures on disk, by name.
	 *
	 * @return list<string>
	 */
	private function files(): array {
		return array_map( 'basename', (array) glob( IconGround::folder()['path'] . '/' . ShortcutIcons::PREFIX . '*' ) );
	}

	public function test_a_shortcut_goes_without_a_picture_until_it_is_drawn(): void {
		foreach ( Manifest::shortcuts() as $shortcut ) {
			self::assertArrayNotHasKey( 'icons', $shortcut );
		}
		self::assertNotFalse( wp_next_scheduled( IconGround::CRON ), 'the build is scheduled, not run while the manifest is served' );
		self::assertSame( array(), $this->files() );
	}

	public function test_each_shortcut_carries_its_screens_icon_once_drawn(): void {
		self::assertSame( array( 'phone', 'news' ), Manifest::shortcutIcons(), 'one picture for a shared icon; a screen only staff open is no shortcut' );
		self::assertSame( 2, ShortcutIcons::refresh() );
		self::assertSame( 0, ShortcutIcons::refresh(), 'drawn once per hash' );

		$shortcuts = Manifest::data()['shortcuts'];
		self::assertSame( array( 'Calls', 'Forms', 'News' ), array_column( $shortcuts, 'name' ) );
		self::assertSame( $shortcuts[0]['icons'], $shortcuts[1]['icons'] );
		foreach ( $shortcuts as $shortcut ) {
			self::assertCount( 1, $shortcut['icons'] );
			self::assertSame( '96x96', $shortcut['icons'][0]['sizes'] );
			self::assertSame( 'image/png', $shortcut['icons'][0]['type'] );
			self::assertStringStartsWith( IconGround::folder()['url'] . '/' . ShortcutIcons::PREFIX, $shortcut['icons'][0]['src'] );
			$size = getimagesize( IconGround::folder()['path'] . '/' . basename( $shortcut['icons'][0]['src'] ) );
			self::assertIsArray( $size );
			self::assertSame( array( 96, 96, IMAGETYPE_PNG ), array( $size[0], $size[1], $size[2] ) );
		}
		self::assertNotSame( $shortcuts[0]['icons'][0]['src'], $shortcuts[2]['icons'][0]['src'] );

		$img = imagecreatefrompng( IconGround::folder()['path'] . '/' . basename( $shortcuts[2]['icons'][0]['src'] ) );
		self::assertInstanceOf( \GdImage::class, $img );
		$corner = imagecolorsforindex( $img, (int) imagecolorat( $img, 0, 0 ) );
		self::assertSame( array( 0x1d, 0x4e, 0xd8 ), array( $corner['red'], $corner['green'], $corner['blue'] ), 'on the accent' );
	}

	public function test_a_new_accent_draws_new_pictures_and_prunes_the_old(): void {
		ShortcutIcons::refresh();
		$before = $this->files();
		self::assertCount( 2, $before );

		update_option( Settings::OPTION, array( 'access' => 'everyone', 'theme_color' => '#fde047' ) );
		self::assertSame( array( 'glyph' => '#000000', 'ground' => '#fde047' ), ShortcutIcons::colors(), 'black on a light accent' );
		foreach ( Manifest::shortcuts() as $shortcut ) {
			self::assertArrayNotHasKey( 'icons', $shortcut, 'the old pictures are not offered for the new accent' );
		}
		self::assertSame( 2, ShortcutIcons::refresh() );
		$after = $this->files();
		self::assertCount( 2, $after );
		self::assertSame( array(), array_intersect( $before, $after ), 'the old pictures are pruned' );
	}

	public function test_icon_ground_leaves_them_and_the_cron_draws_them(): void {
		ShortcutIcons::refresh();
		file_put_contents( IconGround::folder()['path'] . '/icon-000000000000.png', 'x' );
		IconGround::refresh();
		self::assertCount( 2, $this->files(), 'the icon set\'s pruning keeps the shortcuts\' pictures' );
		self::assertFileDoesNotExist( IconGround::folder()['path'] . '/icon-000000000000.png' );

		foreach ( $this->files() as $file ) {
			unlink( IconGround::folder()['path'] . '/' . $file );
		}
		do_action( IconGround::CRON );
		self::assertCount( 2, $this->files(), 'the cron event draws them' );
	}

	public function test_an_unknown_icon_has_no_file(): void {
		self::assertNull( ShortcutIcons::file( 'no-such-icon' ) );
		self::assertNull( ShortcutIcons::url( 'no-such-icon' ) );
		self::assertSame( ShortcutIcons::file( 'phone' ), ShortcutIcons::file( (string) Icons::name( 'phone' ) ) );
		self::assertMatchesRegularExpression( '/^shortcut-[0-9a-f]{12}\.png$/', (string) ShortcutIcons::file( 'phone' ) );
	}
}
