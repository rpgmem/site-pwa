<?php
/**
 * Documentation topic: Android app (APK).
 *
 * Included by {@see \SitePwa\Admin\Documentation::render()}.
 *
 * @package SitePwa
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p><?php esc_html_e( 'On a phone or tablet without Google Play, such as a locked kiosk, Chrome cannot install the app as a real package: Install app only makes a shortcut, and a kiosk launcher has nothing to lock to. An APK built with Bubblewrap is that package. It opens the app full screen, with no address bar, as long as the site says it trusts the APK.', 'site-pwa' ); ?></p>
<p><?php esc_html_e( 'The Android app tab is where the site says it. Each app has a package name, the SHA-256 fingerprint of the key that signed it, and optionally a start page of this site, such as a kiosk screen. The site publishes them at /.well-known/assetlinks.json, the address Android checks. While no app is listed, that address does not exist.', 'site-pwa' ); ?></p>
<h4><?php esc_html_e( 'Building the APK', 'site-pwa' ); ?></h4>
<ol>
	<li><?php esc_html_e( 'Save the app on the Android app tab with its package name and no fingerprint yet, then use Download Bubblewrap configuration. The file is filled from the app\'s manifest: its name, colours, icons and start page.', 'site-pwa' ); ?></li>
	<li>
		<?php
		/* translators: %s: a Bubblewrap version number */
		echo esc_html( sprintf( __( 'On a computer with Node.js, install Bubblewrap (checked with version %s), rename the file to twa-manifest.json in an empty folder, and run bubblewrap build there. On the first run it offers to install a JDK and the Android tools, and to create the signing key.', 'site-pwa' ), \SitePwa\App\AssetLinks::BUBBLEWRAP ) );
		?>
	</li>
	<li><?php esc_html_e( 'Run bubblewrap fingerprint generateAssetLinks in the same folder. Save the app again with the fingerprint it prints: only then does the site publish it.', 'site-pwa' ); ?></li>
	<li><?php esc_html_e( 'Install the APK with adb install, or copy it to the device. Use the Diagnostics tab to check that the file answers.', 'site-pwa' ); ?></li>
</ol>
<p><?php esc_html_e( 'Without installing anything, PWABuilder (pwabuilder.com, Android, Other Android) builds the same kind of APK from the manifest\'s address; list its package name and fingerprint here the same way.', 'site-pwa' ); ?></p>
<h4><?php esc_html_e( 'What to keep in mind', 'site-pwa' ); ?></h4>
<ul>
	<li><?php esc_html_e( 'An APK belongs to one address. The testing site and the production site each need their own, with their own package name.', 'site-pwa' ); ?></li>
	<li><?php esc_html_e( 'Keep the signing key and its password safe and never on the web server. Without the key the APK cannot be updated: a new one has to be installed in its place on every device.', 'site-pwa' ); ?></li>
	<li><?php esc_html_e( 'Raise appVersionCode in the file before each new build, so Android accepts it as an update.', 'site-pwa' ); ?></li>
	<li><?php esc_html_e( 'Android follows no redirect to the file. The site must be reached at the address set under Settings → General, WordPress must be installed at the root of that address, and permalinks must not be plain.', 'site-pwa' ); ?></li>
</ul>
