<?php
/**
 * Settings → Site PWA → App usage.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Admin;

use SitePwa\App\Icons;
use SitePwa\App\Usage;
use SitePwa\Push\Dispatch;
use SitePwa\Push\Stats;
use SitePwa\Push\Subscriptions;
use SitePwa\Push\Types;

/**
 * Who opens the installed app (#112): the counts, the kinds of device and the
 * people, with a CSV export. It shows openings, not installs, and says so.
 */
final class UsagePanel {

	/**
	 * The CSV export's admin-post action and nonce.
	 */
	public const EXPORT = 'site_pwa_usage_export';

	/**
	 * Rows per page.
	 */
	public const PER_PAGE = 20;

	/**
	 * Wire the export. Only admin-post.php runs it, for a signed-in user.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::EXPORT, array( self::class, 'export' ) );
	}

	/**
	 * The notifications card (#142): sent and opened over each period, then
	 * per kind over the last 30 days. Counts only, never a person.
	 */
	private static function notifications(): void {
		$labels = array_map( static fn( array $type ): string => $type['label'], Types::all() );
		?>
		<div class="card">
		<h2><?php echo Icons::svg( 'bell' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Notifications sent and opened', 'site-pwa' ); ?></span></h2>
		<p class="description"><?php esc_html_e( 'Sent counts each person whose phone received a notice; opened counts a tap on it. Only these totals are kept, for 90 days.', 'site-pwa' ); ?></p>
		<table class="widefat striped site-pwa-usage-push">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Period', 'site-pwa' ); ?></th>
					<th scope="col"><?php echo esc_html( _x( 'Sent', 'notifications sent, a column', 'site-pwa' ) ); ?></th>
					<th scope="col"><?php esc_html_e( 'Opened', 'site-pwa' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( Usage::PERIODS as $site_pwa_days ) : ?>
					<?php $site_pwa_counts = Stats::totals( $site_pwa_days ); ?>
					<tr>
						<th scope="row">
							<?php
							/* translators: %d: a number of days */
							echo esc_html( sprintf( __( 'Last %d days', 'site-pwa' ), $site_pwa_days ) );
							?>
						</th>
						<td><?php echo esc_html( number_format_i18n( $site_pwa_counts['sent'] ) ); ?></td>
						<td><?php echo esc_html( self::opened( $site_pwa_counts ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php $site_pwa_kinds = Stats::byType( 30 ); ?>
		<?php if ( array() !== $site_pwa_kinds ) : ?>
			<h3><?php esc_html_e( 'By kind, last 30 days', 'site-pwa' ); ?></h3>
			<table class="widefat striped site-pwa-usage-push">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Kind', 'site-pwa' ); ?></th>
						<th scope="col"><?php echo esc_html( _x( 'Sent', 'notifications sent, a column', 'site-pwa' ) ); ?></th>
						<th scope="col"><?php esc_html_e( 'Opened', 'site-pwa' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $site_pwa_kinds as $site_pwa_kind => $site_pwa_counts ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( '' === $site_pwa_kind ? __( 'Without a kind', 'site-pwa' ) : ( $labels[ $site_pwa_kind ] ?? $site_pwa_kind ) ); ?></th>
							<td><?php echo esc_html( number_format_i18n( $site_pwa_counts['sent'] ) ); ?></td>
							<td><?php echo esc_html( self::opened( $site_pwa_counts ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The opened count with its share of the sent ones.
	 *
	 * @param array{sent: int, opened: int} $counts The counts.
	 */
	public static function opened( array $counts ): string {
		$rate = Stats::rate( $counts );
		if ( null === $rate ) {
			return number_format_i18n( $counts['opened'] );
		}
		/* translators: 1: a number of notifications opened, 2: the share of those sent, as a percentage */
		return sprintf( __( '%1$s (%2$d%%)', 'site-pwa' ), number_format_i18n( $counts['opened'] ), $rate );
	}

	/**
	 * The filter the request asks for.
	 *
	 * @return array{period: string, search: string, page: int}
	 */
	public static function filter(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only filter of an admin screen; the export checks its own nonce.
		$period = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( (string) $_GET['period'] ) ) : '30';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '';
		$page   = isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return array(
			'period' => Usage::period( $period ),
			'search' => $search,
			'page'   => max( 1, $page ),
		);
	}

	/**
	 * Print the tab.
	 */
	public static function render(): void {
		$filter = self::filter();
		$counts = array();
		foreach ( Usage::PERIODS as $days ) {
			$counts[ $days ] = Usage::count( $days );
		}
		$kinds = array();
		foreach ( Usage::PLATFORM as $kind ) {
			$kinds[ $kind ] = Usage::count( 30, $kind );
		}
		$widest = max( 1, max( $kinds ) );
		$people = Usage::people( $filter['period'], $filter['search'], $filter['page'], self::PER_PAGE );
		$pages  = max( 1, (int) ceil( $people['total'] / self::PER_PAGE ) );
		?>
		<div class="site-pwa-usage">
			<div class="site-pwa-usage-stats">
				<?php foreach ( $counts as $site_pwa_days => $site_pwa_count ) : ?>
					<div class="site-pwa-usage-stat">
						<span class="site-pwa-usage-label">
							<?php
							/* translators: %d: a number of days */
							echo esc_html( sprintf( __( 'Opened in the last %d days', 'site-pwa' ), $site_pwa_days ) );
							?>
						</span>
						<strong><?php echo esc_html( number_format_i18n( $site_pwa_count ) ); ?></strong>
					</div>
				<?php endforeach; ?>
				<?php if ( Dispatch::enabled() ) : ?>
					<div class="site-pwa-usage-stat">
						<span class="site-pwa-usage-label"><?php esc_html_e( 'With notifications on', 'site-pwa' ); ?></span>
						<strong><?php echo esc_html( number_format_i18n( Subscriptions::accounts() ) ); ?></strong>
					</div>
				<?php endif; ?>
			</div>

			<div class="card">
			<h2><?php echo Icons::svg( 'grid' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'By kind of device, last 30 days', 'site-pwa' ); ?></span></h2>
			<ul class="site-pwa-usage-bars">
				<?php foreach ( $kinds as $site_pwa_kind => $site_pwa_count ) : ?>
					<li>
						<span class="site-pwa-usage-bar-name"><?php echo esc_html( Usage::platformLabel( $site_pwa_kind ) ); ?></span>
						<span class="site-pwa-usage-bar"><span class="site-pwa-usage-bar-fill site-pwa-usage-bar-<?php echo esc_attr( (string) ( 10 * (int) round( 10 * $site_pwa_count / $widest ) ) ); ?>"></span></span>
						<span class="site-pwa-usage-bar-count"><?php echo esc_html( number_format_i18n( $site_pwa_count ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>

			</div>

			<?php if ( Dispatch::enabled() || array() !== Stats::byType( Stats::DAYS ) ) : ?>
				<?php self::notifications(); ?>
			<?php endif; ?>

			<div class="card">
			<h2><?php echo Icons::svg( 'user' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Who uses the app', 'site-pwa' ); ?></span></h2>
			<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="site-pwa-usage-filter">
				<input type="hidden" name="page" value="<?php echo esc_attr( SettingsPage::SLUG ); ?>">
				<input type="hidden" name="tab" value="<?php echo esc_attr( SettingsPage::TAB_USAGE ); ?>">
				<p>
					<label for="site-pwa-usage-period"><?php esc_html_e( 'Period', 'site-pwa' ); ?></label>
					<select id="site-pwa-usage-period" name="period">
						<?php foreach ( self::periods() as $site_pwa_value => $site_pwa_label ) : ?>
							<option value="<?php echo esc_attr( (string) $site_pwa_value ); ?>" <?php selected( $filter['period'], (string) $site_pwa_value ); ?>><?php echo esc_html( $site_pwa_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label for="site-pwa-usage-search"><?php esc_html_e( 'Search', 'site-pwa' ); ?></label>
					<input type="search" id="site-pwa-usage-search" name="s" value="<?php echo esc_attr( $filter['search'] ); ?>" placeholder="<?php esc_attr_e( 'Name, username or email', 'site-pwa' ); ?>">
				</p>
				<p>
					<button type="submit" class="site-pwa-btn">
						<?php echo Icons::svg( 'sliders' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
						<span><?php esc_html_e( 'Filter', 'site-pwa' ); ?></span>
					</button>
				</p>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="site-pwa-usage-export">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::EXPORT ); ?>">
				<input type="hidden" name="period" value="<?php echo esc_attr( $filter['period'] ); ?>">
				<input type="hidden" name="s" value="<?php echo esc_attr( $filter['search'] ); ?>">
				<?php wp_nonce_field( self::EXPORT ); ?>
				<button type="submit" class="site-pwa-btn">
					<?php echo Icons::svg( 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
					<span><?php esc_html_e( 'Export CSV', 'site-pwa' ); ?></span>
				</button>
			</form>

			<?php if ( array() === $people['rows'] ) : ?>
				<p class="site-pwa-usage-empty"><?php esc_html_e( 'Nobody in this period.', 'site-pwa' ); ?></p>
			<?php else : ?>
				<table class="widefat striped site-pwa-usage-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'User', 'site-pwa' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last opened the app', 'site-pwa' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Kind of device', 'site-pwa' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $people['rows'] as $site_pwa_row ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( $site_pwa_row['user']->display_name ); ?></strong><br>
									<span class="description"><?php echo esc_html( $site_pwa_row['user']->user_email ); ?></span>
								</td>
								<td><?php echo esc_html( self::when( $site_pwa_row['at'] ) ); ?></td>
								<td><?php echo esc_html( Usage::platformLabel( $site_pwa_row['platform'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php if ( $pages > 1 ) : ?>
					<p class="site-pwa-usage-pages">
						<?php
						echo wp_kses_post(
							(string) paginate_links(
								array(
									'base'    => add_query_arg( 'paged', '%#%' ),
									'format'  => '',
									'current' => $filter['page'],
									'total'   => $pages,
								)
							)
						);
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>

			<p class="description"><?php esc_html_e( 'This counts who opened the installed app in the period, not who still has it installed: a phone does not tell the site when the app is removed.', 'site-pwa' ); ?></p>
			<p class="description"><?php esc_html_e( 'Per person, the site keeps only the date of the last opening of the installed app and the kind of device: no IP address, model or device identifier. The record is part of WordPress\'s personal data export and erasure, goes when the account is deleted, and is removed when the plugin is uninstalled.', 'site-pwa' ); ?></p>
			</div>
		</div>
		<?php
	}

	/**
	 * The periods the filter offers. PHP stores the day counts as integer
	 * keys; the markup prints them as strings.
	 *
	 * @return array<int|string, string>
	 */
	public static function periods(): array {
		return array(
			'7'          => __( 'Last 7 days', 'site-pwa' ),
			'30'         => __( 'Last 30 days', 'site-pwa' ),
			'90'         => __( 'Last 90 days', 'site-pwa' ),
			Usage::STALE => __( 'Not seen for more than 90 days', 'site-pwa' ),
		);
	}

	/**
	 * A last opening, as the list shows it: "today", or "3 days ago", with the
	 * date beside it.
	 *
	 * @param int      $at  The opening.
	 * @param int|null $now The time, for tests.
	 */
	public static function when( int $at, ?int $now = null ): string {
		$now  = $now ?? time();
		$date = (string) wp_date( (string) get_option( 'date_format' ), $at );
		if ( wp_date( 'Y-m-d', $at ) === wp_date( 'Y-m-d', $now ) ) {
			/* translators: %s: a date */
			return sprintf( __( 'Today (%s)', 'site-pwa' ), $date );
		}
		/* translators: 1: how long ago, as "3 days", 2: a date */
		return sprintf( __( '%1$s ago (%2$s)', 'site-pwa' ), human_time_diff( $at, $now ), $date );
	}

	/**
	 * Send the CSV of the filtered list.
	 */
	public static function export(): void {
		$csv = self::csv();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="site-pwa-usage-' . gmdate( 'Y-m-d' ) . '.csv"' );
		header( 'Cache-Control: private, no-store' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV, every cell neutralised by cell().
		exit;
	}

	/**
	 * The CSV, after checking the capability and the nonce.
	 */
	public static function csv(): string {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to export app usage.', 'site-pwa' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::EXPORT );
		$period = isset( $_POST['period'] ) ? Usage::period( sanitize_key( wp_unslash( (string) $_POST['period'] ) ) ) : '30';
		$search = isset( $_POST['s'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['s'] ) ) : '';
		$people = Usage::people( $period, $search, 1, 0 );

		$lines = array(
			array( __( 'Name', 'site-pwa' ), __( 'Email', 'site-pwa' ), __( 'Last opened the app', 'site-pwa' ), __( 'Kind of device', 'site-pwa' ) ),
		);
		foreach ( $people['rows'] as $row ) {
			$lines[] = array(
				$row['user']->display_name,
				$row['user']->user_email,
				(string) wp_date( 'Y-m-d H:i', $row['at'] ),
				Usage::platformLabel( $row['platform'] ),
			);
		}
		$out = '';
		foreach ( $lines as $line ) {
			$out .= implode( ',', array_map( array( self::class, 'cell' ), $line ) ) . "\r\n";
		}
		return "\xEF\xBB\xBF" . $out;
	}

	/**
	 * One CSV cell, quoted, with a leading formula character neutralised so a
	 * spreadsheet never runs a name as a formula.
	 *
	 * @param string $value The value.
	 */
	public static function cell( string $value ): string {
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}
		return '"' . str_replace( '"', '""', $value ) . '"';
	}
}
