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
<p><?php esc_html_e( 'Plugins hidden in the app keep a plugin\'s styles, scripts and what it adds to the page or to a post, such as a share bar or a chat widget, out of the app, while the site stays as it is. Plugins that add screens to the app are never listed.', 'site-pwa' ); ?></p>
