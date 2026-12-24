<?php
/**
 * Settings → Site PWA: the Android apps (Trusted Web Activity).
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Admin;

use SitePwa\App\AssetLinks;
use SitePwa\App\Icons;

/**
 * Lists the Android apps this origin trusts, adds and removes them, and hands
 * out each one's Bubblewrap configuration (#362).
 *
 * Drawn outside the settings form, in forms of their own that post to
 * admin-post.php, because the apps are their own option: a value that fails
 * validation is refused and nothing is stored. Each action checks
 * `manage_options` and its nonce before it reads anything.
 *
 * @phpstan-import-type AndroidApp from AssetLinks
 */
final class AndroidAppsPanel {

	/**
	 * The settings tab.
	 */
	public const TAB = 'android';

	/**
	 * The admin-post actions.
	 */
	public const SAVE     = 'site_pwa_android_save';
	public const REMOVE   = 'site_pwa_android_remove';
	public const DOWNLOAD = 'site_pwa_android_download';

	/**
	 * The nonce action every form carries.
	 */
	public const NONCE = 'site_pwa_android';

	/**
	 * The query argument that names what was just done.
	 */
	public const DONE = 'site_pwa_android';

	/**
	 * Wire the actions. Only admin-post.php runs them, and only for a
	 * signed-in user (no `nopriv` hook).
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::SAVE, array( self::class, 'save' ) );
		add_action( 'admin_post_' . self::REMOVE, array( self::class, 'remove' ) );
		add_action( 'admin_post_' . self::DOWNLOAD, array( self::class, 'download' ) );
	}

	/**
	 * Add or replace the posted app, then go back to the screen.
	 */
	public static function save(): void {
		self::back( self::saved() );
	}

