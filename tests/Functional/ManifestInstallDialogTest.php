<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\App\Manifest;
use SitePwa\Settings;
use WP_UnitTestCase;

/**
 * What Chrome's richer install dialog reads from the manifest (#308): the
 * description, and the screenshots chosen in the Media Library.
 *
 * @covers \SitePwa\App\Manifest
 * @covers \SitePwa\Settings
 */
final class ManifestInstallDialogTest extends WP_UnitTestCase {

	/** @var list<string> */
	private array $files = array();

	protected function tearDown(): void {
		delete_option( Settings::OPTION );
		update_option( 'blogdescription', '' );
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		parent::tearDown();
	}

	/**
	 * An image in the Media Library.
	 *
	 * @param int    $width  Width.
	 * @param int    $height Height.
	 * @param string $type   png, jpg or gif.
	 */
	private function image( int $width, int $height, string $type = 'png' ): int {
		$image = imagecreatetruecolor( $width, $height );
		imagefill( $image, 0, 0, (int) imagecolorallocate( $image, 30, 90, 200 ) );
		$file = get_temp_dir() . 'site-pwa-shot-' . wp_generate_password( 6, false ) . '.' . $type;
		if ( 'png' === $type ) {
			imagepng( $image, $file );
		} elseif ( 'gif' === $type ) {
			imagegif( $image, $file );
		} else {
			imagejpeg( $image, $file );
		}
		$this->files[] = $file;
		return (int) self::factory()->attachment->create_upload_object( $file );
	}

	/**
	 * @param array<string, mixed> $values Settings beside the name.
	 */
	private function settings( array $values ): void {
		update_option( Settings::OPTION, $values + array( 'name' => 'Escola Viva' ) );
	}

	public function test_nothing_is_added_when_neither_is_set(): void {
		update_option( 'blogdescription', '' );

		$manifest = Manifest::data();

		self::assertArrayNotHasKey( 'description', $manifest );
		self::assertArrayNotHasKey( 'screenshots', $manifest );
	}

	public function test_the_description_is_the_setting_or_the_tagline(): void {
		update_option( 'blogdescription', 'Escola & comunidade' );
		self::assertSame( 'Escola & comunidade', Manifest::data()['description'], 'the tagline, as text rather than the escaped HTML WordPress stores' );

		$this->settings( array( 'description' => "  Certificados e agenda\nda escola  " ) );
		self::assertSame( 'Certificados e agenda da escola', Manifest::data()['description'], 'the setting wins, on one line' );

		$this->settings( array( 'description' => str_repeat( 'a', Settings::DESCRIPTION_MAX + 50 ) ) );
		self::assertSame( Settings::DESCRIPTION_MAX, mb_strlen( Manifest::description() ) );
	}

	public function test_screenshots_carry_their_size_type_form_factor_and_label_in_order(): void {
		$phone = $this->image( 540, 1170 );
		$wide  = $this->image( 1280, 800, 'jpg' );
		update_post_meta( $phone, '_wp_attachment_image_alt', 'The home screen' );
		wp_update_post(
			array(
				'ID'         => $wide,
				'post_title' => 'Booking on a computer',
			)
		);
		$this->settings( array( 'screenshots' => array( (string) $phone, (string) $wide ) ) );

		$shots = Manifest::data()['screenshots'];

		self::assertSame(
			array(
				array(
					'src'         => wp_get_attachment_image_src( $phone, 'full' )[0],
					'sizes'       => '540x1170',
					'type'        => 'image/png',
					'form_factor' => 'narrow',
					'label'       => 'The home screen',
				),
				array(
					'src'         => wp_get_attachment_image_src( $wide, 'full' )[0],
					'sizes'       => '1280x800',
					'type'        => 'image/jpeg',
					'form_factor' => 'wide',
					'label'       => 'Booking on a computer',
				),
			),
			$shots
		);
	}

	public function test_an_image_the_browser_would_not_show_is_left_out(): void {
		$good      = $this->image( 540, 1170 );
		$small     = $this->image( 200, 400 );
		$long      = $this->image( 400, 1200 );
		$gif       = $this->image( 540, 1170, 'gif' );
		$gone      = $this->image( 540, 1170 );
		$not_image = self::factory()->post->create();
		wp_delete_attachment( $gone, true );
		$this->settings( array( 'screenshots' => array( $small, $long, $gif, $gone, $not_image, $good ) ) );

		$shots = Manifest::screenshots();

		self::assertCount( 1, $shots );
		self::assertSame( '540x1170', $shots[0]['sizes'] );
	}

	public function test_an_image_served_from_another_site_is_left_out(): void {
		$id = $this->image( 540, 1170 );
		$this->settings( array( 'screenshots' => array( $id ) ) );
		$cdn = static fn( $url ) => str_replace( (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'cdn.example.net', (string) $url );
		add_filter( 'wp_get_attachment_url', $cdn );

		self::assertSame( array(), Manifest::screenshots() );

		remove_filter( 'wp_get_attachment_url', $cdn );
	}

	public function test_the_setting_keeps_positive_ids_once_up_to_the_maximum(): void {
		$clean = Settings::sanitize( array( 'screenshots' => array( '3', 3, '-4', 'x', 0, 9, 10, 11, 12, 13, 14, 15, 16, 17 ) ) );

		self::assertSame( array( 3, 9, 10, 11, 12, 13, 14, 15 ), $clean['screenshots'] );
		self::assertSame( array(), Settings::sanitize( array() )['screenshots'], 'nothing posted is none' );
	}

	public function test_the_bounds_are_chromes(): void {
		self::assertTrue( Manifest::fits( 320, 736 ) );
		self::assertFalse( Manifest::fits( 319, 700 ) );
		self::assertFalse( Manifest::fits( 320, 737 ), 'longer than 2.3 times the short side' );
		self::assertFalse( Manifest::fits( 3841, 2000 ) );
		self::assertTrue( Manifest::fits( 3840, 2160 ) );
	}
}
