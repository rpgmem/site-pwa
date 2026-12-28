=== Site PWA ===
Contributors: rpgmem
Tags: pwa, app, progressive web app, home screen
Requires at least: 6.8
Tested up to: 7.2
Stable tag: 1.10.0
Requires PHP: 8.3
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Turns the site into an installable app: a home-screen icon, an app shell for signed-in users and screens other plugins register.

== Description ==

Site PWA makes a WordPress site installable on a phone or a computer, as an app with its own icon and window. Signed-in users open it on an app shell, and other plugins add their screens to it through a registration contract.

Settings → Site PWA turns the app on; it is off until then. It can be on for testers only first: the listed accounts and the site's administrators get the app, the banner and the install page, with a test-mode strip, while to anyone else the app's addresses are not found and no browser offers to install it. Invite links let people join the test themselves: whoever opens one and signs in with their own account becomes a tester until the invite is revoked. Settings → Site PWA → App usage counts who opened the installed app in the last 7, 30 and 90 days, by kind of device, and lists them with a CSV export; it counts openings, not installs, because a phone never tells the site that the app was removed. Per person the site keeps only the date of the last opening and the kind of device, which join WordPress's personal data export and erasure. Settings → Site PWA → Diagnostics checks what the app needs from the site and the server (HTTPS, the address rules, another plugin's service worker, OpenSSL and WP-Cron for notifications) and, on request, fetches the manifest and the worker as a phone would, saying what to do about each problem. The app is for signed-in users: it opens on its own frame, independent of the theme, with a home screen and the account, and the WordPress login takes the app's look inside the installed app. "Forgot your password?" asks for the reset link inside the app too; the link arrives by email, and the new password is chosen on WordPress's screen, which then leads back to the app. A post or page opens inside the app at `/app/?p=ID`; Share and Copy link hand out its normal address on the site, and a page built with a page builder or a page template opens on the site instead. The app's accent colour and corners come from its own settings or, under Look, from another plugin's design: Free Form Certificate's Public Design is built in. Light or dark follows Free Form Certificate's Dark Mode by default, so the app's header and menu match the screens inside them; it can also be always light, always dark, or follow the device, and each person can override it on their own phone under More → Preferences (Automatic, Dark or Light). Under More → Preferences → Reading, each person also chooses a larger text on their phone (four steps, up to 150%, which the screens other plugins add follow too) and can turn on a Read aloud button, off by default, which reads a post or page with the phone's own voice in the site's language, so nothing is sent anywhere, and a High contrast, black on white or white on black with thicker borders, which Automatic turns on when the phone is set to increase contrast. The phone's status and navigation bars follow it too: the accent in the light theme, the dark ground in the dark one. Other plugins add their screens to the app through the `site_pwa_register_screens` action: the bottom navigation holds Home, up to three of them and More, and each screen shows only to whoever may open it. The item raised in the middle of the bar is a setting: Automatic (the screen a plugin offers for it, or Home), None, Home or any screen in the bar. On phones, the app's home screen invites to install it (the browser's own button on Android, the two steps on iPhone), and visitors see an "Install" banner on the site, leading to a public install page at `/app/install/` that needs no login: one tap on Android, the Share steps on iPhone in Safari, Chrome, Edge or Firefox, and "Open the app" where it is already installed. The banner's sentence and the install page's sentence are settings. The larger install dialog Chrome shows on Android can carry a description of the app (the site's tagline by default) and up to eight screenshots chosen in the Media Library. Neither the card nor the banner shows on a computer or inside the installed app. The home screen shows the site's latest posts (three by default, from 0 to 10) and the pages chosen in the settings, and More → News lists every post, ten to a page by default; the settings pick the news categories and their order on the News screen, optional tags that narrow them, whether sticky posts come first, whether the date and the category show under each title, and whether each page opens on the site. Plugins hidden in the app keep a plugin's styles, scripts and what it adds to the page or to a post (a share bar, a chat widget) out of the app, while the site stays as it is. Push notifications, off until an administrator turns them on, reach the installed app when it is closed: each person turns them on per device under More → Preferences and picks which kinds to receive (from the third opening of the installed app, the home screen also invites them to, and Not now keeps it quiet for 30 days), More → Notifications keeps the last 30 notices sent to each person, the new ones marked, so a notice cleared from the phone can be found again, App usage counts how many notices were sent and opened per kind, keeping only daily totals, other plugins send them through the `site_pwa_push` action, a new post in the categories chosen under Notifications sends one with its title and featured image, Tools → App notice sends one by hand to everyone, a role or the testers, optionally only to the groups another plugin offers (such as Free Form Certificate's audiences), now or later, within a daily limit, and the site encrypts each one itself (Web Push with VAPID), with no outside service. The app lives under `/app/` (filterable with `site_pwa_app_prefix`), with the site icon from Settings → General, the plugin's own, or a PNG chosen in the Media Library on the home screen, from which the site draws square icons without stretching a picture that is not square; a site or custom icon drawn with a safe margin can be marked maskable, so Android fills its launcher's shape instead of drawing a white circle around it; an icon with a transparent background can instead be drawn by the site on a background colour of its own, and the site also draws the iPhone and iPad startup images from the icon, so the installed app does not open on a blank screen. An accent too light to read as text is darkened wherever it is text or an icon, and kept exact wherever it is a background. A long press on the installed app's icon offers shortcuts to the bottom bar's screens and News, and the icon shows a count of what is waiting, which other plugins provide through `site_pwa_badge`. Without a connection, the app shows an offline page. In the installed app, pulling a screen down from the top reloads it. The app's screens arrive in the releases that follow.

