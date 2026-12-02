<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\Diagnostics;
use SitePwa\App\AppIcon;
use SitePwa\App\IconGround;
use SitePwa\App\Manifest;
use SitePwa\Plugin;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * The icon's background and the iOS startup images (#164): drawn by the
 * site with GD, named by a hash of the icon and the colours, rebuilt on a
 * change and pruned of the old set.
 *
 * @covers \SitePwa\App\IconGround
 * @covers \SitePwa\App\AppIcon
 * @covers \SitePwa\App\Manifest
 * @covers \SitePwa\Settings
 * @covers \SitePwa\Admin\Diagnostics
 */
final class IconGroundTest extends WP_UnitTestCase {

	protected function tearDown(): void {
		foreach ( (array) glob( IconGround::folder()['path'] . '/*' ) as $file ) {
			if ( is_string( $file ) ) {
				unlink( $file );
			}
		}
		delete_option( Settings::OPTION );
		delete_option( 'site_icon' );
		wp_unschedule_hook( IconGround::CRON );
		parent::tearDown();
	}

	/**
	 * @param array<string, mixed> $settings More settings.
	 */
	private function settings( array $settings = array() ): void {
		update_option( Settings::OPTION, array_merge( array( 'access' => 'everyone' ), $settings ) );
	}

	/**
	 * A site icon made from a transparent PNG.
	 */
	private function siteIcon(): int {
		$file = get_temp_dir() . 'site-pwa-icon-' . wp_rand() . '.png';
		$img  = imagecreatetruecolor( 512, 512 );
		imagesavealpha( $img, true );
		imagefill( $img, 0, 0, (int) imagecolorallocatealpha( $img, 0, 0, 0, 127 ) );
		imagefilledellipse( $img, 256, 256, 400, 400, (int) imagecolorallocate( $img, 0, 0, 255 ) );
		imagepng( $img, $file );
		$id = self::factory()->attachment->create_upload_object( $file );
		update_option( 'site_icon', $id );
		return $id;
	}

	/**
	 * The picture at an address in the uploads folder.
	 *
	 * @param string $url The address.
	 * @return \GdImage
	 */
	private function picture( string $url ): \GdImage {
		$path = IconGround::folder()['path'] . '/' . basename( $url );
		self::assertFileExists( $path );
		$img = imagecreatefrompng( $path );
		self::assertInstanceOf( \GdImage::class, $img );
		return $img;
	}

	/**
	 * @return array{0: int, 1: int, 2: int}
	 */
	private function rgb( \GdImage $img, int $x, int $y ): array {
		$c = imagecolorsforindex( $img, (int) imagecolorat( $img, $x, $y ) );
		return array( $c['red'], $c['green'], $c['blue'] );
	}

	public function test_the_plugins_icon_gets_startup_images_and_no_ground(): void {
		$this->settings( array( 'icon_ground_on' => '1', 'icon_ground' => '#ff0000', 'background_color' => '#112233' ) );
		self::assertTrue( IconGround::available() );
		self::assertTrue( IconGround::refresh() );

		self::assertNull( IconGround::maskable(), 'the plugin\'s icon is already shaped for a launcher' );
		self::assertNull( IconGround::touch() );
		self::assertSame( AppIcon::plugin(), Manifest::icons() );

		$startup = IconGround::startup();
		self::assertCount( count( IconGround::DEVICES ), $startup );
		self::assertSame( '(device-width: 440px) and (device-height: 956px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)', $startup[0]['media'] );
		self::assertStringEndsWith( '-1320x2868.png', $startup[0]['href'] );
		$img = $this->picture( $startup[0]['href'] );
		self::assertSame( array( 1320, 2868 ), array( imagesx( $img ), imagesy( $img ) ) );
		self::assertSame( array( 0x11, 0x22, 0x33 ), $this->rgb( $img, 5, 5 ), 'the splash background colour' );
		self::assertSame( count( IconGround::DEVICES ), substr_count( IconGround::startupTags(), '<link rel="apple-touch-startup-image"' ) );
	}

