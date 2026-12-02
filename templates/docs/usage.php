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
<p><?php esc_html_e( 'With notifications on, Notifications sent and opened shows, for the last 7, 30 and 90 days and then per kind over 30 days, how many people\'s phones received a notice and how many tapped it. Only these totals are kept, per day, for 90 days: never who received or opened what. A tap is counted once, through an address the site signs into each notice, so it cannot be inflated by hand. The test notice is not counted.', 'site-pwa' ); ?></p>
