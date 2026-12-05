<?php
/**
 * Documentation topic: Privacy.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'Site PWA stores, per account: the testers list, the date of the last opening of the installed app with the kind of device, and, for notifications, each device\'s push address, the kinds chosen and the last 30 notices sent, with when the list was last opened. Nothing typed into the app is sent to anyone else.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'These records join WordPress\'s personal data export and erasure, under Tools, and a paragraph for the privacy policy is suggested under Settings → Privacy. They go when the account is deleted, and deleting the plugin removes everything it stored.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'With Statistics on, the app\'s screens load Google Analytics: the screen\'s address, without the account, is sent to Google, with cookies only on a device whose owner turned on "Share usage statistics" on Preferences. The suggested privacy policy says so while it is on.', 'site-pwa' ); ?></p>
