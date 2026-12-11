<?php
/**
 * Preferences, reached from More: the appearance on this device and the
 * screen lock, kept on the device by more.js and lock.js; then Reading, the
 * text size, the contrast (#160) and the Read aloud switch, kept on the
 * device by more.js; then Permissions, the Vibration (#229), Location
 * (#233), Motion sensors (#235) and Microphone level (#237) switches, each
 * shown only where the phone can do it; then one Notifications section
 * (#299): the app's notifications, the Notifications from screens switch
 * (#261) and the blocks plugins add to it; then the sections other plugins add through
 * `site_pwa_preference_sections`, each with the blocks that name it (#131);
 * last, Privacy, the usage statistics switch, while statistics are on (#216).
 *
 * @package SitePwa
 *
 * @var array{pref_sections: array{notifications: list<array{id: string, label: string, html: string, parent: string, position: int}>, sections: list<array{section: array{id: string, label: string, html: string, parent: string, position: int}, children: list<array{id: string, label: string, html: string, parent: string, position: int}>}>}} $site_pwa Values built by Frame::render().
 */

use SitePwa\App\Analytics;
use SitePwa\App\Frame;
use SitePwa\App\Icons;
use SitePwa\App\Scheme;
use SitePwa\Push\Dispatch;
use SitePwa\Push\Keys;
use SitePwa\Push\Types;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<h1 class="site-pwa-title"><?php esc_html_e( 'Preferences', 'site-pwa' ); ?></h1>
<div class="site-pwa-more">
	<section class="site-pwa-section" aria-label="<?php esc_attr_e( 'Preferences', 'site-pwa' ); ?>">
		<div class="site-pwa-panel site-pwa-preferences">
			<fieldset class="site-pwa-theme" data-site-pwa-theme data-site-pwa-theme-default="<?php echo esc_attr( Scheme::current() ); ?>">
				<legend>
					<strong><?php esc_html_e( 'Appearance', 'site-pwa' ); ?></strong>
					<span><?php esc_html_e( 'On this device only. Automatic follows the phone.', 'site-pwa' ); ?></span>
				</legend>
				<div class="site-pwa-segmented">
					<?php
					foreach (
						array(
							'auto'  => __( 'Automatic', 'site-pwa' ),
							'dark'  => __( 'Dark', 'site-pwa' ),
							'light' => __( 'Light', 'site-pwa' ),
						) as $site_pwa_value => $site_pwa_label
					) :
						?>
						<label><input type="radio" name="site-pwa-theme" value="<?php echo esc_attr( $site_pwa_value ); ?>"><span><?php echo esc_html( $site_pwa_label ); ?></span></label>
					<?php endforeach; ?>
				</div>
			</fieldset>
			<label class="site-pwa-switch">
				<span>
					<strong><?php esc_html_e( 'Lock with the phone\'s screen lock', 'site-pwa' ); ?></strong>
					<span><?php esc_html_e( 'Fingerprint, face or the phone\'s PIN when the app opens, and when it comes back after a few seconds away.', 'site-pwa' ); ?></span>
					<span data-site-pwa-lock="required-note" hidden><?php esc_html_e( 'Required for your account: it cannot be turned off.', 'site-pwa' ); ?></span>
				</span>
				<input type="checkbox" role="switch" data-site-pwa-lock-switch>
			</label>
			<p class="site-pwa-lock-status" role="status" aria-live="polite" data-site-pwa-lock="status"></p>
		</div>
	</section>

	<?php // Reading (#159): kept on this device by more.js, like the appearance. ?>
	<section class="site-pwa-section" aria-labelledby="site-pwa-pref-reading">
		<div class="site-pwa-section-head"><h2 id="site-pwa-pref-reading"><?php esc_html_e( 'Reading', 'site-pwa' ); ?></h2></div>
		<div class="site-pwa-panel site-pwa-preferences">
			<fieldset class="site-pwa-theme" data-site-pwa-text-size>
				<legend>
					<strong><?php esc_html_e( 'Text size', 'site-pwa' ); ?></strong>
					<span><?php esc_html_e( 'On this device only. It also applies to the screens other plugins add.', 'site-pwa' ); ?></span>
				</legend>
				<div class="site-pwa-segmented site-pwa-text-steps">
					<?php
					foreach (
						array(
							'100' => __( 'Normal', 'site-pwa' ),
							'115' => __( 'Large', 'site-pwa' ),
							'130' => __( 'Larger', 'site-pwa' ),
							'150' => __( 'Largest', 'site-pwa' ),
						) as $site_pwa_value => $site_pwa_label
					) :
						?>
						<label><input type="radio" name="site-pwa-text-size" value="<?php echo esc_attr( (string) $site_pwa_value ); ?>" aria-label="<?php echo esc_attr( $site_pwa_label ); ?>"><span class="site-pwa-text-step-<?php echo esc_attr( (string) $site_pwa_value ); ?>" aria-hidden="true">A</span></label>
					<?php endforeach; ?>
				</div>
			</fieldset>
			<fieldset class="site-pwa-theme" data-site-pwa-contrast="<?php echo esc_attr( (string) wp_json_encode( Frame::contrastRootClasses() ) ); ?>">
				<legend>
					<strong><?php esc_html_e( 'Contrast', 'site-pwa' ); ?></strong>
					<span><?php esc_html_e( 'On this device only. High draws black on white, or white on black in the dark theme, with thicker borders. Automatic follows the phone\'s own setting.', 'site-pwa' ); ?></span>
				</legend>
				<div class="site-pwa-segmented">
					<?php
					foreach (
						array(
							'auto'   => __( 'Automatic', 'site-pwa' ),
							'high'   => __( 'High', 'site-pwa' ),
							'normal' => __( 'Normal', 'site-pwa' ),
						) as $site_pwa_value => $site_pwa_label
					) :
						?>
						<label><input type="radio" name="site-pwa-contrast" value="<?php echo esc_attr( $site_pwa_value ); ?>"><span><?php echo esc_html( $site_pwa_label ); ?></span></label>
					<?php endforeach; ?>
				</div>
			</fieldset>
			<label class="site-pwa-switch">
				<span>
					<strong><?php esc_html_e( 'Read aloud button', 'site-pwa' ); ?></strong>
					<span><?php esc_html_e( 'On this device only. Shows a button that reads posts and pages aloud with the phone\'s own voice, when it has one in the site\'s language.', 'site-pwa' ); ?></span>
				</span>
				<input type="checkbox" role="switch" data-site-pwa-read-aloud-switch>
			</label>
		</div>
	</section>

	<?php // Permissions (#229, #233, #235, #237, #299): more.js shows each switch, and the section, only where the phone can do it; device.js reads them. ?>
	<section class="site-pwa-section" aria-labelledby="site-pwa-pref-device" data-site-pwa-device-prefs hidden>
		<div class="site-pwa-section-head"><h2 id="site-pwa-pref-device"><?php esc_html_e( 'Permissions', 'site-pwa' ); ?></h2></div>
		<p class="site-pwa-section-note"><?php esc_html_e( 'On this device only. While a switch is off, the screens that ask are told no.', 'site-pwa' ); ?></p>
		<div class="site-pwa-panel site-pwa-preferences">
			<label class="site-pwa-switch" hidden>
				<span>
					<strong><?php esc_html_e( 'Vibration', 'site-pwa' ); ?></strong>
					<span><?php esc_html_e( 'Lets the app and the screens other plugins add vibrate the phone, for example when a code is read.', 'site-pwa' ); ?></span>
				</span>
				<input type="checkbox" role="switch" data-site-pwa-vibrate-switch checked>
			</label>
			<label class="site-pwa-switch" hidden>
				<span>
					<strong><?php esc_html_e( 'Location', 'site-pwa' ); ?></strong>
					<span><?php esc_html_e( 'Lets the screens that need it ask for this phone\'s location, after saying why.', 'site-pwa' ); ?></span>
				</span>
				<input type="checkbox" role="switch" data-site-pwa-locate-switch checked>
			</label>
			<label class="site-pwa-switch" hidden>
				<span>
					<strong><?php esc_html_e( 'Motion sensors', 'site-pwa' ); ?></strong>
					<span><?php esc_html_e( 'Lets the screens that need it read how this phone moves or tilts, for example to shake it.', 'site-pwa' ); ?></span>
				</span>
				<input type="checkbox" role="switch" data-site-pwa-motion-switch checked>
			</label>
			<label class="site-pwa-switch" hidden>
				<span>
					<strong><?php esc_html_e( 'Microphone level', 'site-pwa' ); ?></strong>
					<span><?php esc_html_e( 'Lets the screens that need it measure how loud it is around this phone. The app reads only the level: nothing is recorded or sent.', 'site-pwa' ); ?></span>
				</span>
				<input type="checkbox" role="switch" data-site-pwa-microphone-switch checked>
			</label>
		</div>
	</section>

	<?php
	// One Notifications section (#299): the app's notifications, the screens' switch, then the blocks plugins add.
	// With neither push nor a block, it holds only the screens' switch, so more.js shows it where that switch shows.
	$site_pwa_notifications_fixed = Dispatch::enabled() || array() !== $site_pwa['pref_sections']['notifications'];
	?>
	<section class="site-pwa-section" aria-labelledby="site-pwa-pref-notifications"<?php echo $site_pwa_notifications_fixed ? '' : ' data-site-pwa-device-prefs hidden'; ?>>
		<div class="site-pwa-section-head"><h2 id="site-pwa-pref-notifications"><?php esc_html_e( 'Notifications', 'site-pwa' ); ?></h2></div>
	<?php if ( Dispatch::enabled() ) : ?>
		<?php // The app's notifications on this device (#117): push.js shows the one state that fits the browser. ?>
			<h3 class="site-pwa-pref-block" id="site-pwa-pref-push"><?php esc_html_e( 'App notifications', 'site-pwa' ); ?></h3>
			<?php /* translators: %d: a number of devices, two or more */ ?>
			<div class="site-pwa-panel site-pwa-preferences site-pwa-push" data-site-pwa-push data-key="<?php echo esc_attr( Keys::publicKey() ); ?>" data-rest="<?php echo esc_url( rest_url( 'site-pwa/v1/push/' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>" data-sent-none="<?php esc_attr_e( 'The test reached no device. Turn notifications off and on again.', 'site-pwa' ); ?>" data-sent-one="<?php esc_attr_e( 'Test sent. It should appear in a moment.', 'site-pwa' ); ?>" data-sent-many="<?php echo esc_attr( __( 'Test sent to %d devices.', 'site-pwa' ) ); ?>" data-failed="<?php esc_attr_e( 'That did not work. Check the connection and try again.', 'site-pwa' ); ?>" data-saved="<?php esc_attr_e( 'Saved.', 'site-pwa' ); ?>">
				<p class="site-pwa-muted" data-push-state="wait"><?php esc_html_e( 'Checking this device…', 'site-pwa' ); ?></p>
				<p data-push-state="unsupported" hidden><?php esc_html_e( 'This browser cannot receive notifications from the app.', 'site-pwa' ); ?></p>
				<p data-push-state="install" hidden><?php esc_html_e( 'On an iPhone, notifications need the app on the home screen. Install it, open it from there, then turn them on here.', 'site-pwa' ); ?></p>
				<p data-push-state="denied" hidden><?php esc_html_e( 'Notifications are blocked for this site in the browser\'s settings. Allow them there, then come back.', 'site-pwa' ); ?></p>
				<div data-push-state="off" hidden>
					<p><?php esc_html_e( 'Get a notice on this device when something needs you. Emails keep arriving either way.', 'site-pwa' ); ?></p>
					<button type="button" class="site-pwa-button" data-push-on>
						<?php echo Icons::svg( 'bell' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed drawing from Icons::PATHS. ?>
						<span><?php esc_html_e( 'Turn on notifications', 'site-pwa' ); ?></span>
					</button>
				</div>
				<div data-push-state="on" hidden>
					<p><strong><?php esc_html_e( 'On for this device.', 'site-pwa' ); ?></strong> <?php esc_html_e( 'Emails keep arriving either way.', 'site-pwa' ); ?></p>
					<p class="site-pwa-push-actions">
						<button type="button" class="site-pwa-button site-pwa-button-neutral" data-push-test><?php esc_html_e( 'Send a test', 'site-pwa' ); ?></button>
						<button type="button" class="site-pwa-button site-pwa-button-neutral" data-push-off><?php esc_html_e( 'Turn off', 'site-pwa' ); ?></button>
					</p>
				</div>
				<?php foreach ( Types::all() as $site_pwa_type => $site_pwa_type_info ) : ?>
					<label class="site-pwa-switch" data-push-type-row hidden>
						<span>
							<strong><?php echo esc_html( $site_pwa_type_info['label'] ); ?></strong>
							<?php if ( '' !== $site_pwa_type_info['description'] ) : ?>
								<span><?php echo esc_html( $site_pwa_type_info['description'] ); ?></span>
							<?php endif; ?>
						</span>
						<input type="checkbox" role="switch" data-push-type="<?php echo esc_attr( $site_pwa_type ); ?>" <?php checked( Types::wants( get_current_user_id(), $site_pwa_type ) ); ?>>
					</label>
				<?php endforeach; ?>
				<p class="site-pwa-lock-status" role="status" aria-live="polite" data-push-status></p>
			</div>
	<?php endif; ?>
		<?php // Notifications from screens (#261): more.js shows it, with its heading, only where the browser can show one. ?>
		<div data-site-pwa-device-prefs hidden>
			<h3 class="site-pwa-pref-block" id="site-pwa-pref-screens"><?php esc_html_e( 'Notifications from screens', 'site-pwa' ); ?></h3>
			<div class="site-pwa-panel site-pwa-preferences">
				<label class="site-pwa-switch" hidden>
					<span>
						<strong><?php esc_html_e( 'Allow', 'site-pwa' ); ?></strong>
						<span><?php esc_html_e( 'On this device only. Lets a screen open in the background show a notification, for example a new ticket in an operator\'s queue. The browser asks for permission the first time; while this is off, screens are told no.', 'site-pwa' ); ?></span>
					</span>
					<input type="checkbox" role="switch" data-site-pwa-notify-switch checked>
				</label>
			</div>
		</div>
			<?php foreach ( $site_pwa['pref_sections']['notifications'] as $site_pwa_block ) : ?>
				<h3 class="site-pwa-pref-block" id="site-pwa-pref-<?php echo esc_attr( $site_pwa_block['id'] ); ?>"><?php echo esc_html( $site_pwa_block['label'] ); ?></h3>
				<div class="site-pwa-panel site-pwa-preferences site-pwa-pref-section">
					<?php echo $site_pwa_block['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a registered plugin's own markup, as a screen's render. ?>
				</div>
			<?php endforeach; ?>
	</section>

	<?php foreach ( $site_pwa['pref_sections']['sections'] as $site_pwa_entry ) : ?>
		<?php $site_pwa_section = $site_pwa_entry['section']; ?>
		<section class="site-pwa-section" aria-labelledby="site-pwa-pref-<?php echo esc_attr( $site_pwa_section['id'] ); ?>">
			<div class="site-pwa-section-head"><h2 id="site-pwa-pref-<?php echo esc_attr( $site_pwa_section['id'] ); ?>"><?php echo esc_html( $site_pwa_section['label'] ); ?></h2></div>
			<div class="site-pwa-panel site-pwa-preferences site-pwa-pref-section">
				<?php echo $site_pwa_section['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a registered plugin's own markup, as a screen's render. ?>
			</div>
			<?php foreach ( $site_pwa_entry['children'] as $site_pwa_block ) : ?>
				<h3 class="site-pwa-pref-block" id="site-pwa-pref-<?php echo esc_attr( $site_pwa_block['id'] ); ?>"><?php echo esc_html( $site_pwa_block['label'] ); ?></h3>
				<div class="site-pwa-panel site-pwa-preferences site-pwa-pref-section">
					<?php echo $site_pwa_block['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a registered plugin's own markup, as a screen's render. ?>
				</div>
			<?php endforeach; ?>
		</section>
	<?php endforeach; ?>

	<?php if ( Analytics::enabled() ) : ?>
		<?php // Usage statistics (#216): the device's choice is a cookie more.js writes and Analytics::consented() reads. ?>
		<section class="site-pwa-section" aria-labelledby="site-pwa-pref-statistics">
			<div class="site-pwa-section-head"><h2 id="site-pwa-pref-statistics"><?php esc_html_e( 'Privacy', 'site-pwa' ); ?></h2></div>
			<div class="site-pwa-panel site-pwa-preferences">
				<label class="site-pwa-switch">
					<span>
						<strong><?php esc_html_e( 'Share usage statistics', 'site-pwa' ); ?></strong>
						<span><?php esc_html_e( 'On this device only. Lets the site count which app screens are opened, with Google Analytics. Nothing that identifies you is sent, and while it is off nothing is sent to Google at all. A change applies from the next screen.', 'site-pwa' ); ?></span>
					</span>
					<input type="checkbox" role="switch" data-site-pwa-stats-switch data-id="<?php echo esc_attr( Analytics::measurementId() ); ?>" <?php checked( Analytics::consented() ); ?>>
				</label>
			</div>
		</section>
	<?php endif; ?>
</div>
