<?php
/**
 * Documentation topic: Install.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'The site banner invites people to install the app from the site\'s own pages, on phones and tablets only and never inside the installed app. It can also be shown to visitors who are not signed in, who then sign in inside the app. Someone who closes it does not see it again on that device for 30 days.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The banner leads to the install page, which shows the right steps for the browser that opens it. The sentence on the banner and the one on the install page can be changed; empty uses the default text.', 'site-pwa' ); ?></p>
