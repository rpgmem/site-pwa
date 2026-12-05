<?php
/**
 * Documentation topic: Statistics.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'On the General tab, the Statistics card counts the app\'s screens in Google Analytics: turn on "Count the app\'s screens in Google Analytics" and paste the Measurement ID of the site\'s GA4 web stream (it starts with G-). The app\'s screens appear in the same property as the site under their /app/ addresses; a post read in the app is counted under its normal address, so the site and the app add up on one row, and every page view from the app carries the parameter surface = app. To filter by it, or by app_display_mode (installed app or browser), register both once as event-scoped custom dimensions in Google Analytics → Admin → Custom definitions.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Each person decides on their own device, on Preferences, under Privacy, with "Share usage statistics". A device that says no loads nothing from Google, not even the script. "Share usage statistics by default" decides what happens before a person chooses: off, only the devices that turned it on are counted, so the reports show fewer visits than there were; on, every device is counted until its owner turns it off. The account, name and e-mail are never sent, and advertising features stay off.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Nothing is counted twice. While Statistics is on, the app takes the site\'s own Google tag (Site Kit or another analytics plugin, gtag.js or Tag Manager) off its screens, including the posts read in the app, which load every plugin; and the app\'s script does not configure a property another tag already configured on the page. The site\'s own pages keep their analytics plugin as before. With Statistics off, the app changes nothing.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The choice is kept in a cookie named site_pwa_stats, which the server reads to decide whether to load the script; the app\'s pages must not be cached, as the Hosting topic already requires.', 'site-pwa' ); ?></p>