== Installation ==

1. Download `site-pwa-X.Y.Z.zip` from the latest GitHub release.
2. In WordPress, go to Plugins → Add New → Upload Plugin, choose the zip and activate it.

== Screenshots ==

1. The app's home screen: a greeting, what is pending, the latest news and the chosen pages.
2. A screen another plugin registered, drawn inside the app with its place in the bottom navigation.
3. More: the person, the services that do not fit the bottom navigation, Preferences, Notifications and News.
4. News, from the categories the administrator chose.
5. A post opened inside the app, with Copy link and Open on the site.
6. Notifications: what the site sent this person, kept even when no device took it.
7. Preferences: appearance, the screen lock, text size, contrast and Read aloud, on this device only.
8. The home screen in the dark theme.
9. The app's own sign-in, which signs in through WordPress.
10. The "Install" banner on the site's pages, on a phone.
11. The invite to install on Android: the browser's own install button.
12. The install page on iPhone: the three steps in Safari.
13. Settings → Site PWA → General: who can use the app, and the testers.
14. Design: the app's name, colours and look.
15. Invite links: links that let people join the testers, with their use and expiry.
16. App usage: who opened the installed app, by device, and the notifications sent and opened.
17. Tools → App notice: a notice sent by hand to the people who use the app.
18. Diagnostics: what the app needs from the site and the server.
19. Documentation: every setting explained inside the admin.

== Other service workers ==

A browser keeps one service worker per site root, so the app's and another plugin's (OneSignal, SuperPWA, PWA for WP, the PWA plugin) would replace each other on every visit. Three outcomes:

* **No other worker:** turning the app on is enough.
* **Another plugin registers one:** Settings → Site PWA names it and the app stays off. Deactivate that plugin, or confirm the replacement, which stops that plugin's worker. The screen also lists the workers your own browser already holds for the site.
* **A push service that must keep working:** it can share the root instead. Its script, on this site, is loaded first by the app's worker when it is returned by the `site_pwa_sw_imports` filter; a push service can also load the app's worker into its own with `importScripts( '/site-pwa-sw.js' )`.

== Forced sign-out ==

Some security plugins sign every user out a fixed time after the last login, which would end the app's long sign-in. With Settings → Site PWA → General → Other plugins → Forced sign-out on, a session opened in the app skips that rule and must use the app lock instead; sessions on a computer keep the plugin's rule. Handled today: All-In-One Security (AIOS), through its `aios_get_last_login_time` filter. A session opened before the setting was turned on needs one more sign-in in the app.

== The lean app ==

The app loads only the plugins it needs, on a minimal theme of its own, on purpose. On its screens, Site PWA loads itself, the plugins that add screens to the app and the ones moved to Settings → Site PWA → General → Other plugins → Loaded in the app; no other plugin runs there, and neither does the site's theme, whichever it is. Anything the app needs therefore lives in a plugin, never in a theme. The site's ordinary browsing, its theme and its plugins are unchanged, and the app's sign-in, a post or page opened in the app, the REST API and admin-ajax still load every plugin and the site's theme. App screens are never cached, because they may carry personal data, so this keeps each one fast and light on shared hosting. It needs one file, `site-pwa-lean.php`, which the plugin writes into `wp-content/mu-plugins` and removes when it is deactivated; where that folder is not writable the app loads everything and Diagnostics says what to ask the host. Load only what the app needs (plugins and theme) turns it off.

== Privacy ==

The plugin keeps its settings, the revision of its URL rules and one cache of the latest GitHub release. Per account, and only once the feature is used, it also keeps when and on which kind of device (Android, iOS or desktop) the installed app was last opened, the push subscriptions of each device with the kinds of notice the person wants, and the last notices sent to them. Those join WordPress's personal data export and erasure and go with the account; everything is deleted with the plugin. In the browser, the app's service worker caches only the offline page, the site-down page and the app's stylesheet: never a page, so nothing a signed-in user sees stays on the device.

The app lock keeps nothing on the server either: the phone keeps the credential it unlocks with (a passkey for the site, in the phone's password manager), and the app keeps in the browser only that credential's id and when it was last seen.

Statistics, off until an administrator turns them on with a GA4 measurement ID, load Google Analytics on the app's screens only, sending the screen's address and never the account, and only on a device that shares usage statistics (More → Preferences; the administrator picks what applies before a person chooses). A device that does not share them loads nothing from Google; the choice is kept in the `site_pwa_stats` cookie, and advertising features stay off.

== Changelog ==

The full history of every release is in [CHANGELOG.md](https://github.com/rpgmem/site-pwa/blob/main/CHANGELOG.md).

== Upgrade Notice ==

= 1.10.0 =
Push reaches visitors without an account, desktop Chrome and Edge install from the install page's own button, in-app and non-installing browsers are sent where the app installs, and icons are drawn square without stretching. Details in CHANGELOG.md.
