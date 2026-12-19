<?php
/**
 * Documentation topic: For developers.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'Another plugin adds screens to the app through the site_pwa_register_screens action, feeds the home screen through site_pwa_home, and sends notifications through the site_pwa_push action, with up to two buttons that each open a place on this site, declaring their kinds with the site_pwa_push_types filter, and puts a count on the installed app\'s icon through site_pwa_badge. Each is an action or a filter, so the plugin needs no check that Site PWA is active.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The helpers that reach the phone share one contract on window.SitePwa: api names its version, supports( name ) says beforehand whether the app offers a helper and the browser can do it, and every helper that waits answers { ok, value } or { ok: false, error }, the error one of unsupported, denied, cancelled or failed.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'In the browser, a screen can keep the phone\'s screen on while it shows something read from a distance, with window.SitePwa.keepAwake( name, true ), and let go with false; the app asks for it again each time the page is shown.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'window.SitePwa.vibrate( pattern ) vibrates the phone with a number or a list of milliseconds, unless the person turned Vibration off under More → Preferences, and does nothing on an iPhone, which cannot.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'window.SitePwa.notify( { title, body, tag, url } ) shows a notification from a screen open in the background, asking the browser\'s permission the first time, unless the person turned Notifications from screens off under More → Preferences.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'window.SitePwa.scan() opens the app\'s camera dialog and answers the text of the first code it reads; it uses the browser\'s own reader where there is one, and on an iPhone a QR decoder shipped with the plugin.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'window.SitePwa.qrReader() hands a screen that draws its own camera the decoder alone: detect( source ) reads one frame of a video, an image or a canvas and answers the code it holds, or nothing, with the browser\'s reader or the plugin\'s QR decoder.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'A plugin\'s own page outside the app gets the same helpers with do_action( \'site_pwa_device\' ) before its footer, whether or not the app is switched on; the site_pwa_device_api filter answers the contract\'s version, 0 without this plugin, and site_pwa_device_assets the addresses the helpers load, for a page that works offline.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'window.SitePwa.locate( { reason } ) answers the phone\'s position after the app explains why, in its own dialog, while the browser has yet to ask; it answers denied without asking when the person turned Location off under More → Preferences, and the app sends the position nowhere.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'window.SitePwa.motion( listener, { orientation } ) hands the phone\'s motion, or its tilt, to the screen until it calls stop(); on an iPhone, call it from a tap, and the app asks the phone once for every plugin. It answers denied without asking when the person turned Motion sensors off under More → Preferences.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'window.SitePwa.audioLevel( listener ) hands the screen how loud it is around the phone, never the sound itself, and stops the microphone when the screen calls stop(), when the app goes out of sight and when the page is left. It answers denied without asking when the person turned Microphone level off under More → Preferences.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'window.SitePwa.pickFile( { accept, maxBytes } ) lets the person choose a file and hands it to the screen, after checking its kind and size with the app\'s own notices; the app uploads nothing, and the lock does not ask again on the way back from the picker.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'window.SitePwa.kiosk( { orientation } ) hands the display to one screen: fullscreen where the browser offers it, the orientation locked where it can be, the screen kept lit and the app\'s header and navigation hidden, until the person leaves fullscreen or the screen calls exit().', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'window.SitePwa.store( namespace ) gives a plugin a place on the phone for its own data, for the signed-in account only: the app removes what another account left on each load, and everything on sign-out.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'A plugin puts the installed app in the phone\'s share sheet by naming one of its screens through the site_pwa_share_target filter; that screen opens with the shared title, text and link in its address, after the sign-in when needed.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'A plugin makes the installed app open a kind of link (web+ followed by a name, mailto: or tel:) through the site_pwa_protocol_handlers filter, and a kind of file through site_pwa_file_handlers; the screen it names opens with the link in its address, or reads the files in the browser with SitePwa.openedFiles().', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'window.SitePwa.installed() says whether the page runs as the installed app rather than in a browser tab.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'A screen shares a link with window.SitePwa.share( { title, url } ), which opens the phone\'s share sheet or, where the browser has none, copies the link and says so, and copies a text with window.SitePwa.copy( text ), which shows the app\'s Copied notice.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The site_pwa_ffc_active filter decides whether Free Form Certificate counts as active, which hands it this screen\'s dark mode; it follows whether that plugin is loaded.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The full contract, with examples, is in docs/screens.md in the plugin\'s repository.', 'site-pwa' ); ?></p>
