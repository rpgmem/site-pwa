<?php
/**
 * Settings → Site PWA → Diagnostics.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Admin;

use SitePwa\App\Conflicts;
use SitePwa\App\IconGround;
use SitePwa\App\Icons;
use SitePwa\App\Lean;
use SitePwa\App\AssetLinks;
use SitePwa\App\Routes;
use SitePwa\App\Sessions;
use SitePwa\Push\Dispatch;
use SitePwa\Settings;

/**
 * Why the app or its notifications may not work, in one place (#152).
 *
 * Each check answers pass, warning, fail or skip, with one sentence on what
 * to do. The checks that read the site's own state run whenever the tab is
 * drawn; the two that fetch the manifest and the worker over HTTP run only
 * when the administrator asks, through admin-post.php with a nonce, and only
 * reach this site's own addresses. Nothing is stored: the fetch results
 * travel back in the redirect's address.
 */
final class Diagnostics {

	/**
	 * The tab's id.
	 */
	public const TAB = 'diagnostics';

	/**
	 * The admin-post action and nonce of the on-demand fetch.
	 */
	public const ACTION = 'site_pwa_diagnose';

	/**
	 * The query argument carrying the fetch results back to the screen.
	 */
	public const RESULT = 'site_pwa_reach';

	/**
	 * How long a queued notification may wait before the cron check warns,
	 * in seconds. WP-Cron runs on a visit, so a quiet site waits a little.
	 */
	public const LATE = 600;

	public const PASS    = 'pass';
	public const WARNING = 'warning';
	public const FAIL    = 'fail';
	public const SKIP    = 'skip';

	/**
	 * Wire the on-demand fetch; only admin-post.php runs it.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'send' ) );
	}

	/**
	 * Every check, in the order the tab lists them.
	 *
	 * @return list<array{id: string, label: string, status: string, detail: string}>
	 */
	public static function checks(): array {
		$reach  = self::reported();
		$checks = array(
			self::access(),
			self::https(),
			self::permalinks(),
			self::conflicts(),
			self::images(),
			self::lean(),
			self::manifest( $reach['manifest'] ?? null ),
			self::worker( $reach['worker'] ?? null ),
			self::assetLinks( $reach['assetlinks'] ?? null ),
			self::openssl(),
			self::cron(),
		);
		return array_values( array_filter( $checks ) );
	}

	/**
	 * Whether the app is on at all.
	 *
	 * @return array{id: string, label: string, status: string, detail: string}
	 */
	public static function access(): array {
		$on = Settings::enabled();
		return self::line(
			'access',
			__( 'The app is on', 'site-pwa' ),
			$on ? self::PASS : self::WARNING,
			$on ? '' : __( 'The app is off, so nothing below reaches anyone. Choose who can use it under General.', 'site-pwa' )
		);
	}

	/**
	 * Whether the site is served over HTTPS, without which no browser
	 * installs the app or registers its worker.
	 *
	 * @return array{id: string, label: string, status: string, detail: string}
	 */
	public static function https(): array {
		$secure = 'https' === wp_parse_url( home_url( '/' ), PHP_URL_SCHEME );
		return self::line(
			'https',
			__( 'The site is served over HTTPS', 'site-pwa' ),
			$secure ? self::PASS : self::FAIL,
			$secure ? '' : __( 'Browsers install an app and run its service worker only over HTTPS. Change the site\'s address under Settings → General to https://.', 'site-pwa' )
		);
	}

