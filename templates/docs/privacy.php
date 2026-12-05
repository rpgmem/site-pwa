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
<p><?php esc_html_e( 'With Statistics on, the app\'s screens load Google Analytics on the devices that share usage statistics: the screen\'s address, without the account, is sent to Google. A device that does not share them loads nothing from Google. The choice is kept in the site_pwa_stats cookie, and the suggested privacy policy says all this while Statistics is on.', 'site-pwa' ); ?></p>
