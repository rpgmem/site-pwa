# Site PWA

A WordPress plugin that turns the site into an app people install on their phone or computer. It is the site itself, opened from an icon on the home screen in a window of its own, under `/app/`: there is no app store and nothing to update by hand. Signed-in users get a home screen with what is pending, the latest news and the site's chosen pages; other plugins add their own screens to it, Free Form Certificate first.

The complete reference ships inside the plugin, under **Settings → Site PWA → Documentation**.

**Requires** WordPress 6.8 or later and PHP 8.3 or later · **License** GPLv3 or later

<p>
<img src="docs/screenshots/1-home.png" alt="Home" width="260">
<img src="docs/screenshots/2-screen.png" alt="A screen from another plugin" width="260">
<img src="docs/screenshots/3-more.png" alt="More" width="260">
</p>

## The app

- **Home** greets the person, lists what other plugins say is pending, shows the latest news and the pages the administrator chose.
- **The bottom navigation** holds Home, up to three screens other plugins register, and More. More lists the rest, Preferences, Notifications and News, and signs out.
- **News** is a screen of its own, from the categories and tags you choose, with sticky posts first. A post opens inside the app, with Copy link and Open on the site.
- **The app's own sign-in** signs in through WordPress, so security plugins keep working. A page cache never stores an app page: the service worker keeps only the offline page and the app's stylesheet.

<p>
<img src="docs/screenshots/4-news.png" alt="News" width="260">
<img src="docs/screenshots/5-post.png" alt="A post in the app" width="260">
<img src="docs/screenshots/9-login.png" alt="Sign in" width="260">
</p>

## Preferences and accessibility

Each person chooses, on their own device: light, dark or the phone's setting; a lock with the phone's fingerprint, face or PIN; the text size, up to 150 %; high contrast; and a Read aloud button for posts. Nothing about these choices reaches the site.

<p>
<img src="docs/screenshots/7-preferences.png" alt="Preferences" width="260">
<img src="docs/screenshots/8-home-dark.png" alt="Dark theme" width="260">
</p>

## Installing it on a phone

A banner on the site's pages, and a card on the app's home, invite people to install it. On Android the button opens the browser's own install dialog; on an iPhone the install page shows the steps in Safari. Both appear only on a phone or tablet outside the installed app, and stay away for 30 days once dismissed.

<p>
<img src="docs/screenshots/10-site-banner.png" alt="Site banner" width="260">
<img src="docs/screenshots/11-install-android.png" alt="Install on Android" width="260">
<img src="docs/screenshots/12-install-ios.png" alt="Install on iPhone" width="260">
</p>

## Notifications

With notifications on, each person turns them on per device and chooses the kinds they want. New posts in the chosen categories announce themselves, other plugins send their own, and **Tools → App notice** sends one by hand, now or at a set time, to everyone who uses the app or to one role. Everything sent is also kept under More → Notifications. Web Push is written on PHP's own OpenSSL: nothing is fetched or shipped for it.

<p>
<img src="docs/screenshots/6-notifications.png" alt="Notifications" width="260">
</p>

![App notice](docs/screenshots/17-notice.png)

## Settings

**Settings → Site PWA** holds the app's name, colours and icon, who may use it, the news and pages it shows, and notifications.

- **Access:** off, testers only, or everyone. While it is for testers, invite links let people join on their own, with a use limit and an expiry; revoking one ends their access.
- **Design:** the app takes its own accent and corners, or another plugin's look, and follows the device's light or dark setting or Free Form Certificate's Dark Mode.
- **App usage** counts who opened the installed app in the last 7, 30 and 90 days, by kind of device, and how many notifications were sent and opened. It counts openings, never installs, and keeps two values per account, which the privacy exporter and eraser cover.
- **Diagnostics** checks what the app needs from the site and the server, with what to do about each problem.

![Settings](docs/screenshots/13-settings.png)

| Design | Invite links |
| --- | --- |
| ![Design](docs/screenshots/14-design.png) | ![Invite links](docs/screenshots/15-invites.png) |
| **App usage** | **Diagnostics** |
| ![App usage](docs/screenshots/16-usage.png) | ![Diagnostics](docs/screenshots/18-diagnostics.png) |

![Documentation](docs/screenshots/19-documentation.png)

## For other plugins

Another plugin adds its screens through one action, with no check that Site PWA is installed: without it, the action never fires.

```php
add_action( 'site_pwa_register_screens', static function ( $screens, int $api ): void {
	$screens->add( 'timetable', array(
		'label'  => __( 'Timetable', 'my-plugin' ),
		'icon'   => 'calendar',
		'place'  => 'nav',
		'render' => array( My\Timetable::class, 'render' ),
	) );
}, 10, 2 );
```

The same shape covers the home screen's pending items, sections under Preferences, notifications (`site_pwa_push`), the icon's badge and the app's look. [`docs/screens.md`](docs/screens.md) is the contract; [`docs/compatibility.md`](docs/compatibility.md) lists the other plugins whose behaviour the app handles.

## Installation

1. Download `site-pwa-X.Y.Z.zip` from the [latest release](https://github.com/rpgmem/site-pwa/releases/latest).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, choose the zip and activate it.
3. Open **Settings → Site PWA**, set who can use the app, and save. The site must be served over HTTPS.

Later updates arrive through the normal WordPress update screen, straight from this repository's releases. Each package is checked against its SHA-256 before it is installed.

## Development

```bash
composer install && npm ci
vendor/bin/phpunit --testsuite unit
vendor/bin/phpstan analyse --no-progress
vendor/bin/phpcs
npm run lint && npm test
```

The conventions — branches, releases, quality gates, translations — are in [`CLAUDE.md`](CLAUDE.md); what changed in each release is in [`CHANGELOG.md`](CHANGELOG.md).

Every screenshot above comes from a throwaway WordPress filled with invented people and data. `.github/scripts/screenshots/` holds the two scripts that rebuild them: `seed.php` and `capture.mjs`.

**License** GPLv3 or later. See [`LICENSE`](LICENSE).
