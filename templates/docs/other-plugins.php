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
<p><?php esc_html_e( 'Plugins in the app is a list in two columns: Not loaded in the app on the left and Loaded in the app on the right. Move a plugin with the arrows or a double click. The plugins that add screens to the app stand pinned on the right, with a lock, and cannot be moved or hidden. Hide content, on each plugin on the right, keeps that plugin\'s styles, scripts and what it adds to the page or to a post, such as a share bar or a chat widget, out of the app, while the site stays as it is. With Load only what the app needs (plugins and theme) off, every plugin loads in the app and the list Plugins hidden in the app shows instead. See Lean app.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Forced sign-out: some security plugins sign everyone out a fixed time after the last login, which would end the app\'s long sign-in. With Keep the app signed in on, a session opened in the app skips that rule and must use the app lock instead, while sessions on a computer keep the rule. Handled today: All-In-One Security (AIOS). A session opened before the setting was turned on needs one more sign-in in the app.', 'site-pwa' ); ?></p>
