<?php
/**
 * Documentation topic: How the app works.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'Site PWA turns this site into an app people install on their phone or computer. It is the site itself, opened from an icon on the home screen, in a window of its own, under the address /app/: there is no app store and nothing to update by hand.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'On Android, the browser offers to install it with one tap. On an iPhone, it is added in Safari through Share, then Add to Home Screen. A computer with Chrome or Edge installs it from the address bar. The install page explains the steps for the browser that opens it.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The app is for signed-in users. It has its own sign-in screen, which signs in through WordPress, so security plugins keep working; a site whose login carries a captcha or a second factor keeps WordPress\'s login instead. While the next screen loads, a thin bar runs along the top. The installed app has no reload button, so pulling a screen down from the top reloads it, unless the screen is in the middle of something or the app is locked. Without a connection it says so at the top of the screen and shows an offline page; when the site itself is down for maintenance, it shows its own \'temporarily unavailable\' page instead of the server\'s error. The screens themselves are never kept on the device, because they may carry personal data.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'A new version reaches an installed app without a reinstall: when the app comes back after half an hour away, it checks the site and reloads once if anything changed.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Under More → Preferences → Reading, each person chooses the text size on their own phone, in four steps up to 150 %, and the screens other plugins add grow with it. The same section has a Read aloud button switch, off by default: once on, a button in the header of a post or page reads its title and text with the phone\'s own voice, one paragraph at a time, marking the one being read, with Pause and Stop above the bottom bar. Nothing is sent to the site or anywhere else, and the button only appears when the phone has a voice in the site\'s language. Both choices stay on the phone.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Under More → Preferences → Permissions, a Vibration switch, on by default, lets each person stop the app and the screens other plugins add from vibrating their phone. It shows only on a phone that can vibrate, so not on an iPhone, and the choice stays on the phone.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'A screen that needs the phone\'s location first says why in the app\'s own words, and only then lets the phone ask. The Location switch in the same section, on by default, makes the app answer no to every screen without asking. The app keeps no position and sends none to the site; a screen that uses one says so itself.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The Motion sensors switch in the same section, on by default, does the same for the screens that read how the phone moves or tilts: off, they are told no without asking. On an iPhone the phone asks once for every screen.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The Microphone level switch does the same for the screens that measure how loud it is around the phone. They receive the level only: the app records nothing, keeps nothing and sends nothing, and the microphone stops as soon as the app goes out of sight.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The same section offers the contrast: Automatic follows the phone\'s own "Increase contrast" setting, High draws black on white, or white on black in the dark theme, with thicker borders and a marked focus, and Normal keeps the usual colours. The site\'s accent stays, darkened until it reads at 7:1. It stays on the phone too, and the pages shown without a connection or while the site is down follow it, with the text size and the appearance.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'On a phone that supports it, a long press on the installed app\'s icon offers shortcuts to the screens in the bottom bar that anyone signed in may open, then News; and the icon can show a count of what is waiting, which other plugins provide.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Each shortcut shows its screen\'s icon on the app\'s accent colour. The site draws these pictures itself, in the background, the first time it needs them; until they are ready, a shortcut shows the app\'s icon.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'On a computer, a shortcut, a link, a shared item or a file that opens the app uses the app\'s window when one is already open, the way a tapped notification does, instead of opening another.', 'site-pwa' ); ?></p>
