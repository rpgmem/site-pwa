<?php
/**
 * Documentation topic: hosting, caches and the server.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'Most sites need nothing beyond turning the app on. This topic lists what a server, a CDN or a cache plugin in front of the site must allow, and why, so whoever manages them knows what to change. Diagnostics checks what can be checked from inside the site.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'HTTPS: browsers install an app and run its service worker only on a site served over HTTPS, with a valid certificate.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The app\'s addresses: /app/ and everything under it, the worker at /site-pwa-sw.js on the site\'s root, and the REST API under /wp-json/. All three are answered by WordPress, so the server must pass them to index.php like any permalink; the usual WordPress rules for Apache, LiteSpeed or nginx already do.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Page caches: an app screen may carry personal data, so it must never be stored. Site PWA tells cache plugins so on every app screen (DONOTCACHEPAGE, and LiteSpeed Cache\'s own no-cache signal), which covers LiteSpeed Cache and the plugins that honour that constant. A cache that ignores those signals, such as a cache configured on the server itself (nginx FastCGI cache, Varnish) or a host\'s own cache layer, needs /app/ and /site-pwa-sw.js added to its exclusions by hand. Adding them to LiteSpeed Cache\'s Do Not Cache URIs is harmless and makes the rule visible.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Cloudflare and other CDNs: create a cache rule that bypasses the cache for /app/ and /site-pwa-sw.js, so the worker\'s updates and the screens reach phones at once. Leave /app/, /site-pwa-sw.js and /wp-json/ out of any challenge (Under Attack mode, managed challenges, bot protection, rate limiting), with a security rule that skips them where the plan allows: the app cannot show a challenge page, and a phone that receives one shows the app\'s \'temporarily unavailable\' page instead. Turn off any script rewriting for those paths, such as Rocket Loader, because it changes the app\'s scripts.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Cloudflare Speed Brain, and any other feature that prefetches links: the browser loads a page before it is tapped, and Speed Brain answers a prefetch only from Cloudflare\'s cache, with HTTP 503 for anything else. An app screen is never cached, so every prefetch of one is refused. The app leaves prefetches to the browser, which discards a refused one and loads the screen when it is tapped, so nothing breaks; before that, every tap showed the \'temporarily unavailable\' page with HTTP 503 until a pull to refresh. Turning Speed Brain off (Speed, Optimization, Content Optimization) saves those wasted requests, since signed-in pages are never cached anyway.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'PHP: OPcache should be on, as on any WordPress site, because every app screen runs PHP in full. The app also uses OpenSSL for notifications and GD to draw the icon pictures; Diagnostics says when either is missing. The Lean app needs the web server to be able to write into wp-content/mu-plugins once.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Shared hosting limits: many hosts cap the number of PHP processes, the memory and the CPU an account may use at once. An app screen is never cached, so a busy morning counts against those limits; going over them answers 503 or 508, which the app shows as its \'temporarily unavailable\' page. Keep Load only what the app needs (plugins and theme) on, and if it still happens, ask the host which limit was reached and whether it can be raised.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Scheduled tasks: notifications are sent from WP-Cron. A site that sets DISABLE_WP_CRON needs a scheduled task on the server that calls wp-cron.php every few minutes.', 'site-pwa' ); ?></p>
