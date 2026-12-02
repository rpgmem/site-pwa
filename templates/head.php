<?php
/**
 * The head every app page shares.
 *
 * @package SitePwa
 *
 * @var array<string, string> $site_pwa Values built by Pages::render().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php echo \SitePwa\App\Frame::themeColorTags(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped inside themeColorTags(). ?>
<?php
// What this device chose (appearance, text size, contrast), read in the
// browser before the first paint as the frame does (#170): the worker keeps
// one copy of the offline page, so nothing about the person is rendered here.
wp_print_inline_script_tag( \SitePwa\App\Frame::darkScript() );
wp_print_inline_script_tag( \SitePwa\App\Frame::textScript() );
wp_print_inline_script_tag( \SitePwa\App\Frame::contrastScript() );
?>
<meta name="robots" content="noindex">
<?php if ( '' !== $site_pwa['manifest'] ) : ?>
<link rel="manifest" href="<?php echo esc_url( $site_pwa['manifest'] ); ?>">
<?php endif; ?>
<link rel="apple-touch-icon" href="<?php echo esc_url( $site_pwa['touch_icon'] ); ?>">
<?php echo \SitePwa\App\IconGround::startupTags(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped inside startupTags(). ?>
<link rel="stylesheet" href="<?php echo esc_url( $site_pwa['stylesheet'] ); // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- the app page is its own document, printed without wp_head(). ?>">
<style><?php echo esc_html( $site_pwa['identity'] ); ?></style>
<?php if ( '' !== $site_pwa['register'] ) : ?>
<script src="<?php echo esc_url( $site_pwa['register'] ); ?>" data-sw="<?php echo esc_url( $site_pwa['sw'] ); ?>" data-scope="<?php echo esc_attr( $site_pwa['scope'] ); ?>" data-release="<?php echo esc_attr( $site_pwa['release'] ); // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- the app page is its own document, printed without wp_head(). ?>" defer></script>
<?php endif; ?>
