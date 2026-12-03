<?php
/**
 * Documentation topic: Diagnostics.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'Diagnostics lists what the app needs from the site and the server, each line marked OK, Warning, Problem or Not checked, with what to do: the app is on, the site uses HTTPS, the app\'s addresses work, no other plugin takes the service worker, and, while notifications are on, the server can encrypt them and scheduled tasks run.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Every notification is sent from WP-Cron. If notifications wait more than ten minutes, the line warns that WP-Cron is not running; a site with DISABLE_WP_CRON needs a scheduled task on the server that calls wp-cron.php every few minutes.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Fetch the manifest and the worker asks this site for the two files a phone reads first, and checks that each is the app\'s. Nothing is sent outside the site, and nothing is stored: the results travel only in the page\'s address.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'When the app shows its \'temporarily unavailable\' page, the site answered a screen twice, a second apart, with a gateway or maintenance error; the page names the status at the bottom (HTTP 502, 503 or 504). A firewall or CDN in front of the site that challenges visitors causes it too: leave the app\'s addresses under /app/, /site-pwa-sw.js and /wp-json/ out of any challenge, because the app cannot answer one.', 'site-pwa' ); ?></p>
