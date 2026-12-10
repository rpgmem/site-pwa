<?php
/**
 * What the phone helpers draw (#251): the short notice (#225), the camera
 * dialog SitePwa.scan() opens (#231) and the explanation SitePwa.locate()
 * shows before the browser asks (#233). All hidden; device.js reads the
 * strings from them; the decoder's address comes from device.js's own. The frame prints it, and so
 * does the `site_pwa_device` action on a page outside the app
 * (App\Device), so the helpers behave the same in both.
 *
 * @package SitePwa
 */

use SitePwa\App\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p class="site-pwa-toast" role="status" aria-live="polite" data-site-pwa-toast data-copied="<?php esc_attr_e( 'Copied.', 'site-pwa' ); ?>" data-link-copied="<?php esc_attr_e( 'Link copied.', 'site-pwa' ); ?>" data-locate-denied="<?php esc_attr_e( 'Location is blocked for this site. Allow it in the browser or phone settings.', 'site-pwa' ); ?>" data-locate-off="<?php esc_attr_e( 'Location is off for the app. Turn it on under More → Preferences.', 'site-pwa' ); ?>" data-locate-failed="<?php esc_attr_e( 'Your location could not be found. Try again in a moment.', 'site-pwa' ); ?>" data-file-kind="<?php esc_attr_e( 'This kind of file is not accepted here.', 'site-pwa' ); ?>" data-file-size="<?php /* translators: %s: the largest size allowed, such as 5 MB */ esc_attr_e( 'This file is too large. The limit is %s.', 'site-pwa' ); ?>" hidden></p>
<div class="site-pwa-scanner" role="dialog" aria-modal="true" aria-labelledby="site-pwa-scanner-title" data-site-pwa-scanner data-hint="<?php esc_attr_e( 'Point the camera at the code.', 'site-pwa' ); ?>" hidden>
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
		<button type="button" class="site-pwa-scanner-switch" data-scanner-switch aria-label="<?php esc_attr_e( 'Switch camera', 'site-pwa' ); ?>" title="<?php esc_attr_e( 'Switch camera', 'site-pwa' ); ?>" hidden>
			<?php echo Icons::svg( 'sync' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
		</button>
	</div>
	<p class="site-pwa-scanner-hint" role="status" data-scanner-hint></p>
</div>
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
