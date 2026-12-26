<?php
/**
 * Settings → Site PWA.
 *
 * @package SitePwa
 */

declare(strict_types=1);

namespace SitePwa\Admin;

use SitePwa\App\Access;
use SitePwa\App\AppIcon;
use SitePwa\App\Conflicts;
use SitePwa\App\IconGround;
use SitePwa\App\Icons;
use SitePwa\App\Identity;
use SitePwa\App\Lean;
use SitePwa\App\Manifest;
use SitePwa\App\Mute;
use SitePwa\App\Scheme;
use SitePwa\App\Screens;
use SitePwa\App\Routes;
use SitePwa\App\Sessions;
use SitePwa\App\ShortcutIcons;
use SitePwa\Plugin;
use SitePwa\Settings;

/**
 * The settings screen: turn the app on, name it and colour it.
 *
 * Saved through the Settings API (options.php), which checks the nonce and
 * the `manage_options` capability before `Settings::sanitize()` runs.
 */
final class SettingsPage {

	/**
	 * Menu slug and settings group.
	 */
	public const SLUG = 'site-pwa';

	/**
	 * The first tab, and the tab of who uses the app (#112).
	 */
	public const TAB_SETTINGS = 'general';
	public const TAB_USAGE    = 'usage';

	/**
	 * Wire the menu and the setting.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'addMenu' ) );
		add_action( 'admin_init', array( self::class, 'registerSetting' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * On this screen only, the script that asks the browser which service
	 * workers it already has.
	 *
	 * @param string $hook The admin page hook.
	 */
	public static function enqueue( string $hook ): void {
		if ( 'settings_page_' . self::SLUG !== $hook ) {
			return;
		}
		$file = Plugin::asset( 'assets/js/admin-conflicts.js' );
		wp_enqueue_script( 'site-pwa-admin-conflicts', Plugin::url() . $file, array(), Plugin::assetVersion( $file ), array( 'in_footer' => true ) );

		// The custom icon is chosen in the Media Library (#26).
		wp_enqueue_media();
		$icon = Plugin::asset( 'assets/js/admin-icon.js' );
		wp_enqueue_script( 'site-pwa-admin-icon', Plugin::url() . $icon, array( 'media-editor' ), Plugin::assetVersion( $icon ), array( 'in_footer' => true ) );
		// Who may use the app: the steps control and the tester picker (#105).
		// FFC's Dark Mode, while FFC is active (#124).
		Theme::enqueue();
		$css = Plugin::asset( 'assets/css/admin.css' );
		wp_enqueue_style( 'site-pwa-admin', Plugin::url() . $css, array(), Plugin::assetVersion( $css ) );
		$testers = Plugin::asset( 'assets/js/admin-testers.js' );
		wp_enqueue_script( 'site-pwa-admin-testers', Plugin::url() . $testers, array(), Plugin::assetVersion( $testers ), array( 'in_footer' => true ) );
		// The vertical tabs: every panel is in the page (FFC's layout).
		$tabs = Plugin::asset( 'assets/js/admin-tabs.js' );
		wp_enqueue_script( 'site-pwa-admin-tabs', Plugin::url() . $tabs, array(), Plugin::assetVersion( $tabs ), array( 'in_footer' => true ) );
		$invites = Plugin::asset( 'assets/js/admin-invites.js' );
		wp_enqueue_script( 'site-pwa-admin-invites', Plugin::url() . $invites, array(), Plugin::assetVersion( $invites ), array( 'in_footer' => true ) );
		// The news categories and tags are two-column pickers (#176).
		TransferList::enqueue();
		wp_localize_script(
			'site-pwa-admin-icon',
			'sitePwaIcon',
			array(
				'title'  => __( 'Choose the app icon', 'site-pwa' ),
				'button' => __( 'Use this image', 'site-pwa' ),
				// The install dialog's screenshots (#308).
				'shots'  => __( 'Choose screenshots of the app', 'site-pwa' ),
				'add'    => __( 'Add these screenshots', 'site-pwa' ),
			)
		);
	}

