<?php

declare(strict_types=1);

namespace SitePwa\Tests\Functional;

use SitePwa\Admin\Theme;
use WP_UnitTestCase;

/**
 * The settings screen follows Free Form Certificate's Dark Mode while that
 * plugin is active, and stays light without it (#124).
 *
 * @covers \SitePwa\Admin\Theme
 */
final class AdminThemeTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		// Free Form Certificate's presence is a filter here, so both cases run in one process.
		remove_all_filters( 'site_pwa_ffc_active' );
		add_filter( 'site_pwa_ffc_active', '__return_false' );
	}

	protected function tearDown(): void {
		wp_dequeue_script( Theme::HANDLE );
		wp_deregister_script( Theme::HANDLE );
		remove_filter( 'script_loader_tag', array( Theme::class, 'tag' ), 10 );
		parent::tearDown();
	}

	public function test_without_free_form_certificate_the_screen_stays_light(): void {
		update_option( 'ffc_settings', array( 'dark_mode' => 'on' ) );
		self::assertSame( 'off', Theme::mode() );
		Theme::enqueue();
		self::assertFalse( wp_script_is( Theme::HANDLE, 'enqueued' ) );
	}

	public function test_the_tag_carries_the_mode_on_its_own_handle_only(): void {
		$other = '<script src="x.js" id="other-js"></script>';
		self::assertSame( $other, Theme::tag( $other, 'other' ) );
		self::assertSame(
			'<script data-mode="off" src="x.js" id="site-pwa-admin-dark-js"></script>',
			Theme::tag( '<script src="x.js" id="site-pwa-admin-dark-js"></script>', Theme::HANDLE )
		);
	}

	public function test_with_free_form_certificate_its_mode_is_followed(): void {
		add_filter( 'site_pwa_ffc_active', '__return_true', 20 );
		foreach ( array( 'on', 'auto', 'off' ) as $mode ) {
			update_option( 'ffc_settings', array( 'dark_mode' => $mode ) );
			self::assertSame( $mode, Theme::mode() );
		}
		update_option( 'ffc_settings', array( 'dark_mode' => 'purple' ) );
		self::assertSame( 'off', Theme::mode(), 'an unknown value is off' );
		update_option( 'ffc_settings', 'broken' );
		self::assertSame( 'off', Theme::mode() );

		update_option( 'ffc_settings', array( 'dark_mode' => 'auto' ) );
		Theme::enqueue();
		self::assertTrue( wp_script_is( Theme::HANDLE, 'enqueued' ) );
		self::assertStringContainsString( 'data-mode="auto"', Theme::tag( '<script src="x.js"></script>', Theme::HANDLE ) );
	}
}
