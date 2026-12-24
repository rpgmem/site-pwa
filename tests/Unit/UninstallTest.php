<?php

declare(strict_types=1);

namespace SitePwa\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Everything the plugin stores is deleted on uninstall. The scan reads the
 * option names the code passes to update_option()/add_option(), and fails on
 * one this test does not know or uninstall.php does not delete.
 *
 * @coversNothing
 */
final class UninstallTest extends TestCase {

	/**
	 * The option each write expression names. The settings option is written
	 * by options.php through register_setting(), which the scan cannot see,
	 * so it is listed here directly.
	 */
	private const KNOWN = array(
		'Settings::OPTION'        => \SitePwa\Settings::OPTION,
		'self::REVISION_OPTION'   => \SitePwa\App\Routes::REVISION_OPTION,
		'self::STATE_OPTION'      => \SitePwa\App\Lean::STATE_OPTION,
		'self::OPTION'            => array( \SitePwa\App\Invites::OPTION, \SitePwa\Push\Keys::OPTION, \SitePwa\Push\Stats::OPTION, \SitePwa\Push\Notices::OPTION ),
	);

	public function test_every_known_option_is_deleted(): void {
		$uninstall = (string) file_get_contents( __DIR__ . '/../../uninstall.php' );
		foreach ( self::KNOWN as $options ) {
			foreach ( (array) $options as $option ) {
				self::assertStringContainsString( "delete_option( '{$option}' )", $uninstall, "uninstall.php does not delete {$option}." );
			}
		}
	}

	public function test_the_app_usage_meta_is_deleted_from_every_account(): void {
		$uninstall = (string) file_get_contents( __DIR__ . '/../../uninstall.php' );
		foreach ( array( \SitePwa\App\Usage::META_AT, \SitePwa\App\Usage::META_PLATFORM, \SitePwa\Push\Subscriptions::META, \SitePwa\Push\Types::META, \SitePwa\Push\Inbox::META, \SitePwa\Push\Inbox::SEEN, \SitePwa\Push\Quiet::META ) as $key ) {
			self::assertStringContainsString( "delete_metadata( 'user', 0, '{$key}', '', true )", $uninstall );
		}
	}

	public function test_the_update_cache_is_deleted(): void {
		$uninstall = (string) file_get_contents( __DIR__ . '/../../uninstall.php' );
		self::assertStringContainsString( "delete_site_transient( '" . \SitePwa\Update\GithubUpdater::CACHE_KEY . "' )", $uninstall );
	}

	public function test_every_scheduled_event_is_cleared(): void {
		$hooks = array();
		$it    = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( 'php' === $file->getExtension() ) {
				preg_match_all( "/\\bconst\\s+CRON\\s*=\\s*'([a-z_]+)'/", (string) file_get_contents( $file->getPathname() ), $found );
				$hooks = array_merge( $hooks, $found[1] );
			}
		}
		self::assertGreaterThanOrEqual( 3, count( $hooks ), 'The scan found fewer event hooks than the plugin declares.' );

		$uninstall = (string) file_get_contents( dirname( __DIR__, 2 ) . '/uninstall.php' );
		foreach ( $hooks as $hook ) {
			// wp_unschedule_hook() clears every instance, whatever its
			// arguments; wp_clear_scheduled_hook() only those with none.
			self::assertStringContainsString( "wp_unschedule_hook( '{$hook}' )", $uninstall, "{$hook} is scheduled and never cleared on uninstall." );
		}
	}

	public function test_no_option_is_written_outside_the_known_list(): void {
		$found = 0;
		$it    = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( __DIR__ . '/../../src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			++$found;
			$code = (string) file_get_contents( $file->getPathname() );
			preg_match_all( '/\b(?:update_option|add_option)\s*\(\s*([^,)]+)/', $code, $writes );
			foreach ( $writes[1] as $option ) {
				self::assertArrayHasKey( trim( $option ), self::KNOWN, $file->getPathname() . " writes {$option}; list it here and in uninstall.php." );
			}
		}
		self::assertGreaterThan( 0, $found );
	}
}
