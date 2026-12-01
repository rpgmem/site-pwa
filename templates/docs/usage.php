<?php
/**
 * Documentation topic: App usage.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'App usage counts who opened the installed app in the last 7, 30 and 90 days, by kind of device, and lists those people with a CSV export. It counts openings, not installs: a phone never tells the site that the app was removed.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Per person, the site keeps only the date of the last opening and the kind of device. The figure for notifications counts the accounts that turned them on in at least one browser.', 'site-pwa' ); ?></p>