	/**
	 * Store the posted app and say what happened: `saved`, or the value
	 * that was refused.
	 */
	public static function saved(): string {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked by guard() above.
		$package      = isset( $_POST['package'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['package'] ) ) : '';
		$fingerprints = isset( $_POST['fingerprints'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['fingerprints'] ) ) : '';
		$start        = isset( $_POST['start'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['start'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$refused = AssetLinks::save( $package, $fingerprints, $start );
		return '' === $refused ? 'saved' : 'invalid-' . $refused;
	}

	/**
	 * Remove the posted app, then go back to the screen.
	 */
	public static function remove(): void {
		self::guard();
		self::back( AssetLinks::remove( self::posted() ) ? 'removed' : 'missing' );
	}

	/**
	 * Send the posted app's Bubblewrap configuration as a file.
	 */
	public static function download(): void {
		$file = self::file();
		if ( null === $file ) {
			self::back( 'missing' );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $file['name'] . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $file['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a JSON file the browser saves, never markup.
		exit;
	}

	/**
	 * The posted app's configuration as a file, or null when no such app
	 * is listed.
	 *
	 * @return array{name: string, body: string}|null
	 */
	public static function file(): ?array {
		self::guard();
		$app = AssetLinks::find( self::posted() );
		if ( null === $app ) {
			return null;
		}
		return array(
			'name' => AssetLinks::fileName( $app['package'] ),
			'body' => (string) wp_json_encode( AssetLinks::twaManifest( $app ), JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT ) . "\n",
		);
	}

	/**
	 * The screen's address, with what was just done.
	 *
	 * @param string $done What was done.
	 */
	public static function screenUrl( string $done ): string {
		return add_query_arg(
			array(
				'tab'      => self::TAB,
				self::DONE => $done,
			),
			admin_url( 'options-general.php?page=' . SettingsPage::SLUG )
		);
	}

	/**
	 * What the screen says after an action, as a notice class and text, or
	 * null for nothing.
	 *
	 * @param string $done The DONE argument.
	 * @return array{0: string, 1: string}|null
	 */
	public static function message( string $done ): ?array {
		$messages = array(
			'saved'                => array( 'success', __( 'App saved. With a fingerprint, the published file now names it.', 'site-pwa' ) ),
			'removed'              => array( 'success', __( 'App removed. Its APK opens with an address bar from the next check Android makes.', 'site-pwa' ) ),
			'missing'              => array( 'warning', __( 'That app is not listed.', 'site-pwa' ) ),
			'invalid-package'      => array( 'error', __( 'Nothing was saved: the package name is not valid. Use the form com.example.app: two or more parts separated by dots, each starting with a letter.', 'site-pwa' ) ),
			'invalid-fingerprints' => array( 'error', __( 'Nothing was saved: a fingerprint is not valid. Paste the SHA-256 fingerprint as 32 pairs of hexadecimal digits separated by colons, at most five per app.', 'site-pwa' ) ),
			'invalid-start'        => array( 'error', __( 'Nothing was saved: the start page must be a path on this site, such as /app/, or left empty.', 'site-pwa' ) ),
			'invalid-full'         => array( 'error', __( 'Nothing was saved: the list is full. Remove an app first.', 'site-pwa' ) ),
		);
		return $messages[ $done ] ?? null;
	}

	/**
	 * Print the tab.
	 */
	public static function render(): void {
		$apps = AssetLinks::all();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which message to show.
		$done    = isset( $_GET[ self::DONE ] ) ? sanitize_key( wp_unslash( (string) $_GET[ self::DONE ] ) ) : '';
		$message = self::message( $done );
		?>
		<div class="site-pwa-android">
			<div class="card">
			<h2><?php echo Icons::svg( 'package' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Android app (APK)', 'site-pwa' ); ?></span></h2>
			<p class="description"><?php esc_html_e( 'For phones and tablets without Google Play, such as a locked kiosk, where installing from the browser only makes a shortcut. Build an APK with Bubblewrap from the file below, then list it here: the site publishes which APKs it trusts, and the APK opens full screen with no address bar.', 'site-pwa' ); ?></p>
			<?php if ( null !== $message ) : ?>
				<div class="notice notice-<?php echo esc_attr( $message[0] ); ?> inline"><p><?php echo esc_html( $message[1] ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! AssetLinks::atRoot() ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'WordPress is installed in a subdirectory, so the plugin cannot answer at the root of the address, where Android looks. Place the file there by hand, with the content shown under Apps.', 'site-pwa' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="site-pwa-android-new">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE ); ?>">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>">
				<p>
					<label for="site-pwa-android-package"><?php esc_html_e( 'Package name', 'site-pwa' ); ?></label>
					<input type="text" id="site-pwa-android-package" name="package" class="regular-text code" maxlength="255" placeholder="br.example.app" required>
				</p>
				<p>
					<label for="site-pwa-android-fingerprints"><?php esc_html_e( 'SHA-256 fingerprints', 'site-pwa' ); ?></label>
					<textarea id="site-pwa-android-fingerprints" name="fingerprints" class="large-text code" rows="2"></textarea>
					<span class="description"><?php esc_html_e( 'One per line. Leave it empty until the APK is built, then save the app again with the fingerprint that bubblewrap fingerprint generateAssetLinks prints. An app without one is not published.', 'site-pwa' ); ?></span>
				</p>
				<p>
					<label for="site-pwa-android-start"><?php esc_html_e( 'Start page', 'site-pwa' ); ?></label>
					<input type="text" id="site-pwa-android-start" name="start" class="regular-text code" maxlength="<?php echo esc_attr( (string) AssetLinks::START_MAX ); ?>" placeholder="/app/">
					<span class="description"><?php esc_html_e( 'Optional: a page of this site the APK opens on, such as a kiosk screen. Empty opens the app\'s home.', 'site-pwa' ); ?></span>
				</p>
				<p>
					<button type="submit" class="site-pwa-btn site-pwa-btn-create">
						<?php echo Icons::svg( 'add' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
						<span><?php esc_html_e( 'Save app', 'site-pwa' ); ?></span>
					</button>
				</p>
			</form>
			</div>

			<div class="card">
			<h2><?php echo Icons::svg( 'document' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Apps', 'site-pwa' ); ?></span></h2>
			<?php if ( array() === $apps ) : ?>
				<p class="site-pwa-android-empty"><?php esc_html_e( 'No apps yet, so the site publishes no file.', 'site-pwa' ); ?></p>
			<?php else : ?>
				<p<?php echo array() === AssetLinks::statements() ? ' hidden' : ''; ?>>
					<?php esc_html_e( 'Published at', 'site-pwa' ); ?>
					<a href="<?php echo esc_url( AssetLinks::url() ); ?>" target="_blank" rel="noopener"><code><?php echo esc_html( AssetLinks::url() ); ?></code></a>
				</p>
				<table class="widefat striped site-pwa-android-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Package name', 'site-pwa' ); ?></th>
							<th scope="col"><?php esc_html_e( 'SHA-256 fingerprints', 'site-pwa' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Start page', 'site-pwa' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Actions', 'site-pwa' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $apps as $site_pwa_app ) : ?>
							<?php self::row( $site_pwa_app ); ?>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php $site_pwa_file = AssetLinks::response(); ?>
				<?php if ( ! AssetLinks::atRoot() && null !== $site_pwa_file ) : ?>
					<textarea class="large-text code" rows="8" readonly aria-label="<?php esc_attr_e( 'Content of assetlinks.json', 'site-pwa' ); ?>"><?php echo esc_textarea( $site_pwa_file['body'] ); ?></textarea>
				<?php endif; ?>
			<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * One app.
	 *
	 * @param array<string, mixed> $app The app.
	 * @phpstan-param AndroidApp $app
	 */
	private static function row( array $app ): void {
		?>
		<tr>
			<td><code><?php echo esc_html( $app['package'] ); ?></code></td>
			<td>
				<?php if ( array() === $app['fingerprints'] ) : ?>
					<span class="site-pwa-pill site-pwa-pill-warning"><?php esc_html_e( 'Not published: add the fingerprint', 'site-pwa' ); ?></span>
				<?php endif; ?>
				<?php foreach ( $app['fingerprints'] as $site_pwa_fingerprint ) : ?>
					<code class="site-pwa-android-fingerprint"><?php echo esc_html( $site_pwa_fingerprint ); ?></code>
				<?php endforeach; ?>
			</td>
			<td><code><?php echo esc_html( '' === $app['start'] ? '—' : $app['start'] ); ?></code></td>
			<td>
				<div class="site-pwa-android-actions">
					<?php self::action( self::DOWNLOAD, $app['package'], 'download', __( 'Download Bubblewrap configuration', 'site-pwa' ), '' ); ?>
					<?php self::action( self::REMOVE, $app['package'], 'close', __( 'Remove', 'site-pwa' ), ' site-pwa-btn-danger' ); ?>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * One button, in a form of its own.
	 *
	 * @param string $action  The admin-post action.
	 * @param string $package The app's package name.
	 * @param string $icon    The button's icon.
	 * @param string $label   The button's text.
	 * @param string $kind    An extra button class, with its leading space, or ''.
	 */
	private static function action( string $action, string $package, string $icon, string $label, string $kind ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
			<input type="hidden" name="package" value="<?php echo esc_attr( $package ); ?>">
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>">
			<button type="submit" class="site-pwa-btn<?php echo esc_attr( $kind ); ?>">
				<?php echo Icons::svg( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
				<span><?php echo esc_html( $label ); ?></span>
			</button>
		</form>
		<?php
	}

	/**
	 * The posted package name.
	 */
	private static function posted(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- every caller runs guard() first.
		return isset( $_POST['package'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['package'] ) ) : '';
	}

	/**
	 * Stop unless the request is an administrator's, with this screen's nonce.
	 */
	private static function guard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the Android apps.', 'site-pwa' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::NONCE );
	}

	/**
	 * Go back to the screen.
	 *
	 * @param string $done What was done.
	 */
	private static function back( string $done ): never {
		wp_safe_redirect( self::screenUrl( $done ) );
		exit;
	}
}
