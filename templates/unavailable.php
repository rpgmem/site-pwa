<?php
/**
 * The page the service worker shows when the site answers an app page with
 * 502, 503 or 504 (#150), in place of the host's own error page.
 *
 * The worker keeps a copy of it, so it carries no user data and no nonce.
 *
 * @package SitePwa
 *
 * @var array<string, string> $site_pwa Values built by Pages::render().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!doctype html>
<html lang="<?php echo esc_attr( $site_pwa['lang'] ); ?>">
<head>
<?php require __DIR__ . '/head.php'; ?>
<title><?php esc_html_e( 'Temporarily unavailable', 'site-pwa' ); ?></title>
</head>
<body class="site-pwa <?php echo esc_attr( \SitePwa\App\Scheme::bodyClass() ); ?>">
<main class="site-pwa-card">
	<h1><?php esc_html_e( 'Temporarily unavailable', 'site-pwa' ); ?></h1>
	<p><?php esc_html_e( 'The site is not answering right now, probably for maintenance. Wait a few minutes and try again.', 'site-pwa' ); ?></p>
	<p class="site-pwa-muted" data-site-pwa-status hidden></p>
	<p><a class="site-pwa-button" href="<?php echo esc_url( $site_pwa['home'] ); ?>"><?php esc_html_e( 'Try again', 'site-pwa' ); ?></a></p>
</main>
</body>
</html>
