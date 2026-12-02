<?php
/**
 * More → Notifications (#145): the last notices sent to the account, newest
 * first, the ones that arrived since the last visit marked new.
 *
 * @package SitePwa
 *
 * @var array{inbox: list<array{title: string, body: string, url: string, type: string, at: int, unread: bool}>} $site_pwa Values built by Frame::render().
 */

use SitePwa\App\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$site_pwa_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
?>
<h1 class="site-pwa-title"><?php esc_html_e( 'Notifications', 'site-pwa' ); ?></h1>
<?php if ( array() === $site_pwa['inbox'] ) : ?>
	<p class="site-pwa-panel site-pwa-panel-note site-pwa-muted"><?php esc_html_e( 'No notifications yet.', 'site-pwa' ); ?></p>
<?php else : ?>
	<ul class="site-pwa-panel site-pwa-pending site-pwa-inbox">
		<?php foreach ( $site_pwa['inbox'] as $site_pwa_item ) : ?>
			<li<?php echo $site_pwa_item['unread'] ? ' class="site-pwa-inbox-unread"' : ''; ?>>
				<a href="<?php echo esc_url( $site_pwa_item['url'] ); ?>">
					<span class="site-pwa-pending-icon<?php echo $site_pwa_item['unread'] ? ' site-pwa-tone-info' : ''; ?>"><?php echo Icons::svg( 'bell' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?></span>
					<span class="site-pwa-pending-text">
						<strong>
							<?php if ( $site_pwa_item['unread'] ) : ?>
								<span class="site-pwa-visually-hidden"><?php esc_html_e( 'New:', 'site-pwa' ); ?></span>
							<?php endif; ?>
							<?php echo esc_html( $site_pwa_item['title'] ); ?>
						</strong>
						<?php if ( '' !== $site_pwa_item['body'] ) : ?>
							<span><?php echo esc_html( $site_pwa_item['body'] ); ?></span>
						<?php endif; ?>
						<span class="site-pwa-inbox-time"><?php echo esc_html( (string) wp_date( $site_pwa_format, $site_pwa_item['at'] ) ); ?></span>
					</span>
					<?php echo Icons::svg( 'chevron' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>
