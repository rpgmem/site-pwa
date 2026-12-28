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
<p><?php esc_html_e( 'The icon is the site icon from Settings → General, the plugin\'s own, or a PNG whose longer side is at least 512 px. From the site icon or a custom one the site draws square icons of 192 and 512 px, transparent around a picture that is not square, and the app lists those instead of the original file. An installed app picks up a new name, colour or icon when the browser next refreshes it, which can take a few days.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Safe margin: Android crops a maskable icon to its launcher\'s shape, and shrinks one that is not maskable whole into a white circle. The circle under the option shows which, and follows the options as you change them, before you save. Tick "The icon keeps a safe margin (maskable)" only when the drawing keeps what matters inside its central 80%, over a background that fills the square. It is off by default and applies to the site icon and a custom one; the plugin\'s icon is always shaped for it.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Icon background: for an icon with a transparent background or no margin, tick "Draw the icon on a background colour" and pick the colour. The site draws the icon at the centre of a square of that colour, taking the share of it set under Drawing size (60% by default, from 50% to 80%; up to 55% a square drawing fits whole inside the circle a launcher keeps), and uses it as the maskable icon and as the iPhone\'s home screen icon, so Android draws no white circle and an iPhone no black corners. It replaces the safe margin and needs PHP\'s GD library, which Diagnostics checks.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'Startup images: an iPhone or iPad shows a picture while the installed app opens, and only one made for its exact screen. The site draws one per common model from the icon on the Background colour, and draws them again when the icon or a colour changes.', 'site-pwa' ); ?></p>
