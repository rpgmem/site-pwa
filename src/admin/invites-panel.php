<?php
/**
 * Settings → Site PWA: the invite links.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Admin;

use SitePwa\App\Icons;
use SitePwa\App\Invites;

/**
 * Creates, lists and revokes invite links (#106).
 *
 * Drawn under the settings form, in forms of its own that post to
 * admin-post.php, because a form cannot sit inside another. Each action checks
 * `manage_options` and its nonce before it changes anything.
 *
 * @phpstan-import-type InviteLink from Invites
 */
final class InvitesPanel {

	/**
	 * The admin-post actions.
	 */
	public const CREATE = 'site_pwa_invite_create';
	public const REVOKE = 'site_pwa_invite_revoke';

	/**
	 * The nonce action both forms carry.
	 */
	public const NONCE = 'site_pwa_invites';

	/**
	 * The query argument that names what was just done.
	 */
	public const DONE = 'site_pwa_invite';

	/**
	 * Wire the two actions. Only admin-post.php runs them, and only for a
	 * signed-in user (no `nopriv` hook).
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::CREATE, array( self::class, 'create' ) );
		add_action( 'admin_post_' . self::REVOKE, array( self::class, 'revoke' ) );
	}

	/**
	 * Create an invite from the posted form, then go back to the screen.
	 */
	public static function create(): void {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by guard() above.
		$label = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['label'] ) ) : '';
		$days  = isset( $_POST['days'] ) ? absint( $_POST['days'] ) : 7;
		$max   = isset( $_POST['max'] ) ? absint( $_POST['max'] ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		Invites::create( $label, $days, $max );
		self::back( 'created' );
	}

	/**
	 * Revoke the posted invite, then go back to the screen.
	 */
	public static function revoke(): void {
		self::guard();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked by guard() above.
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['token'] ) ) : '';
		self::back( Invites::revoke( $token ) ? 'revoked' : 'missing' );
	}

	/**
	 * The screen's address, with what was just done.
	 *
	 * @param string $done `created`, `revoked` or `missing`.
	 */
	public static function screenUrl( string $done ): string {
		return add_query_arg(
			array(
				'tab'      => 'invites',
				self::DONE => $done,
			),
			admin_url( 'options-general.php?page=' . SettingsPage::SLUG )
		);
	}

	/**
	 * Print the section.
	 *
	 * @param bool $visible Whether testers-only mode is chosen; otherwise the
	 *                      tab says that invite links work only in that mode.
	 * @param bool $allowed Whether invite links are allowed.
	 */
	public static function render( bool $visible, bool $allowed ): void {
		$invites = Invites::all();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which message to show.
		$done = isset( $_GET[ self::DONE ] ) ? sanitize_key( wp_unslash( (string) $_GET[ self::DONE ] ) ) : '';
		?>
		<div id="site-pwa-invites" class="site-pwa-invites">
			<div class="card">
			<h2><?php echo Icons::svg( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Invite links', 'site-pwa' ); ?></span></h2>
			<p class="description"><?php esc_html_e( 'An invite link lets people join the test themselves. It never lets anyone in by itself: the person signs in with their own account, and the account becomes a tester until the invite is revoked. Expiry and the use limit only stop new people joining.', 'site-pwa' ); ?></p>
			<?php if ( 'created' === $done ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Invite created. Copy its link below.', 'site-pwa' ); ?></p></div>
			<?php elseif ( 'revoked' === $done ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Invite revoked. Whoever joined through it no longer sees the app.', 'site-pwa' ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! $visible ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'Invite links work only while the app is for testers only, under General → Access.', 'site-pwa' ); ?></p></div>
			<?php elseif ( ! $allowed ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'Invite links are switched off under General → Access: none of them lets anyone join until you allow them and save.', 'site-pwa' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="site-pwa-invite-new">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::CREATE ); ?>">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>">
				<p>
					<label for="site-pwa-invite-label"><?php esc_html_e( 'Label', 'site-pwa' ); ?></label>
					<input type="text" id="site-pwa-invite-label" name="label" maxlength="<?php echo esc_attr( (string) Invites::LABEL_MAX ); ?>" placeholder="<?php esc_attr_e( 'Pilot group', 'site-pwa' ); ?>" required>
				</p>
				<p>
					<label for="site-pwa-invite-days"><?php esc_html_e( 'Expires in', 'site-pwa' ); ?></label>
					<select id="site-pwa-invite-days" name="days">
						<?php foreach ( Invites::DAYS as $site_pwa_days ) : ?>
							<option value="<?php echo esc_attr( (string) $site_pwa_days ); ?>" <?php selected( 7, $site_pwa_days ); ?>>
								<?php echo esc_html( self::daysLabel( $site_pwa_days ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label for="site-pwa-invite-max"><?php esc_html_e( 'Uses', 'site-pwa' ); ?></label>
					<input type="number" id="site-pwa-invite-max" name="max" value="10" min="1" max="<?php echo esc_attr( (string) Invites::MAX_USES ); ?>" step="1" required>
				</p>
				<p>
					<button type="submit" class="site-pwa-btn site-pwa-btn-create">
						<?php echo Icons::svg( 'add' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
						<span><?php esc_html_e( 'Create invite', 'site-pwa' ); ?></span>
					</button>
				</p>
			</form>
			</div>

			<div class="card">
			<h2><?php echo Icons::svg( 'document' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Invites', 'site-pwa' ); ?></span></h2>
			<?php if ( array() === $invites ) : ?>
				<p class="site-pwa-invites-empty"><?php esc_html_e( 'No invites yet.', 'site-pwa' ); ?></p>
			<?php else : ?>
				<table class="widefat striped site-pwa-invites-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Label', 'site-pwa' ); ?></th>
							<th scope="col"><?php esc_html_e( 'State', 'site-pwa' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Joined', 'site-pwa' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Expires', 'site-pwa' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Link', 'site-pwa' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $invites as $site_pwa_invite ) : ?>
							<?php self::row( $site_pwa_invite ); ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * A lifetime, as the select shows it. One string per lifetime, because
	 * the lifetimes are fixed (Invites::DAYS).
	 *
	 * @param int $days One of Invites::DAYS.
	 */
	public static function daysLabel( int $days ): string {
		$labels = array(
			1  => __( '1 day', 'site-pwa' ),
			7  => __( '7 days', 'site-pwa' ),
			30 => __( '30 days', 'site-pwa' ),
		);
		return $labels[ $days ] ?? $labels[7];
	}

	/**
	 * The name of a state, as the screen shows it.
	 *
	 * @param string $state One of the Invites states.
	 */
	public static function stateLabel( string $state ): string {
		$labels = array(
			Invites::ACTIVE  => __( 'Active', 'site-pwa' ),
			Invites::USED    => __( 'Used up', 'site-pwa' ),
			Invites::EXPIRED => __( 'Expired', 'site-pwa' ),
			Invites::REVOKED => __( 'Revoked', 'site-pwa' ),
		);
		return $labels[ $state ] ?? $labels[ Invites::REVOKED ];
	}

	/**
	 * One invite.
	 *
	 * @param array<string, mixed> $invite The invite.
	 * @phpstan-param InviteLink $invite
	 */
	private static function row( array $invite ): void {
		$state  = Invites::state( $invite );
		$people = array() === $invite['users'] ? array() : get_users(
			array(
				'include' => array_keys( $invite['users'] ),
				'orderby' => 'display_name',
			)
		);
		$names  = array();
		foreach ( $people as $person ) {
			if ( $person instanceof \WP_User ) {
				$names[] = $person->display_name;
			}
		}
		$url     = Invites::url( $invite );
		$expires = wp_date( (string) get_option( 'date_format' ), $invite['expires'] );
		?>
		<tr data-site-pwa-invite="<?php echo esc_attr( $state ); ?>">
			<td><strong><?php echo esc_html( $invite['label'] ); ?></strong></td>
			<td><span class="site-pwa-pill site-pwa-pill-<?php echo esc_attr( $state ); ?>"><?php echo esc_html( self::stateLabel( $state ) ); ?></span></td>
			<td>
				<?php
				/* translators: 1: accounts that joined, 2: the most that may join */
				echo esc_html( sprintf( __( '%1$d of %2$d', 'site-pwa' ), count( $invite['users'] ), $invite['max'] ) );
				?>
				<?php if ( array() !== $names ) : ?>
					<br><span class="description"><?php echo esc_html( implode( ', ', $names ) ); ?></span>
				<?php endif; ?>
			</td>
			<td><?php echo esc_html( false === $expires ? '' : $expires ); ?></td>
			<td>
				<?php if ( Invites::REVOKED !== $state ) : ?>
					<div class="site-pwa-invite-actions">
						<input type="text" class="site-pwa-invite-url" value="<?php echo esc_url( $url ); ?>" readonly aria-label="<?php esc_attr_e( 'Invite link', 'site-pwa' ); ?>" data-site-pwa-invite-url>
						<button type="button" class="site-pwa-btn" data-site-pwa-copy data-copied="<?php esc_attr_e( 'Copied', 'site-pwa' ); ?>">
							<?php echo Icons::svg( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
							<span><?php esc_html_e( 'Copy', 'site-pwa' ); ?></span>
						</button>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="<?php echo esc_attr( self::REVOKE ); ?>">
							<input type="hidden" name="token" value="<?php echo esc_attr( $invite['token'] ); ?>">
							<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>">
							<button type="submit" class="site-pwa-btn site-pwa-btn-danger">
								<?php echo Icons::svg( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
								<span><?php esc_html_e( 'Revoke', 'site-pwa' ); ?></span>
							</button>
						</form>
					</div>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Stop unless the request is an administrator's, with this screen's nonce.
	 */
	private static function guard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage invites.', 'site-pwa' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::NONCE );
	}

	/**
	 * Go back to the screen.
	 *
	 * @param string $done What was done.
	 */
	private static function back( string $done ): void {
		wp_safe_redirect( self::screenUrl( $done ) );
		exit;
	}
}
