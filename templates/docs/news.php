<?php
/**
 * Documentation topic: News and pages.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'The app\'s home screen shows the latest posts, and More → News lists them all. Choose which categories feed the app and in which order they show as filters, narrow them with tags, decide how many posts the home screen and each page show, and whether sticky posts come first.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Categories and tags are chosen in two columns, Available and Selected, with a filter over Available: a double click, Enter or the arrows between the columns move them. The categories\' order in Selected is the order of the filters; Move up and Move down, or Alt with an arrow key, change it.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Under each title the date and the category can be shown or hidden. Pages chosen here show on the home screen; each one opens inside the app or on the site, which is better for a page built with a page builder.', 'site-pwa' ); ?></p>
