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
<p><?php esc_html_e( 'Another plugin adds screens to the app through the site_pwa_register_screens action, feeds the home screen through site_pwa_home, and sends notifications through the site_pwa_push action, declaring their kinds with the site_pwa_push_types filter, and puts a count on the installed app\'s icon through site_pwa_badge. Each is an action or a filter, so the plugin needs no check that Site PWA is active.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'In the browser, a screen can keep the phone\'s screen on while it shows something read from a distance, with window.SitePwa.keepAwake( name, true ), and let go with false; the app asks for it again each time the page is shown.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The full contract, with examples, is in docs/screens.md in the plugin\'s repository.', 'site-pwa' ); ?></p>
