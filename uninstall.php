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
delete_option( 'site_pwa_invites' );
delete_option( 'site_pwa_vapid' );
// The sent and opened counts (#142).
delete_option( 'site_pwa_push_stats' );
// Who opened the installed app (#112): two user meta keys on every account.
delete_metadata( 'user', 0, 'site_pwa_seen_at', '', true );
delete_metadata( 'user', 0, 'site_pwa_seen_platform', '', true );
// Push subscriptions and each account's choice of kinds (#117).
delete_metadata( 'user', 0, 'site_pwa_push', '', true );
delete_metadata( 'user', 0, 'site_pwa_push_types', '', true );
// The notices kept for More → Notifications, and when it was last opened (#145).
delete_metadata( 'user', 0, 'site_pwa_inbox', '', true );
delete_metadata( 'user', 0, 'site_pwa_inbox_seen', '', true );
// The mark of a post already announced (#140).
delete_post_meta_by_key( '_site_pwa_announced' );
delete_site_transient( 'site_pwa_github_update' );
