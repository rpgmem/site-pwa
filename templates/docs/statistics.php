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
<p><?php esc_html_e( 'The app does not load the site\'s analytics plugin, so its screens are not counted by it. On the General tab, the Statistics card counts them in Google Analytics instead: turn on "Count the app\'s screens in Google Analytics" and paste the Measurement ID of the site\'s GA4 web stream (it starts with G-). The app\'s screens then appear in the same property as the site, under their /app/ addresses.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Each person decides on their own device. On Preferences, under Privacy, the "Share usage statistics" switch is off until they turn it on: until then Google receives visits without cookies, which it models into its reports; with it on, Google Analytics cookies are used. The account, name and e-mail are never sent, only the screen\'s address, and advertising features stay off whatever the switch says.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Only the app\'s screens load Google Analytics from here. The site\'s own pages keep the analytics plugin they already use.', 'site-pwa' ); ?></p>