	/**
	 * Whether the app's addresses resolve: a structure other than plain
	 * permalinks, and the app's rules flushed for this revision.
	 *
	 * @return array{id: string, label: string, status: string, detail: string}
	 */
	public static function permalinks(): array {
		$label = __( 'The app\'s addresses work', 'site-pwa' );
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return self::line( 'permalinks', $label, self::FAIL, __( 'The site uses plain permalinks, so /app/ and the worker cannot be reached. Choose any other structure under Settings → Permalinks.', 'site-pwa' ) );
		}
		$rules   = get_option( 'rewrite_rules' );
		$current = get_option( Routes::REVISION_OPTION ) === Routes::REVISION . '|' . Routes::prefix()
			&& is_array( $rules ) && isset( $rules[ '^' . preg_quote( Routes::SW_FILE, '/' ) . '$' ] );
		return self::line(
			'permalinks',
			$label,
			$current ? self::PASS : self::FAIL,
			$current ? '' : __( 'The app\'s address rules are not in place. Open Settings → Permalinks and save it once without changes.', 'site-pwa' )
		);
	}

	/**
	 * Plugins that replace the app's worker keep the app off; plugins whose
	 * forced sign-out the app handles are named for reference.
	 *
	 * @return array{id: string, label: string, status: string, detail: string}
	 */
	public static function conflicts(): array {
		$label    = __( 'No other plugin takes the service worker', 'site-pwa' );
		$conflict = Conflicts::active();
		if ( array() !== $conflict ) {
			/* translators: %s: plugin names, comma separated */
			return self::line( 'conflicts', $label, self::FAIL, sprintf( __( 'Active and registering its own service worker: %s. The app stays off until it is replaced; see Other plugins in the documentation.', 'site-pwa' ), implode( ', ', $conflict ) ) );
		}
		$handled = Sessions::active();
		return self::line(
			'conflicts',
			$label,
			self::PASS,
			/* translators: %s: plugin names, comma separated */
			array() === $handled ? '' : sprintf( __( 'Handled: %s (forced sign-out, under General → Other plugins).', 'site-pwa' ), implode( ', ', $handled ) )
		);
	}

	/**
	 * The manifest, as the last on-demand fetch found it.
	 *
	 * @param string|null $result `ok`, `invalid`, an HTTP status, `0` for no answer, or null when not fetched.
	 * @return array{id: string, label: string, status: string, detail: string}
	 */
	public static function manifest( ?string $result ): array {
		$label = __( 'The manifest answers', 'site-pwa' );
		if ( null === $result ) {
			return self::line( 'manifest', $label, self::SKIP, self::notFetched() );
		}
		if ( 'ok' === $result ) {
			return self::line( 'manifest', $label, self::PASS, '' );
		}
		if ( 'invalid' === $result ) {
			return self::line( 'manifest', $label, self::FAIL, __( 'The manifest answered, but not as the app\'s JSON with a 512 px icon. A cache or optimisation plugin may be rewriting it; exclude /app/manifest.webmanifest from it.', 'site-pwa' ) );
		}
		return self::line( 'manifest', $label, self::FAIL, self::unreached( $result ) );
	}

	/**
	 * The worker, as the last on-demand fetch found it.
	 *
	 * @param string|null $result `ok`, `invalid`, an HTTP status, `0` for no answer, or null when not fetched.
	 * @return array{id: string, label: string, status: string, detail: string}
	 */
	public static function worker( ?string $result ): array {
		$label = __( 'The service worker answers', 'site-pwa' );
		if ( null === $result ) {
			return self::line( 'worker', $label, self::SKIP, self::notFetched() );
		}
		if ( 'ok' === $result ) {
			return self::line( 'worker', $label, self::PASS, '' );
		}
		if ( 'invalid' === $result ) {
			return self::line( 'worker', $label, self::FAIL, __( 'The worker answered, but not as the app\'s JavaScript allowed at the site root. A cache or optimisation plugin may be rewriting it; exclude it from that plugin.', 'site-pwa' ) );
		}
		return self::line( 'worker', $label, self::FAIL, self::unreached( $result ) );
	}

	/**
	 * The Android apps' file (#362), as the last on-demand fetch found it;
	 * null, and not listed, while no app is published.
	 *
	 * @param string|null $result `ok`, `invalid`, an HTTP status, `0` for no answer, or null when not fetched.
	 * @return array{id: string, label: string, status: string, detail: string}|null
	 */
	public static function assetLinks( ?string $result ): ?array {
		if ( array() === AssetLinks::statements() ) {
			return null;
		}
		$label = __( 'The Android apps\' file answers', 'site-pwa' );
		if ( ! AssetLinks::atRoot() ) {
			return self::line( 'assetlinks', $label, self::FAIL, __( 'WordPress is installed in a subdirectory, so it cannot answer at the root of the address, where Android looks. Place the file there by hand; the Android app tab shows its content.', 'site-pwa' ) );
		}
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return self::line( 'assetlinks', $label, self::FAIL, __( 'The site uses plain permalinks, so the file cannot be reached. Choose any other structure under Settings → Permalinks.', 'site-pwa' ) );
		}
		if ( null === $result ) {
			return self::line( 'assetlinks', $label, self::SKIP, __( 'Use the button below to fetch it.', 'site-pwa' ) );
		}
		if ( 'ok' === $result ) {
			return self::line( 'assetlinks', $label, self::PASS, '' );
		}
		if ( 'invalid' === $result ) {
			return self::line( 'assetlinks', $label, self::FAIL, __( 'An answer came, but not the apps listed on the Android app tab. A cache, or a file the host keeps under /.well-known/, is served instead; clear the cache or remove that file.', 'site-pwa' ) );
		}
		if ( 1 === preg_match( '/^3\d\d$/', $result ) ) {
			/* translators: %s: an HTTP status code */
			return self::line( 'assetlinks', $label, self::FAIL, sprintf( __( 'It answered with a redirect (HTTP %s), and Android follows none: the APK would open with an address bar. A redirect from www, to https or to a trailing slash is the usual cause; serve the file at this exact address.', 'site-pwa' ), $result ) );
		}
		if ( '404' === $result ) {
			return self::line( 'assetlinks', $label, self::FAIL, __( 'It answered with HTTP 404. The host may answer /.well-known/ itself before WordPress runs; ask it to pass that address to WordPress, or save Settings → Permalinks once.', 'site-pwa' ) );
		}
		return self::line( 'assetlinks', $label, self::FAIL, self::unreached( $result ) );
	}

	/**
	 * Whether PHP can draw the icon's background and the iOS startup images (#164).
	 *
	 * @param bool|null $available Whether GD is there; asked when null.
	 * @return array{id: string, label: string, status: string, detail: string}
	 */
	public static function images( ?bool $available = null ): array {
		$ok = $available ?? IconGround::available();
		return self::line(
			'images',
			__( 'The server can draw the app\'s icon pictures', 'site-pwa' ),
			$ok ? self::PASS : self::WARNING,
			$ok ? '' : __( 'PHP\'s GD image library is missing, so the site draws no icon background and no iPhone startup image: the app still installs with the icon as it is. Ask the host to enable it.', 'site-pwa' )
		);
	}

	/**
	 * Whether the lean app is in effect: its loader is in mu-plugins (#192).
	 *
	 * @param string|null $status The loader's status; read when null.
	 * @return array{id: string, label: string, status: string, detail: string}
	 */
	public static function lean( ?string $status = null ): array {
		$label = __( 'The app loads only the plugins and the theme it needs', 'site-pwa' );
		if ( ! Settings::get()['lean'] ) {
			return self::line( 'lean', $label, self::SKIP, __( 'Load only what the app needs (plugins and theme) is off, so the app loads every plugin and the site\'s theme.', 'site-pwa' ) );
		}
		$status = $status ?? Lean::status();
		if ( 'current' === $status ) {
			return self::line( 'lean', $label, self::PASS, '' );
		}
		return self::line(
			'lean',
			$label,
			self::WARNING,
			'foreign' === $status
				/* translators: %s: the file name in wp-content/mu-plugins. */
				? sprintf( __( 'Another file named %s is in wp-content/mu-plugins, so Site PWA did not replace it and the app loads every plugin and the site\'s theme. Rename or remove that file, then open this screen again.', 'site-pwa' ), Lean::LOADER )
				/* translators: %s: the file name in wp-content/mu-plugins. */
				: sprintf( __( 'Site PWA could not write %s into wp-content/mu-plugins, so the app loads every plugin and the site\'s theme and is slower than it needs to be. Ask the host to make that folder writable for the web server, then open this screen again.', 'site-pwa' ), Lean::LOADER )
		);
	}

	/**
	 * Whether PHP's OpenSSL can sign and encrypt push messages (P-256).
	 *
	 * @return array{id: string, label: string, status: string, detail: string}
	 */
	public static function openssl(): array {
		$label = __( 'The server can encrypt notifications', 'site-pwa' );
		if ( ! Dispatch::enabled() ) {
			return self::line( 'openssl', $label, self::SKIP, __( 'Notifications are off.', 'site-pwa' ) );
		}
		$curves = function_exists( 'openssl_get_curve_names' ) ? openssl_get_curve_names() : false;
		$ok     = is_array( $curves ) && in_array( 'prime256v1', $curves, true );
		return self::line(
			'openssl',
			$label,
			$ok ? self::PASS : self::FAIL,
			$ok ? '' : __( 'PHP\'s OpenSSL extension is missing or lacks the P-256 curve, so no notification can be sent. Ask the host to enable it.', 'site-pwa' )
		);
	}

	/**
	 * Whether WP-Cron runs, since every notification is sent from it.
	 *
	 * @param int|null  $now      The current Unix time; the clock when null.
	 * @param bool|null $disabled Whether DISABLE_WP_CRON is on; read from the constant when null.
	 * @return array{id: string, label: string, status: string, detail: string}
	 */
	public static function cron( ?int $now = null, ?bool $disabled = null ): array {
		$label = __( 'Scheduled tasks run (WP-Cron)', 'site-pwa' );
		if ( ! Dispatch::enabled() ) {
			return self::line( 'cron', $label, self::SKIP, __( 'Notifications are off.', 'site-pwa' ) );
		}
		$now    = $now ?? time();
		$oldest = self::oldestQueued();
		if ( null !== $oldest && $now - $oldest > self::LATE ) {
			return self::line(
				'cron',
				$label,
				self::WARNING,
				sprintf(
					/* translators: %d: minutes */
					__( 'Notifications queued %d minutes ago have not been sent, so WP-Cron is not running. If DISABLE_WP_CRON is set, the server must call wp-cron.php every few minutes.', 'site-pwa' ),
					(int) floor( ( $now - $oldest ) / MINUTE_IN_SECONDS )
				)
			);
		}
		$disabled = $disabled ?? ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON );
		if ( $disabled ) {
			return self::line( 'cron', $label, self::WARNING, __( 'DISABLE_WP_CRON is set, so notifications are sent only when the server calls wp-cron.php. Make sure a scheduled task on the server does, every few minutes.', 'site-pwa' ) );
		}
		return self::line( 'cron', $label, self::PASS, '' );
	}

	/**
	 * When the oldest notification still waiting to be sent was queued.
	 */
	private static function oldestQueued(): ?int {
		$crons = _get_cron_array();
		if ( ! is_array( $crons ) ) {
			return null;
		}
		foreach ( $crons as $time => $hooks ) {
			if ( is_array( $hooks ) && isset( $hooks[ Dispatch::CRON ] ) ) {
				return (int) $time;
			}
		}
		return null;
	}

	/**
	 * Fetch the manifest and the worker from this site, as a browser would,
	 * and the Android apps' file while any app is listed.
	 *
	 * @return array<string, string>
	 */
	public static function reach(): array {
		$args     = array(
			'timeout'     => 10,
			'redirection' => 0,
			// The same choice core's Site Health loopback makes.
			'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own filter, read as core's loopback reads it.
		);
		$manifest = wp_safe_remote_get( Routes::url( 'manifest' ), $args );
		$worker   = wp_safe_remote_get( Routes::url( 'sw' ), $args );
		$results  = array(
			'manifest' => self::verdict( $manifest, array( self::class, 'validManifest' ) ),
			'worker'   => self::verdict( $worker, array( self::class, 'validWorker' ) ),
		);
		if ( array() !== AssetLinks::statements() && AssetLinks::atRoot() ) {
			$results['assetlinks'] = self::verdict( wp_safe_remote_get( AssetLinks::url(), $args ), array( self::class, 'validAssetLinks' ) );
		}
		return $results;
	}

	/**
	 * The result code of one fetch.
	 *
	 * @param array<string, mixed>|\WP_Error $response What the fetch returned.
	 * @param callable                       $valid    Whether a 200 answer is the app's.
	 */
	private static function verdict( $response, callable $valid ): string {
		if ( is_wp_error( $response ) ) {
			return '0';
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return (string) $code;
		}
		return $valid( $response ) ? 'ok' : 'invalid';
	}

	/**
	 * Whether an answer is the app's manifest: JSON with a start URL and a
	 * 512 px icon.
	 *
	 * @param array<string, mixed> $response The answer.
	 */
	public static function validManifest( array $response ): bool {
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['start_url'] ) || ! isset( $data['icons'] ) || ! is_array( $data['icons'] ) ) {
			return false;
		}
		foreach ( $data['icons'] as $icon ) {
			if ( is_array( $icon ) && isset( $icon['sizes'] ) && in_array( '512x512', explode( ' ', (string) $icon['sizes'] ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether an answer is the Android apps' file: JSON holding exactly the
	 * statements the listed apps make.
	 *
	 * @param array<string, mixed> $response The answer.
	 */
	public static function validAssetLinks( array $response ): bool {
		return false !== strpos( self::header( $response, 'content-type' ), 'json' )
			&& json_decode( (string) wp_remote_retrieve_body( $response ), true ) === AssetLinks::statements();
	}

	/**
	 * Whether an answer is the app's worker: JavaScript, allowed at the site
	 * root, carrying the app's configuration.
	 *
	 * @param array<string, mixed> $response The answer.
	 */
	public static function validWorker( array $response ): bool {
		$type    = self::header( $response, 'content-type' );
		$allowed = self::header( $response, 'service-worker-allowed' );
		return false !== strpos( $type, 'javascript' )
			&& Routes::scope() === $allowed
			&& false !== strpos( (string) wp_remote_retrieve_body( $response ), 'SITE_PWA_CONFIG' );
	}

	/**
	 * One header of an answer; a header sent twice counts by its first value.
	 *
	 * @param array<string, mixed> $response The answer.
	 * @param string               $name     The header's name.
	 */
	private static function header( array $response, string $name ): string {
		$value = wp_remote_retrieve_header( $response, $name );
		if ( is_array( $value ) ) {
			$value = reset( $value );
		}
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Run the fetch and go back to the tab.
	 */
	public static function send(): void {
		wp_safe_redirect( self::run() );
		exit;
	}

	/**
	 * Check the request, fetch, and say where to go back to.
	 */
	public static function run(): string {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to run the diagnostics.', 'site-pwa' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		return add_query_arg(
			array(
				'tab'        => self::TAB,
				self::RESULT => self::reach(),
			),
			admin_url( 'options-general.php?page=' . SettingsPage::SLUG )
		);
	}

	/**
	 * The fetch results the screen's address carries, each one checked
	 * against the codes {@see self::verdict()} writes.
	 *
	 * @return array<string, string>
	 */
	public static function reported(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only picks which message to show; each value is matched against a fixed pattern below.
		$raw = isset( $_GET[ self::RESULT ] ) && is_array( $_GET[ self::RESULT ] ) ? wp_unslash( $_GET[ self::RESULT ] ) : array();
		$out = array();
		foreach ( array( 'manifest', 'worker', 'assetlinks' ) as $key ) {
			$value = isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) ? $raw[ $key ] : '';
			if ( 1 === preg_match( '/^(ok|invalid|\d{1,3})$/', $value ) ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Print the tab.
	 */
	public static function render(): void {
		$checks = self::checks();
		?>
		<div class="card">
			<h2><?php echo Icons::svg( 'gauge' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Diagnostics', 'site-pwa' ); ?></span></h2>
			<p class="description"><?php esc_html_e( 'What the app needs from the site and the server. The two fetches ask this site for the manifest and the worker, as a phone would; nothing is sent anywhere else.', 'site-pwa' ); ?></p>
			<table class="widefat striped site-pwa-diagnostics">
				<tbody>
				<?php foreach ( $checks as $site_pwa_check ) : ?>
					<tr id="site-pwa-check-<?php echo esc_attr( $site_pwa_check['id'] ); ?>">
						<td><span class="site-pwa-pill site-pwa-pill-<?php echo esc_attr( $site_pwa_check['status'] ); ?>"><?php echo esc_html( self::statusLabel( $site_pwa_check['status'] ) ); ?></span></td>
						<th scope="row"><?php echo esc_html( $site_pwa_check['label'] ); ?></th>
						<td><?php echo esc_html( $site_pwa_check['detail'] ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( Settings::enabled() || array() !== AssetLinks::statements() ) : ?>
				<p>
					<a class="site-pwa-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION ) ); ?>">
						<?php echo Icons::svg( 'sync' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
						<span><?php esc_html_e( 'Fetch the manifest and the worker', 'site-pwa' ); ?></span>
					</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The name of a status, as the tab shows it.
	 *
	 * @param string $status One of the status constants.
	 */
	public static function statusLabel( string $status ): string {
		$labels = array(
			self::PASS    => __( 'OK', 'site-pwa' ),
			self::WARNING => __( 'Warning', 'site-pwa' ),
			self::FAIL    => __( 'Problem', 'site-pwa' ),
			self::SKIP    => __( 'Not checked', 'site-pwa' ),
		);
		return $labels[ $status ] ?? $status;
	}

	/**
	 * What a fetch that never ran says.
	 */
	private static function notFetched(): string {
		return Settings::enabled()
			? __( 'Use the button below to fetch it.', 'site-pwa' )
			: __( 'The app is off.', 'site-pwa' );
	}

	/**
	 * What a fetch that did not get a 200 says.
	 *
	 * @param string $result An HTTP status, or `0` for no answer.
	 */
	private static function unreached( string $result ): string {
		if ( '0' === $result ) {
			return __( 'The site could not reach itself. A firewall or the host may block requests from the server to its own address; Tools → Site Health shows the same problem as a failed loopback request.', 'site-pwa' );
		}
		/* translators: %s: an HTTP status code */
		return sprintf( __( 'It answered with HTTP %s instead of the app\'s file. A security or cache plugin may be blocking it, or the address rules need saving under Settings → Permalinks.', 'site-pwa' ), $result );
	}

	/**
	 * One line of the table.
	 *
	 * @param string $id     The check.
	 * @param string $label  What it checks.
	 * @param string $status One of the status constants.
	 * @param string $detail What to do, or ''.
	 * @return array{id: string, label: string, status: string, detail: string}
	 */
	private static function line( string $id, string $label, string $status, string $detail ): array {
		return array(
			'id'     => $id,
			'label'  => $label,
			'status' => $status,
			'detail' => $detail,
		);
	}
}
