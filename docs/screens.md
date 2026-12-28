# Registering screens with the app

Another plugin adds screens to the app through one action. It needs no check that Site PWA is installed: without it, the action never fires and nothing runs.

**How every extension point is shaped.** The app owns the structure (the sections, the groups, the slots), and a plugin only says where its piece goes and in what order, never how the screen is arranged. Three rules follow, and a new extension point keeps them:

- **A named place, not a hook per place.** An entry names the place it joins (`place`, `section`, `parent`) and its order (`position`). A place is never encoded in a hook's name, so a new place needs no new hook and no consumer learns a new name.
- **A place that is not there loses nothing.** An entry that names a missing place falls back to somewhere visible, as a `parent` that is not there leaves a block a section of its own. A place only one entry can hold says what happens when two ask for it, so no consumer silently overwrites another.
- **New keys are additive.** An older app ignores a key it does not know and draws what it can, so `$api` rises only for a change that breaks a consumer of the previous one.

The sign that a point lacks this shape is a heading drawn twice, or two plugins after the one place.

```php
add_action( 'site_pwa_register_screens', static function ( $screens, int $api ): void {
	$screens->add( 'presence', array(
		'label'      => __( 'Presence', 'my-plugin' ),
		'icon'       => 'check',
		'place'      => 'nav',
		'capability' => 'read',
		'position'   => 1,
		'render'     => array( My\Presence::class, 'render' ),
	) );

	$screens->add( 'calendar', array(
		'label' => __( 'Calendar', 'my-plugin' ),
		'icon'  => 'calendar',
		'url'   => '/calendar/',
	) );
}, 10, 2 );
```

`$api` is the contract's version, `1` today. It is raised only by a change that would break a consumer written for the previous one, so a consumer can refuse a version it does not know.

## Arguments

| Key | Required | Default | What it does |
| --- | --- | --- | --- |
| `label` | yes | | The name in the navigation, on the home screen and as the screen's heading. Pass it already translated. Markup is stripped. |
| `render` | one of the two | | A callable that prints or returns the screen's HTML. The app draws it at `/app/s/<id>/`, inside its frame and under the label as `<h1>`. |
| `url` | one of the two | | A page on this site, absolute or starting with `/`. The screen links there instead of having a page in the app. Another host is refused. |
| `icon` | no | `grid` | Any name in Free Form Certificate's icon registry (`Core\Icons`), which the app carries a copy of, so a consumer draws the same icon in its own screens and in the app. The names the app accepted before still work: `open`, `chevron`, `back`, `add`, `close`, `document` and `calendar` (which draws `event`). An unknown name draws `grid`. |
| `place` | no | `more` | `nav` puts the screen in the bottom navigation; `more` puts it in the More list. |
| `slot` | no | | `center` raises a `nav` screen in the middle of the bar, as the app's main action. Refused on a `more` screen. |
| `section` | no | `services` | More's group: `services` for what a person uses, `operator` for what they do for others. Anything else is refused. |
| `subtitle` | no | | A line under the name in More. Markup is stripped. |
| `badge` | no | | A short status beside the name in More: a string, or a callable that returns one when the screen is drawn (`"2 active · 1 offline"`). A screen in the bottom bar shows it too, over the corner of its icon, where a count or a word of a few letters fits and anything longer is cut; the callable runs on every app page then, so keep it cheap. Markup is stripped; a callable that throws or returns anything else shows nothing. |
| `capability` | no | `read` | Who sees the screen. The app checks it everywhere the screen appears: navigation, home, More and its own URL. |
| `position` | no | `10` | Order, lowest first; screens with the same position sort by label. |
| `required` | no | | A callable taking the `WP_User` and returning `true` while that person must complete the screen before using the app. `render` screens only, and never listed in the navigation or More. See "Requiring a screen". |
| `read_aloud` | no | `false` | `true` offers the Read aloud button in the screen's header, for a screen whose content is text to read, such as a notice. `render` screens only. The button shows only on a device whose person turned it on under More → Preferences → Reading, and only where the device has a voice in the site's language. See "Read aloud". |

The id is part of the URL: lowercase letters, digits and hyphens. `home`, `account`, `more`, `news`, `post`, `offline`, `manifest`, `sw` and `s` belong to the app.

`add()` returns `true`, or a `WP_Error` naming what is wrong. It also calls `_doing_it_wrong()`, so the mistake shows under `WP_DEBUG`. A refused screen is simply absent; the rest still register.

## Where screens go

The bottom navigation holds at most five items:
- Home;
- up to three `nav` screens, by position;
- More.

