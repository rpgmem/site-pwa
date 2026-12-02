<?php
/**
 * Tools → App notice: send a notice to the app's users by hand.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Admin;

use SitePwa\App\Icons;
use SitePwa\Plugin;
use SitePwa\Push\Dispatch;
use SitePwa\Push\Notices;
use SitePwa\Push\Rest;
use SitePwa\Settings;

/**
 * The screen of #146: the form, and the record of the last notices with
 * Cancel on the scheduled ones. It is under Tools, not Settings, because the
 * capability that sends can be granted to someone who does not manage the
 * site. Both actions post to admin-post.php and check the capability and
 * their nonce.
 */
final class NoticesPage {

	/**
	 * The page.
	 */
	public const SLUG = 'site-pwa-notice';

	/**
	 * The admin-post actions and nonces.
	 */
	public const SEND   = 'site_pwa_send_notice';
	public const CANCEL = 'site_pwa_cancel_notice';

	/**
	 * The query argument carrying the result.
	 */
	public const DONE = 'site_pwa_notice';

	/**
	 * The script that keeps the count up to date (#172).
	 */
	public const SCRIPT = 'site-pwa-admin-notice';

	/**
	 * Wire the page, its stylesheet and its actions.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'addMenu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'admin_post_' . self::SEND, array( self::class, 'onSend' ) );
		add_action( 'admin_post_' . self::CANCEL, array( self::class, 'onCancel' ) );
	}

	/**
	 * Add Tools → App notice, while the app runs.
	 */
	public static function addMenu(): void {
		if ( ! Settings::enabled() ) {
			return;
		}
		add_management_page(
			__( 'App notice', 'site-pwa' ),
			__( 'App notice', 'site-pwa' ),
			Notices::CAP,
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * The settings screen's stylesheet and theme, on this page only.
	 *
	 * @param string $hook The admin page hook.
	 */
	public static function enqueue( string $hook ): void {
		if ( 'tools_page_' . self::SLUG !== $hook ) {
			return;
		}
		Theme::enqueue();
		$css = Plugin::asset( 'assets/css/admin.css' );
		wp_enqueue_style( 'site-pwa-admin', Plugin::url() . $css, array(), Plugin::assetVersion( $css ) );
		$transfer = Plugin::asset( 'assets/js/admin-transfer.js' );
		wp_enqueue_script(
			self::SCRIPT . '-transfer',
			Plugin::url() . $transfer,
			array(),
			Plugin::assetVersion( $transfer ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		$js = Plugin::asset( 'assets/js/admin-notice.js' );
		wp_enqueue_script(
			self::SCRIPT,
			Plugin::url() . $js,
			array(),
			Plugin::assetVersion( $js ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Send, then go back.
	 */
	public static function onSend(): void {
		wp_safe_redirect( self::send() );
		exit;
	}

	/**
	 * Cancel, then go back.
	 */
	public static function onCancel(): void {
		wp_safe_redirect( self::cancel() );
		exit;
	}

	/**
	 * Check the request, record the notice, and say where to go back to.
	 */
	public static function send(): string {
		self::check( self::SEND );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in check().
		$segments = isset( $_POST['segments'] ) && is_array( $_POST['segments'] ) ? array_values( array_map( 'sanitize_text_field', wp_unslash( $_POST['segments'] ) ) ) : array();
		$when     = isset( $_POST['at'] ) ? sanitize_text_field( wp_unslash( $_POST['at'] ) ) : '';
		$at       = 0;
		if ( '' !== $when ) {
			$date = date_create_immutable_from_format( 'Y-m-d\TH:i', $when, wp_timezone() );
			if ( false === $date ) {
				return self::back( 'invalid' );
			}
			$at = $date->getTimestamp();
		}
		$notice = Notices::create(
			array(
				'title'    => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
				'body'     => isset( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '',
				'url'      => isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '',
				'audience' => isset( $_POST['audience'] ) ? sanitize_text_field( wp_unslash( $_POST['audience'] ) ) : '',
				'segments' => $segments,
				'at'       => $at,
			),
			get_current_user_id()
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( is_wp_error( $notice ) ) {
			return self::back( substr( (string) $notice->get_error_code(), strlen( 'site_pwa_notice_' ) ) );
		}
		return self::back( Notices::SENT === $notice['status'] ? 'sent' : 'scheduled' );
	}

	/**
	 * Check the request, cancel, and say where to go back to.
	 */
	public static function cancel(): string {
		self::check( self::CANCEL );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in check().
		$id = isset( $_POST['notice'] ) ? sanitize_key( wp_unslash( $_POST['notice'] ) ) : '';
		return self::back( Notices::cancel( $id ) ? 'cancelled' : 'gone' );
	}

	/**
	 * Stop a request without the capability or the nonce.
	 *
	 * @param string $action The action, which is also the nonce's.
	 */
	private static function check( string $action ): void {
		if ( ! current_user_can( Notices::CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to send notices.', 'site-pwa' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * The page's address with a result.
	 *
	 * @param string $result The result.
	 */
	private static function back( string $result ): string {
		return add_query_arg( self::DONE, $result, admin_url( 'tools.php?page=' . self::SLUG ) );
	}

	/**
	 * The result of the last action, as a notice: its kind and its sentence.
	 *
	 * @return array{0: string, 1: string}|null
	 */
	public static function result(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which message to show.
		$done     = isset( $_GET[ self::DONE ] ) ? sanitize_key( wp_unslash( $_GET[ self::DONE ] ) ) : '';
		$messages = array(
			'sent'      => array( 'success', __( 'Notice sent. It reaches each person\'s devices in a moment and stays in More → Notifications.', 'site-pwa' ) ),
			'scheduled' => array( 'success', __( 'Notice scheduled. It can be cancelled below until it goes out.', 'site-pwa' ) ),
			'cancelled' => array( 'success', __( 'Notice cancelled.', 'site-pwa' ) ),
			'gone'      => array( 'warning', __( 'That notice has already gone out or was cancelled.', 'site-pwa' ) ),
			'off'       => array( 'error', __( 'Notifications are switched off under Settings → Site PWA → Notifications.', 'site-pwa' ) ),
			'title'     => array( 'error', __( 'The notice needs a title.', 'site-pwa' ) ),
			'url'       => array( 'error', __( 'The link must be a page on this site.', 'site-pwa' ) ),
			'audience'  => array( 'error', __( 'Choose who receives the notice.', 'site-pwa' ) ),
			'segment'   => array( 'error', __( 'A group chosen is no longer offered. Choose again.', 'site-pwa' ) ),
			'past'      => array( 'error', __( 'The date and time chosen have passed.', 'site-pwa' ) ),
			'invalid'   => array( 'error', __( 'The date and time could not be read.', 'site-pwa' ) ),
			'limit'     => array( 'error', __( 'The limit of notices for that day is reached. It can be changed under Settings → Site PWA → Notifications.', 'site-pwa' ) ),
		);
		return $messages[ $done ] ?? null;
	}

	/**
	 * Print the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( Notices::CAP ) ) {
			return;
		}
		$result  = self::result();
		$enabled = Dispatch::enabled();
		$left    = Notices::left( time() );
		?>
		<div class="wrap site-pwa-admin site-pwa-settings-wrap site-pwa-notices-wrap">
			<h1><?php esc_html_e( 'App notice', 'site-pwa' ); ?></h1>
			<?php if ( null !== $result ) : ?>
				<div class="notice notice-<?php echo esc_attr( $result[0] ); ?> inline"><p><?php echo esc_html( $result[1] ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! $enabled ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'Notifications are switched off under Settings → Site PWA → Notifications.', 'site-pwa' ); ?></p></div>
			<?php endif; ?>

			<div class="card">
				<h2><?php echo Icons::svg( 'megaphone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Send a notice', 'site-pwa' ); ?></span></h2>
				<p class="description"><?php esc_html_e( 'It reaches the app on each person\'s phones and stays in More → Notifications. It shows on a locked screen, so keep anything private out of it. Each person can switch notices off under More → Preferences.', 'site-pwa' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::SEND ); ?>">
					<?php wp_nonce_field( self::SEND ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="site-pwa-notice-title"><?php esc_html_e( 'Title', 'site-pwa' ); ?></label></th>
							<td><input type="text" class="regular-text" id="site-pwa-notice-title" name="title" maxlength="<?php echo esc_attr( (string) Dispatch::TITLE_MAX ); ?>" required></td>
						</tr>
						<tr>
							<th scope="row"><label for="site-pwa-notice-body"><?php esc_html_e( 'Text', 'site-pwa' ); ?></label></th>
							<td><textarea class="large-text" rows="3" id="site-pwa-notice-body" name="body" maxlength="<?php echo esc_attr( (string) Dispatch::BODY_MAX ); ?>"></textarea></td>
						</tr>
						<tr>
							<th scope="row"><label for="site-pwa-notice-url"><?php esc_html_e( 'Link', 'site-pwa' ); ?></label></th>
							<td>
								<input type="url" class="regular-text" id="site-pwa-notice-url" name="url" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>">
								<p class="description"><?php esc_html_e( 'Optional: a page on this site that a tap opens. Without one, a tap opens the app.', 'site-pwa' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="site-pwa-notice-audience"><?php esc_html_e( 'Send to', 'site-pwa' ); ?></label></th>
							<td>
								<select id="site-pwa-notice-audience" name="audience">
									<?php foreach ( Notices::audiences() as $site_pwa_value => $site_pwa_label ) : ?>
										<option value="<?php echo esc_attr( $site_pwa_value ); ?>"><?php echo esc_html( $site_pwa_label ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="description"><?php esc_html_e( 'Among the people who use the app: notifications on in some device, or the installed app opened.', 'site-pwa' ); ?></p>
							</td>
						</tr>
						<?php $site_pwa_sources = Notices::sources(); ?>
						<?php if ( array() !== $site_pwa_sources ) : ?>
							<tr>
								<th scope="row"><?php esc_html_e( 'Only these groups', 'site-pwa' ); ?></th>
								<td>
									<?php
									// The checkboxes post the groups; admin-transfer.js draws each
									// source as a two-column picker over them (#174), and without
									// JavaScript they stay as they are.
									?>
									<?php foreach ( $site_pwa_sources as $site_pwa_source => $site_pwa_group ) : ?>
										<fieldset class="site-pwa-notice-segments" data-site-pwa-transfer>
											<legend><?php echo esc_html( $site_pwa_group['label'] ); ?></legend>
											<?php foreach ( $site_pwa_group['options'] as $site_pwa_key => $site_pwa_name ) : ?>
												<?php $site_pwa_detail = $site_pwa_group['details'][ $site_pwa_key ]; ?>
												<label><input type="checkbox" name="segments[]" value="<?php echo esc_attr( $site_pwa_source . ':' . $site_pwa_key ); ?>" data-key="<?php echo esc_attr( (string) $site_pwa_key ); ?>" data-name="<?php echo esc_attr( $site_pwa_detail['name'] ); ?>" data-parent="<?php echo esc_attr( $site_pwa_detail['parent'] ); ?>" data-depth="<?php echo esc_attr( (string) $site_pwa_detail['depth'] ); ?>"<?php echo '' !== $site_pwa_detail['color'] ? ' data-color="' . esc_attr( $site_pwa_detail['color'] ) . '"' : ''; ?><?php echo null !== $site_pwa_detail['count'] ? ' data-count="' . esc_attr( (string) $site_pwa_detail['count'] ) . '"' : ''; ?>> <?php echo esc_html( $site_pwa_name ); ?></label>
											<?php endforeach; ?>
										</fieldset>
									<?php endforeach; ?>
									<template data-site-pwa-transfer-template>
										<div class="site-pwa-transfer">
											<div class="site-pwa-transfer-col" data-transfer-available>
												<div class="site-pwa-transfer-head"><?php esc_html_e( 'Available', 'site-pwa' ); ?></div>
												<input type="search" class="site-pwa-transfer-search" placeholder="<?php esc_attr_e( 'Filter…', 'site-pwa' ); ?>" aria-label="<?php esc_attr_e( 'Filter the groups', 'site-pwa' ); ?>">
												<ul class="site-pwa-transfer-items" role="listbox" aria-multiselectable="true" aria-label="<?php esc_attr_e( 'Available', 'site-pwa' ); ?>"></ul>
											</div>
											<div class="site-pwa-transfer-actions">
												<?php
												foreach (
													array(
														'add'        => array( 'chevron-right', __( 'Add selected', 'site-pwa' ) ),
														'add-all'    => array( 'chevrons-right', __( 'Add all', 'site-pwa' ) ),
														'remove'     => array( 'chevron-left', __( 'Remove selected', 'site-pwa' ) ),
														'remove-all' => array( 'chevrons-left', __( 'Remove all', 'site-pwa' ) ),
													) as $site_pwa_action => $site_pwa_button
												) :
													?>
													<button type="button" class="site-pwa-btn site-pwa-btn-icon" data-transfer-<?php echo esc_attr( $site_pwa_action ); ?> aria-label="<?php echo esc_attr( $site_pwa_button[1] ); ?>" title="<?php echo esc_attr( $site_pwa_button[1] ); ?>"><?php echo Icons::svg( $site_pwa_button[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?></button>
												<?php endforeach; ?>
											</div>
											<div class="site-pwa-transfer-col" data-transfer-selected>
												<div class="site-pwa-transfer-head"><?php esc_html_e( 'Selected', 'site-pwa' ); ?></div>
												<ul class="site-pwa-transfer-items" role="listbox" aria-multiselectable="true" aria-label="<?php esc_attr_e( 'Selected', 'site-pwa' ); ?>"></ul>
											</div>
										</div>
									</template>
									<p class="description"><?php esc_html_e( 'Optional. With groups chosen, the notice reaches only the people in "Send to" who are also in at least one of them. Other plugins offer these groups.', 'site-pwa' ); ?></p>
								</td>
							</tr>
						<?php endif; ?>
						<tr>
							<th scope="row"><label for="site-pwa-notice-at"><?php esc_html_e( 'When', 'site-pwa' ); ?></label></th>
							<td>
								<input type="datetime-local" id="site-pwa-notice-at" name="at">
								<?php /* translators: %s: the site's time zone */ ?>
								<p class="description"><?php echo esc_html( sprintf( __( 'Optional. Empty sends it now. In the site\'s time zone (%s).', 'site-pwa' ), wp_timezone_string() ) ); ?></p>
							</td>
						</tr>
					</table>
					<p class="site-pwa-notice-count" data-site-pwa-notice-count data-url="<?php echo esc_url( rest_url( Rest::NAMESPACE . '/notices/count' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>">
						<?php esc_html_e( 'People it reaches now:', 'site-pwa' ); ?>
						<strong data-site-pwa-notice-total><?php echo esc_html( number_format_i18n( count( Notices::recipients( Notices::ALL ) ) ) ); ?></strong>
					</p>
					<?php /* translators: 1: notices still allowed today, 2: the daily limit */ ?>
					<p class="description"><?php echo esc_html( sprintf( __( 'Notices left today: %1$d of %2$d.', 'site-pwa' ), $left, Settings::get()['notices_per_day'] ) ); ?></p>
					<p>
						<button type="submit" class="site-pwa-btn site-pwa-btn-primary"<?php disabled( ! $enabled ); ?>>
							<?php echo Icons::svg( 'send' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
							<span><?php esc_html_e( 'Send notice', 'site-pwa' ); ?></span>
						</button>
					</p>
				</form>
			</div>

			<div class="card">
				<h2><?php echo Icons::svg( 'history' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Last notices', 'site-pwa' ); ?></span></h2>
				<?php $site_pwa_notices = Notices::all(); ?>
				<?php if ( array() === $site_pwa_notices ) : ?>
					<p><?php esc_html_e( 'No notice was sent yet.', 'site-pwa' ); ?></p>
				<?php else : ?>
					<?php /* translators: %d: how many notices are kept */ ?>
					<p class="description"><?php echo esc_html( sprintf( __( 'The last %d notices: who sent them and to how many people, never who those people are.', 'site-pwa' ), Notices::KEEP ) ); ?></p>
					<table class="widefat striped">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'When', 'site-pwa' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Title', 'site-pwa' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Send to', 'site-pwa' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Sent by', 'site-pwa' ); ?></th>
								<th scope="col"><?php esc_html_e( 'People', 'site-pwa' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Status', 'site-pwa' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $site_pwa_notices as $site_pwa_notice ) : ?>
								<?php $site_pwa_sender = get_userdata( $site_pwa_notice['by'] ); ?>
								<tr>
									<td><?php echo esc_html( (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $site_pwa_notice['at'] ) ); ?></td>
									<td><strong><?php echo esc_html( $site_pwa_notice['title'] ); ?></strong><?php echo '' !== $site_pwa_notice['body'] ? '<br>' . esc_html( $site_pwa_notice['body'] ) : ''; ?></td>
									<td>
										<?php echo esc_html( Notices::audienceLabel( $site_pwa_notice['audience'] ) ); ?>
										<?php foreach ( $site_pwa_notice['segment_labels'] as $site_pwa_segment ) : ?>
											<br><?php echo esc_html( $site_pwa_segment ); ?>
										<?php endforeach; ?>
									</td>
									<td><?php echo esc_html( $site_pwa_sender instanceof \WP_User ? $site_pwa_sender->display_name : '—' ); ?></td>
									<td><?php echo esc_html( Notices::SENT === $site_pwa_notice['status'] ? number_format_i18n( $site_pwa_notice['count'] ) : '—' ); ?></td>
									<td>
										<?php if ( Notices::SCHEDULED === $site_pwa_notice['status'] ) : ?>
											<form class="site-pwa-notice-cancel" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
												<input type="hidden" name="action" value="<?php echo esc_attr( self::CANCEL ); ?>">
												<input type="hidden" name="notice" value="<?php echo esc_attr( $site_pwa_notice['id'] ); ?>">
												<?php wp_nonce_field( self::CANCEL ); ?>
												<span><?php esc_html_e( 'Scheduled', 'site-pwa' ); ?></span>
												<button type="submit" class="site-pwa-btn site-pwa-btn-caution">
													<?php echo Icons::svg( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
													<span><?php esc_html_e( 'Cancel', 'site-pwa' ); ?></span>
												</button>
											</form>
										<?php elseif ( Notices::CANCELLED === $site_pwa_notice['status'] ) : ?>
											<?php esc_html_e( 'Cancelled', 'site-pwa' ); ?>
										<?php else : ?>
											<?php esc_html_e( 'Sent', 'site-pwa' ); ?>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
