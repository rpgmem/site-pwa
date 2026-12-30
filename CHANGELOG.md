# Changelog

All notable changes to **Site PWA** are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Changed

- **Icons follow Free Form Certificate's registry again** (rpgmem/ffcertificate#3346). `pause` and `play` join the copy, so the Free Form Certificate integration check passes.

## [1.10.0] (2026-12-28) — `db7927d`

### Added

- **Push to a visitor without an account** (#375). `SitePwa.push.subscribe()` (loaded by `site_pwa_push_subscriber`) returns a subscription the consumer keeps, and `site_pwa_push_to` sends one message to it at the end of the request; a gone one fires `site_pwa_push_gone`. Site PWA stores nothing for it.
- **Install from a computer's own button** (#312). On desktop Chrome and Edge 158 or later, the install page shows its button at once and installs through `navigator.install()`; a refusal falls back to the browser's own offer. Phones and iOS keep their current flow.
- **The install page tells an in-app browser to open the real one** (#378). A link opened inside Instagram, Facebook or another app's browser asks to open the address in the device's browser, with the copy field, instead of steps that view cannot follow; the no-button text names the browsers that install, on phones and computers.
- **Square app icons drawn from any site or custom icon** (#386). The site draws transparent 192 and 512 px PNGs, the picture's longer side filling them, and the manifest lists those instead of the original file, so nothing is stretched or sent at full size. A custom icon may now be rectangular; it stays a PNG of at least 512 px on its longer side.

### Changed

- **The vendored libraries are listed in the main plugin file** (#389). `SITE_PWA_JSQR_VERSION` declares jsQR's version, upstream and licence, as Free Form Certificate does, and `VendoredBundleInventoryTest` fails when a bundle has no such line.
- **The QR decoder ships minified** (#388). jsQR publishes no minified build, so `libs/js/jsqr-1.4.0.min.js` is made from npm's `dist/jsQR.js` with terser: 130 KB instead of 257 KB, 46 KB instead of 57 KB compressed. A test reads a real code with the shipped file.

### Fixed
- **The install page sends a browser with no install button where the app installs** (#380, #382). On Android only Chrome and, on a Samsung device, Samsung Internet install the site as an app; Opera, Firefox and Edge only add a shortcut, so the page names Chrome instead of their menus. Samsung keeps its menu steps.
- **An icon that is not square keeps its proportions** (#384). The maskable icon, the iOS touch icon (also on the install page) and the startup images drawn on the icon ground reduce the picture by its longer side instead of stretching it into a square; every install draws its set again.

## [1.9.0] (2026-12-24) — `c6ee3c9`

### Added

- **An Android APK for devices without Google Play** (#362). The Android app tab lists each APK's package and fingerprint, publishes them at `/.well-known/assetlinks.json`, and hands out a Bubblewrap `twa-manifest.json` built from the app's manifest; Diagnostics fetches the file.

### Changed

- **Contributors find the conventions, and more checks hold them** (#363). `CONTRIBUTING.md` and a Code of Conduct, a dependency review on every pull request, a weekly random-order test alarm, and two guards: no Portuguese comment or source string, and every test or CI credential starts with `fake-`.

- **Agent sessions follow the PR workflow from skills** (#366). The `ship`, `steward` and `i18n-string` skills and the `pre-push-check` agent, adapted from Free Form Certificate; `CLAUDE.md` names each, and a guard holds them to their declared names and models.

### Fixed

- **Uninstall clears the push sends still waiting** (#364). `site_pwa_push_send` events, held for quiet hours or split batches, outlived the plugin; a new `Fresh install` job activates, seeds and uninstalls on a real database, and fails on anything of the plugin's left behind.

## [1.8.3] (2026-12-21) — `c7326db`

### Fixed

- **The skip link is the app's first link** (#353). It came after the hidden lock screen's sign-out link, so a tool reading the page did not take it for a skip link. The browser smoke now runs axe-core on the app's pages, light and dark, and fails on a serious or critical finding.
- **A session opened before the main query no longer fails** (#355). Marking an app sign-in read the route through `get_query_var()`, which fails while `$wp_query` is null, as when WP-CLI opens a session in its default context; with no main query the route is now empty, and an app sign-in is still marked.

## [1.8.2] (2026-12-19) — `421d2ed`

### Changed

- **Free Form Certificate's presence is read in one place** (#346). `Plugin::ffcActive()` answers it, through the new `site_pwa_ffc_active` filter, for the settings screen's dark mode; its tests check both cases in one process, so none runs in a process of its own.

### Fixed

- **A screen's voice no longer goes silent on a stuck engine** (#348). `speak()` resumes a paused engine, cancels only a busy one and speaks on the next task, and an utterance silent after 4 seconds is tried once more, then answers `failed`. A voice on the device is preferred to a network one.

## [1.8.1] (2026-12-15) — `698f3c9`

### Changed

- **The stylesheets are held to Free Form Certificate's rules** (#336). Every selector carries the plugin's prefix (the login's now hang on a class of its own), every colour is a token, and what stays inline is listed with its reason. Unit and functional suites also run in reverse order in CI.
- **A template nothing loads fails the build** (#341). `TemplateLoaderTest`, Free Form Certificate's guard, holds every file under `templates/` to a loader, so a template whose last caller left no longer ships unnoticed.

### Fixed

- **The settings screen's primary button is readable in dark mode** (#336). It drew white text on the dark theme's light blue, about 2.4:1; it now takes Free Form Certificate's dark text for that pair.
- **The release zip carries only the plugin** (#339). `SECURITY.md` no longer ships, as in Free Form Certificate, and `DistributionRootTest` holds the zip's root to a list, so a file committed at the root fails until it is listed or excluded.

## [1.8.0] (2026-12-13) — `29fe7b6`

### Added

- **Chrome's richer install dialog gets a description and screenshots** (#308). The Install tab sets a description, the site's tagline by default, and up to eight screenshots from the Media Library; the manifest carries them with their size, type, form factor and label, leaving out any image Chrome would not show.
- **A launch on a computer reuses the app's open window** (#310). The manifest's `launch_handler` navigates the open window to a shortcut, a link, a shared item or a file, as a notification tap already did, instead of opening another; the page that loads still reads its own launch.
- **iOS shows notices even when the app's worker was evicted** (#309). Every push also carries Safari's declarative shape (`web_push` 8030, a `notification` with `navigate`, buttons and the icon's count), marked `mutable`, so the worker still builds the notice wherever it runs and other browsers behave as before.
- **Each home-screen shortcut shows its screen's icon** (#311). The site draws the registry's icon on the app's accent at 96 px with GD, through a small SVG rasterizer of its own, once per drawing and colour, in the icon folder; until it is drawn, or without GD, the shortcut keeps the app's icon.

### Changed

- **Icons follow Free Form Certificate's redrawn set** (rpgmem/ffcertificate#3252). The wrench, QR corners, modules, pattern, `replicate-down`, `promote` and `cookie` are redrawn, and six priority-group icons join the registry.

## [1.7.0] (2026-12-12) — `e7ebf3c`

### Added

- **Quiet hours hold notifications at night** (#296). On by default, 22:00 to 07:00 in the site's time zone: a message waits for the end of the window, each account still gets one urgent message a night, and a message may carry `ttl`, past which it is dropped and which reaches the push service.

### Changed

- **Preferences name this device once** (#299). The section This device is now Permissions, with one note under its heading instead of the same sentence in every switch; the push block is App notifications, and Notifications from screens moved into the Notifications section. Stored choices are kept.

### Fixed

- **`SitePwa.notify()` asks for permission only inside a tap** (#295). A call with no gesture while the permission was never asked answers `denied` without showing the prompt, which browsers treat as abusive and answer by muting the site's prompts.
- **Screens align text to the start edge; a post's body is justified** (#301). Another plugin's stylesheet could justify the app's interface text, as on Preferences; a post or page now reads justified with hyphenation, except a block aligned in the editor.
- **The app no longer zooms on its own** (#303). A form field on a screen is at least 16px, so Safari on iOS does not zoom in on focus and stay there, and a double tap no longer zooms; pinch zoom stays.

## [1.6.0] (2026-12-10) — `fa13d15`

### Added

- **`SitePwa.scan()` takes the camera's side** (#282). `facing: 'user'` asks for the front camera, for a totem facing the public; the default stays the rear one. A tablet that opens the other camera although one side was asked is corrected by the camera's name, then by the exact side.
- **The camera dialog can switch cameras** (#284). `SitePwa.scan( { switchable: true } )` shows a button, only on a device with two cameras or more, that turns to the next one for that scan; it is off by default, and the next scan opens the side asked again.
- **Shared components for the screens plugins draw** (#286). An empty state, a date block, status labels, rows, a highlight card, a collapsible group, tabs, number tiles, a search field and a section label, drawn with the app's tokens so dark and high contrast follow; `docs/screens.md` "Drawing a screen" shows the markup. Each hides with `hidden` (#292).
- **A light accent shows where it ends** (#290). `--site-pwa-accent-edge`, derived by `App\Identity` at 3:1 on the light grounds, edges the buttons, switches, the raised navigation button, the home band and the highlight card, so a yellow or white accent no longer melts into the page.

## [1.5.0] (2026-12-07) — `30a51f5`

### Added

- **A notification from a screen, `SitePwa.notify()`** (#261, #276). A screen open in the background can show a notification at once, through the page's service worker where there is one. The browser's permission is the consent, and a Notifications from screens switch in Preferences → This device turns it off for every plugin.
- **An urgent push skips the cron queue** (#263). `site_pwa_push` with `'urgent' => true` for at most five accounts is sent at the end of the same request with the `high` urgency, so a person called to a desk is told in time; a larger audience is queued as before.
- **Say a text aloud through the app** (#259). `SitePwa.speak()` speaks in a voice of the page's language, waits for a voice list filled late, answers `denied` before the first tap and `unsupported` with no voice, and stops when the page hides; `SitePwa.voice()` says which voice would speak.

### Fixed

- **The lean app follows a plugin that gains an integration through a deploy** (#265). An active plugin that got `site_pwa_*` hooks by rsync or git pull fired no event, so it stayed unloaded on app screens and its screens answered "not available" until the settings were saved; the first admin request now notices the changed hooks and refreshes the list.

## [1.4.0] (2026-12-05) — `c65a0a2`

### Added

- **The app's screens can be counted in Google Analytics** (#216). Settings → Site PWA → General → Statistics takes a GA4 measurement ID; only devices that share usage statistics (Preferences, with an admin default) load gtag.js, with no account sent, posts under their permalink and ads off. Other Google tags are kept off app screens, so nothing counts twice.
- **A screen can keep the phone's screen on** (#219). `SitePwa.keepAwake( name, on )` holds a screen wake lock by name, like `busy()`, asks for it again whenever the page is shown and lets go with the last name; `SitePwa.isAwake()` says whether the browser granted it.
- **One contract for the phone helpers plugins call** (#221). `SitePwa.api`, `SitePwa.supports( name )` and `SitePwa.errors`, printed in the app's head: every helper that waits answers `{ ok, value }` or `{ ok: false, error }`, never throws, and reports a missing feature as `unsupported`.
- **Share and copy through the app** (#225). `SitePwa.share()` opens the share sheet or copies the link where the browser has none; `SitePwa.copy()` falls back to a selection and shows a "Copied." notice. The post screen keeps one Share button, and a share no longer relocks the app.
- **One check for the installed app** (#227). `SitePwa.installed()` says whether the page runs installed or in a browser tab; the app's own scripts read it instead of four copies of their own.
- **Vibration through the app, with a switch the person controls** (#229). `SitePwa.vibrate()` takes a bounded pattern and stops when the app hides; More → Preferences → This device turns it off for every plugin, and the section shows only where the phone can vibrate.
- **Read a code with the camera, iPhone included** (#231, #255). `SitePwa.scan()` opens the app's own camera dialog and answers the code's text; it uses `BarcodeDetector` where the browser has it and the vendored jsQR 1.4.0 elsewhere, and stops the camera on every exit.
- **Ask for the phone's location through the app** (#233). `SitePwa.locate()` explains why in the app's own dialog before the browser asks, bounds the timeout, says blocked, off or not found in one set of notices, and obeys a Location switch under Preferences → This device.
- **Read the phone's motion and tilt through the app** (#235). `SitePwa.motion()` hands throttled readings to a screen until it stops, asks iOS once for every plugin, removes its listeners when the page is left, and obeys a Motion sensors switch under Preferences → This device.
- **Read the room's sound level through the app** (#237). `SitePwa.audioLevel()` hands a screen the level, never the sound, stops the microphone on stop, hide or page exit, and obeys a Microphone level switch under Preferences → This device.
- **Take a file from the phone through the app** (#239). `SitePwa.pickFile()` hands a screen the chosen files without uploading anything, checks their kind and size with the app's notices, tells a closed picker apart, and keeps the lock from asking again on the way back.
- **Keep a screen's data on the phone, for one account only** (#241). `SitePwa.store( namespace )` gives each plugin its own keys, written under a hash of the signed-in account; what another account left is removed on load, and everything on sign-out.
- **Hand the display to one screen** (#243). `SitePwa.kiosk()` goes fullscreen where the browser offers it, locks the orientation where it can, keeps the screen lit and hides the app's header and navigation until the person leaves fullscreen or the screen ends it.
- **Up to two buttons on a notification** (#245). A `site_pwa_push` message may carry `actions`, each a title and a URL on this site, which the phone shows as buttons beside the message; a tap opens that place, and a browser without buttons shows the message alone.
- **Receive what other apps share** (#247). A plugin names one of its screens through `site_pwa_share_target`, and the installed app joins the phone's share sheet: that screen opens with the shared title, text and link, kept through the sign-in.
- **Links and files the app opens** (#249). `site_pwa_protocol_handlers` and `site_pwa_file_handlers` name the screen that opens a kind of link or file; the link arrives in the address, kept through the sign-in, and the files through `SitePwa.openedFiles()`, never uploaded.
- **The phone helpers work on a plugin's own page outside the app** (#251). `do_action( 'site_pwa_device' )` loads them with their dialogs on any page, whatever the app's access; `site_pwa_device_api` and `site_pwa_device_assets` answer the version and the files to keep offline, and `SitePwa.qrReader()` hands over the decoder alone.

## [1.3.1] (2026-12-04) — `68dd834`

### Changed

- **The README and "View details" show the plugin as it ships** (#204). Nineteen screenshots of the app and its admin screens, taken from a site of invented people by `.github/scripts/screenshots/seed.php` and `capture.mjs`, with captions in both readmes.
- **The lean app's state is no longer rebuilt on every admin request** (#208). It is refreshed when Site PWA, the prefix or the home path changed, after a plugin is activated, deactivated or updated, on a settings save and when the settings screen opens; otherwise one autoloaded read.
- **A news excerpt shows up to five lines** (#210). Three lines cut most 30-word excerpts on a phone; longer text still ends in an ellipsis.

### Fixed

- **A tap no longer shows the site-down page behind Cloudflare Speed Brain** (#206). Speed Brain answers a link prefetch it cannot serve from its cache with 503, and the worker showed that as the 'temporarily unavailable' page on every tap; it now leaves prefetches to the browser. The Hosting topic names it.

## [1.3.0] (2026-12-03) — `d25b6bb`

### Added

- **Documentation: Hosting, caches and the server** (#192). What a server, a CDN such as Cloudflare or a cache plugin must allow for the app: HTTPS, the app's addresses, cache bypass and no challenge for `/app/` and `/site-pwa-sw.js`, OPcache, OpenSSL, GD, `mu-plugins` and shared hosting limits.
- **Drawing size for the icon on a background colour** (#200). Settings → Site PWA → Design sets the share of the square the drawing takes, from 50% to 80% (60% by default, as before); a change redraws the icons.

### Changed

- **⚠ The app's screens load only the plugins the app needs** (#192, #198). On by default, existing sites included: Site PWA, the plugins that add app screens and the ones moved to Loaded in the app, in a two-column list where each loaded plugin can also hide its content; the sign-in, posts in the app and the site keep every plugin. Needs `wp-content/mu-plugins` writable.
- **⚠ The app's screens no longer load the site's theme** (#195). They run on a minimal theme shipped in Site PWA, whatever theme the site uses; anything the app needs lives in a plugin. The switch becomes Load only what the app needs (plugins and theme), and nothing runs lean while the app is off.

### Fixed

- **The icon preview shows what Android does** (#200). Unticked, the safe margin no longer shows a crop that will not happen: the preview shrinks the icon into a white circle, crops it only when it is marked maskable, and draws it on the background colour at the chosen size, as the options change.

## [1.2.1] (2026-12-03) — `fb4ece2`

### Fixed

- **A one-off 502, 503 or 504 no longer shows the site-down page** (#183). The worker asks an app screen once more, a second later, and shows the page only when the second answer is also a gateway or maintenance error; the page now names that status.
- **Plugins hidden in the app lose their hooks on a symlinked install** (#185). Where the plugins directory is reached through a symlink, a muted plugin's callbacks on the frame's hooks were never removed, only its styles and scripts.
- **Page caches no longer store the app's screens** (#187). An app screen now also tells cache plugins (`DONOTCACHEPAGE`, LiteSpeed Cache) not to keep it, so a settings change shows at once and no screen sits in a page cache.

## [1.2.0] (2026-12-02) — `c24d2d3`

### Added

- **Settings → Site PWA → App usage counts who opens the installed app** (#112). The app tells the site once a day, with the kind of device; the tab shows the 7, 30 and 90-day counts, a device split and a filterable list with a CSV export. Only the last opening is kept, and it joins the privacy export and erasure.
- **The news lists can hide the date and the category** (#114). Two settings under News, on by default, for the home screen and More → News.
- **Plugins hidden in the app** (#114). Settings → Site PWA lists the active plugins; inside the app only, a chosen one loses its styles, scripts and what it hooks into the page's head, footer and post content, such as a share bar or an AI panel. Plugins that add app screens are never listed.
- **Push notifications reach the installed app** (#117). Off until turned on in the settings; each person turns them on per device under More → Preferences and picks the kinds. Plugins send through the `site_pwa_push` action, through cron. The site encrypts each message itself (Web Push, VAPID), with no outside service.
- **Settings → Site PWA follows Free Form Certificate's layout** (#120). A vertical menu (General, Invite links, Design, Install, News and pages, Notifications, App usage), panels of rounded cards with icon headings, and a side column with Save. The form tabs switch in place, so edits survive a tab change.
- **A Documentation tab** (#122). One topic per settings tab, plus how the app works, privacy and the developers' contract, each in a card, with a topic list beside them. Every settings tab must have a topic, which a test holds.
- **The app and its settings screen share Free Form Certificate's icons and Dark Mode** (#124). The app carries a copy of FFC's icon registry, so a consumer's screen may name any of its icons; the settings screen turns dark with FFC's Dark Mode while FFC is active.
- **The documentation's side column is Free Form Certificate's Quick Navigation** (#126). A search box filters the topics, each topic is a tile with its icon, and the topic text fills its card.
- **The administrator chooses what the bottom bar raises in its centre** (#135). Settings → Site PWA → Design → Centre of the bar: Automatic (the first screen a plugin offers, or Home when none does), None, Home or any `nav` screen. A chosen screen a person cannot open gives way to Automatic.
- **Several plugins can offer the home screen's next commitment** (#134). Each appends its card to `next` with a `starts_at`, and the app shows the earliest still ahead; a single card, the earlier shape, still counts as one candidate.
- **The app can stay signed in past a security plugin's forced sign-out** (#138). Settings → Site PWA → General → Other plugins → Forced sign-out: a session opened in the app skips All-In-One Security's forced logout and must use the app lock; computer sessions keep the rule. `docs/compatibility.md` lists every plugin collision the app handles.
- **A new post can send a push notification** (#140). Settings → Site PWA → Notifications → New posts: the first publish of a post in a ticked category notifies every account with notifications on, with its title, opening in the app. It is the News kind, which each person can turn off.
- **The installed app's icon offers shortcuts and shows a count** (#141). A long press lists the bottom bar's screens anyone may open, then News; plugins put a count on the icon through `site_pwa_badge`, asked on each return, and a push can carry the new one while the app is closed.
- **The app shows when the next screen is loading and when it is offline** (#149, #150). A thin bar at the top follows a tap or a submit to another app screen, after 150 ms so a fast screen never flashes it; a notice stays at the top while the device is offline.
- **A site-down page replaces the host's error page** (#150). When the site answers an app page with 502, 503 or 504, the service worker shows its own precached page in the app's look, with no personal data; any other answer reaches the page unchanged.
- **A Diagnostics tab says why the app would not install or notify** (#152). Settings → Site PWA → Diagnostics checks HTTPS, the address rules, a competing service worker, OpenSSL and WP-Cron, and on request fetches the manifest and the worker from the site itself; nothing is stored.
- **A new-post notification shows the featured image** (#153). Android draws it large under the title. A push message may carry `image`, a picture on this site; another host is dropped by the site and by the service worker.
- **A site or custom icon can be marked maskable** (#154). Settings → Site PWA → Design → Safe margin, off by default: the manifest also lists the 512 px icon as `maskable`, so Android fills the launcher's shape instead of a white circle. A circle preview shows what a launcher keeps.
- **The home screen invites people to turn notifications on** (#143). In the installed app only, from the third opening and while the browser has not been asked: Turn on asks for the permission and subscribes as Preferences does, Not now quiets it for 30 days. What it counts stays on the phone.
- **More → Notifications keeps what the app sent** (#145). The last 30 notices to the account, newest first, with what arrived since the last visit marked new and counted on More. Kept at delivery even without a device, they join the privacy export and erasure. A new post's image now reaches the phone (#153).
- **App usage counts notifications sent and opened** (#142). For 7, 30 and 90 days and per kind: how many people's phones took a notice and how many tapped it. Only daily totals are kept, for 90 days; a tap counts once through an address the site signs into the notice.
- **Pull to refresh in the installed app** (#144). Pulling a screen down from the top reloads it, with a sign that follows the finger; nothing happens while a screen declares itself busy or the app is locked, nor in a browser tab, which has its own.
- **Text size and Read aloud in the app** (#159). More → Preferences → Reading: four text sizes up to 150 %, applied before the first paint and followed by other plugins' screens, and a Read aloud button, off by default, that reads a post or page with the phone's own voice. Screens opt in with `read_aloud`.
- **Tools → App notice sends a notice by hand** (#146). A title, a text and a same-site link, to everyone with the app, a role or the testers, now or later; cancellable while scheduled. Its own capability, a daily limit (3 by default) and a record of who sent what to how many. Each person can turn the kind off.
- **High contrast in the app** (#160). More → Preferences → Reading → Contrast: Automatic follows the phone's setting, High draws black on white or white on black at 7:1 with 2 px borders, keeping the site's accent darkened. Other plugins' screens follow through `site_pwa_contrast_root_classes`. The offline, site-down, install and sign-in pages follow this device's contrast, text size and appearance too (#170).
- **The app's icon can have a background colour, and iOS gets startup images** (#164). Design → Icon background: the site draws the icon on that colour as the maskable and the iPhone icon. It also draws one startup image per common iPhone and iPad from the icon on the Background colour. Both need PHP's GD, which Diagnostics checks.
- **App notice to another plugin's groups** (#172). Tools → App notice lists the groups a plugin offers through `site_pwa_notice_segments`, such as Free Form Certificate's audiences: the notice reaches "Send to" and any ticked group, with a live count of the people it reaches. The record keeps the groups' names, never who.
- **App notice picks groups in two columns** (#174). Each plugin's groups are a transfer list (Available with a filter, Selected), as Free Form Certificate's campaigns pick audiences; a source may add `details` with a short name, a colour, a count and a parent, and a parent moves with its subgroups.

### Changed

- **The settings screen takes Free Form Certificate's measures, icon names and documentation card** (#129). Icons and spacing measure as FFC's, a tab or topic named like one of FFC's wears its icon, and the documentation opens with what the plugin is, who made it and its licence. Tested up to WordPress 7.1.5.
- **Preferences has one Notifications section, and plugins add blocks to it** (#131). The push panel is "On this device"; a plugin's entry in `site_pwa_preference_sections` can name a `parent` section and a `position`, so its e-mail options sit under the same heading instead of a second "Notifications".
- **News categories and tags are chosen in two columns** (#176). Settings → Site PWA → News draws both as App notice's picker, with a filter; the categories' Selected column carries their order, with Move up and Move down in place of the ↑/↓ buttons. The checkboxes still post the same values.

## [1.1.0] (2026-12-01) — `cb1ee3d`

### Added

- **Asking for a reset link stays inside the app** (#99). "Forgot your password?" leads to `/app/lost-password/`, which asks through `retrieve_password()`, so a plugin's identifiers (FFC's CPF or RF) work unchanged; known and unknown accounts read the same. The new password is still chosen on WordPress's screen, which then links back to the app (`site_pwa_app_lost_password`).
- **The app's news can be shaped in the settings** (#101). Tags narrow the chosen categories, the categories' order sets the News screen's chips, Home shows 0 to 10 posts and News 5 to 30 a page, and sticky posts can lead both, with pagination intact.
- **The app can be tested in production before it is distributed** (#105). Who can use it is now Off, Testers only or Everyone; in Testers only, the listed accounts and the administrators get the app with a test-mode strip, while to anyone else it is not found and cannot be installed.
- **Invite links let people join the app's test themselves** (#106). Created under Settings → Site PWA with a label, an expiry (1, 7 or 30 days) and a use limit, then copied or revoked. An invite never lets anyone in by itself: the person signs in, and their account is a tester until the invite is revoked.

## [1.0.0] (2026-11-30) — `6c904e3`

### Added

- **The plugin's foundation** (#1). Namespace `SitePwa\` with an inline autoloader, PHP 8.3 and WordPress 6.8 floors, translations in `languages/` (pt_BR), and `uninstall.php` deleting everything the plugin stores — today only the update cache.
- **Updates from GitHub Releases** (#1). `Update\GithubUpdater` offers `releases/latest` on Dashboard → Updates, checks the package's SHA-256 before WordPress installs it, and fills "View details" from the offered release's readme, in Portuguese for a pt_BR administrator.
- **CI and releases the same as the other plugins** (#1). PHPUnit (unit on PHP 8.3/8.4, functional on the latest WordPress and on the floor), coverage floor, PHPStan, PHPCS, ESLint, Stylelint, Vitest, minified-asset check, Composer audit, CodeQL; a `v*` tag publishes the zip and its notes.
- **The app is installable** (#2). Settings → Site PWA turns it on (off by default) and sets its name, short name and colours. It lives under `/app/` with a manifest, the site icon or the plugin's, and an offline page; a service worker at the site root acts only on the app's pages and never caches a page.
- **Turning the app off cleans browsers up** (#2). While it is off, the worker URL serves a worker that deletes the app's caches and unregisters itself, so a phone that installed the app is cleaned on its next visit.
- **Another plugin's service worker keeps the app off** (#2). OneSignal, SuperPWA, PWA for WP or the PWA plugin, while active, keep the app off until the replacement is confirmed; the settings screen names them and lists the workers the browser already holds. A push service can share the root through `site_pwa_sw_imports` instead.
- **The app has its own frame** (#3). `/app/` and `/app/account/` need a signed-in user and draw a header, the screen and a bottom navigation, with landmarks, a skip link and `aria-current`; `wp_head()`/`wp_footer()` run, but the theme's stylesheets and scripts are taken out.
- **The login looks like the app inside the installed app** (#3). The WordPress login keeps its form and every plugin on it; styles apply only under `display-mode: standalone`, and the logo links back to the app when the login came from it.
- **Posts and pages open inside the app** at `/app/?p=ID` (#3), signed-in only, through the main query so shortcodes and their assets work. Canonical, Share, Copy link and Open on the site carry the permalink; a page-builder layout or page template opens on the site (`site_pwa_opens_in_app`).
- **The app can take its look from another plugin's design** (#3). Settings → Site PWA → Look picks the source of the accent colour and the corners; Free Form Certificate's Public Design is built in and others join through `site_pwa_identity_sources`. The accent applies to the light theme only, and a design switched off falls back to the theme colour.
- **Other plugins can add screens to the app** (#4) through the `site_pwa_register_screens` action, so a consumer needs no check that the app is installed. A screen is drawn in the frame at `/app/s/<id>/` or links to a page on the site, and the app checks its capability everywhere it appears. The bottom navigation is Home, up to three screens and More; More holds the rest and the account. Contract and example: `docs/screens.md`.
- **An invite to install, on phones only** (#16). The app's home screen shows the browser's own install button on Android, or the two steps on iPhone Safari. Visitors on the site's pages see a "Use the app" banner, signed in or not (#18), with settings for both. Neither shows on a computer or inside the installed app, and a dismissal lasts 30 days on that device.
- **News and pages inside the app** (#5). The home screen shows the three latest posts and the pages the administrator chose; More → News lists every post, ten to a page. Settings → Site PWA picks the news categories (none means all) and the pages, each of which can open on the site instead.
- **The app follows Free Form Certificate's Dark Mode** (#21). Settings → Site PWA → Light or dark picks light, dark, following the device, or FFC's Dark Mode, the default, so the app's header and menu match the FFC screens inside them; before, the frame followed the device and the screens their own setting.
- **The app's frame follows the approved mockup** (#23). Home opens on an accent band with the site's logo, a greeting, the name and a bell; then a dismissible banner, the next commitment, the pending items and the news. Other plugins feed it through the `site_pwa_home` filter, and a `nav` screen can take the raised centre slot of the bar (`'slot' => 'center'`). Inner screens lose the brand bar for a large title, with a back arrow on a post and the account. "Your screens" leaves Home, since the bar and More already list them. Contract: `docs/screens.md`.
- **More, News and the login follow the mockup** (#23). More opens on the person (initials, name, a line from `site_pwa_profile_line`, My details), groups screens into Services and Operator by the new `section` argument with a `subtitle` and a `badge` each, and ends with the site's pages, a dark theme kept on this device only, and Sign out. News offers its categories as chips (`?topic=`) and features the newest story. The login from the app names it, shows the tagline, keeps the lost-password link in the card and says "Keep me signed in on this device".

- **The app's icon is a setting** (#26). Settings → Site PWA → Icon picks the site icon (the plugin's when the site has none), the plugin's icon, or a square PNG of at least 512 px from the Media Library, refused with a message otherwise; the app makes the 192 and 512 px sizes from it, and the manifest, the home-screen icon and the login logo follow.
- **Links to site pages stay inside the app** (#40). Other plugins pass a URL through `site_pwa_app_url` to get the app address of a page the app can draw (`/app/?p=ID`), and the links inside a post drawn in the app are converted the same way; anything else comes back unchanged. A link to another site opens in the phone's own browser.
- **A public install page** (#34, #88) at `/app/install/`, in the app's look, with no login: one tap on Android (the browser's own dialog), the Share steps on iPhone in Safari, Chrome, Edge or Firefox, "Open the app" once installed, and Copy address elsewhere. The site banner now says Install and leads there; its sentence and the page's are settings.
- **The app locks with the phone's screen lock** (#38). On opening and after 10 s away (not after the app's own exits), unlocked offline by fingerprint, face or PIN through a passkey. `site_pwa_lock_required` makes it mandatory; others are invited, and a phone without a lock is warned.
- **The back arrow returns to the screen the person came from** (#44). A post, page, the account or News opened from an app screen goes back to it; arriving from outside the app, it leads to Home instead of a fixed screen.
- **A plugin can send More's "My details" to its own screen** (#56) through `site_pwa_details_screen`, which names a registered screen; the app falls back to its account screen when the person may not open it.
- **More → Appearance: Automatic, Dark or Light on this device** (#62), replacing the dark-theme switch. Until the person picks one the site's scheme applies; Automatic follows the phone; Light now turns the site's dark theme off too. A device that had the old switch on keeps Dark.
- **Plugins can add sections to Preferences** (#66) through `site_pwa_preference_sections`: each a label and a render callable, drawn under its own heading after the app's appearance and screen lock.
- **A screen in the bottom bar shows its badge** (#68). The `badge` More already drew now also sits over the corner of the screen's icon in the bar, read once after its label, so a consumer can show a count such as new certificates.
- **A plugin can drop a post's Share, Copy link and Open on the site** (#70) through `site_pwa_post_actions`, for a page whose address means nothing to someone else, such as Free Form Certificate's verification page, which reads a personal token from the fragment.
- **The app keeps people signed in** (#72). On a login from the app, "Keep me signed in on this device" starts ticked, and a ticked login lasts 90 days (`site_pwa_session_days`) instead of 14. That login also drops the language switcher and the privacy link, and its card follows the mockup.
- **Signing in stays inside the app** (#74). A signed-out person goes to `/app/login/`, the app's own sign-in in the install page's look, instead of WordPress's login, which opens under the browser's bar outside the app's scope. It signs in through `wp_signon()`; a site whose login another plugin extends keeps WordPress's (`site_pwa_app_login`).
- **The first screen after signing in offers the app lock** (#76). Signing in from the app, on its own screen or WordPress's, opens on the lock: Turn the lock on, or Not now, then Home or the screen the person was sent to. A phone that already has the lock, or an account that requires it, sees the lock as before.
- **The app's sign-in shows a plugin's refusal** (#78), such as a lockout or an identifier shared by two accounts, as its own text; a wrong username or password still reads one sentence. `site_pwa_login_username_label` names the identifiers the username field takes.
- **Screens a person must complete first** (#80). A screen's `required` callable says whether the person still has to complete it; while it does, every other app screen leads there, without the navigation, then on to where they were going. Any plugin can mark a screen this way. A required screen is a step: the navigation and More never list it (#82).
- **An app left in the background picks up a new release** (#84). Back after 30 minutes or more out of sight, it updates its worker and reloads once if the site serves a different release, never while a screen holds `SitePwa.busy( name, true )` or the lock screen is up. Contract: `docs/screens.md`.

### Fixed

- **The app's screens have a title on a block theme** (#3). WordPress prints `<title>` only for a theme declaring `title-tag`, which a block theme does only inside its own template; the frame now prints it itself.
- **A light accent stays readable** (#26). Where the accent is text or an icon on a light surface (the bar's current item, links, Back, the Info tone, focus outlines, the login's link, the site banner's outline), a darker shade of the same colour reaching 4.5:1 is used; where it is a background it stays exact. The Info tone's background is now a tint of the accent instead of a fixed blue.
- **A changed colour or icon reaches an installed app** (#28). The manifest is served with `Cache-Control: no-cache`, so a host page cache cannot keep the old one; an installed app on Android takes the new colour of its system bar and its icon when the browser next refreshes it, which Settings → Site PWA now says.
- **The settings screen no longer warns about a service worker that never reaches the app** (#30). The browser check lists only a worker on the app's own scope or on a narrower one covering the app's pages, so Free Form Certificate's `/terminal/` worker is left out.
- **The bell always answers a tap** (#32). With nothing pending it was a plain icon and Home drew no Pending section, so a tap did nothing; it now always leads to Pending, which says "Nothing pending." when empty.
- **Safari on an iPad gets the Share-at-the-top steps** (#36). The install page told it Share is at the bottom, which is only true on an iPhone.
- **Reloading the lock screen no longer unlocks the app** (#42). Pulling down to refresh recorded the hidden lock screen as a use, so the reloaded page skipped the lock; out of sight while locked now records nothing, and locking forgets the last use.
- **The phone's status and navigation bars turn dark with the app** (#46): in the dark theme, set on the site or on this device under More, they take the dark ground instead of the light theme's accent, and they return to it when the dark theme is turned off; when the theme follows the device, they follow it too.
- **The home band and Android's navigation bar turn dark too** (#54): in the dark theme the home band takes the dark surface instead of the light-blue dark accent, and a site whose scheme is dark hands the dark ground to the manifest, where Android reads the navigation bar's colour.
- **Other plugins' screens turn dark when the site follows a dark phone** (#58): with the scheme on "auto", the app marks `<html>` dark and adds the offered root classes before the first paint, and follows the phone while open, as it already did for the choice made under More.
- **Android's navigation bar follows the phone when the site does** (#60): with the scheme on "auto", the manifest sends no `theme_color`, so Chrome leaves the bar to the phone's theme instead of painting the light accent; light and dark schemes are unchanged.

### Changed

- **The app no longer reads Free Form Certificate by name** (#48). The look and the light or dark choice come only from sources other plugins offer through `site_pwa_identity_sources` and `site_pwa_scheme_sources`, and the classes added to `<html>` when the app turns dark from the new `site_pwa_dark_root_classes`; FFC offers all three itself, under the same `ffc` id.
- **Preferences moves to its own screen, and More stops repeating the site's pages** (#64): a Preferences row with an icon sits after the screens other plugins add, before News, and opens `/app/preferences/` with the appearance and the screen lock; the pages chosen in the settings stay on Home.