A `nav` screen that asks for the `center` slot is a candidate for the raised item in the middle of the bar; it takes one of the three and sits with Home and one screen on its left and one screen and More on its right. One screen holds the slot: the first candidate by position, and a second one stays an ordinary `nav` screen. The administrator has the last word (Settings → Site PWA → Design → Centre of the bar, #135): Automatic, the default, raises the first candidate, or Home when there is none (Home then moves from the first place to the middle); None raises nothing; Home raises Home; and a chosen `nav` screen is raised whether it asked or not. A chosen screen that is gone, or that a person may not open, gives way to Automatic for that person. So `slot` asks, it does not decide: a consumer must not assume its screen is the one raised.

More opens on the person: their initials, their name, a line from the `site_pwa_profile_line` filter and a link to their details. Then the `more` screens and the `nav` screens that did not fit, in two groups by `section` (an empty group is not drawn), with Preferences and then News at the end of Services; and Sign out. The site's pages are on Home only. Preferences (`/app/preferences/`, reserved) holds the appearance and the screen lock, then the sections other plugins add through `site_pwa_preference_sections`: by id (a slug), a `label` and a `render` callable that prints or returns the section's markup, shown under its own heading. A section without a label or a callable, or that draws nothing, is not shown; a plugin that only offers a section to some people returns nothing for the others.

```php
add_filter( 'site_pwa_preference_sections', static function ( array $sections, WP_User $user ): array {
	$sections['my-plugin-email'] = array(
		'label'    => __( 'By e-mail', 'my-plugin' ),
		'parent'   => 'notifications',   // Optional: the section this block joins.
		'position' => 20,                // Optional: order among the blocks of that section (10 by default).
		'render'   => static fn(): string => my_plugin_toggles( $user ),
	);
	return $sections;
}, 10, 2 );
```

**A block joins a section by naming it as its `parent`** (#131). The app owns one section, `notifications`: its first block is "On this device", the push panel, and a plugin's notification settings join it as blocks with headings of their own, ordered by `position`, so the screen has one "Notifications" and no duplicate. A `parent` may also name another plugin's section, which then draws the block under its own panel. A `parent` that is not there leaves the entry a section of its own, so nothing is lost, and an entry registered under the id `notifications` with no `parent`, as consumers did before the key existed, joins the app's section as a block. The keys are additive: `$api` stays 1, and an app older than them ignores both and draws every entry as its own section.

```php
add_filter( 'site_pwa_profile_line', static fn( string $line, WP_User $user ): string => 'RF ***.**1-0 · Teacher', 10, 2 );
```

The link to their details opens the app's own account screen, unless a plugin names one of its screens through `site_pwa_details_screen`; the app uses it only when that person may open it, and falls back to its own otherwise.

```php
add_filter( 'site_pwa_details_screen', static fn( string $id, WP_User $user ): string => 'profile', 10, 2 );
```

The line is plain text; markup is stripped. Preferences, reached from More, offers the appearance: Automatic (follow the phone), Dark or Light, kept on that device only, in the browser's storage; until the person picks one, the site's choice applies. Before the first paint the app puts `data-site-pwa-scheme` (`dark` or `light`) on `<html>`, and when dark adds the classes listed through `site_pwa_dark_root_classes` (see "Offering the app a look" below). Automatic, and the site's own "auto", keep following the phone while the app is open. A plugin with its own dark mode script should treat `data-site-pwa-scheme="light"` as off and `"dark"` as on, so a choice made in the app wins over its setting.

## Offering the app a look

A plugin with a design of its own can offer it to the app through three filters, and the app never reads another plugin by name. An administrator picks the source on the settings screen; the choice is stored by the source's id, so keep the id stable.

```php
add_filter( 'site_pwa_identity_sources', static function ( array $sources ): array {
	$sources['my-plugin'] = array(
		'label' => __( 'My Plugin: Design', 'my-plugin' ),
		'read'  => static fn(): ?array => array( 'accent' => '#1a5276', 'radius' => 14, 'control_radius' => 6 ),
	);
	return $sources;
} );

add_filter( 'site_pwa_scheme_sources', static function ( array $sources ): array {
	$sources['my-plugin'] = array(
		'label' => __( 'My Plugin: Dark mode', 'my-plugin' ),
		'read'  => static fn(): ?string => 'dark',
	);
	return $sources;
} );

add_filter( 'site_pwa_dark_root_classes', static fn( array $classes ): array => array_merge( $classes, array( 'my-plugin-dark' ) ) );
```

- **An identity source** returns `accent` (`#rrggbb`), `radius` (the cards' corner, px) and `control_radius` (buttons and fields, px), any of them optional, or `null` while its design is switched off, which means "use the app's own look". Every value is validated, and a corner is capped.
- **A scheme source** returns `light`, `dark` or `auto`, or `null` when it has nothing to say, which means `auto`. The default choice is the source registered as `ffc`, which Free Form Certificate offers; where no plugin offers it, the app follows the device.
- **A dark root class** is added to `<html>` whenever the app is dark (the choice on More, the site's scheme, or the phone under Automatic), before the first paint, and removed when it is light, so a plugin whose screens have their own dark palette turns them dark with the frame. Only plain class names pass.
- An id the app uses for its own choices (`own`, `auto`, `light`, `dark`) cannot be taken by a source.

## Feeding the home screen

The home screen shows what a person should see first, and it learns it from the plugins that know it, through one filter:

```php
add_filter( 'site_pwa_home', static function ( array $home, WP_User $user, int $api ): array {
	$home['banners'][] = array(
		'id'       => 'my-plugin:attendance:42',
		'text'     => __( 'Attendance confirmed at %s (18/11)', 'my-plugin' ),
		'emphasis' => 'Coordinators meeting',
		'tone'     => 'success',
	);
	$home['next'][] = array(
		'title'     => 'Pedagogical meeting',
		'starts_at' => 1764079200, // Unix UTC: when it starts.
		'meta'    => 'Paulo Freire Auditorium · Tue 25/11 · 14:00',
		'actions' => array(
			array( 'label' => __( 'Presence QR', 'my-plugin' ), 'screen' => 'presence', 'icon' => 'qr', 'primary' => true ),
			array( 'label' => __( 'Details', 'my-plugin' ), 'screen' => 'calendar' ),
		),
	);
	$home['pending'][] = array(
		'label' => __( 'Post-event form', 'my-plugin' ),
		'meta'  => __( 'Coordinators meeting · until 28/11', 'my-plugin' ),
		'url'   => '/forms/42/',
		'icon'  => 'document',
	);
	return $home;
}, 10, 3 );
```

`$api` is the contract's version, `1` today, as for screens. Append to the lists rather than replacing them, so other plugins' items stay. `next` is the same: append your card with `$home['next'][] = …` and the app shows **one** of the candidates, the one whose `starts_at` is the earliest still ahead (#134). A card without `starts_at`, or whose moment has passed, comes after every card that has one ahead, and the filter's order breaks ties. Setting `next` to one card, the shape before #134, still works as one candidate, and an append after it keeps it.

| Part | Keys | What the app does with it |
| --- | --- | --- |
| `banners` | `id`, `text`, `emphasis`, `tone` | A line on top that the person can dismiss. `text` places `emphasis` in bold with one `%s`; without exactly one, the emphasis is dropped. The `id` (letters, digits, `:`, `_`, `-`) is what the dismissal remembers, on that device only, so give each event its own. At most 3. |
| `next` | `title`, `meta`, `starts_at`, `actions` (`label`, `screen` or `url`, `icon`, `primary`) | The "Next commitment" card, one of the candidates. `starts_at` (a Unix UTC timestamp, an integer) only decides which candidate is shown; `meta` is what the person reads. Up to two actions; the one marked `primary` is the accent button. |
| `pending` | `label`, `meta`, `screen` or `url`, `icon`, `tone` | A row of the "Pending" list, which also lights the badge on the bell. At most 8. |

`tone` is `info`, `success` or `warning`; anything else is `info`, and a banner without one is `success`. Text loses its markup, and an `icon` must be one of the app's. An action or a pending item leads either to a registered screen, named by `screen` (its id), or to a page in `url`, which must be on this site (absolute, or starting with `/`); a screen the user may not open counts as no link. An item that fails those is left out rather than drawn half-way. Nothing here is cached by the app or its service worker.

## Links that stay in the app

A link to a page of the site leaves the app: the page is outside the app's scope, so the phone opens it in a browser tab, inside the theme. Pass the URL through `site_pwa_app_url` and a page the app can draw comes back as its app address (`/app/?p=ID`). Anything else comes back unchanged: another site, an admin address, an archive, a post the user may not read, and a page with a page template or a page-builder layout, which opens on the site (`site_pwa_opens_in_app`). Without Site PWA the filter is not hooked and returns the URL as given, so no check is needed.

```php
$url = apply_filters( 'site_pwa_app_url', get_permalink( $page_id ) );
```

Inside a post or page the app draws, its links to other such pages are converted the same way, so following one keeps the app's frame. Its back arrow returns to the app screen the person came from, or to Home when they arrived from outside the app. A link to another site goes the other way: on any app screen it opens in the phone's own browser, in a new tab, instead of a browser tab inside the app.

A post or page drawn in the app ends with Share, Copy link and Open on the site, all carrying its permalink. For a page whose address means nothing to someone else, such as one that reads a personal token from the fragment, return false from `site_pwa_post_actions` and the three are not drawn.

```php
add_filter( 'site_pwa_post_actions', static fn( bool $show, WP_Post $post ): bool => $show && $post->ID !== $my_page_id, 10, 2 );
```

A login reached from the app starts with "Keep me signed in on this device" ticked, and a ticked login from the app lasts 90 days instead of WordPress's 14; unticked, or from the site, WordPress's length stands. The session is WordPress's own cookie, so signing out or changing the password still ends it. A consumer changes the length with `site_pwa_session_days`:

```php
add_filter( 'site_pwa_session_days', static fn( int $days, int $user_id ): int => 30, 10, 2 );
```

The app signs people in on its own screen, `/app/login/`, inside the app's scope, so signing in never opens WordPress's login under the browser's bar. It signs in through `wp_signon()`, so the `authenticate` filters, `wp_login_failed` and `wp_login` run as on WordPress's login. A site whose login form another plugin extends (a hook on `login_form`, such as a captcha or a second factor, or the Two Factor plugin) keeps WordPress's login instead, because a field the app does not draw would refuse every attempt. `site_pwa_app_login` decides either way:

```php
add_filter( 'site_pwa_app_login', '__return_false' );
```

A wrong username or password reads one sentence that never says whether the account exists. A refusal from a plugin on `authenticate`, such as a lockout, is shown as its own message, as text. A plugin that lets people sign in with another identifier names it in the username field's label:

```php
add_filter( 'site_pwa_login_username_label', static fn( string $label ): string => __( 'Username, e-mail or employee number', 'my-plugin' ) );
```

"Forgot your password?" leads to the app's own request for a reset link, `/app/lost-password/`, with the same label. It asks through `retrieve_password()` and posts WordPress's `user_login` field, so `lostpassword_user_data`, `lostpassword_post`, `lostpassword_errors` and the e-mail filters run as on WordPress's form: a plugin that resolves another identifier there works here unchanged. A known and an unknown account read the same; a refusal from a plugin, or an e-mail the site could not send, is shown as its own message. The link arrives by e-mail and opens in the browser, so choosing the new password stays on WordPress's screen, whose confirmation then offers "Sign in to" the app. The screen follows the sign-in, and a site whose lost-password form another plugin extends (a hook on `lostpassword_form`) keeps WordPress's form. `site_pwa_app_lost_password` decides either way:

```php
add_filter( 'site_pwa_app_lost_password', '__return_false' );
```

## Requiring a screen

A screen a person must complete before anything else, such as their details, passes `required`: a callable that takes the `WP_User` and returns `true` while that person still has to complete it.

```php
$screens->add( 'complete-details', array(
    'label'    => __( 'Complete your details', 'my-plugin' ),
    'render'   => array( My\Details::class, 'render' ),
    'required' => static fn( WP_User $user ): bool => ! My\Details::complete( $user ),
) );
```

While it returns `true`, every other app screen leads to it, with `site_pwa_next` naming where the person was going; it is drawn without the bottom navigation, with a line asking to complete the step and Sign out. Once the person has completed it, reload the screen keeping its query (`location.reload()` after a save, or a redirect to the same address): the app sees it is no longer required and sends them on, to an app address only, Home by default. A required screen is a step, not a destination: the navigation and More never list it, and it opens at its own address (`/app/s/<id>/`), from a link of yours, as an ordinary screen once complete.

The first required screen by position comes first. A screen the person may not open never stops them, only a real `true` counts, and a callable that throws leaves the app open, so a broken check cannot lock everyone out. The app lock, offered right after signing in, still comes before it. `required` is refused on a `url` screen, which leaves the app.

## Requiring the app lock

The app locks with the phone's own screen lock (fingerprint, face or the phone's PIN) when it opens and when it comes back after ten seconds out of sight; it is optional, and More and Home invite the person to turn it on. The first screen after signing in from the app offers it before anything else, with Not now, and then shows the screen the person was going to, Home by default. A consumer makes it mandatory for an account with the `site_pwa_lock_required` filter: the app then shows nothing but the lock screen until it is turned on.

```php
add_filter( 'site_pwa_lock_required', static fn( bool $required, WP_User $user ): bool => $required || user_can( $user, 'my_operator_capability' ), 10, 2 );
```

The value arrives `true` for a session opened in the app when the administrator keeps app sessions past another plugin's forced sign-out (Settings → Site PWA → General → Other plugins, #138), because the lock is then what protects the phone; see [compatibility.md](compatibility.md). A consumer should keep a `true` it receives.

Only a real `true` counts. The lock lives on the phone, through a platform credential (a passkey) the phone keeps for the site; nothing about it is stored on the server, and unlocking works offline. It protects against someone holding an unlocked phone, not against someone who changes the app's code on the phone.

## Keeping a screen from reloading

An installed app can sit in the background for days with the code it opened with. When it comes back after at least 30 minutes out of sight, the app asks its service worker for an update and compares the release the site serves now with the one the page was built for; a different one reloads the page, once. A screen whose reload would hurt the person (a presence QR on display, a form half filled in) declares itself busy, and the app does not reload while anything is busy. The lock screen counts as busy on its own.

```js
// When the screen starts something that must not be interrupted:
window.SitePwa && window.SitePwa.busy( 'my-plugin-presence', true );
// When it is done:
window.SitePwa && window.SitePwa.busy( 'my-plugin-presence', false );
```

`SitePwa.busy( name, on )` takes a name of your own, so one screen releasing never frees another's hold, and `false` releases it; anything else holds it. It returns whether anything is busy now, and `SitePwa.isBusy()` asks the same. The hook is part of the device contract, printed in the head of every app screen, so it can be called from any script, at any time, whether or not the browser has a service worker; outside the app `window.SitePwa` is not defined, so guard the call as above. A reload that busy held back happens at the next return to the app once nothing is busy. The 30 minutes are fixed.

## Reaching the phone

The app offers plugins helpers on `window.SitePwa` that reach the phone (keeping the screen on, sharing and copying, and the ones listed in #218 as they land), so a plugin calls one function and the app handles each browser's differences, the permission, the fallback and the clean-up. Every helper shares one contract (#221):

```js
if ( window.SitePwa && window.SitePwa.supports( 'keepAwake' ) ) {
	// The app offers it and this browser can do it.
}
```

- `SitePwa.api` is the contract's version, `1` today. It rises only for a change that breaks a caller of the previous one; a new helper or a new code does not raise it.
- `SitePwa.supports( name )` says, before any call, whether the app offers that helper and this browser can do it. It asks for no permission and opens no device, so a screen can decide what to draw from it. An unknown name answers `false`.
- `SitePwa.errors` names the only codes a helper answers with: `UNSUPPORTED` (`'unsupported'`), `DENIED` (`'denied'`, the person or a policy refused a permission), `CANCELLED` (`'cancelled'`, the person closed it) and `FAILED` (`'failed'`, anything else).
- `SitePwa.installed()` answers at once whether the page runs as the installed app (opened from the home screen, `display-mode: standalone` or iOS's `navigator.standalone`) rather than in a browser tab, the same check the app's own scripts use (#227). Inside the frame a person can still reach a screen from a tab, so a screen that only makes sense installed asks this rather than guessing.
- A helper that waits on the browser returns a Promise that always resolves, never rejects and never throws: `{ ok: true, value }` or `{ ok: false, error }`, `error` one of those codes. A browser that lacks the feature answers `unsupported` without being asked.

The contract is printed in the head of every app page, before any other plugin's script, so a plugin needs no dependency on its handle and no wait for an event. Outside the app `window.SitePwa` is defined only on a page that asked for it ("Outside the app" below): guard with `window.SitePwa &&`, as above.

A **hold** is the contract's second shape: something a screen keeps on under a name of its own until it lets go, `busy()` and `keepAwake()` below. A hold answers at once whether anything holds it, never a Promise, because the browser can take the state back at any moment (a wake lock is dropped whenever the page hides) and the app is the one that asks for it again.

## Outside the app

A plugin's own page that the app does not draw (a check-in code on a projector, a terminal at the door, an admin screen) gets the same helpers with one action, fired before its footer scripts (#251):

```php
do_action( 'site_pwa_device' );
```

- Without Site PWA the action does nothing, so the page needs no check. With it, `device.js` and its stylesheet are enqueued and the markup the helpers read (the short notice, the camera dialog, the location explanation) is printed once, at `wp_print_footer_scripts` or `admin_print_footer_scripts`, before the scripts. A page that is its own document calls `wp_print_footer_scripts()`.
- It works whatever the app's access setting: the library is not the app. Inside the app the frame already has it, and the action adds nothing.
- The script loads in the footer. A page script that uses `window.SitePwa` at once names `site-pwa-device` as a dependency only when the version below is not 0 (a dependency on a handle nobody registered drops the script), or waits for `DOMContentLoaded`.
- `store()` keeps data for a signed-in account, as in the app. For a visitor it answers `unsupported`, and the page removes what an account left on that browser, as signing out does.

Two filters answer the rest on the server, without a function to call:

```php
$api  = (int) apply_filters( 'site_pwa_device_api', 0 );        // SitePwa.api, 0 without Site PWA.
$urls = (array) apply_filters( 'site_pwa_device_assets', array() ); // What the helpers load.
```

`site_pwa_device_api` lets a plugin refuse what depends on the helpers (an installable page that reads codes, say) while Site PWA is missing. `site_pwa_device_assets` lists the same-site addresses as the page requests them (the script and the stylesheet with their `?ver=`, and the QR decoder), so a page with its own worker keeps them for offline use; refresh that list when the worker updates.

## Keeping the screen on

A screen that is read or scanned from a distance (a presence code, a check-in QR, a terminal on a stand) asks the app to keep the phone's screen on while it shows, and lets go when it is done (#219):

```js
// While the code is on display:
window.SitePwa && window.SitePwa.keepAwake( 'my-plugin-presence', true );
// When it is closed:
window.SitePwa && window.SitePwa.keepAwake( 'my-plugin-presence', false );
```

`SitePwa.keepAwake( name, on )` works like `busy()`: the name is yours, so one screen letting go never ends another's hold, `false` releases it and anything else holds it, and it returns whether anything holds the screen on now. The app asks the browser for a screen wake lock while something holds it and the page is visible; the browser drops the lock whenever the page is hidden, so the app asks again each time it is shown. `SitePwa.isAwake()` says whether the browser granted it right now: it can refuse (battery saver, a policy), and a browser without the Wake Lock API never grants it, so the screen then keeps its own timeout and nothing throws. Release your name when the screen closes; a page that is left releases everything on its own.

## Sharing and copying

A screen that hands out a link or a text calls the app instead of the browser (#225):

```js
const result = await window.SitePwa.share( { title: 'Meeting', url: 'https://example.org/meeting/' } );
// { ok: true, value: { via: 'sheet' } } or { via: 'copy' }, or { ok: false, error }.

await window.SitePwa.copy( 'ABC-123' );
// { ok: true, value: null }, and the app shows "Copied." for a moment.
```

- `SitePwa.share( { title, text, url } )` opens the phone's share sheet where the browser has one and can share that data; otherwise it copies the link (or the text, without a link) and shows "Link copied." The answer says which in `value.via`. It needs a `url` or a `text`; a closed sheet answers `cancelled`. Only strings are passed on.
- `SitePwa.copy( text, { notice } )` uses the Clipboard API and, where the browser refuses or lacks it, a hidden selection, then shows the app's "Copied." notice; pass `{ notice: false }` to show your own. When nothing could copy, it answers the browser's code, and the caller shows the text to select by hand.
- `supports( 'share' )` and `supports( 'copy' )` say beforehand whether either can work here.

A share sheet takes the app out of sight on purpose, so the app lock must not ask again on the way back. The helper says so with a `site-pwa-leaving` event on `document`, which the lock listens to. A plugin that sends the person out of the app on purpose some other way (opening another app through a link it builds) dispatches the same event first:

```js
document.dispatchEvent( new CustomEvent( 'site-pwa-leaving' ) );
```

## Vibration

A screen that confirms something the person may not be looking at (a code read, a check-in accepted) can vibrate the phone through the app (#229):

```js
window.SitePwa && window.SitePwa.vibrate( [ 80, 40, 80 ] );
```

- `SitePwa.vibrate( pattern )` takes a number or a list of milliseconds (on, off, on…), at most 10 steps, each held to 5 seconds; anything else answers `failed`.
- Each person can turn vibration off on their phone under More → Preferences → Permissions; the helper then answers `denied` and does nothing, so a plugin never needs a switch of its own. The browser also answers `denied` before the person has touched the page.
- A phone without the Vibration API, an iPhone among them, answers `unsupported`; `supports( 'vibrate' )` says so beforehand. Never make vibration the only signal.
- A pattern still running when the app goes out of sight is stopped.

## Notifications from a screen

A screen open in the background (an operator's queue, a long task) can draw the person's attention with a notification shown by the page itself (#261). This is not push: it works only while the page is open, and it arrives at once.

```js
window.SitePwa && window.SitePwa.notify( {
	title: 'New ticket in your queue',     // Required; plain text, cut at 80 characters.
	body: 'A023 · Enrolment',              // Optional; plain text, cut at 240.
	tag: 'my-plugin-queue',                // Optional: a newer one with the same tag replaces it.
	url: '/app/s/my-screen/',              // Optional: on this site; another host is dropped.
} );
```

- The browser's permission is the person's consent. Only a call made inside a tap asks for it (#295), such as the one that opens a shift; a call made with no tap while the permission was never asked answers `denied` without asking, because a prompt nobody asked for makes the browser mute the whole site's prompts. Once granted, any call shows. `denied` comes back when the person or the browser refuses.
- Each person can turn notifications from screens off on their device under More → Preferences → Notifications → Notifications from screens. The helper then answers `denied` without asking, so a plugin never needs a switch of its own.
- The notification goes through the page's service worker where there is one, because Android shows no page notification, and a tap opens `url`. Without a worker, the page shows it itself, and a click focuses the window and goes to `url`.
- A browser without notifications answers `unsupported`, and `supports( 'notify' )` says so beforehand. Never make it the only signal: the screen still shows what changed.
- Like push, it can show on a locked screen, so say only where to look.

## Scanning a code

A screen that reads a QR code (a ticket, a certificate's verification link) asks the app for it (#231):

```js
const result = await window.SitePwa.scan( { hint: 'Point the camera at the ticket.' } );
if ( result.ok ) {
	// result.value.text is what the code holds; result.value.format is 'qr_code'.
}
```

- `SitePwa.scan( { formats, hint, facing } )` opens the app's own camera dialog, translated, and resolves `{ text, format }` with the first code it reads. `formats` defaults to `[ 'qr_code' ]`; `hint` replaces the sentence under the camera, as plain text; `facing` is `environment` (the rear camera, the default) or `user` (the front one, for a totem facing the public). A browser that opens another camera than the one asked, as tablets that do not say which way their cameras face do, is corrected: the camera whose name says the side is opened instead, then the exact side is asked for, and the first camera stays only when nothing tells them apart. `switchable: true` shows a button in the dialog, only where the device has two cameras or more, that turns to the next camera for that scan alone; it is off by default, and the next scan opens the side asked again.
- It reads with the browser's `BarcodeDetector` where there is one. Elsewhere, an iPhone among them, the app loads its own decoder once, on the first scan (jsQR, shipped with the plugin, nothing fetched from another site), which reads QR codes only: another format answers `unsupported` there.
- The person closing the dialog, pressing Escape or leaving the app answers `cancelled`; a refused camera answers `denied`; no camera answers `unsupported`; a scan asked while one is open answers `failed`. `supports( 'scan' )` says beforehand whether a camera can be asked for.
- The camera stops on every exit, the screen stays on and the app does not reload onto a new release while the dialog is open, and a read vibrates the phone briefly, unless the person turned Vibration off.
- `text` comes from whatever was in front of the camera: treat it as untrusted input, and check it is the kind of code you expect before acting on it.

A screen that draws its own camera, and reads one code after another without a dialog (a terminal at the door), takes the decoder alone (#251):

```js
const result = await window.SitePwa.qrReader();
if ( result.ok ) {
	const found = await result.value.detect( video ); // A video, an image or a canvas.
	// found is { text, format }, or null when the frame holds no code.
}
```

- `SitePwa.qrReader( { formats } )` answers `{ detect }`: the browser's `BarcodeDetector` where there is one, otherwise the plugin's decoder, loaded once, which reads QR codes only (another format answers `unsupported`). A decoder that cannot load answers `failed`, and the next call tries again.
- The camera, the permission and the loop are the screen's: `qrReader()` opens nothing. `supports( 'qrReader' )` says beforehand whether either reader is there.

## Location

A screen that needs to know where the person is (a check-in inside a school's area, the nearest place) asks the app (#233):

```js
const result = await window.SitePwa.locate( { reason: 'To check you in at the school.' } );
if ( result.ok ) {
	// result.value: { latitude, longitude, accuracy (metres), at (milliseconds since the epoch) }.
}
```

- While the browser has yet to ask, the app first shows its own explanation with `reason` (plain text; the app has a default), Continue and Not now; the browser's question comes only after Continue. Not now, Escape or leaving the app answers `cancelled` and the browser never asks. Once the person allowed it, there is no explanation; once the site is blocked, the browser is not asked again.
- `accuracy: 'high'` asks for the GPS; `timeout` (default 15 seconds, at most 60) and `maxAge` (a cached position up to 60 seconds old by default) are in milliseconds.
- A blocked site or a refusal answers `denied`; so does Location turned off under More → Preferences → Permissions, without asking anything, so a plugin never needs a switch of its own. No position in time answers `failed`; a call while one is open, `failed`. `supports( 'locate' )` says beforehand whether the browser has geolocation.
- The app says why in its own notice (blocked for the site, off in Preferences, not found), the same words on every screen; pass `notice: false` to say it yourself.
- The app sends the position nowhere. What the screen does with it is the screen's, and so is the privacy notice for it.

## Motion and tilt

A screen that reacts to the phone moving (a shake to refresh, a level, turning to change the view) asks the app (#235). On an iPhone, call it from a tap: the browser only asks there.

```js
button.addEventListener( 'click', async () => {
	const result = await window.SitePwa.motion( ( r ) => {
		// r: { x, y, z, at } in m/s², gravity included.
	} );
	if ( result.ok ) {
		later( () => result.value.stop() );
	}
} );
```

- `SitePwa.motion( listener, { orientation, every } )` hands each reading to `listener`: motion `{ x, y, z, at }` (acceleration with gravity, m/s²), or with `orientation: true` the tilt `{ alpha, beta, gamma, absolute, at }` in degrees. A value the device does not give is `null`. At most one reading every `every` milliseconds (default 100, at least 16).
- On an iPhone the app asks once for every plugin: calls made while the question is open share it, and a yes holds for the page. A refusal, or a call made outside a tap, answers `denied`, and the next call asks again.
- The result's value is `{ stop }`; every listener also goes when the page is left (`pagehide`).
- Each person can turn the sensors off under More → Preferences → Permissions → Motion sensors; the helper then answers `denied` without asking. `supports( 'motion' )` says whether the browser has motion events; a computer may have them and never send a reading.
- An error thrown by `listener` stays inside it and does not stop the readings.

## Sound level

A screen that reacts to how loud it is around the phone (a noise meter for a classroom, a "speak now" hint) asks the app (#237):

```js
const result = await window.SitePwa.audioLevel( ( r ) => {
	// r: { level: 0…1 (RMS), db: dBFS (-Infinity…0), at }.
}, { onStop: ( reason ) => {} } );
// Later: result.ok && result.value.stop();
```

- The app reads the level and nothing else: the microphone feeds an analyser that reaches no output, and no sound is recorded, kept or sent. Echo cancellation, noise suppression and automatic gain are off, so the level is the room's.
- One level every `every` milliseconds (default 100, at least 50).
- The microphone stops on `stop()`, when the app goes out of sight or the page is left, and when the browser ends the track; `onStop( reason )` receives `stopped`, `hidden` or `ended`. A screen that wants it back asks again once it is shown.
- One screen listens at a time: a second call answers `failed` until the first stops. A refused microphone answers `denied`, a missing one `unsupported`.
- Each person can turn it off under More → Preferences → Permissions → Microphone level; the helper then answers `denied` without asking. `supports( 'audioLevel' )` says beforehand whether the browser has a microphone API and Web Audio.

## Speaking aloud

A screen that announces something to a room (a ticket called at a desk, a check-in confirmed at a door) says it through the app (#259):

```js
const said = await window.SitePwa.speak( 'Ticket A023, desk 2', { interrupt: true } );
if ( ! said.ok && 'denied' === said.error ) {
	// No tap on this page yet: show "Tap to start", and speak again inside the tap.
}
```

- `SitePwa.speak( text, options )` says the text in a voice of the page's language and resolves when it has been said, with `{ name, lang }` of the voice. `lang` asks for another language, `rate` takes 0.5 to 2, `volume` 0 to 1, and `interrupt: true` cuts off what was being said; otherwise a speech waits its turn.
- The voice is one of the same region first, then any voice of the language; within them a voice on the device before one served over the network, and the device's default first. A device with none answers `unsupported`, and `SitePwa.voice( lang )` says beforehand which voice would speak (`{ name, lang, local }`), so a page can report a device that will not be heard. Never make speech the only signal.
- A speech that should start at once and stays silent for four seconds is given one more try, and then answers `failed` (#348): the browser's queue can stick, Chrome's on Windows especially, and the app resets it rather than leave a call unsaid. Report `failed` where someone can see it; it is the only sign a device went quiet.
- A browser speaks only after the page has had a tap. Before one, the helper answers `denied` without asking it; a call made inside the tap then speaks at once, which unlocks the page for the rest of its life. A screen on a kiosk shows its own "tap to start" for this.
- A speech cut short (another with `interrupt`, the page hidden or left) answers `cancelled`. Leaving the page or hiding it stops whatever is being said.
- There is no Preferences switch: the helper announces what a screen chose to say aloud, and Read aloud (below) is the person's own switch for reading a screen to them.

## Picking a file

A screen that takes a file (a photo of a document, a PDF) asks the app, from a tap (#239):

```js
button.addEventListener( 'click', async () => {
	const result = await window.SitePwa.pickFile( { accept: 'image/*,.pdf', maxBytes: 5 * 1024 * 1024 } );
	if ( result.ok ) {
		// result.value.files: the browser's File objects; send them where the screen decides.
	}
} );
```

- The app uploads nothing. The value is `{ files }`, the `File` objects the person chose; reading, resizing and sending them are the screen's.
- `accept` is what the input takes (a string or a list: `.pdf`, `application/pdf`, `image/*`), and the app checks it again, because a phone's picker often lets the person choose any file. `maxBytes` is the largest file. Either refused answers `failed` with the app's notice ("This kind of file is not accepted here." / "This file is too large. The limit is 5 MB."); pass `notice: false` to say it yourself.
- `multiple: true` takes several files, all checked. `capture: 'environment'` or `'user'` opens the camera straight away where the phone offers it.
- Closing the picker answers `cancelled`: by the browser's `cancel` event, or, where there is none, when the page gets the focus back with nothing chosen a second later. A second call while a picker is open answers `failed`.
- Opening the picker takes the app out of sight on purpose, so it dispatches `site-pwa-leaving` and the screen lock does not ask again on the way back.

## Keeping data on the phone

A screen that remembers something between visits (a draft, the last tab, a list it fetched) asks the app for a place of its own (#241):

```js
const store = window.SitePwa && window.SitePwa.store( 'ffc' );
if ( store ) {
	store.set( 'draft', { title: field.value } );
	field.value = store.get( 'draft', {} ).title || '';
}
```

- The namespace is your plugin's slug: lowercase letters, digits, `-` and `_`, at most 40 characters. A store sees only its own keys; `keys()` lists them and `clear()` removes them.
- It is the signed-in account's. The app keeps every key under a hash of the account and removes, on each load, whatever another account left, so the next person on a shared phone never reads it; a signed-out page gets `null` and clears everything, and so does a tap on Sign out, before the page leaves.
- Synchronous, and it never throws. `get( key, fallback )` answers the fallback for a key that is missing or unreadable; `set( key, value )` takes anything JSON can write and answers `false` for anything else, for a value longer than 64 KB of JSON, or when the phone's storage is full; `remove( key )` answers whether it could.
- `store()` answers `null` for a bad namespace, without an account, or where the browser refuses the storage (`supports( 'store' )` says so beforehand). A screen works without it.
- Keep only what the screen can lose: the browser may clear it at any time. Never a password, a token or a nonce, and nothing the server needs to be true.

## Holding the display

A screen meant to stay up on its own (a check-in code projected on a wall, a screen left on a stand) asks the app to hand it the display, from a tap (#243):

```js
button.addEventListener( 'click', async () => {
	const result = await window.SitePwa.kiosk( { orientation: 'landscape', onExit: () => showControls() } );
	if ( result.ok ) {
		// result.value: { fullscreen, orientation, exit }.
	}
} );
```

- The document goes fullscreen where the browser offers it. Where it does not (an iPhone), the installed app's own window is enough and `fullscreen` is `false`; a browser tab with neither answers `unsupported`, and a refused fullscreen in a tab answers `denied`.
- `orientation: 'landscape'` or `'portrait'` locks the screen where the browser lets it (Android, in fullscreen); `orientation` in the value says whether it held, and a refusal does not fail the call.
- The screen stays lit through the app's own wake hook, under the name `site-pwa-kiosk`, and `<html>` carries `site-pwa-kiosk`, which hides the app's header and bottom navigation.
- It ends once: on `exit()`, or when the person leaves fullscreen (Back, a swipe). The frame comes back, the orientation is unlocked, the screen may sleep again and `onExit` is called.
- One kiosk at a time; a second call answers `failed`. It works on a page outside the app too ("Outside the app"), where there is no header or navigation to hide.

## Receiving what other apps share

The installed app appears in the phone's share sheet once a plugin names the screen that receives what is shared (#247):

```php
add_filter( 'site_pwa_share_target', static fn(): string => 'my-screen' );
```

```php
// In the screen's render callback.
$shared = array_map(
	static fn( string $key ): string => isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_GET[ $key ] ) ) : '',
	array( 'title' => 'title', 'text' => 'text', 'url' => 'url' )
);
```

- The id is a screen you registered with a `render` callback; a URL screen, an unknown id or anything that is not a string adds nothing to the manifest.
- The phone opens `/app/s/<id>/` with `title`, `text` and `url` in the query string (`GET`): text and links only, never files, so nothing shared waits in the worker. Many apps put the link inside `text` and leave `url` empty, so look in both.
- Read them as you read any request: sanitize, check, and act only on a tap the person makes on your screen, never on arrival.
- The screen is gated like any other. A signed-out person goes through the sign-in and comes back with what was shared (each value cut at 2000 characters); a person who may not open the screen gets the app's "not available" page.
- One screen receives: the manifest has one action, so the filter's last answer wins. The phone reads the manifest when the app is installed or refreshed, so a change shows there later.

## Opening links and files

The installed app can open a kind of link, or a kind of file, in one of your screens (#249):

```php
add_filter( 'site_pwa_protocol_handlers', static fn( array $handlers ): array => $handlers + array( 'web+myplugin' => 'my-screen' ) );
add_filter( 'site_pwa_file_handlers', static fn( array $handlers ): array => $handlers + array( 'my-import' => array( 'text/csv' => array( '.csv' ) ) ) );
```

```js
// On the screen named in site_pwa_file_handlers, once on load.
SitePwa.openedFiles().then( ( result ) => {
	if ( result.ok && result.value.files.length ) {
		// result.value.files are the browser's File objects; nothing was uploaded.
	}
} );
```

- **Links.** The key is the protocol: `web+` followed by lowercase letters, or a scheme the HTML standard lets a site handle (`mailto`, `tel`, `sms`, `geo`, `webcal`…). A link such as `web+myplugin:abc` opens `/app/s/<id>/?link=web%2Bmyplugin%3Aabc`; read `$_GET['link']` as you read any request. A signed-out person goes through the sign-in and comes back with the link (cut at 2000 characters).
- **Files.** The value is a MIME type with its extensions; a type with no valid extension is dropped. The system lists the app among those that open such a file, mostly on a computer with the app installed, and the screen opens at `/app/s/<id>/`. `SitePwa.openedFiles()` answers `unsupported` where the browser has no launch queue, and no files when the page was opened another way.
- **An open window is reused** (#310). The manifest's `launch_handler` is `navigate-existing`, so on a computer a launch (a shortcut, a link, a shared item, a file) navigates the app's open window to the screen rather than opening another. The page that loads reads its own launch, so `openedFiles()` and the `?link=` and share parameters work the same either way.
- The id is a screen you registered with a `render` callback; anything else adds nothing. Merge with what the filter already holds, as above, so two plugins can each handle their own. The phone reads the manifest when the app is installed or refreshed, so a change shows there later.

## Read aloud

A screen whose content is text to read, such as a notice, passes `'read_aloud' => true`. The app then prints a Read aloud button in the screen's header, as it does on a post or page. The button shows only on a device whose person turned it on under More → Preferences → Reading (it is off by default), and only where the browser has a voice in the site's language, or another voice of the same language. It uses the browser's own speech (`speechSynthesis`), so nothing is sent anywhere.

It reads the headings, paragraphs, list items and quotes of `<main>`, one at a time, marking the one being read with `site-pwa-reading`. It skips navigation, buttons, forms, labels, captions and anything `hidden` or `aria-hidden="true"`, so mark what should not be read that way. The key is new and additive: a consumer written for `$api` 1 keeps working without it.

## Text size

Each person chooses a text size on their own phone, from 100 % to 150 %, which the app applies as the `font-size` of `<html>`. A screen grows with it when its sizes are written in `rem`, or as `max(px, rem)`, which never shrinks below the pixels on a site whose root is smaller.

## High contrast

Each person chooses a contrast on their own phone (#160): Automatic, which follows the phone's own setting (`prefers-contrast: more`), High or Normal. High redefines the app's colour tokens over the scheme the person already has, black on white in light and white on black in dark, every pair at 7:1 at least, with 2 px borders and a 3 px focus ring. A screen that draws with the app's `--site-pwa-*` tokens follows with nothing to do.

A plugin whose screens have their own high-contrast palette names the class that switches it on, and the app adds it to `<html>` before the first paint whenever High is on, beside its own `site-pwa-contrast-high`, the same shape as the dark root classes. Only plain class names pass:

```php
add_filter( 'site_pwa_contrast_root_classes', static fn( array $classes ): array => array_merge( $classes, array( 'my-plugin-high-contrast' ) ) );
```

The filter is new and additive: a consumer written for `$api` 1 keeps working without it.

## Drawing a screen

The app offers a set of components for the screens a plugin draws inside it (#286), so that every screen reads as one app and no consumer repeats the same CSS. They live in the app's stylesheet and are drawn with the `--site-pwa-*` tokens only, so light, dark and high contrast follow with nothing to do. Use them for anything generic; what only one screen needs stays in the plugin's own sheet. Something a screen fills with the accent takes `--site-pwa-accent-edge` as its edge, as the app's buttons and the highlight card do: the site's accent, darkened where needed to stand out at 3:1 from the light grounds, so a light accent still shows where it ends. The classes are new and additive: a consumer written for `$api` 1 keeps working without them, and a site running an older version of this plugin draws the markup unstyled, so a consumer that relies on them says which version it needs. Hide one with the `hidden` attribute, a row a search filtered out or a group left empty: each component that sets its own display yields to it (#292).

**Section label**: a short uppercase heading over a group of cards.

```html
<h2 class="site-pwa-label">December 2026</h2>
```

**Empty state**: what a screen shows when it has nothing to list, with the one action that fills it.

```html
<div class="site-pwa-empty">
	<span class="site-pwa-empty-icon" aria-hidden="true"><!-- an icon --></span>
	<h2>Nothing booked</h2>
	<p>Your bookings show here once you book a time.</p>
	<a class="site-pwa-button" href="…">Book a time</a>
</div>
```

**Tabs**: two to four views of one screen, each with an optional count. Mark the current one with `aria-selected="true"` (buttons in a `role="tablist"`) or `aria-current="page"` (links).

```html
<div class="site-pwa-tabs" role="tablist">
	<button type="button" role="tab" aria-selected="true">My bookings</button>
	<button type="button" role="tab" aria-selected="false">Book <span class="site-pwa-count">3</span></button>
</div>
```

**Date block**: a day over a short month. `site-pwa-datebox-muted` draws a date that has passed.

```html
<span class="site-pwa-datebox"><span class="site-pwa-datebox-day">18</span><span class="site-pwa-datebox-month">Dec</span></span>
```

**Status**: a short label of a record's state. The plain class is neutral; `site-pwa-status-positive`, `site-pwa-status-accent` and `site-pwa-status-warning` give it a tone. A status must say its state in words: the colour only repeats it.

```html
<span class="site-pwa-status site-pwa-status-positive">Confirmed</span>
```

**Rows**: a list of cards, each with a leading tile or date block, a title, a line and a trailing item (a status, or an arrow when the row is a link). `site-pwa-row-tile-muted` and `site-pwa-row-done` draw a row that is over.

```html
<ul class="site-pwa-rows">
	<li>
		<a class="site-pwa-row" href="…">
			<span class="site-pwa-datebox">…</span>
			<span class="site-pwa-row-body">
				<span class="site-pwa-row-title">Teachers' meeting</span>
				<span class="site-pwa-row-line">09:00 · Room 4</span>
			</span>
			<span class="site-pwa-status site-pwa-status-positive">Confirmed</span>
		</a>
	</li>
</ul>
```

A row whose leading item is an icon puts it in `<span class="site-pwa-row-tile">`.

**Highlight**: one card in the accent colour for the thing the person most needs, such as the next booking. A date block, a status and `site-pwa-button` / `site-pwa-button-neutral` inside it take the card's colours. Use one per screen at most.

```html
<section class="site-pwa-hero">
	<div class="site-pwa-hero-head"><span>Next booking</span><span class="site-pwa-status">Tomorrow</span></div>
	<!-- a date block and the details -->
	<div class="site-pwa-actions"><a class="site-pwa-button" href="…">Add to calendar</a><a class="site-pwa-button site-pwa-button-neutral" href="…">Details</a></div>
</section>
```

**Collapsible**: a group the person opens on demand, such as what is already over, on `<details>`, so it works without a script.

```html
<details class="site-pwa-disclosure">
	<summary><span>Already held</span><span class="site-pwa-count">4</span></summary>
	<ul class="site-pwa-rows">…</ul>
</details>
```

**Numbers**: a row of tiles, each a value over its label.

```html
<div class="site-pwa-stats">
	<div class="site-pwa-stat"><span class="site-pwa-stat-value">12</span><span class="site-pwa-stat-label">Issued</span></div>
</div>
```

**Search**: a field with a leading icon. The label stays for assistive technology.

```html
<label class="site-pwa-search"><!-- a search icon --><input type="search" aria-label="Search certificates" placeholder="Search certificates"></label>
```

## The app's icon: shortcuts and a count

**Shortcuts** (#141). A long press on the installed app's icon offers the registered `nav` screens anyone signed in may open, by `position`, then News, four at most. One manifest serves every visitor and the browser fetches it without the person's cookies, so a screen whose `capability` is not `read`, or one a person must complete first, is never a shortcut; Home is not one either, because the icon opens it. There is nothing to register: a `nav` screen is a shortcut when it fits. Each shortcut shows the screen's `icon` on the app's accent (#311), a 96 px picture the site draws once in the background; until then, or on a site without GD, it shows the app's icon.

**A count on the icon** (#141). Hook `site_pwa_badge` and put your count under your own key; the app shows the sum, 999 at most, and clears the icon at zero:

```php
add_filter( 'site_pwa_badge', static function ( array $counts, WP_User $user, int $api ): array {
	$counts['my-plugin'] = my_plugin_pending_count( $user->ID );
	return $counts;
}, 10, 3 );
```

The app asks (`GET site-pwa/v1/badge`) when the installed app opens and each time it comes back into sight, so keep the count to one cheap query. A count that is not a whole number of zero or more is left out. While the app is closed, a push can carry the new count: add `'badge' => <total>` to the message given to `site_pwa_push`, the sum the person should see now. A browser without the Badging API shows nothing and loses nothing. `$api` is `1`, as for screens.

## Sending notifications

An administrator turns push notifications on under Settings → Site PWA, and each person turns them on per device under More → Preferences. A consumer sends through an action, so it needs no check that the app is installed or that push is on: without either, the action does nothing.

The app sends one kind itself, `site_pwa_news`: a new post in the categories chosen under Notifications (#140). A consumer should not announce the site's posts again.

```php
do_action(
	'site_pwa_push',
	$user_ids,                                       // An id or a list of ids.
	array(
		'title' => __( 'New recruitment call', 'my-plugin' ),
		'body'  => __( 'Open the app to answer it.', 'my-plugin' ),
		'url'   => home_url( '/app/s/my-screen/' ),  // On this site; the app's home otherwise.
		'tag'   => 'my-plugin-call',                 // Optional: a newer one with the same tag replaces it.
		'image' => $picture_url,                     // Optional: a picture on this site, shown large on Android.
		'actions' => array(                          // Optional: up to two buttons, each opening a place on this site.
			array( 'title' => __( 'Answer', 'my-plugin' ), 'url' => home_url( '/app/s/my-screen/?answer=1' ) ),
		),
		'urgent'  => true,                           // Optional: sent at the end of this request, not through WP-Cron (see below).
		'ttl'     => 10 * MINUTE_IN_SECONDS,         // Optional: how long it is worth sending; past it, it is dropped (see below).
	),
	'my_calls'                                       // The kind, declared below.
);
```

Declare the kinds you send, so each person can switch each off on Preferences:

```php
add_filter( 'site_pwa_push_types', static function ( array $types ): array {
	$types['my_calls'] = array(
		'label'       => __( 'Recruitment calls', 'my-plugin' ),
		'description' => __( 'When you are called.', 'my-plugin' ),
		'default'     => true,
	);
	return $types;
} );
```

- **A notification shows on a locked screen.** Say only where to look: no name, document number or detail. The title is cut at 80 characters and the body at 240, both as plain text.
- **A picture is shown on a locked screen too** (#153). `image` must be on this site, absolute or starting with `/`; another host is dropped by the site and again by the worker, so a notification never loads anything from elsewhere. Send a public picture, never one of a person or a document. A browser that cannot show pictures ignores it.
- **Up to two buttons** (#245). Each `actions` entry is a plain `title` (cut at 40 characters) and a `url` on this site; an entry without both is dropped, a third is ignored, and the message goes either way. A tap on a button opens its URL, anywhere else on the notification the message's own `url`, and both count as an opening. A browser that shows no buttons (iOS) shows the message alone, so a button is a second door, never the only way to act; the account's notification list keeps the message's `url` only. A button opens a screen: the action happens there, where the person sees what they confirm.
- **Sending goes through WP-Cron,** so the call returns at once. An account receives it while the app is there for it (testers mode included) and while it wants that kind; a kind nobody declared is always sent.
- **`urgent` skips the queue for a moment that is over in minutes** (#263), such as a person called to a desk. A message with `'urgent' => true` for at most five accounts (`Dispatch::URGENT_MAX`) is sent on `shutdown` of the same request, after the response is finished where the server allows it (PHP-FPM, LiteSpeed; elsewhere the request waits on the push services), and with the `high` urgency a phone saving battery delivers at once. For more accounts the mark is dropped and the message is queued as usual, so a broadcast never holds a request. Only `true` counts. A Site PWA that predates it ignores the key and queues the message.
- **Quiet hours hold messages at night, and `ttl` says when one stops mattering** (#296). With the `quiet_hours` setting on (the default, 22:00 to 07:00 in the site's time zone), a message queued inside the window is scheduled for its end instead of now. An `urgent` one still goes at once, but only the first of the night for each account (`Quiet::takeUrgent()`); the rest lose the mark and wait. `ttl`, a whole number of seconds up to `Dispatch::TTL_MAX`, is how long the message is worth sending: one still waiting when it passes is dropped, kept nowhere, and the push service receives the time left as its `TTL` header, so a phone that was off does not show it late either. Without `ttl` a message waits however long the window lasts and the push service keeps it a day. A Site PWA that predates it ignores the key.
- **Safari shows a message even when the worker sleeps** (#309). Each push also carries the declarative shape (`web_push` 8030 and a `notification` with `navigate`), which Safari 18.4 and later shows by itself when iOS has evicted the worker. It is `mutable`, so wherever the worker runs it still builds the notification, with the buttons, the count and the tap counted. Nothing changes for a consumer: the same keys go in, and a message too long for both shapes in one push goes in the worker's alone.
- **Emails are yours to keep sending.** A person who never turns notifications on still has to hear from you.
- **A device that is gone is forgotten.** When a push service answers that a subscription no longer exists (the app was removed, or the permission revoked), the site deletes it.

### To a visitor without an account

`site_pwa_push` reaches accounts. For a visitor with none, such as a person following a ticket, the consumer keeps the subscription itself and sends to it (#375). Site PWA stores nothing for this channel.

Where the page enqueues its scripts (its own document too, as with `site_pwa_device`), ask for the subscribing script, and offer push only if it came:

```php
do_action( 'site_pwa_push_subscriber' );                 // Does nothing without Site PWA or with the channel closed.
$offer = wp_script_is( 'site-pwa-push-to' );             // Enqueued only while the channel is open.
```

Then subscribe on a tap; browsers ask for permission only then:

```js
const subscription = await window.SitePwa.push.subscribe(); // {endpoint, p256dh, auth}, or null.
```

Post it to your own route, keep it with your record, and send:

```php
do_action(
	'site_pwa_push_to',
	$subscription,                                   // As subscribe() resolved it.
	array(
		'title'  => __( 'Your ticket is called', 'my-plugin' ),
		'url'    => home_url( '/follow/' ),
		'urgent' => true,
		'ttl'    => 10 * MINUTE_IN_SECONDS,
	)
);

add_action( 'site_pwa_push_gone', static function ( string $endpoint ): void {
	// The push service no longer knows it: delete it from your records.
} );
```

- **Open when push is on and the app is open to everyone.** A site still testing the app with some accounts sends nothing to the public, and the script is not enqueued, which is how a page knows not to offer it.
- **Sent at the end of the request, never queued** (`Direct::flush()`), so no copy of the subscription waits in WP-Cron. One request sends at most `Direct::PER_REQUEST` (20); more are dropped.
- **The same message, without what belongs to an account.** Title, body, `url`, `tag`, `image`, `actions`, `urgent` (the `high` urgency) and `ttl` work as above; `badge` is left out, and quiet hours, kinds, the inbox and the figures do not apply: the person asked for this minutes ago.
- **The subscription is untrusted.** It is taken only on HTTPS, on a known push host (`Sender::allowed()`), with keys of the right length. Who may register one, and how often, is the consumer's to decide.
- **Retention is the consumer's.** Delete the subscription with the record it belongs to; it identifies a browser.
- **iOS delivers Web Push only to a site added to the Home Screen** (16.4 or later); elsewhere `subscribe()` resolves to null there. The worker is the app's, at the site's root, and answers only the app's addresses, so subscribing from another page changes nothing else on the site.

## Segments for App notice

Tools → App notice sends a notice by hand to everyone with the app, a role or the testers. A plugin that keeps its own groups of people (Free Form Certificate's audiences, for one) can offer them there, and the notice then reaches the people in "Send to" **and** in any group chosen (#172). The app never reads your data: you answer with user ids.

```php
add_filter( 'site_pwa_notice_segments', static function ( array $sources ): array {
	$sources['my_groups'] = array(                       // [a-z0-9_], at most 64.
		'label'   => __( 'My plugin: groups', 'my-plugin' ),
		'options' => array(                              // id => label, in the order to show.
			'12' => __( 'Teachers', 'my-plugin' ),
			'18' => __( 'Teachers › Primary', 'my-plugin' ),
		),
		'users'   => static function ( array $ids ): array {
			return My_Groups::members_of_any( $ids );    // User ids in ANY of them.
		},
		'details' => array(                              // Optional, id => what the picker draws.
			'12' => array( 'color' => '#d97706', 'count' => 23 ),
			'18' => array( 'name' => __( 'Primary', 'my-plugin' ), 'color' => '#2563eb', 'count' => 6, 'parent' => '12' ),
		),
	);
	return $sources;
} );
```

- **The screen draws each source as a two-column picker** (Available, with a filter, and Selected), as Free Form Certificate's campaigns pick audiences (#174). `details` is optional and each key in it too: `name` is the shorter name the picker draws under the parent (the option's label stays the one the record keeps), `color` (`#rrggbb`) draws a dot, `count` (people in the group, a whole number) follows the name, and `parent` (another option id of the same source) indents the group under it and moves it with its parent. A malformed detail is dropped on its own, and a parent chain that loops stands alone. Without JavaScript the groups are checkboxes.
- **Chosen groups add up; "Send to" narrows them.** A person in two chosen groups is counted once, and only people who use the app are counted.
- **Resolve a parent group yourself.** If choosing a group should include its subgroups, return their members too: the app only sees the ids you list.
- **Asked only when needed:** while the screen draws, while it counts and when a notice goes out. A scheduled notice resolves its groups when it is sent, not when it was written.
- **A source that is missing or fails adds nobody,** so a notice never reaches more people than were chosen. A malformed source is left out.
- **The record keeps the group names as they were**, with the count, and never who received the notice.
- **Additive:** a new optional key may join a source later; `$api` does not change for this filter.

## What the app does and does not do

- **It checks the capability.** A user without it sees the screen nowhere. Its URL answers with the same "not available" page as an unknown id, so the app never confirms the screen exists.
- **It requires a signed-in user,** as every app screen does. A signed-out visitor goes to the app's sign-in, or WordPress's login where the app keeps it, and comes back to the screen.
- **It does not escape your markup.** What `render` produces is drawn as you wrote it, like a shortcode's output, so escaping is your job.
- **It never caches a screen.** Screens answer with `Cache-Control: private, no-store`, and the service worker does not store them.
- **It knows nothing about your plugin.** Everything it draws comes from the arguments above.
