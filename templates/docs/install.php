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
<p><?php esc_html_e( 'On a computer, Chrome and Edge 158 or later show the install page\'s button at once and install from it directly. Every other browser keeps the button it offers itself, or the steps for its system.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'A link opened inside another app, such as Instagram or Facebook, opens in that app\'s own browser, which cannot install apps. The install page then asks to open the address in the device\'s browser, and offers to copy it. On Android, only Chrome and, on a Samsung device, Samsung Internet install the site as an app; Opera, Firefox and Edge there only add a shortcut that opens the site inside them, so the page tells their users to open the address in Chrome.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Install dialog, on the same tab, fills the larger dialog Chrome shows on Android before installing. Description is a sentence or two on what the app is for; empty uses the site\'s tagline. Screenshots are up to eight PNG, JPEG or WebP images of the app from the Media Library, shown in the order chosen: a taller image as a phone screen, a wider one as a computer\'s. An image Chrome would not show is left out of the manifest: one whose sides are under 320 or over 3840 px, whose long side is more than 2.3 times the short one, or that is stored on another site. Each image\'s alternative text, or its title, describes it to a screen reader. Without either, the dialog shows the name and the icon alone. A phone that already installed the app picks up a change when its browser next refreshes the installed app.', 'site-pwa' ); ?></p>
