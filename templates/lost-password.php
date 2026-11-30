<?php
/**
 * The app's own request for a password reset link, `/app/lost-password/` (#99).
 *
 * Inside the app's scope, like the sign-in. It posts to itself;
 * AppLostPassword::response() asks WordPress for the link through
 * retrieve_password(). The new password is chosen from the e-mail's link,
 * on WordPress's own screen.
 *
 * @package SitePwa
 *
 * @var array<string, mixed> $site_pwa Values built by Pages::render() and AppLostPassword.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!doctype html>
<html lang="<?php echo esc_attr( (string) $site_pwa['lang'] ); ?>">
<head>
<?php require __DIR__ . '/head.php'; ?>
<title><?php esc_html_e( 'Reset your password', 'site-pwa' ); ?></title>
</head>
<body class="site-pwa-install-doc <?php echo esc_attr( \SitePwa\App\Scheme::bodyClass() ); ?>">
<main class="site-pwa-install-page site-pwa-login-page">
	<header class="site-pwa-install-hero">
		<img src="<?php echo esc_url( (string) $site_pwa['touch_icon'] ); ?>" alt="" width="96" height="96">
		<h1><?php echo esc_html( (string) $site_pwa['name'] ); ?></h1>
		<?php if ( '' !== $site_pwa['tagline'] ) : ?>
			<p><?php echo esc_html( (string) $site_pwa['tagline'] ); ?></p>
		<?php endif; ?>
	</header>

	<div class="site-pwa-install-body">
		<?php if ( $site_pwa['sent'] ) : ?>
			<div class="site-pwa-card site-pwa-login-form" role="status">
				<h2 class="site-pwa-login-title"><?php esc_html_e( 'Check your email', 'site-pwa' ); ?></h2>
				<p><?php esc_html_e( 'If an account matches what you typed, a link to choose a new password is on its way to the email address on that account. The link opens in your browser; once the new password is saved, come back to the app to sign in.', 'site-pwa' ); ?></p>
				<p>
					<a class="site-pwa-button site-pwa-install-wide" href="<?php echo esc_url( (string) $site_pwa['sign_in'] ); ?>"><?php esc_html_e( 'Back to sign in', 'site-pwa' ); ?></a>
				</p>
			</div>
		<?php else : ?>
			<form class="site-pwa-card site-pwa-login-form" method="post" action="<?php echo esc_url( (string) $site_pwa['action'] ); ?>">
				<h2 class="site-pwa-login-title"><?php esc_html_e( 'Reset your password', 'site-pwa' ); ?></h2>
				<p class="site-pwa-login-hint"><?php esc_html_e( 'We will email you a link to choose a new password.', 'site-pwa' ); ?></p>
				<?php if ( '' !== $site_pwa['error'] ) : ?>
					<p class="site-pwa-login-error" role="alert"><?php echo esc_html( (string) $site_pwa['error'] ); ?></p>
				<?php endif; ?>
				<p class="site-pwa-login-field">
					<label for="site-pwa-lost-user"><?php echo esc_html( (string) $site_pwa['user_label'] ); ?></label>
					<input type="text" id="site-pwa-lost-user" name="user_login" value="<?php echo esc_attr( (string) $site_pwa['login'] ); ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required>
				</p>
				<input type="hidden" name="redirect_to" value="<?php echo esc_url( (string) $site_pwa['back'] ); ?>">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( (string) $site_pwa['nonce'] ); ?>">
				<p>
					<button type="submit" class="site-pwa-button site-pwa-install-wide"><?php esc_html_e( 'Send the link', 'site-pwa' ); ?></button>
				</p>
				<p class="site-pwa-login-lost">
					<a href="<?php echo esc_url( (string) $site_pwa['sign_in'] ); ?>"><?php esc_html_e( 'Back to sign in', 'site-pwa' ); ?></a>
				</p>
			</form>
		<?php endif; ?>
	</div>
</main>
</body>
</html>
