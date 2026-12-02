<?php
/**
 * Documentation topic: Notifications.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'Notifications reach the installed app even when it is closed. They are off until switched on here. Then each person turns them on under More → Preferences, on each device, and chooses which kinds to receive. Emails keep being sent either way.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Other plugins send them; Site PWA delivers them through the browser\'s own push service, encrypting each one on this site, with no outside service. A notification shows on a locked screen, so it only says where to look.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'On an iPhone, notifications need the app installed on the home screen. Send me a test sends one to your own devices, to check that they arrive.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'In the app, More → Preferences shows one Notifications section: On this device first, where each person turns notifications on, sends a test and picks the kinds, then the blocks other plugins add to it, such as their e-mail options.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The home screen invites each person to turn them on: in the installed app only, from its third opening, and only while the browser has not been asked yet. Turn on does what Preferences does; Not now keeps the invite away for 30 days. What it counts stays on the phone.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'More → Notifications lists the last 30 notices sent to each person, newest first, with the ones that arrived since the last visit marked new and their count on More. A notice is kept when it is sent, even to someone without notifications on any device, so nothing cleared from a phone is lost. The test notice is not kept.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'New posts: a post in a ticked category sends a notification the first time it is published, with its title and its featured image, and opens inside the app. Updating a post sends nothing again, and a post with a password is never announced. In the app it is the News kind, which each person can turn off.', 'site-pwa' ); ?></p>
