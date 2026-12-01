<?php
/**
 * An invitation to test the app, `/app/install/?invite=<token>` (#106).
 *
 * Shown only for an active invite to a visitor who is not signed in. It offers
 * WordPress's own sign-in, which comes back to the invite; the invite then
 * records the account (Invites::response()). It carries no manifest link and
 * no worker registration, so nothing offers to install before the sign-in.
 *
 * @package SitePwa
 *
 * @var array<string, mixed> $site_pwa Values built by Pages::render() and Invites.
 */

use SitePwa\App\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!doctype html>
<html lang="<?php echo esc_attr( (string) $site_pwa['lang'] ); ?>">
<head>
<?php require __DIR__ . '/head.php'; ?>
<title><?php esc_html_e( 'You were invited to test the app', 'site-pwa' ); ?></title>
</head>
<body class="site-pwa-install-doc <?php echo esc_attr( \SitePwa\App\Scheme::bodyClass() ); ?>">
<main class="site-pwa-install-page site-pwa-login-page">
	<header class="site-pwa-install-hero">
		<img src="<?php echo esc_url( (string) $site_pwa['touch_icon'] ); ?>" alt="" width="96" height="96">
		<h1><?php echo esc_html( (string) $site_pwa['name'] ); ?></h1>
	</header>

	<div class="site-pwa-install-body">
		<section class="site-pwa-card site-pwa-login-form">
			<h2 class="site-pwa-login-title"><?php esc_html_e( 'You were invited to test the app', 'site-pwa' ); ?></h2>
			<p><?php esc_html_e( 'The app is not public yet. Sign in with your own account to join the test; then you can install it.', 'site-pwa' ); ?></p>
			<p>
				<a class="site-pwa-button site-pwa-install-wide" href="<?php echo esc_url( (string) $site_pwa['sign_in'] ); ?>">
					<?php echo Icons::svg( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
					<span><?php esc_html_e( 'Sign in to join', 'site-pwa' ); ?></span>
				</a>
			</p>
		</section>
	</div>
</main>
</body>
</html>