	/**
	 * Add Settings → Site PWA.
	 */
	public static function addMenu(): void {
		$hook = add_options_page(
			__( 'Site PWA', 'site-pwa' ),
			__( 'Site PWA', 'site-pwa' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
		// Opening this screen rebuilds the lean state and rewrites a missing
		// loader, as Diagnostics and the documentation promise; every other
		// admin request refreshes only a stale state (#208).
		if ( is_string( $hook ) && '' !== $hook ) {
			add_action( 'load-' . $hook, array( Lean::class, 'refresh' ) );
		}
	}

	/**
	 * Register the option with its sanitizer.
	 */
	public static function registerSetting(): void {
		register_setting(
			self::SLUG,
			Settings::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( self::class, 'save' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Clean what the form posted and check the custom icon (#26). An icon
	 * that cannot serve is refused with a message, and the icon saved
	 * before stays; one that can gets the sizes the manifest declares.
	 *
	 * Kept apart from Settings::sanitize(), which every read runs.
	 *
	 * @param mixed $input Posted value.
	 * @return array<string, mixed>
	 */
	public static function save( $input ): array {
		$clean = Settings::sanitize( $input );
		if ( AppIcon::CUSTOM !== $clean['icon_source'] ) {
			return $clean;
		}
		$problem = AppIcon::problem( $clean['icon_id'] );
		if ( null === $problem ) {
			AppIcon::prepare( $clean['icon_id'] );
			return $clean;
		}
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( Settings::OPTION, 'site_pwa_icon', $problem );
		}
		$before               = Settings::get();
		$clean['icon_source'] = $before['icon_source'];
		$clean['icon_id']     = $before['icon_id'];
		return $clean;
	}

	/**
	 * Print the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// A set of icon pictures a plugin update or a moved upload left
		// missing is drawn here, where a wait is expected (#164).
		IconGround::refresh();
		ShortcutIcons::refresh();
		$settings  = Settings::get();
		$conflicts = Conflicts::active();
		$field     = static fn( string $key ): string => Settings::OPTION . '[' . $key . ']';
		?>
		<div class="wrap site-pwa-admin site-pwa-settings-wrap">
			<h1>
				<?php esc_html_e( 'Site PWA', 'site-pwa' ); ?>
				<span class="site-pwa-pill site-pwa-pill-<?php echo esc_attr( Settings::enabled() ? $settings['access'] : Access::OFF ); ?>"><?php echo esc_html( self::accessLabel( Settings::enabled() ? $settings['access'] : Access::OFF ) ); ?></span>
			</h1>
			<?php if ( array() !== $conflicts ) : ?>
				<div class="notice <?php echo esc_attr( Settings::enabled() ? 'notice-info' : 'notice-warning' ); ?> inline">
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: plugin names, comma-separated */
								__( 'Also registering a service worker at the site root: %s. A browser keeps only one there, so the two would replace each other on every visit.', 'site-pwa' ),
								implode( ', ', $conflicts )
							)
						);
						?>
					</p>
					<p>
						<?php
						if ( $settings['enabled'] && ! $settings['replace_confirmed'] ) {
							esc_html_e( 'The app stays off until you confirm the replacement under General → Other plugins, or that plugin is deactivated.', 'site-pwa' );
						} elseif ( $settings['replace_confirmed'] ) {
							esc_html_e( 'Replacement confirmed: the app\'s worker takes the root, and that plugin\'s worker stops working.', 'site-pwa' );
						}
						?>
					</p>
				</div>
			<?php endif; ?>
			<div id="site-pwa-sw-check" class="notice notice-warning inline" data-own="<?php echo esc_url( Routes::url( 'sw' ) ); ?>" data-scope="<?php echo esc_url( home_url( '/' ) ); ?>" data-app="<?php echo esc_url( Routes::url( 'home' ) ); ?>" hidden>
				<p><?php esc_html_e( 'This browser already has another service worker for this site:', 'site-pwa' ); ?></p>
				<ul class="site-pwa-sw-list"></ul>
				<p><?php esc_html_e( 'Turning the app on replaces it. Confirm the replacement under General → Other plugins to continue.', 'site-pwa' ); ?></p>
			</div>
			<?php $site_pwa_tab = self::tab(); ?>
			<div class="site-pwa-settings-tabs" data-site-pwa-tabs>
				<nav class="site-pwa-settings-nav" aria-label="<?php esc_attr_e( 'Site PWA settings', 'site-pwa' ); ?>">
					<?php self::nav( $site_pwa_tab ); ?>
				</nav>
				<div class="site-pwa-settings-body">
				<div class="site-pwa-settings-main">
				<form method="post" action="options.php" id="site-pwa-settings-form">
					<?php settings_fields( self::SLUG ); ?>
					<?php self::openPanel( 'general', $site_pwa_tab ); ?>
						<div class="card" id="site-pwa-card-access">
							<h2><?php echo Icons::svg( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Access', 'site-pwa' ); ?></span></h2>
							<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Who can use the app', 'site-pwa' ); ?></th>
								<td>
									<fieldset class="site-pwa-steps">
										<legend class="screen-reader-text"><?php esc_html_e( 'Who can use the app', 'site-pwa' ); ?></legend>
										<div class="site-pwa-steps-track">
											<?php foreach ( Access::MODES as $site_pwa_mode ) : ?>
												<label class="site-pwa-steps-stop">
													<input type="radio" name="<?php echo esc_attr( $field( 'access' ) ); ?>" value="<?php echo esc_attr( $site_pwa_mode ); ?>" data-site-pwa-access <?php checked( $settings['access'], $site_pwa_mode ); ?>>
													<span class="site-pwa-steps-mark" aria-hidden="true"></span>
													<span class="site-pwa-steps-label"><?php echo esc_html( self::accessLabel( $site_pwa_mode ) ); ?></span>
												</label>
											<?php endforeach; ?>
										</div>
									</fieldset>
									<p class="description"><?php esc_html_e( 'Off: nobody; a browser that installed the app removes its service worker on its next visit. Testers only: the app, the site banner and the install page exist only for the testers below and the site\'s administrators; to anyone else its addresses are not found, and no browser offers to install it. Everyone: every user of the site.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr data-site-pwa-testers-row<?php echo Access::TESTERS === $settings['access'] ? '' : ' hidden'; ?>>
								<th scope="row"><label for="site-pwa-testers-search"><?php esc_html_e( 'Testers', 'site-pwa' ); ?></label></th>
								<td>
									<?php /* translators: %s: a person's name */ ?>
									<div class="site-pwa-testers" data-site-pwa-testers data-rest="<?php echo esc_url( rest_url( 'wp/v2/users' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>" data-field="<?php echo esc_attr( $field( 'testers' ) ); ?>" data-remove-label="<?php echo esc_attr( __( 'Remove %s', 'site-pwa' ) ); ?>">
										<template data-site-pwa-close-icon><?php echo Icons::svg( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?></template>
										<div class="site-pwa-testers-add">
											<input type="search" id="site-pwa-testers-search" class="regular-text" data-site-pwa-testers-search placeholder="<?php esc_attr_e( 'Search by name or email', 'site-pwa' ); ?>" autocomplete="off">
										</div>
										<ul class="site-pwa-testers-results" data-site-pwa-testers-results aria-live="polite"></ul>
										<ul class="site-pwa-testers-list" data-site-pwa-testers-list>
											<?php foreach ( self::testers( $settings['testers'] ) as $site_pwa_tester ) : ?>
												<li data-site-pwa-tester="<?php echo esc_attr( (string) $site_pwa_tester->ID ); ?>">
													<span class="site-pwa-testers-who">
														<strong><?php echo esc_html( $site_pwa_tester->display_name ); ?></strong>
														<span><?php echo esc_html( $site_pwa_tester->user_email ); ?></span>
													</span>
													<input type="hidden" name="<?php echo esc_attr( $field( 'testers' ) ); ?>[]" value="<?php echo esc_attr( (string) $site_pwa_tester->ID ); ?>">
													<?php /* translators: %s: a person's name */ ?>
													<button type="button" class="site-pwa-btn site-pwa-btn-danger site-pwa-btn-icon" data-site-pwa-tester-remove aria-label="<?php echo esc_attr( sprintf( __( 'Remove %s', 'site-pwa' ), $site_pwa_tester->display_name ) ); ?>" title="<?php echo esc_attr( sprintf( __( 'Remove %s', 'site-pwa' ), $site_pwa_tester->display_name ) ); ?>"><?php echo Icons::svg( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?></button>
												</li>
											<?php endforeach; ?>
										</ul>
										<input type="hidden" name="<?php echo esc_attr( $field( 'testers' ) ); ?>[]" value="0">
									</div>
									<p class="description"><?php esc_html_e( 'Type at least two letters to find an account. The site\'s administrators are always testers and need no entry here. Testers see the app as it will ship, with a test-mode strip under the header.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr data-site-pwa-testers-row<?php echo Access::TESTERS === $settings['access'] ? '' : ' hidden'; ?>>
								<th scope="row"><?php esc_html_e( 'Invite links', 'site-pwa' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( $field( 'invites' ) ); ?>" value="0">
									<label class="site-pwa-toggle">
										<input type="checkbox" role="switch" id="site-pwa-invites-on" name="<?php echo esc_attr( $field( 'invites' ) ); ?>" value="1" <?php checked( $settings['invites'] ); ?>>
										<span class="site-pwa-toggle-track" aria-hidden="true"></span>
										<span><?php esc_html_e( 'Allow invite links', 'site-pwa' ); ?></span>
									</label>
									<p class="description"><?php esc_html_e( 'People who open an invite link and sign in become testers. Create and revoke the links under the form.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							</table>
						</div>
						<div class="card" id="site-pwa-card-plugins">
							<h2><?php echo Icons::svg( 'grid' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Other plugins', 'site-pwa' ); ?></span></h2>
							<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Other service workers', 'site-pwa' ); ?></th>
								<td>
									<label>
										<input type="checkbox" id="site-pwa-replace" name="<?php echo esc_attr( $field( 'replace_confirmed' ) ); ?>" value="1" <?php checked( $settings['replace_confirmed'] ); ?>>
										<?php esc_html_e( 'Replace another plugin\'s service worker', 'site-pwa' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Only needed when another plugin registers a worker at the site root. A push service that wants to keep working can load its script through the site_pwa_sw_imports filter instead.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<?php $site_pwa_candidates = Mute::candidates(); ?>
							<tr>
								<th scope="row"><?php esc_html_e( 'Lean app', 'site-pwa' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( $field( 'lean' ) ); ?>" value="0">
									<label class="site-pwa-toggle">
										<input type="checkbox" role="switch" id="site-pwa-lean" name="<?php echo esc_attr( $field( 'lean' ) ); ?>" value="1" <?php checked( $settings['lean'] ); ?>>
										<span class="site-pwa-toggle-track" aria-hidden="true"></span>
										<span><?php esc_html_e( 'Load only what the app needs (plugins and theme)', 'site-pwa' ); ?></span>
									</label>
									<p class="description"><?php esc_html_e( 'The app\'s screens load Site PWA, the plugins that add screens to it and the ones under Loaded in the app, and no other plugin, on a minimal theme of Site PWA\'s own instead of the site\'s theme. This keeps every screen fast on a phone and light on the server. The site itself, its posts and pages opened in the app, and the app\'s sign-in still load every plugin and the site\'s theme. See Documentation → Lean app.', 'site-pwa' ); ?></p>
									<div class="notice notice-warning inline" data-site-pwa-hidden-by="site-pwa-lean"<?php echo $settings['lean'] ? ' hidden' : ''; ?>><p><?php esc_html_e( 'Recommended: keep this on. Off, every screen of the app loads every active plugin and the site\'s theme, which makes it slower on a phone and heavier on the server. If a screen needs a plugin, move it to Loaded in the app instead.', 'site-pwa' ); ?></p></div>
									<?php if ( $settings['lean'] && 'current' !== Lean::status() ) : ?>
										<div class="notice notice-warning inline"><p><?php esc_html_e( 'Not in effect yet: the file it needs could not be written to wp-content/mu-plugins, so the app still loads every plugin and the site\'s theme. Diagnostics says what to do.', 'site-pwa' ); ?></p></div>
									<?php endif; ?>
								</td>
							</tr>
							<?php $site_pwa_screens = Mute::screens(); ?>
							<tr data-site-pwa-shown-by="site-pwa-lean"<?php echo $settings['lean'] ? '' : ' hidden'; ?>>
								<th scope="row"><?php esc_html_e( 'Plugins in the app', 'site-pwa' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( $field( 'app_plugins' ) ); ?>[]" value="">
									<?php if ( array() === $site_pwa_candidates && array() === $site_pwa_screens ) : ?>
										<p class="description"><?php esc_html_e( 'No other active plugin to choose.', 'site-pwa' ); ?></p>
									<?php else : ?>
										<?php
										// One box per plugin, the field as before; admin-transfer.js
										// draws them as two columns. A plugin that adds screens is
										// pinned (its box is disabled and posts nothing), and every
										// other one carries its Hide content box, from the list below,
										// as a switch on its row (#198).
										?>
										<fieldset class="site-pwa-transfer-field" data-site-pwa-transfer data-label-available="<?php esc_attr_e( 'Not loaded in the app', 'site-pwa' ); ?>" data-label-selected="<?php esc_attr_e( 'Loaded in the app', 'site-pwa' ); ?>" data-extra-label="<?php esc_attr_e( 'Hide content', 'site-pwa' ); ?>">
											<legend class="screen-reader-text"><?php esc_html_e( 'Plugins in the app', 'site-pwa' ); ?></legend>
											<?php foreach ( $site_pwa_screens as $site_pwa_plugin => $site_pwa_plugin_name ) : ?>
												<label>
													<input type="checkbox" checked disabled data-pinned data-key="<?php echo esc_attr( $site_pwa_plugin ); ?>" data-name="<?php echo esc_attr( $site_pwa_plugin_name ); ?>" data-note="<?php esc_attr_e( 'Adds screens to the app · always loads', 'site-pwa' ); ?>">
													<?php echo esc_html( $site_pwa_plugin_name ); ?>
												</label>
											<?php endforeach; ?>
											<?php foreach ( $site_pwa_candidates as $site_pwa_plugin => $site_pwa_plugin_name ) : ?>
												<label>
													<input type="checkbox" name="<?php echo esc_attr( $field( 'app_plugins' ) ); ?>[]" value="<?php echo esc_attr( $site_pwa_plugin ); ?>" data-key="<?php echo esc_attr( $site_pwa_plugin ); ?>" data-name="<?php echo esc_attr( $site_pwa_plugin_name ); ?>" data-extra="<?php echo esc_attr( self::muteId( $site_pwa_plugin ) ); ?>" <?php checked( in_array( $site_pwa_plugin, $settings['app_plugins'], true ) ); ?>>
													<?php echo esc_html( $site_pwa_plugin_name ); ?>
												</label>
											<?php endforeach; ?>
										</fieldset>
									<?php endif; ?>
									<p class="description"><?php esc_html_e( 'Move a plugin to Loaded in the app when a screen of the app needs it: one whose shortcode a screen uses, or a security plugin you want on every app request. The plugins that add screens to the app always load and are pinned there. Hide content keeps a loaded plugin\'s styles, scripts and widgets off the app\'s screens while its code still runs.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr data-site-pwa-hidden-by="site-pwa-lean"<?php echo $settings['lean'] ? ' hidden' : ''; ?>>
								<th scope="row"><?php esc_html_e( 'Plugins hidden in the app', 'site-pwa' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( $field( 'muted_plugins' ) ); ?>[]" value="">
									<?php if ( array() === $site_pwa_candidates ) : ?>
										<p class="description"><?php esc_html_e( 'No other active plugin can be hidden.', 'site-pwa' ); ?></p>
									<?php else : ?>
										<fieldset>
											<legend class="screen-reader-text"><?php esc_html_e( 'Plugins hidden in the app', 'site-pwa' ); ?></legend>
											<?php foreach ( $site_pwa_candidates as $site_pwa_plugin => $site_pwa_plugin_name ) : ?>
												<label>
													<input type="checkbox" id="<?php echo esc_attr( self::muteId( $site_pwa_plugin ) ); ?>" name="<?php echo esc_attr( $field( 'muted_plugins' ) ); ?>[]" value="<?php echo esc_attr( $site_pwa_plugin ); ?>" <?php checked( in_array( $site_pwa_plugin, $settings['muted_plugins'], true ) ); ?>>
													<?php echo esc_html( $site_pwa_plugin_name ); ?>
												</label><br>
											<?php endforeach; ?>
										</fieldset>
									<?php endif; ?>
									<p class="description"><?php esc_html_e( 'Inside the app only, a hidden plugin loses its styles and scripts and what it adds to the page\'s head and footer and to a post\'s content, such as a share bar or a chat widget. The site itself does not change. Plugins that add screens to the app are not listed, so the app keeps them.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Forced sign-out', 'site-pwa' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( $field( 'keep_app_sessions' ) ); ?>" value="0">
									<label class="site-pwa-toggle">
										<input type="checkbox" role="switch" id="site-pwa-keep-app-sessions" name="<?php echo esc_attr( $field( 'keep_app_sessions' ) ); ?>" value="1" <?php checked( $settings['keep_app_sessions'] ); ?>>
										<span class="site-pwa-toggle-track" aria-hidden="true"></span>
										<span><?php esc_html_e( 'Keep the app signed in', 'site-pwa' ); ?></span>
									</label>
									<?php $site_pwa_forced = Sessions::active(); ?>
									<?php if ( array() === $site_pwa_forced ) : ?>
										<p class="description"><?php esc_html_e( 'No active plugin known to force a sign-out was found.', 'site-pwa' ); ?></p>
									<?php else : ?>
										<p class="description">
											<?php
											/* translators: %s: the names of the active plugins that force a sign-out. */
											echo esc_html( sprintf( __( 'Active: %s.', 'site-pwa' ), implode( ', ', $site_pwa_forced ) ) );
											?>
										</p>
									<?php endif; ?>
									<p class="description"><?php esc_html_e( 'Some security plugins sign everyone out a fixed time after the last login. With this on, a session opened in the app skips that rule, and the app lock becomes mandatory for it instead. Sessions on a computer still follow the plugin\'s rule. A session opened before this was turned on needs one more sign-in in the app.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							</table>
						</div>
						<div class="card" id="site-pwa-card-analytics">
							<h2><?php echo Icons::svg( 'chart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Statistics', 'site-pwa' ); ?></span></h2>
							<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Google Analytics', 'site-pwa' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( $field( 'analytics' ) ); ?>" value="0">
									<label class="site-pwa-toggle">
										<input type="checkbox" role="switch" id="site-pwa-analytics" name="<?php echo esc_attr( $field( 'analytics' ) ); ?>" value="1" <?php checked( $settings['analytics'] ); ?>>
										<span class="site-pwa-toggle-track" aria-hidden="true"></span>
										<span><?php esc_html_e( 'Count the app\'s screens in Google Analytics', 'site-pwa' ); ?></span>
									</label>
									<p class="description"><?php esc_html_e( 'The app\'s screens are counted here, in the same GA4 property as the site, and the site\'s own Google tag is kept off them so nothing is counted twice. Each person decides on Preferences whether their device shares statistics; a device that says no loads nothing from Google. No account, name or e-mail is sent, and advertising features stay off.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="site-pwa-analytics-id"><?php esc_html_e( 'Measurement ID', 'site-pwa' ); ?></label></th>
								<td>
									<input type="text" class="regular-text code" id="site-pwa-analytics-id" name="<?php echo esc_attr( $field( 'analytics_id' ) ); ?>" value="<?php echo esc_attr( $settings['analytics_id'] ); ?>" placeholder="G-XXXXXXXXXX" pattern="[Gg]-[A-Za-z0-9]{4,20}" autocomplete="off" spellcheck="false">
									<p class="description"><?php esc_html_e( 'The ID of the GA4 web stream, from Google Analytics → Admin → Data streams. Anything else is not saved, and nothing is counted without it.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Until a person chooses', 'site-pwa' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( $field( 'analytics_default' ) ); ?>" value="0">
									<label class="site-pwa-toggle">
										<input type="checkbox" role="switch" id="site-pwa-analytics-default" name="<?php echo esc_attr( $field( 'analytics_default' ) ); ?>" value="1" <?php checked( $settings['analytics_default'] ); ?>>
										<span class="site-pwa-toggle-track" aria-hidden="true"></span>
										<span><?php esc_html_e( 'Share usage statistics by default', 'site-pwa' ); ?></span>
									</label>
									<p class="description"><?php esc_html_e( 'Off: only the devices whose owner turned on "Share usage statistics" are counted. On: every device is counted until its owner turns it off. Whether on by default suits the site\'s privacy policy and the law is the institution\'s decision.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							</table>
						</div>
					</div>
					<?php self::openPanel( 'design', $site_pwa_tab ); ?>
						<div class="card" id="site-pwa-card-name">
							<h2><?php echo Icons::svg( 'document' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Name', 'site-pwa' ); ?></span></h2>
							<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="site-pwa-name"><?php esc_html_e( 'Name', 'site-pwa' ); ?></label></th>
								<td>
									<input type="text" class="regular-text" id="site-pwa-name" name="<?php echo esc_attr( $field( 'name' ) ); ?>" value="<?php echo esc_attr( $settings['name'] ); ?>" required>
									<p class="description"><?php esc_html_e( 'The app\'s name: at the top of the install page, in the browser\'s install dialog and on the offline page.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="site-pwa-short-name"><?php esc_html_e( 'Short name', 'site-pwa' ); ?></label></th>
								<td>
									<input type="text" id="site-pwa-short-name" name="<?php echo esc_attr( $field( 'short_name' ) ); ?>" value="<?php echo esc_attr( $settings['short_name'] ); ?>" maxlength="<?php echo esc_attr( (string) Settings::SHORT_NAME_MAX ); ?>" required>
									<p class="description"><?php esc_html_e( 'Shown under the icon on a home screen, and on the site banner.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							</table>
						</div>
						<div class="card" id="site-pwa-card-look">
							<h2><?php echo Icons::svg( 'colors' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Colours', 'site-pwa' ); ?></span></h2>
							<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="site-pwa-identity-source"><?php esc_html_e( 'Look', 'site-pwa' ); ?></label></th>
								<td>
									<select id="site-pwa-identity-source" name="<?php echo esc_attr( $field( 'identity_source' ) ); ?>">
										<option value="<?php echo esc_attr( Identity::OWN ); ?>" <?php selected( $settings['identity_source'], Identity::OWN ); ?>><?php esc_html_e( 'These settings', 'site-pwa' ); ?></option>
										<?php foreach ( Identity::sources() as $site_pwa_id => $site_pwa_source ) : ?>
											<option value="<?php echo esc_attr( $site_pwa_id ); ?>" <?php selected( $settings['identity_source'], $site_pwa_id ); ?>><?php echo esc_html( (string) $site_pwa_source['label'] ); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'Where the app takes its accent colour and its corners from. While the chosen design is switched off, or its plugin is inactive, the app uses the theme colour below.', 'site-pwa' ); ?></p>
									<?php $site_pwa_look = Identity::current(); ?>
									<p class="description">
										<?php
										echo esc_html(
											sprintf(
												/* translators: 1: a colour such as #1d5e8c, 2: corner radius of cards in px, 3: corner radius of buttons in px */
												__( 'In use now: accent %1$s, cards %2$d px, buttons %3$d px.', 'site-pwa' ),
												$site_pwa_look['accent'],
												$site_pwa_look['radius'],
												$site_pwa_look['control_radius']
											)
										);
										echo ' ' . esc_html__( 'A phone that already installed the app picks up a new colour, name or icon when its browser next refreshes the installed app, which can take a few days; reinstalling the app applies it at once.', 'site-pwa' );
										$site_pwa_text_shade = Identity::accentText( $site_pwa_look['accent'] );
										if ( $site_pwa_text_shade !== $site_pwa_look['accent'] ) {
											echo ' ' . esc_html(
												sprintf(
													/* translators: %s: a colour such as #8a6d00 */
													__( 'The accent is too light to read as text, so links and icons use the darker %s.', 'site-pwa' ),
													$site_pwa_text_shade
												)
											);
										}
										?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="site-pwa-color-scheme"><?php esc_html_e( 'Light or dark', 'site-pwa' ); ?></label></th>
								<td>
									<select id="site-pwa-color-scheme" name="<?php echo esc_attr( $field( 'color_scheme' ) ); ?>">
										<?php foreach ( Scheme::sources() as $site_pwa_id => $site_pwa_source ) : ?>
											<option value="<?php echo esc_attr( $site_pwa_id ); ?>" <?php selected( $settings['color_scheme'], $site_pwa_id ); ?>><?php echo esc_html( (string) $site_pwa_source['label'] ); ?></option>
										<?php endforeach; ?>
										<?php foreach ( Scheme::own() as $site_pwa_id => $site_pwa_label ) : ?>
											<option value="<?php echo esc_attr( $site_pwa_id ); ?>" <?php selected( $settings['color_scheme'], $site_pwa_id ); ?>><?php echo esc_html( $site_pwa_label ); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'Whether the app draws light, dark, or follows the device. Following Free Form Certificate\'s Dark Mode keeps the app\'s header and menu in the same theme as the screens it draws inside them. While the chosen plugin is inactive, the app follows the device.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="site-pwa-theme-color"><?php esc_html_e( 'Theme colour', 'site-pwa' ); ?></label></th>
								<td><input type="color" id="site-pwa-theme-color" name="<?php echo esc_attr( $field( 'theme_color' ) ); ?>" value="<?php echo esc_attr( $settings['theme_color'] ); ?>"></td>
							</tr>
							<tr>
								<th scope="row"><label for="site-pwa-background-color"><?php esc_html_e( 'Background colour', 'site-pwa' ); ?></label></th>
								<td>
									<input type="color" id="site-pwa-background-color" name="<?php echo esc_attr( $field( 'background_color' ) ); ?>" value="<?php echo esc_attr( $settings['background_color'] ); ?>">
									<p class="description"><?php esc_html_e( 'Shown while the app opens. On an iPhone or iPad, the site also draws the startup images from the icon on this colour.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							</table>
						</div>
						<div class="card" id="site-pwa-card-icon">
							<h2><?php echo Icons::svg( 'home' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Icon', 'site-pwa' ); ?></span></h2>
							<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Icon', 'site-pwa' ); ?></th>
								<td>
									<?php
									$site_pwa_icon_labels = array(
										AppIcon::SITE    => __( 'The site icon', 'site-pwa' ),
										AppIcon::DEFAULT => __( 'The plugin\'s icon', 'site-pwa' ),
										AppIcon::CUSTOM  => __( 'A custom icon', 'site-pwa' ),
									);
									$site_pwa_icon_url    = $settings['icon_id'] > 0 ? (string) wp_get_attachment_image_url( $settings['icon_id'], 'thumbnail' ) : '';
									?>
									<fieldset>
										<legend class="screen-reader-text"><?php esc_html_e( 'Icon', 'site-pwa' ); ?></legend>
										<?php foreach ( $site_pwa_icon_labels as $site_pwa_id => $site_pwa_label ) : ?>
											<label>
												<input type="radio" name="<?php echo esc_attr( $field( 'icon_source' ) ); ?>" value="<?php echo esc_attr( $site_pwa_id ); ?>" <?php checked( $settings['icon_source'], $site_pwa_id ); ?>>
												<?php echo esc_html( $site_pwa_label ); ?>
											</label><br>
										<?php endforeach; ?>
									</fieldset>
									<div class="site-pwa-icon-picker" data-site-pwa-icon>
										<input type="hidden" name="<?php echo esc_attr( $field( 'icon_id' ) ); ?>" value="<?php echo esc_attr( (string) $settings['icon_id'] ); ?>" data-site-pwa-icon-id>
										<img src="<?php echo esc_url( $site_pwa_icon_url ); ?>" alt="" width="64" height="64" data-site-pwa-icon-preview<?php echo '' === $site_pwa_icon_url ? ' hidden' : ''; ?>>
										<button type="button" class="button" data-site-pwa-icon-choose><?php esc_html_e( 'Choose image', 'site-pwa' ); ?></button>
									</div>
									<p class="description"><?php esc_html_e( 'The site icon is the one set in Settings → General; without one, the app uses the plugin\'s icon. A custom icon is a PNG from the Media Library whose longer side is at least 512 px. The site draws the square icons the app needs from either one, so a picture that is not square is reduced, never stretched.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Safe margin', 'site-pwa' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( $field( 'icon_maskable' ) ); ?>" value="0">
									<label>
										<input type="checkbox" id="site-pwa-icon-maskable" name="<?php echo esc_attr( $field( 'icon_maskable' ) ); ?>" value="1" <?php checked( $settings['icon_maskable'] ); ?>>
										<?php esc_html_e( 'The icon keeps a safe margin (maskable)', 'site-pwa' ); ?>
									</label>
									<?php
									$site_pwa_mask_site   = AppIcon::previewUrl( AppIcon::SITE, 0 );
									$site_pwa_mask_custom = AppIcon::previewUrl( AppIcon::CUSTOM, $settings['icon_id'] );
									$site_pwa_mask_url    = AppIcon::previewUrl( $settings['icon_source'], $settings['icon_id'] );
									$site_pwa_mask_mode   = self::maskMode( $settings, IconGround::available() );
									?>
									<div class="site-pwa-icon-mask" data-site-pwa-icon-mask data-mode="<?php echo esc_attr( $site_pwa_mask_mode ); ?>" data-site="<?php echo esc_url( $site_pwa_mask_site ); ?>" data-custom="<?php echo esc_url( $site_pwa_mask_custom ); ?>"<?php echo '' === $site_pwa_mask_url ? ' hidden' : ''; ?>>
										<img src="<?php echo esc_url( $site_pwa_mask_url ); ?>" alt="<?php esc_attr_e( 'The icon as an Android launcher shows it', 'site-pwa' ); ?>" width="120" height="120">
									</div>
									<p class="description"><?php esc_html_e( 'The circle shows the icon as an Android launcher draws it, and follows the options here as you change them. Unticked, Android shrinks the whole icon into a white circle. Tick this only when the icon was made for it: everything that matters sits in its central 80%, over a background that fills the whole square, because the launcher then crops it to the circle. An icon that fills its square to the edges, or has a transparent background, looks better with Icon background below. It applies to the site icon and a custom one; the plugin\'s icon is always shaped for it.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Icon background', 'site-pwa' ); ?></th>
								<td>
									<?php $site_pwa_gd = IconGround::available(); ?>
									<input type="hidden" name="<?php echo esc_attr( $field( 'icon_ground_on' ) ); ?>" value="0">
									<label>
										<input type="checkbox" id="site-pwa-icon-ground-on" name="<?php echo esc_attr( $field( 'icon_ground_on' ) ); ?>" value="1" <?php checked( '' !== $settings['icon_ground'] ); ?><?php disabled( ! $site_pwa_gd ); ?>>
										<?php esc_html_e( 'Draw the icon on a background colour', 'site-pwa' ); ?>
									</label>
									<input type="color" id="site-pwa-icon-ground" aria-label="<?php esc_attr_e( 'Icon background colour', 'site-pwa' ); ?>" name="<?php echo esc_attr( $field( 'icon_ground' ) ); ?>" value="<?php echo esc_attr( '' !== $settings['icon_ground'] ? $settings['icon_ground'] : '#ffffff' ); ?>"<?php disabled( ! $site_pwa_gd ); ?>>
									<p class="description"><?php esc_html_e( 'For an icon with a transparent background or no margin: the site draws it at the centre of a square of this colour, at the size below, so Android draws no white circle around it and an iPhone no black corners. The circle above shows the result. It applies to the site icon and a custom one, and replaces the safe margin above.', 'site-pwa' ); ?></p>
									<?php if ( ! $site_pwa_gd ) : ?>
										<p class="description"><?php esc_html_e( 'This server\'s PHP has no GD image library, so the site cannot draw the icon. Ask the host to enable it.', 'site-pwa' ); ?></p>
									<?php endif; ?>
								</td>
							</tr>
							<tr data-site-pwa-shown-by="site-pwa-icon-ground-on"<?php echo '' !== $settings['icon_ground'] && $site_pwa_gd ? '' : ' hidden'; ?>>
								<th scope="row"><label for="site-pwa-icon-scale"><?php esc_html_e( 'Drawing size', 'site-pwa' ); ?></label></th>
								<td>
									<input type="range" id="site-pwa-icon-scale" name="<?php echo esc_attr( $field( 'icon_scale' ) ); ?>" min="<?php echo esc_attr( (string) IconGround::SCALE_MIN ); ?>" max="<?php echo esc_attr( (string) IconGround::SCALE_MAX ); ?>" step="5" value="<?php echo esc_attr( (string) $settings['icon_scale'] ); ?>"<?php disabled( ! $site_pwa_gd ); ?>>
									<output for="site-pwa-icon-scale" data-site-pwa-icon-scale-value><?php echo esc_html( $settings['icon_scale'] . '%' ); ?></output>
									<p class="description"><?php esc_html_e( 'The share of the square the drawing takes on the background colour. A launcher keeps the circle across the central 80%: up to 55%, a square drawing fits in it whole; above that its corners are cut, which a round drawing does not mind.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							</table>
						</div>
						<div class="card" id="site-pwa-card-bar">
							<h2><?php echo Icons::svg( 'layout' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Bottom bar', 'site-pwa' ); ?></span></h2>
							<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="site-pwa-nav-center"><?php esc_html_e( 'Centre of the bar', 'site-pwa' ); ?></label></th>
								<td>
									<select id="site-pwa-nav-center" name="<?php echo esc_attr( $field( 'nav_center' ) ); ?>">
										<?php
										$site_pwa_centers = Screens::centerChoices();
										if ( ! isset( $site_pwa_centers[ $settings['nav_center'] ] ) ) {
											// A screen whose plugin is inactive keeps its place until another choice is saved.
											$site_pwa_centers[ $settings['nav_center'] ] = sprintf(
												/* translators: %s: a screen id */
												__( 'Unavailable screen (%s)', 'site-pwa' ),
												substr( $settings['nav_center'], strlen( Screens::CENTER_SCREEN ) )
											);
										}
										?>
										<?php foreach ( $site_pwa_centers as $site_pwa_id => $site_pwa_label ) : ?>
											<option value="<?php echo esc_attr( $site_pwa_id ); ?>" <?php selected( $settings['nav_center'], $site_pwa_id ); ?>><?php echo esc_html( $site_pwa_label ); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'The item raised in the middle of the app\'s bottom bar, as its main action. Automatic raises the screen a plugin offers for it, or Home when none does. A chosen screen that a person cannot open, or whose plugin is inactive, gives way to Automatic for that person.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							</table>
						</div>
					</div>
					<?php self::openPanel( 'install', $site_pwa_tab ); ?>
						<div class="card" id="site-pwa-card-install">
							<h2><?php echo Icons::svg( 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Banner and install page', 'site-pwa' ); ?></span></h2>
							<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Invite to the app', 'site-pwa' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( $field( 'site_banner' ) ); ?>" value="0">
									<label>
										<input type="checkbox" id="site-pwa-site-banner" name="<?php echo esc_attr( $field( 'site_banner' ) ); ?>" value="1" <?php checked( $settings['site_banner'] ); ?>>
										<?php esc_html_e( 'Show an "Install" banner on the site\'s pages', 'site-pwa' ); ?>
									</label>
									<br>
									<input type="hidden" name="<?php echo esc_attr( $field( 'site_banner_guests' ) ); ?>" value="0">
									<label>
										<input type="checkbox" id="site-pwa-site-banner-guests" name="<?php echo esc_attr( $field( 'site_banner_guests' ) ); ?>" value="1" <?php checked( $settings['site_banner_guests'] ); ?>>
										<?php esc_html_e( 'Also show it to visitors who are not signed in', 'site-pwa' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Only on phones and tablets, and never inside the installed app. The banner leads to the install page, which needs no login; the app asks for it once installed. A visitor who closes the banner does not see it again on that device for 30 days. The app\'s home screen invites to install it the same way.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="site-pwa-banner-text"><?php esc_html_e( 'Banner sentence', 'site-pwa' ); ?></label></th>
								<td>
									<input type="text" class="regular-text" id="site-pwa-banner-text" name="<?php echo esc_attr( $field( 'banner_text' ) ); ?>" value="<?php echo esc_attr( $settings['banner_text'] ); ?>" maxlength="<?php echo esc_attr( (string) Settings::BANNER_TEXT_MAX ); ?>" placeholder="<?php esc_attr_e( 'Faster in the app.', 'site-pwa' ); ?>">
									<p class="description"><?php esc_html_e( 'Beside the name on the site banner. Empty uses the default text.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="site-pwa-install-text"><?php esc_html_e( 'Install page sentence', 'site-pwa' ); ?></label></th>
								<td>
									<textarea class="large-text" rows="2" id="site-pwa-install-text" name="<?php echo esc_attr( $field( 'install_text' ) ); ?>" maxlength="<?php echo esc_attr( (string) Settings::INSTALL_TEXT_MAX ); ?>" placeholder="<?php esc_attr_e( 'Open it faster, straight from your home screen.', 'site-pwa' ); ?>"><?php echo esc_textarea( $settings['install_text'] ); ?></textarea>
									<p class="description"><?php esc_html_e( 'Under the name at the top of the install page. Empty uses the default text.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Install page', 'site-pwa' ); ?></th>
								<td>
									<p><a href="<?php echo esc_url( Routes::url( 'install' ) ); ?>"><?php echo esc_html( Routes::url( 'install' ) ); ?></a></p>
									<p class="description"><?php esc_html_e( 'Public, no login. The banner leads here, and the address can go on a poster, a QR code or an e-mail. It uses the app\'s name, icon and colours, and shows the install button, the iPhone steps or "Open the app" for each browser.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							</table>
						</div>
						<div class="card" id="site-pwa-card-install-dialog">
							<h2><?php echo Icons::svg( 'image-plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Install dialog', 'site-pwa' ); ?></span></h2>
							<p><?php esc_html_e( 'Chrome on Android shows these in a larger install dialog: the description under the name, and the screenshots in a carousel. Without them it shows the name and the icon alone.', 'site-pwa' ); ?></p>
							<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="site-pwa-description"><?php esc_html_e( 'Description', 'site-pwa' ); ?></label></th>
								<td>
									<textarea class="large-text" rows="2" id="site-pwa-description" name="<?php echo esc_attr( $field( 'description' ) ); ?>" maxlength="<?php echo esc_attr( (string) Settings::DESCRIPTION_MAX ); ?>" placeholder="<?php echo esc_attr( wp_strip_all_tags( (string) get_bloginfo( 'description' ) ) ); ?>"><?php echo esc_textarea( $settings['description'] ); ?></textarea>
									<p class="description"><?php esc_html_e( 'What the app is for, in a sentence or two. Empty uses the site\'s tagline, from Settings → General.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Screenshots', 'site-pwa' ); ?></th>
								<td>
									<div class="site-pwa-shots" data-site-pwa-shots data-max="<?php echo esc_attr( (string) Settings::SCREENSHOTS_MAX ); ?>">
										<ul class="site-pwa-shots-list" data-site-pwa-shots-list>
											<?php foreach ( $settings['screenshots'] as $site_pwa_shot ) : ?>
												<?php
												$site_pwa_shot_url = (string) wp_get_attachment_image_url( $site_pwa_shot, 'medium' );
												if ( '' === $site_pwa_shot_url ) {
													continue;
												}
												?>
												<li data-site-pwa-shot>
													<input type="hidden" name="<?php echo esc_attr( $field( 'screenshots' ) ); ?>[]" value="<?php echo esc_attr( (string) $site_pwa_shot ); ?>">
													<img src="<?php echo esc_url( $site_pwa_shot_url ); ?>" alt="">
													<button type="button" class="site-pwa-btn site-pwa-btn-danger site-pwa-btn-icon" data-site-pwa-shot-remove aria-label="<?php esc_attr_e( 'Remove this screenshot', 'site-pwa' ); ?>" title="<?php esc_attr_e( 'Remove this screenshot', 'site-pwa' ); ?>"><?php echo Icons::svg( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?></button>
												</li>
											<?php endforeach; ?>
										</ul>
										<template data-site-pwa-shot-template>
											<li data-site-pwa-shot>
												<input type="hidden" name="<?php echo esc_attr( $field( 'screenshots' ) ); ?>[]" value="">
												<img src="" alt="">
												<button type="button" class="site-pwa-btn site-pwa-btn-danger site-pwa-btn-icon" data-site-pwa-shot-remove aria-label="<?php esc_attr_e( 'Remove this screenshot', 'site-pwa' ); ?>" title="<?php esc_attr_e( 'Remove this screenshot', 'site-pwa' ); ?>"><?php echo Icons::svg( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?></button>
											</li>
										</template>
										<button type="button" class="site-pwa-btn site-pwa-btn-create" data-site-pwa-shots-add><?php echo Icons::svg( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Add screenshots', 'site-pwa' ); ?></span></button>
									</div>
									<p class="description">
										<?php
										echo esc_html(
											sprintf(
												/* translators: 1: most screenshots, 2: shortest side in px, 3: longest side in px */
												__( 'Up to %1$d PNG, JPEG or WebP images of the app, in the order chosen; to reorder, remove and add again. A taller image is shown as a phone screen and a wider one as a computer\'s. Each side must be between %2$d and %3$d px, and the long side at most 2.3 times the short one; an image outside that, or stored on another site, is left out. The image\'s alternative text, or its title, describes it to a screen reader.', 'site-pwa' ),
												Settings::SCREENSHOTS_MAX,
												Manifest::SCREENSHOT_MIN,
												Manifest::SCREENSHOT_MAX
											)
										);
										?>
									</p>
								</td>
							</tr>
							</table>
						</div>
					</div>
					<?php self::openPanel( 'news', $site_pwa_tab ); ?>
						<div class="card" id="site-pwa-card-news">
							<h2><?php echo Icons::svg( 'news' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'News', 'site-pwa' ); ?></span></h2>
							<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'News categories', 'site-pwa' ); ?></th>
								<td>
									<fieldset class="site-pwa-transfer-field" data-site-pwa-transfer data-site-pwa-transfer-ordered>
										<legend class="screen-reader-text"><?php esc_html_e( 'Categories shown in the app', 'site-pwa' ); ?></legend>
										<?php
										// The checkboxes post the categories in the order they
										// stand; admin-transfer.js draws them as a picker whose
										// Selected column sets that order (#176).
										?>
										<?php foreach ( self::orderedCategories( $settings['news_categories'] ) as $site_pwa_category ) : ?>
											<label><input type="checkbox" name="<?php echo esc_attr( $field( 'news_categories' ) ); ?>[]" value="<?php echo esc_attr( (string) $site_pwa_category->term_id ); ?>" data-key="<?php echo esc_attr( (string) $site_pwa_category->term_id ); ?>" data-name="<?php echo esc_attr( $site_pwa_category->name ); ?>" <?php checked( in_array( $site_pwa_category->term_id, $settings['news_categories'], true ) ); ?>> <?php echo esc_html( $site_pwa_category->name ); ?></label>
										<?php endforeach; ?>
									</fieldset>
									<p class="description"><?php esc_html_e( 'The app shows the posts of the chosen categories. Their order in Selected, set with Move up and Move down, is the order of the category buttons on the News screen. With none chosen, it shows every post, and the buttons follow the alphabet.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'News tags', 'site-pwa' ); ?></th>
								<td>
									<?php $site_pwa_tags = get_tags( array( 'hide_empty' => false ) ); ?>
									<?php if ( ! is_array( $site_pwa_tags ) || array() === $site_pwa_tags ) : ?>
										<p class="description"><?php esc_html_e( 'The site has no tags.', 'site-pwa' ); ?></p>
									<?php else : ?>
										<fieldset class="site-pwa-transfer-field" data-site-pwa-transfer>
											<legend class="screen-reader-text"><?php esc_html_e( 'Tags that filter the app\'s news', 'site-pwa' ); ?></legend>
											<?php foreach ( $site_pwa_tags as $site_pwa_tag ) : ?>
												<?php
												if ( ! $site_pwa_tag instanceof \WP_Term ) {
													continue;
												}
												?>
												<label><input type="checkbox" name="<?php echo esc_attr( $field( 'news_tags' ) ); ?>[]" value="<?php echo esc_attr( (string) $site_pwa_tag->term_id ); ?>" data-key="<?php echo esc_attr( (string) $site_pwa_tag->term_id ); ?>" data-name="<?php echo esc_attr( $site_pwa_tag->name ); ?>" <?php checked( in_array( $site_pwa_tag->term_id, $settings['news_tags'], true ) ); ?>> <?php echo esc_html( $site_pwa_tag->name ); ?></label>
											<?php endforeach; ?>
										</fieldset>
										<p class="description"><?php esc_html_e( 'Optional. With tags chosen, only posts carrying at least one of them appear, inside the categories above. Tags filter only; they do not become buttons in the app.', 'site-pwa' ); ?></p>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="site-pwa-news-home-count"><?php esc_html_e( 'News on Home', 'site-pwa' ); ?></label></th>
								<td>
									<input type="number" class="small-text" id="site-pwa-news-home-count" name="<?php echo esc_attr( $field( 'news_home_count' ) ); ?>" value="<?php echo esc_attr( (string) $settings['news_home_count'] ); ?>" min="0" max="<?php echo esc_attr( (string) Settings::NEWS_HOME_MAX ); ?>" required>
									<?php /* translators: %d: the highest number allowed */ ?>
									<p class="description"><?php echo esc_html( sprintf( __( 'From 0 to %d. At 0 the home screen shows no news.', 'site-pwa' ), Settings::NEWS_HOME_MAX ) ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="site-pwa-news-per-page"><?php esc_html_e( 'News per page', 'site-pwa' ); ?></label></th>
								<td>
									<input type="number" class="small-text" id="site-pwa-news-per-page" name="<?php echo esc_attr( $field( 'news_per_page' ) ); ?>" value="<?php echo esc_attr( (string) $settings['news_per_page'] ); ?>" min="<?php echo esc_attr( (string) Settings::NEWS_PER_PAGE_MIN ); ?>" max="<?php echo esc_attr( (string) Settings::NEWS_PER_PAGE_MAX ); ?>" required>
									<?php /* translators: 1: the lowest number allowed, 2: the highest */ ?>
									<p class="description"><?php echo esc_html( sprintf( __( 'Under More → News. From %1$d to %2$d.', 'site-pwa' ), Settings::NEWS_PER_PAGE_MIN, Settings::NEWS_PER_PAGE_MAX ) ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Sticky posts', 'site-pwa' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( $field( 'news_sticky_first' ) ); ?>" value="0">
									<label>
										<input type="checkbox" name="<?php echo esc_attr( $field( 'news_sticky_first' ) ); ?>" value="1" <?php checked( $settings['news_sticky_first'] ); ?>>
										<?php esc_html_e( 'Sticky posts first', 'site-pwa' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'A post made sticky in WordPress opens the home screen and the News list. The other posts follow, newest first.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Under each title', 'site-pwa' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( $field( 'news_show_date' ) ); ?>" value="0">
									<label>
										<input type="checkbox" name="<?php echo esc_attr( $field( 'news_show_date' ) ); ?>" value="1" <?php checked( $settings['news_show_date'] ); ?>>
										<?php esc_html_e( 'Show the date', 'site-pwa' ); ?>
									</label>
									<br>
									<input type="hidden" name="<?php echo esc_attr( $field( 'news_show_category' ) ); ?>" value="0">
									<label>
										<input type="checkbox" name="<?php echo esc_attr( $field( 'news_show_category' ) ); ?>" value="1" <?php checked( $settings['news_show_category'] ); ?>>
										<?php esc_html_e( 'Show the category', 'site-pwa' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'In the news on the home screen and under More → News.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							</table>
							<?php TransferList::template(); ?>
						</div>
						<div class="card" id="site-pwa-card-pages">
							<h2><?php echo Icons::svg( 'document' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Pages', 'site-pwa' ); ?></span></h2>
							<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Pages', 'site-pwa' ); ?></th>
								<td>
									<?php $site_pwa_pages = get_pages( array( 'post_status' => 'publish' ) ); ?>
									<?php $site_pwa_pages = false === $site_pwa_pages ? array() : $site_pwa_pages; ?>
									<?php if ( array() === $site_pwa_pages ) : ?>
										<p class="description"><?php esc_html_e( 'The site has no published pages.', 'site-pwa' ); ?></p>
									<?php else : ?>
										<table class="widefat striped site-pwa-pages">
											<thead>
												<tr>
													<th scope="col"><?php esc_html_e( 'In the app', 'site-pwa' ); ?></th>
													<th scope="col"><?php esc_html_e( 'Open on the site', 'site-pwa' ); ?></th>
												</tr>
											</thead>
											<tbody>
												<?php
												foreach ( $site_pwa_pages as $site_pwa_page ) :
													$site_pwa_name  = $field( 'app_pages' ) . '[' . $site_pwa_page->ID . ']';
													$site_pwa_on    = array_key_exists( $site_pwa_page->ID, $settings['app_pages'] );
													$site_pwa_title = '' !== $site_pwa_page->post_title ? $site_pwa_page->post_title : __( '(no title)', 'site-pwa' );
													?>
													<tr>
														<td>
															<label>
																<input type="checkbox" name="<?php echo esc_attr( $site_pwa_name . '[show]' ); ?>" value="1" <?php checked( $site_pwa_on ); ?>>
																<?php echo esc_html( $site_pwa_title ); ?>
															</label>
														</td>
														<td>
															<label>
																<input type="checkbox" name="<?php echo esc_attr( $site_pwa_name . '[site]' ); ?>" value="1" <?php checked( $site_pwa_on && $settings['app_pages'][ $site_pwa_page->ID ] ); ?>>
																<span class="screen-reader-text">
																	<?php
																	/* translators: %s: a page title */
																	echo esc_html( sprintf( __( 'Open %s on the site', 'site-pwa' ), $site_pwa_title ) );
																	?>
																</span>
															</label>
														</td>
													</tr>
												<?php endforeach; ?>
											</tbody>
										</table>
									<?php endif; ?>
									<p class="description"><?php esc_html_e( 'The ticked pages appear under More and on the home screen. A page opens inside the app, unless it is marked to open on the site, as a page built with a page builder should be.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							</table>
						</div>
					</div>
					<?php self::openPanel( 'notifications', $site_pwa_tab ); ?>
						<div class="card" id="site-pwa-card-push">
							<h2><?php echo Icons::svg( 'bell' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Notifications', 'site-pwa' ); ?></span></h2>
							<table class="form-table" role="presentation">
							<tr id="site-pwa-push">
								<th scope="row"><?php esc_html_e( 'Notifications', 'site-pwa' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( $field( 'push' ) ); ?>" value="0">
									<label class="site-pwa-toggle">
										<input type="checkbox" role="switch" name="<?php echo esc_attr( $field( 'push' ) ); ?>" value="1" <?php checked( $settings['push'] ); ?>>
										<span class="site-pwa-toggle-track" aria-hidden="true"></span>
										<span><?php esc_html_e( 'Send notifications to the installed app', 'site-pwa' ); ?></span>
									</label>
									<p class="description"><?php esc_html_e( 'Each person turns them on under More → Preferences, on each device, and chooses which kinds to receive. Plugins send them through the site_pwa_push action; a notification shows on a locked screen, so it says only where to look. Emails keep being sent. On an iPhone, notifications need the app installed on the home screen.', 'site-pwa' ); ?></p>
									<?php $site_pwa_sent = PushTest::result(); ?>
									<?php if ( null !== $site_pwa_sent ) : ?>
										<p class="site-pwa-push-result" role="status">
											<?php
											if ( 0 === $site_pwa_sent ) {
												esc_html_e( 'No device received the test. Turn notifications on under More → Preferences in the app first.', 'site-pwa' );
											} elseif ( 1 === $site_pwa_sent ) {
												esc_html_e( 'The test went to one device.', 'site-pwa' );
											} else {
												/* translators: %d: a number of devices, two or more */
												echo esc_html( sprintf( __( 'The test went to %d devices.', 'site-pwa' ), $site_pwa_sent ) );
											}
											?>
										</p>
									<?php endif; ?>
									<?php if ( $settings['push'] && Settings::enabled() ) : ?>
										<p>
											<a class="site-pwa-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . PushTest::ACTION ), PushTest::ACTION ) ); ?>">
												<?php echo Icons::svg( 'bell' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
												<span><?php esc_html_e( 'Send me a test', 'site-pwa' ); ?></span>
											</a>
										</p>
									<?php endif; ?>
								</td>
							</tr>
							<tr id="site-pwa-push-news">
								<th scope="row"><?php esc_html_e( 'New posts', 'site-pwa' ); ?></th>
								<td>
									<?php $site_pwa_push_categories = get_categories( array( 'hide_empty' => false ) ); ?>
									<input type="hidden" name="<?php echo esc_attr( $field( 'push_news_categories' ) ); ?>[]" value="">
									<fieldset>
										<legend class="screen-reader-text"><?php esc_html_e( 'Categories whose new posts send a notification', 'site-pwa' ); ?></legend>
										<?php foreach ( $site_pwa_push_categories as $site_pwa_category ) : ?>
											<label>
												<input type="checkbox" name="<?php echo esc_attr( $field( 'push_news_categories' ) ); ?>[]" value="<?php echo esc_attr( (string) $site_pwa_category->term_id ); ?>" <?php checked( in_array( $site_pwa_category->term_id, $settings['push_news_categories'], true ) ); ?>>
												<?php echo esc_html( $site_pwa_category->name ); ?>
											</label><br>
										<?php endforeach; ?>
									</fieldset>
									<p class="description"><?php esc_html_e( 'A post in a ticked category sends a notification the first time it is published, with its title, and opens in the app. Updating it sends nothing, and a post with a password is never announced. Each person can turn News off under More → Preferences. With none ticked, posts send nothing.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="site-pwa-notices-per-day"><?php esc_html_e( 'Notices a day', 'site-pwa' ); ?></label></th>
								<td>
									<input type="number" class="small-text" id="site-pwa-notices-per-day" name="<?php echo esc_attr( $field( 'notices_per_day' ) ); ?>" value="<?php echo esc_attr( (string) $settings['notices_per_day'] ); ?>" min="<?php echo esc_attr( (string) Settings::NOTICES_PER_DAY_MIN ); ?>" max="<?php echo esc_attr( (string) Settings::NOTICES_PER_DAY_MAX ); ?>" required>
									<?php /* translators: %s: the menu path of the notice screen */ ?>
									<p class="description"><?php echo esc_html( sprintf( __( 'How many notices may go out from %s on one day, scheduled ones included. Whoever holds the site_pwa_send_notices capability sends them; administrators hold it.', 'site-pwa' ), __( 'Tools → App notice', 'site-pwa' ) ) ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Quiet hours', 'site-pwa' ); ?></th>
								<td>
									<input type="hidden" name="<?php echo esc_attr( $field( 'quiet_hours' ) ); ?>" value="0">
									<label class="site-pwa-toggle">
										<input type="checkbox" role="switch" name="<?php echo esc_attr( $field( 'quiet_hours' ) ); ?>" value="1" <?php checked( $settings['quiet_hours'] ); ?>>
										<span class="site-pwa-toggle-track" aria-hidden="true"></span>
										<span><?php esc_html_e( 'Hold notifications at night', 'site-pwa' ); ?></span>
									</label>
									<p>
										<label><?php esc_html_e( 'From', 'site-pwa' ); ?> <input type="time" name="<?php echo esc_attr( $field( 'quiet_start' ) ); ?>" value="<?php echo esc_attr( $settings['quiet_start'] ); ?>"></label>
										<label><?php esc_html_e( 'to', 'site-pwa' ); ?> <input type="time" name="<?php echo esc_attr( $field( 'quiet_end' ) ); ?>" value="<?php echo esc_attr( $settings['quiet_end'] ); ?>"></label>
									</p>
									<p class="description"><?php esc_html_e( 'In the site\'s time zone. A notification sent in these hours waits until they end; one that has lost its worth by then is dropped. Each person still receives one urgent notification a night, such as being called to a desk; a second one waits with the rest.', 'site-pwa' ); ?></p>
								</td>
							</tr>
							</table>
						</div>
					</div>
				</form>
					<?php self::openPanel( 'invites', $site_pwa_tab ); ?>
						<?php InvitesPanel::render( Access::TESTERS === $settings['access'], $settings['invites'] ); ?>
					</div>
					<?php self::openPanel( AndroidAppsPanel::TAB, $site_pwa_tab ); ?>
						<?php AndroidAppsPanel::render(); ?>
					</div>
					<?php self::openPanel( self::TAB_USAGE, $site_pwa_tab ); ?>
						<?php UsagePanel::render(); ?>
					</div>
					<?php self::openPanel( Diagnostics::TAB, $site_pwa_tab ); ?>
						<?php Diagnostics::render(); ?>
					</div>
					<?php self::openPanel( Documentation::TAB, $site_pwa_tab ); ?>
						<?php Documentation::render(); ?>
					</div>
				</div>
				<aside class="site-pwa-settings-side">
					<div class="card site-pwa-settings-save" data-site-pwa-save<?php echo self::tabs()[ $site_pwa_tab ]['form'] ? '' : ' hidden'; ?>>
						<h2><?php echo Icons::svg( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Save', 'site-pwa' ); ?></span></h2>
						<p class="description"><?php esc_html_e( 'Saves every tab of the form at once; switching tabs keeps what you typed.', 'site-pwa' ); ?></p>
						<button type="submit" form="site-pwa-settings-form" name="submit" class="site-pwa-btn site-pwa-btn-primary">
							<?php echo Icons::svg( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
							<span><?php esc_html_e( 'Save Changes', 'site-pwa' ); ?></span>
						</button>
					</div>
					<div class="card site-pwa-doc-nav" data-site-pwa-only="<?php echo esc_attr( Documentation::TAB ); ?>"<?php echo Documentation::TAB === $site_pwa_tab ? '' : ' hidden'; ?>>
						<h2><?php echo Icons::svg( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Quick Navigation', 'site-pwa' ); ?></span></h2>
						<?php Documentation::contents(); ?>
					</div>
					<div class="card site-pwa-settings-status">
						<h2><?php echo Icons::svg( 'open' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'The app', 'site-pwa' ); ?></span></h2>
						<?php if ( Settings::enabled() ) : ?>
							<p><?php esc_html_e( 'The app is on at', 'site-pwa' ); ?> <a href="<?php echo esc_url( Routes::url( 'home' ) ); ?>"><?php echo esc_html( Routes::url( 'home' ) ); ?></a></p>
							<p><a class="site-pwa-btn" href="<?php echo esc_url( Routes::url( 'install' ) ); ?>"><?php echo Icons::svg( 'download' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?><span><?php esc_html_e( 'Install page', 'site-pwa' ); ?></span></a></p>
						<?php else : ?>
							<p><?php esc_html_e( 'The app is off. Choose who can use it under General.', 'site-pwa' ); ?></p>
						<?php endif; ?>
					</div>
				</aside>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * What the icon preview draws (#200): the drawing on its background
	 * colour, the crop of a maskable icon, or the white circle Android puts
	 * around one that is neither. admin-icon.js keeps it in step as the
	 * options change.
	 *
	 * @param array{icon_maskable: bool, icon_ground: string} $settings The settings.
	 * @param bool                                            $gd       Whether the site can draw on a background.
	 * @return string `ground`, `crop` or `legacy`.
	 */
	public static function maskMode( array $settings, bool $gd ): string {
		if ( $gd && '' !== $settings['icon_ground'] ) {
			return 'ground';
		}
		return $settings['icon_maskable'] ? 'crop' : 'legacy';
	}

	/**
	 * The id of a plugin's Hide content box, which its row in Plugins in the
	 * app names as its switch (#198).
	 *
	 * @param string $basename The plugin's basename.
	 * @return string The id.
	 */
	public static function muteId( string $basename ): string {
		return 'site-pwa-mute-' . substr( md5( $basename ), 0, 12 );
	}

	/**
	 * Every category, the chosen ones first in their saved order, then the
	 * rest by name, so the list reads as the News screen's chips (#101).
	 *
	 * @param int[] $chosen The chosen category ids, in order.
	 * @return list<\WP_Term>
	 */
	public static function orderedCategories( array $chosen ): array {
		$terms = get_categories( array( 'hide_empty' => false ) );
		$by_id = array();
		foreach ( $terms as $term ) {
			if ( $term instanceof \WP_Term ) {
				$by_id[ (int) $term->term_id ] = $term;
			}
		}
		$list = array();
		foreach ( $chosen as $id ) {
			if ( isset( $by_id[ $id ] ) ) {
				$list[] = $by_id[ $id ];
				unset( $by_id[ $id ] );
			}
		}
		return array_merge( $list, array_values( $by_id ) );
	}

	/**
	 * The tabs, in the menu's order: id => label and icon. Every tab but
	 * Invite links and App usage is part of the one settings form.
	 *
	 * @return array<string, array{label: string, icon: string, form: bool}>
	 */
	public static function tabs(): array {
		return array(
			self::TAB_SETTINGS    => array(
				'label' => __( 'General', 'site-pwa' ),
				'icon'  => 'settings',
				'form'  => true,
			),
			'invites'             => array(
				'label' => __( 'Invite links', 'site-pwa' ),
				'icon'  => 'link',
				'form'  => false,
			),
			'design'              => array(
				'label' => __( 'Design', 'site-pwa' ),
				'icon'  => 'palette',
				'form'  => true,
			),
			'install'             => array(
				'label' => __( 'Install', 'site-pwa' ),
				'icon'  => 'download',
				'form'  => true,
			),
			'news'                => array(
				'label' => __( 'News and pages', 'site-pwa' ),
				'icon'  => 'news',
				'form'  => true,
			),
			'notifications'       => array(
				'label' => __( 'Notifications', 'site-pwa' ),
				'icon'  => 'bell',
				'form'  => true,
			),
			AndroidAppsPanel::TAB => array(
				'label' => __( 'Android app', 'site-pwa' ),
				'icon'  => 'package',
				'form'  => false,
			),
			self::TAB_USAGE       => array(
				'label' => __( 'App usage', 'site-pwa' ),
				'icon'  => 'user',
				'form'  => false,
			),
			Diagnostics::TAB      => array(
				'label' => __( 'Diagnostics', 'site-pwa' ),
				'icon'  => 'gauge',
				'form'  => false,
			),
			Documentation::TAB    => array(
				'label' => __( 'Documentation', 'site-pwa' ),
				'icon'  => 'book',
				'form'  => false,
			),
		);
	}

	/**
	 * The tab to open: `?tab=` when it names one, General otherwise. Every
	 * panel is in the page, so the parameter only chooses which shows first,
	 * for example when "Save Changes" returns to the screen.
	 */
	public static function tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks which tab to show first.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : '';
		return array_key_exists( $tab, self::tabs() ) ? $tab : self::TAB_SETTINGS;
	}

	/**
	 * The vertical menu. Each entry is a link to its tab, so it works without
	 * JavaScript, where every panel shows anyway; admin-tabs.js switches the
	 * panels in place, so an edit in one tab survives a visit to another.
	 *
	 * @param string $current The tab shown first.
	 */
	public static function nav( string $current ): void {
		echo '<ul class="site-pwa-settings-list">';
		foreach ( self::tabs() as $tab => $info ) {
			printf(
				'<li><a class="site-pwa-settings-tab%1$s" href="%2$s" data-site-pwa-tab="%3$s" data-site-pwa-form="%4$s"%5$s>%6$s<span>%7$s</span></a></li>',
				$current === $tab ? ' is-active' : '',
				esc_url( admin_url( 'options-general.php?page=' . self::SLUG . '&tab=' . $tab ) ),
				esc_attr( $tab ),
				$info['form'] ? '1' : '0',
				$current === $tab ? ' aria-current="page"' : '',
				Icons::svg( $info['icon'] ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS.
				esc_html( $info['label'] )
			);
		}
		echo '</ul>';
	}

	/**
	 * Open a tab's panel; the caller closes the `div`.
	 *
	 * @param string $tab     The tab.
	 * @param string $current The tab shown first.
	 */
	public static function openPanel( string $tab, string $current ): void {
		printf(
			'<div class="site-pwa-settings-panel%1$s" id="site-pwa-panel-%2$s" data-site-pwa-panel="%2$s">',
			$current === $tab ? ' is-active' : '',
			esc_attr( $tab )
		);
	}

	/**
	 * The name of an access mode, as the screen shows it.
	 *
	 * @param string $mode One of Access::MODES.
	 */
	public static function accessLabel( string $mode ): string {
		$labels = array(
			Access::OFF      => __( 'Off', 'site-pwa' ),
			Access::TESTERS  => __( 'Testers only', 'site-pwa' ),
			Access::EVERYONE => __( 'Everyone', 'site-pwa' ),
		);
		return $labels[ $mode ] ?? $labels[ Access::OFF ];
	}

	/**
	 * The listed testers that are still accounts, by name.
	 *
	 * @param int[] $ids The stored ids.
	 * @return list<\WP_User>
	 */
	public static function testers( array $ids ): array {
		if ( array() === $ids ) {
			return array();
		}
		$users = get_users(
			array(
				'include' => $ids,
				'orderby' => 'display_name',
			)
		);
		return array_values( array_filter( $users, static fn( $user ): bool => $user instanceof \WP_User ) );
	}
}
