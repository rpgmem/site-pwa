<?php
/**
 * The minimal theme's only template (#195).
 *
 * Site PWA answers its own routes before the template loader runs, so this
 * is reached only when an app address answers nothing: an unknown route, the
 * app switched to testers for someone else, or an address another plugin
 * kept for itself. It is a plain "not found" page with nothing of the app's
 * look, so it does not tell a visitor that an app is there.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html( wp_get_document_title() ); ?></title>
</head>
<body>
<h1><?php esc_html_e( 'Page not found', 'site-pwa' ); ?></h1>
<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Go to the site', 'site-pwa' ); ?></a></p>
</body>
</html>
