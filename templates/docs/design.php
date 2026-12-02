<?php
/**
 * Documentation topic: Design.
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'The name shows at the top of the install page, in the browser\'s install dialog and on the offline page. The short name, up to 12 characters, shows under the icon on the home screen.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Look chooses where the app takes its accent colour and its corners: its own settings, or another plugin\'s design, such as Free Form Certificate\'s Public Design. Light or dark chooses whether the app follows the device, stays light or dark, or follows another plugin\'s dark mode. Each person can still change it on their phone under More → Preferences.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Centre of the bar chooses the item raised in the middle of the app\'s bottom bar, as its main action. Automatic raises the screen a plugin offers for it, such as Free Form Certificate\'s Presence, or Home when no plugin offers one. None raises nothing, Home raises Home, and a screen raises that screen. A chosen screen that a person cannot open, or whose plugin is inactive, gives way to Automatic for that person.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The icon is the site icon from Settings → General, the plugin\'s own, or a square PNG of at least 512 px. An installed app picks up a new name, colour or icon when the browser next refreshes it, which can take a few days.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Safe margin: Android crops an icon to its launcher\'s shape, and draws one that is not marked maskable inside a white circle or square. Tick "The icon keeps a safe margin (maskable)" when the drawing keeps what matters inside its central 80%, over a background that fills the square; the circle under it shows what a launcher keeps. It is off by default and applies to the site icon and a custom one; the plugin\'s icon is always shaped for it.', 'site-pwa' ); ?></p>
