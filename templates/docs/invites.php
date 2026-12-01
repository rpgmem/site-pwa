<?php
/**
 * Documentation topic: Invite links.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'An invite link adds people to the test without picking each account. It never lets anyone in by itself: the person opens the link, signs in with their own account, and that account becomes a tester.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Each link has a label, an expiry of 1, 7 or 30 days and a number of uses. Expiry and the use limit only stop new people joining; whoever already joined stays a tester until the link is revoked. Revoking ends the access the link gave.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Invite links work only while the app is for testers only, and only while they are allowed under General.', 'site-pwa' ); ?></p>
