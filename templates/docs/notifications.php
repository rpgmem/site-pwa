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
<p><?php esc_html_e( 'In the app, More → Preferences shows one Notifications section: App notifications first, where each person turns notifications on for this device, sends a test and picks the kinds; then Notifications from screens, on by default, which lets a screen open in the background, such as an operator\'s queue, show a notification (the browser asks for permission the first time, and the switch shows only where the browser can show one); then the blocks other plugins add, such as their e-mail options.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The home screen invites each person to turn them on: in the installed app only, from its third opening, and only while the browser has not been asked yet. Turn on does what Preferences does; Not now keeps the invite away for 30 days. What it counts stays on the phone.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'More → Notifications lists the last 30 notices sent to each person, newest first, with the ones that arrived since the last visit marked new and their count on More. A notice is kept when it is sent, even to someone without notifications on any device, so nothing cleared from a phone is lost. The test notice is not kept.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'New posts: a post in a ticked category sends a notification the first time it is published, with its title and its featured image, and opens inside the app. Updating a post sends nothing again, and a post with a password is never announced. In the app it is the News kind, which each person can turn off.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Tools → App notice sends a notice by hand, such as a closure: a title, a short text and, optionally, a page on this site that a tap opens. It goes to everyone who uses the app, to one role, or to the testers while the app is for testers only, now or at a chosen time. A scheduled notice can be cancelled until it goes out.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'When another plugin offers groups of its own, such as Free Form Certificate\'s audiences, the form also lists them under "Only these groups": with groups chosen, the notice reaches only the people in "Send to" who are also in at least one of them. "People it reaches now" counts them as the choices change, before each person\'s own choice of notices. The record keeps the groups\' names and the count, never who received it.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Each plugin\'s groups are a picker of two columns: Available, with a filter, and Selected. Click groups to mark them and move them with the arrows, or double-click one. A group under another moves with it, and the plugin may show each group\'s colour and how many people it holds.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Quiet hours hold notifications at night, from 22:00 to 07:00 in the site\'s time zone unless the times are changed: whatever is sent in those hours waits until they end, and one that has lost its worth by then, such as a call to a desk, is dropped. Each person still receives one urgent notification a night; a second one waits with the rest. The test notice is never held.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Administrators may send notices, and any role given the site_pwa_send_notices capability. Notices a day sets how many may go out on one day, scheduled ones included. The screen lists the last 50 notices with who sent them and to how many people, never who those people are. In the app it is the Notices kind, which each person can turn off, and every notice stays in More → Notifications.', 'site-pwa' ); ?></p>
