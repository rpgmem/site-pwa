<?php
/**
 * Documentation topic: General and access.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'Who can use the app is a scale of three steps. Off: nobody, and a browser that installed the app removes it on its next visit. Testers only: the app, its install page and the site banner exist only for the testers and the site\'s administrators; for anyone else its addresses are not found, so nobody can install it by accident. Everyone: every signed-in user.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Testers are picked by searching for their account, or join through an invite link. Administrators are always testers. A tester sees a Test mode strip under the app\'s header.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Invite links, when allowed here, let people join the test themselves; they are created and revoked on the Invite links tab.', 'site-pwa' ); ?></p>
