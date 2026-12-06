<?php
/**
 * Documentation topic: Lean app.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'The app is an environment of its own, built for phones, and it is lean on purpose. WordPress normally loads every active plugin on every page, even the ones a page does not use. On the app\'s screens, Site PWA loads only itself, the plugins that add screens to the app, and the ones you move to Loaded in the app. Every other plugin is simply not loaded there.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The site\'s theme does not load there either. The app draws its own screens, so a theme only added its code to every screen; instead, the app\'s screens run on a minimal theme that comes with Site PWA. This holds for any theme the site uses, today\'s or a future one, so the app\'s speed never depends on it. It is a decision about the app only: the theme and the plugins the site uses for ordinary browsing stay exactly as they are.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Why: an app screen is never cached, because it may carry personal data, so each opening runs WordPress in full. Measured on a site with about twenty plugins, an app screen took about three times longer and used about twice the memory with every plugin loaded. On shared hosting that time and memory count against the account\'s limits, and running out of them is what turns into a temporarily unavailable page.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Where every plugin and the site\'s theme still load: the app\'s sign-in and lost-password pages, so a security plugin\'s login protections (attempt limits, captcha, second factor) keep working; a post or a page opened in the app, so its shortcodes work; and everywhere outside the app\'s address, including the REST API, admin-ajax and the dashboard.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'When to move a plugin to Loaded in the app: when a screen of the app uses one of its shortcodes, or when you want a security plugin active on every app request. A plugin that adds screens to the app always loads and stands pinned there, with a lock, and joins the list by itself, even when it gains its screens through a deploy that WordPress does not see as an update: the next visit to the dashboard notices it. Hide content, on each loaded plugin, keeps its styles, scripts and widgets out of the app while its code still runs.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'How it works: the choice must be made before any plugin loads, so Site PWA writes a small file, site-pwa-lean.php, into wp-content/mu-plugins. Site PWA keeps that file up to date, and removes it when it is deactivated or when Load only what the app needs (plugins and theme) is turned off. If the folder cannot be written, nothing breaks: the app loads every plugin, as before, and Diagnostics says so. To install the file by hand, ask the hosting to make wp-content/mu-plugins writable for the web server, then open this settings screen once.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Anything the app needs lives in a plugin, never in a theme: a plugin that adds screens to the app always loads there, and any other one can be moved to Loaded in the app. There is no way for a theme to add something to the app, because a theme\'s code does not run there. If something stops working inside the app only, move the plugin it depends on to Loaded in the app. Turning Load only what the app needs (plugins and theme) off is not recommended: do it only for a moment, to compare.', 'site-pwa' ); ?></p>
