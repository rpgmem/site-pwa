<?php
/**
 * Documentation topic: Other plugins.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'A browser keeps one service worker per site. If another plugin registers one at the site root, the app stays off until you confirm the replacement under General; that plugin\'s worker then stops working. A push service that should keep working can load its script into the app\'s worker through the site_pwa_sw_imports filter instead.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Plugins hidden in the app keep a plugin\'s styles, scripts and what it adds to the page or to a post, such as a share bar or a chat widget, out of the app, while the site stays as it is. Plugins that add screens to the app are never listed. Most plugins do not load in the app at all: see Lean app.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Forced sign-out: some security plugins sign everyone out a fixed time after the last login, which would end the app\'s long sign-in. With Keep the app signed in on, a session opened in the app skips that rule and must use the app lock instead, while sessions on a computer keep the rule. Handled today: All-In-One Security (AIOS). A session opened before the setting was turned on needs one more sign-in in the app.', 'site-pwa' ); ?></p>