	public function test_a_site_icon_on_a_ground_becomes_the_maskable_and_the_touch_icon(): void {
		$this->siteIcon();
		$this->settings( array( 'icon_source' => AppIcon::SITE, 'icon_ground_on' => '1', 'icon_ground' => '#FF0000', 'icon_maskable' => '1' ) );
		self::assertSame( '#ff0000', Settings::get()['icon_ground'] );
		self::assertTrue( IconGround::refresh() );

		$maskable = IconGround::maskable();
		self::assertIsString( $maskable );
		$icons = Manifest::icons();
		self::assertCount( 3, $icons, 'the generated maskable replaces the safe-margin copy' );
		self::assertSame( array( 'src' => $maskable, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable' ), $icons[2] );
		self::assertSame( IconGround::touch(), Manifest::touchIcon() );

		$img = $this->picture( $maskable );
		self::assertSame( 512, imagesx( $img ) );
		self::assertSame( array( 255, 0, 0 ), $this->rgb( $img, 2, 2 ), 'the ground fills the corners' );
		self::assertSame( array( 0, 0, 255 ), $this->rgb( $img, 256, 256 ), 'the icon sits at the centre' );
		self::assertSame( array( 255, 0, 0 ), $this->rgb( $img, 256, 60 ), 'inside the safe zone: the drawing takes 60%' );

		$touch = $this->picture( (string) IconGround::touch() );
		self::assertSame( 180, imagesx( $touch ) );
		self::assertSame( array( 255, 0, 0 ), $this->rgb( $touch, 1, 1 ) );
	}

	public function test_a_change_draws_a_new_set_and_deletes_the_old_one(): void {
		$this->siteIcon();
		$this->settings( array( 'icon_source' => AppIcon::SITE, 'icon_ground_on' => '1', 'icon_ground' => '#ff0000' ) );
		IconGround::refresh();
		$old = (string) IconGround::maskable();

		$this->settings( array( 'icon_source' => AppIcon::SITE, 'icon_ground_on' => '1', 'icon_ground' => '#00ff00' ) );
		self::assertNull( IconGround::maskable(), 'the new set is not drawn yet' );
		self::assertNotFalse( wp_next_scheduled( IconGround::CRON ), 'saving the settings scheduled it' );
		do_action( IconGround::CRON );
		$new = (string) IconGround::maskable();
		self::assertNotSame( $old, $new );
		self::assertFileDoesNotExist( IconGround::folder()['path'] . '/' . basename( $old ) );
		$files = (array) glob( IconGround::folder()['path'] . '/*' );
		self::assertCount( count( IconGround::DEVICES ) + 3, $files, 'one set: icon, touch, startup images and the marker' );

		$this->settings( array( 'icon_source' => AppIcon::SITE, 'icon_ground_on' => '0', 'icon_ground' => '#00ff00' ) );
		self::assertSame( '', Settings::get()['icon_ground'] );
		self::assertNull( IconGround::maskable() );
		self::assertNull( IconGround::touch() );
		self::assertSame( array( 'any', 'any' ), array_column( Manifest::icons(), 'purpose' ), 'without a ground the icons are the plain ones' );
	}

	public function test_a_missing_set_is_scheduled_not_drawn_during_a_page(): void {
		$this->settings();
		foreach ( (array) glob( IconGround::folder()['path'] . '/*' ) as $file ) {
			unlink( (string) $file );
		}
		self::assertSame( array(), IconGround::startup() );
		self::assertSame( '', IconGround::startupTags() );
		self::assertNotFalse( wp_next_scheduled( IconGround::CRON ) );

		do_action( IconGround::CRON );
		self::assertCount( count( IconGround::DEVICES ), IconGround::startup() );
	}

	public function test_the_ground_setting_reads_the_form_and_the_stored_shape(): void {
		self::assertSame( '', Settings::sanitize( array() )['icon_ground'] );
		self::assertSame( '#ffffff', Settings::sanitize( array( 'icon_ground_on' => '1', 'icon_ground' => 'red' ) )['icon_ground'] );
		self::assertSame( '', Settings::sanitize( array( 'icon_ground_on' => '0', 'icon_ground' => '#123456' ) )['icon_ground'] );
		self::assertSame( '#123456', Settings::sanitize( array( 'icon_ground' => '#123456' ) )['icon_ground'], 'a write of the stored shape keeps it' );
		self::assertSame( '', Settings::sanitize( array( 'icon_ground' => 'nope' ) )['icon_ground'] );
	}

	public function test_diagnostics_says_when_gd_is_missing(): void {
		self::assertSame( Diagnostics::PASS, Diagnostics::images( true )['status'] );
		$missing = Diagnostics::images( false );
		self::assertSame( Diagnostics::WARNING, $missing['status'] );
		self::assertStringContainsString( 'GD', $missing['detail'] );
		self::assertContains( 'images', array_column( Diagnostics::checks(), 'id' ) );
	}

	public function test_the_settings_screen_draws_a_missing_set(): void {
		$this->settings();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::assertSame( array(), IconGround::startup() );
		ob_start();
		\SitePwa\Admin\SettingsPage::render();
		ob_end_clean();
		self::assertCount( count( IconGround::DEVICES ), IconGround::startup() );
	}

	public function test_the_heads_print_the_startup_images(): void {
		$this->settings();
		IconGround::refresh();
		self::assertNotSame( '', IconGround::startupTags() );
		self::assertStringContainsString( 'IconGround::startupTags()', (string) file_get_contents( Plugin::dir() . 'templates/head.php' ) );
		self::assertStringContainsString( 'IconGround::startupTags()', (string) file_get_contents( Plugin::dir() . 'src/app/frame.php' ) );
	}
}
