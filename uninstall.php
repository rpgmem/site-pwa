<?php
/**
 * Removes everything the plugin stored.
 *
 * WordPress runs this file when the plugin is deleted from the Plugins screen.
 * Each option the plugin writes is deleted here, in the same change that
 * adds it.
 *
 * @package SitePwa
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'site_pwa_settings' );
delete_option( 'site_pwa_rewrite_revision' );
// The lean app (#192): what its loader reads, and the loader itself when it
// is Site PWA's (deactivation removes it already; this covers a deletion
// without one).
delete_option( 'site_pwa_lean' );
$site_pwa_loader = WPMU_PLUGIN_DIR . '/site-pwa-lean.php';
if ( is_file( $site_pwa_loader ) && str_contains( (string) file_get_contents( $site_pwa_loader ), 'site-pwa-lean-loader:' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file in mu-plugins.
	wp_delete_file( $site_pwa_loader );
}
delete_option( 'site_pwa_invites' );
delete_option( 'site_pwa_android_apps' );
delete_option( 'site_pwa_vapid' );
// The sent and opened counts (#142).
delete_option( 'site_pwa_push_stats' );
// The record of manual notices, the scheduled ones, and the capability that
// sends them where a role editor stored it on a role (#146).
delete_option( 'site_pwa_notices' );
wp_unschedule_hook( 'site_pwa_notice_send' );
foreach ( wp_roles()->role_objects as $site_pwa_role ) {
	$site_pwa_role->remove_cap( 'site_pwa_send_notices' );
}
// Who opened the installed app (#112): two user meta keys on every account.
delete_metadata( 'user', 0, 'site_pwa_seen_at', '', true );
delete_metadata( 'user', 0, 'site_pwa_seen_platform', '', true );
// Push sends waiting for their slot (a quiet night ends, a batch is split):
// each event carries its batch, so the hook is cleared with every argument
// (#364).
wp_unschedule_hook( 'site_pwa_push_send' );
// Push subscriptions and each account's choice of kinds (#117).
delete_metadata( 'user', 0, 'site_pwa_push', '', true );
delete_metadata( 'user', 0, 'site_pwa_push_types', '', true );
// The notices kept for More → Notifications, and when it was last opened (#145).
delete_metadata( 'user', 0, 'site_pwa_inbox', '', true );
delete_metadata( 'user', 0, 'site_pwa_inbox_seen', '', true );
// The night each account's urgent message was spent in quiet hours (#296).
delete_metadata( 'user', 0, 'site_pwa_urgent_night', '', true );
// The mark of a post already announced (#140).
delete_post_meta_by_key( '_site_pwa_announced' );
delete_site_transient( 'site_pwa_github_update' );
// The icon pictures the site drew: the background and the startup images
// (#164), and the shortcuts' pictures (#311).
wp_unschedule_hook( 'site_pwa_icon_build' );
$site_pwa_uploads = wp_upload_dir( null, false );
$site_pwa_folder  = trailingslashit( (string) $site_pwa_uploads['basedir'] ) . 'site-pwa';
if ( is_dir( $site_pwa_folder ) ) {
	foreach ( (array) glob( $site_pwa_folder . '/*' ) as $site_pwa_file ) {
		if ( is_string( $site_pwa_file ) ) {
			wp_delete_file( $site_pwa_file );
		}
	}
	rmdir( $site_pwa_folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the plugin's own uploads folder, emptied just above; WP_Filesystem may need credentials at uninstall.
}
