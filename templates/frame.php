<?php
/**
 * The app's frame: header, the screen and the bottom navigation.
 *
 * @package SitePwa
 *
 * @var array{name: string, icon: string, home: string, route: string, greeting: string, user_name: string, pending: int, testing: bool, back: string, read_aloud: bool, language: string, navigation: list<array{id: string, label: string, url: string, icon: string, raised: bool, badge: string, current: bool}>, content: string, lock: array{logout: string}} $site_pwa Values built by Frame::render().
 */

use SitePwa\App\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php wp_head(); ?>
</head>
<body class="site-pwa-app <?php echo esc_attr( \SitePwa\App\Scheme::bodyClass() ); ?>">
<?php wp_body_open(); ?>
<div class="site-pwa-progress" data-app-path="<?php echo esc_attr( \SitePwa\App\ServiceWorker::config()['appPath'] ); ?>" aria-hidden="true" hidden></div>
<div class="site-pwa-pull" aria-hidden="true" hidden><?php echo Icons::svg( 'sync' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?></div>
<?php echo \SitePwa\App\Frame::template( 'partial-lock', $site_pwa ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a template, built escaped. ?>
<a class="site-pwa-skip" href="#site-pwa-main"><?php esc_html_e( 'Skip to content', 'site-pwa' ); ?></a>
<?php if ( 'home' === $site_pwa['route'] ) : ?>
<header class="site-pwa-header site-pwa-header-home">
	<a class="site-pwa-logo" href="<?php echo esc_url( $site_pwa['home'] ); ?>">
		<img src="<?php echo esc_url( $site_pwa['icon'] ); ?>" alt="<?php echo esc_attr( $site_pwa['name'] ); ?>" width="40" height="40">
	</a>
	<p class="site-pwa-hello">
		<span><?php echo esc_html( $site_pwa['greeting'] ); ?></span>
		<strong><?php echo esc_html( $site_pwa['user_name'] ); ?></strong>
	</p>
	<a class="site-pwa-bell" href="#site-pwa-pending-heading">
		<?php echo Icons::svg( 'bell' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
		<span class="site-pwa-visually-hidden">
			<?php
			echo esc_html(
				0 === $site_pwa['pending']
					? __( 'Notifications: nothing pending', 'site-pwa' )
					/* translators: %d: number of pending items */
					: sprintf( __( 'Notifications, pending items: %d', 'site-pwa' ), $site_pwa['pending'] )
			);
			?>
		</span>
	<?php if ( $site_pwa['pending'] > 0 ) : ?>
		<span class="site-pwa-badge" aria-hidden="true"></span>
	<?php endif; ?>
	</a>
</header>
<?php elseif ( '' !== $site_pwa['back'] || $site_pwa['read_aloud'] ) : ?>
<header class="site-pwa-header">
	<?php if ( '' !== $site_pwa['back'] ) : ?>
	<a class="site-pwa-back" href="<?php echo esc_url( $site_pwa['back'] ); ?>">
		<?php echo Icons::svg( 'back' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
		<span><?php esc_html_e( 'Back', 'site-pwa' ); ?></span>
	</a>
	<?php endif; ?>
	<?php if ( $site_pwa['read_aloud'] ) : ?>
		<?php // Read aloud (#159): read-aloud.js shows it once this device turned it on and has a voice. ?>
	<button type="button" class="site-pwa-listen" data-site-pwa-listen data-lang="<?php echo esc_attr( $site_pwa['language'] ); ?>" aria-pressed="false" hidden>
		<?php echo Icons::svg( 'megaphone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
		<span><?php esc_html_e( 'Read aloud', 'site-pwa' ); ?></span>
	</button>
	<?php endif; ?>
</header>
<?php endif; ?>
<?php if ( $site_pwa['testing'] ) : ?>
<p class="site-pwa-testing" role="status">
	<?php echo Icons::svg( 'wrench' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
	<span><strong><?php esc_html_e( 'Test mode.', 'site-pwa' ); ?></strong> <?php esc_html_e( 'Only testers see the app.', 'site-pwa' ); ?></span>
</p>
<?php endif; ?>
<p class="site-pwa-toast" role="status" aria-live="polite" data-site-pwa-toast data-copied="<?php esc_attr_e( 'Copied.', 'site-pwa' ); ?>" data-link-copied="<?php esc_attr_e( 'Link copied.', 'site-pwa' ); ?>" data-locate-denied="<?php esc_attr_e( 'Location is blocked for this site. Allow it in the browser or phone settings.', 'site-pwa' ); ?>" data-locate-off="<?php esc_attr_e( 'Location is off for the app. Turn it on under More → Preferences.', 'site-pwa' ); ?>" data-locate-failed="<?php esc_attr_e( 'Your location could not be found. Try again in a moment.', 'site-pwa' ); ?>" data-file-kind="<?php esc_attr_e( 'This kind of file is not accepted here.', 'site-pwa' ); ?>" data-file-size="<?php /* translators: %s: the largest size allowed, such as 5 MB */ esc_attr_e( 'This file is too large. The limit is %s.', 'site-pwa' ); ?>" hidden></p>
<?php // The camera dialog SitePwa.scan() opens (#231); device.js reads the strings and the decoder from it. ?>
<div class="site-pwa-scanner" role="dialog" aria-modal="true" aria-labelledby="site-pwa-scanner-title" data-site-pwa-scanner data-decoder="<?php echo esc_url( \SitePwa\App\Frame::decoderUrl() ); ?>" data-hint="<?php esc_attr_e( 'Point the camera at the code.', 'site-pwa' ); ?>" hidden>
	<div class="site-pwa-scanner-head">
		<h2 id="site-pwa-scanner-title"><?php esc_html_e( 'Scan a code', 'site-pwa' ); ?></h2>
		<button type="button" class="site-pwa-button site-pwa-button-neutral" data-scanner-close>
			<?php echo Icons::svg( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
			<span><?php esc_html_e( 'Close', 'site-pwa' ); ?></span>
		</button>
	</div>
	<div class="site-pwa-scanner-view">
		<video class="site-pwa-scanner-video" playsinline muted></video>
		<span class="site-pwa-scanner-target" aria-hidden="true"></span>
	</div>
	<p class="site-pwa-scanner-hint" role="status" data-scanner-hint></p>
</div>
<?php // The explanation SitePwa.locate() shows before the browser asks (#233); device.js puts the screen's reason in it. ?>
<div class="site-pwa-ask" role="dialog" aria-modal="true" aria-labelledby="site-pwa-locate-title" aria-describedby="site-pwa-locate-reason" data-site-pwa-locate data-reason="<?php esc_attr_e( 'This screen needs to know where you are.', 'site-pwa' ); ?>" hidden>
	<div class="site-pwa-ask-card">
		<span class="site-pwa-ask-icon"><?php echo Icons::svg( 'map-pin' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?></span>
		<h2 id="site-pwa-locate-title"><?php esc_html_e( 'Use your location', 'site-pwa' ); ?></h2>
		<p id="site-pwa-locate-reason" data-locate-reason></p>
		<p class="site-pwa-muted"><?php esc_html_e( 'Your phone will ask next. The app keeps nothing; only this screen receives it.', 'site-pwa' ); ?></p>
		<div class="site-pwa-actions">
			<button type="button" class="site-pwa-button site-pwa-button-neutral" data-locate-cancel><?php esc_html_e( 'Not now', 'site-pwa' ); ?></button>
			<button type="button" class="site-pwa-button" data-locate-continue><?php esc_html_e( 'Continue', 'site-pwa' ); ?></button>
		</div>
	</div>
</div>
<p class="site-pwa-offline" role="status" hidden>
	<?php echo Icons::svg( 'wifi-off' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
	<span><strong><?php esc_html_e( 'You are offline.', 'site-pwa' ); ?></strong> <?php esc_html_e( 'What this screen shows may be out of date.', 'site-pwa' ); ?></span>
</p>
<main id="site-pwa-main" class="site-pwa-main" tabindex="-1">
	<?php echo $site_pwa['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a screen template, built escaped. ?>
</main>
<?php if ( $site_pwa['read_aloud'] ) : ?>
	<?php /* translators: 1: the paragraph being read, 2: how many there are */ ?>
<div class="site-pwa-reader" data-site-pwa-reader data-progress="<?php echo esc_attr( __( 'Reading %1$d of %2$d', 'site-pwa' ) ); ?>" data-pause="<?php esc_attr_e( 'Pause', 'site-pwa' ); ?>" data-resume="<?php esc_attr_e( 'Continue', 'site-pwa' ); ?>" hidden>
	<button type="button" class="site-pwa-button" data-reader-pause><?php esc_html_e( 'Pause', 'site-pwa' ); ?></button>
	<span class="site-pwa-reader-progress" role="status" aria-live="polite" data-reader-progress></span>
	<button type="button" class="site-pwa-button site-pwa-button-neutral" data-reader-stop><?php esc_html_e( 'Stop', 'site-pwa' ); ?></button>
</div>
<?php endif; ?>
<?php if ( array() !== $site_pwa['navigation'] ) : ?>
<nav class="site-pwa-nav" aria-label="<?php esc_attr_e( 'App', 'site-pwa' ); ?>">
	<ul>
		<?php foreach ( $site_pwa['navigation'] as $site_pwa_item ) : ?>
			<li<?php echo $site_pwa_item['raised'] ? ' class="site-pwa-nav-raised"' : ''; ?>>
				<a href="<?php echo esc_url( $site_pwa_item['url'] ); ?>"<?php echo $site_pwa_item['current'] ? ' aria-current="page"' : ''; ?>>
					<?php if ( $site_pwa_item['raised'] ) : ?>
						<span class="site-pwa-nav-lift"><?php echo Icons::svg( $site_pwa_item['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS, escaped there. ?></span>
					<?php else : ?>
						<?php echo Icons::svg( $site_pwa_item['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS, escaped there. ?>
					<?php endif; ?>
					<span><?php echo esc_html( $site_pwa_item['label'] ); ?></span>
					<?php if ( '' !== $site_pwa_item['badge'] ) : ?>
						<span class="site-pwa-nav-badge" aria-hidden="true"><?php echo esc_html( $site_pwa_item['badge'] ); ?></span>
						<span class="site-pwa-visually-hidden"><?php echo esc_html( $site_pwa_item['badge'] ); ?></span>
					<?php endif; ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</nav>
<?php endif; ?>
<?php wp_footer(); ?>
</body>
</html>
