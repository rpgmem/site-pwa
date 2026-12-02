# CLAUDE.md

Project conventions for Claude (Anthropic CLI / agent sessions) working on this repository. Sessions inherit nothing across cold starts, so the durable rules live here. The workflow mirrors `rpgmem/ffcertificate`, `rpgmem/institutional-email`, `rpgmem/email-signature-generator` and `rpgmem/total-mail-queue`. Where this file is silent, Free Form Certificate's is the reference.

**Where a section lives.** This file loads in every session. A section that only work on certain files needs can move to `.claude/rules/<topic>.md` with a `paths:` list: Claude Code loads that file when a session reads or edits a matching file, and this file keeps a short pointer that names it. A rule that must be known before code is written anywhere — a prohibition, a rule a push can break, a convention across the code — stays here. A rule file without `paths:` loads in every session like this one, so its text belongs here instead.

## What this repository ships

**Site PWA** turns a WordPress site into an installable app (PWA): a web app manifest and a home-screen icon, an app shell for signed-in users, and a **screen registration contract** through which other plugins add their screens. Free Form Certificate is the first consumer, and its attendance terminal stays in Free Form Certificate (rpgmem/ffcertificate#2738 is the umbrella issue). Every GitHub release attaches one asset, the plugin zip (`site-pwa-X.Y.Z.zip`).

The plugin is independent of Free Form Certificate: it never requires it, and a consumer registers its screens through the contract rather than this plugin reading theirs.

## Language

Every versioned artifact is in **English**:
- code, comments and docblocks;
- i18n source strings, whose translations live in `languages/` (pt_BR first);
- `CHANGELOG.md` and commit messages;
- issue and PR titles and bodies.

The conversation with the maintainer is in Brazilian Portuguese, and that does not decide the language of anything committed. A PR body is composed in the flow of the conversation, so the discipline belongs at the moment of writing it.

## Branches and pull requests

- **`main`** is production. It changes only through the release PR (`develop → main`) and through `hotfix/*` PRs.
- **`develop`** is the integration branch and the default base for every feature PR.
- Feature branches are `claude/<short-kebab-description>`, cut from `develop`. Always go through a PR, so the commit goes through CI.
- **Opening a PR:**
  - Open it as **draft**, flip it to ready, then enable **auto-merge (SQUASH)**.
  - When a PR completes a pre-agreed unit, flip it straight to ready.
  - When its scope emerged mid-session, confirm with the maintainer first.
- When `develop` moves under a PR, the PR is `behind`. Update the branch; don't wait it out.
- **Closing issues:** `Closes #NNN` does not auto-close an issue when the PR merges into `develop`, because the default branch is `main`. Close the issue by hand when the work lands, and tick its checkboxes or map each one to the PR that shipped it.
- **Refs:** an agent's credential can create and update refs but **cannot delete a ref** (HTTP 403). Deleting a branch that survives the merge is the maintainer's job (see "Issues, pull requests and the merge queue").
- Dependabot targets `develop`. A security update opens against `main`: retarget it to `develop`.
- `dependabot-automerge.yml` arms squash auto-merge on Dependabot's patch and minor updates, the same as Free Form Certificate; the required checks still gate the merge. Majors stay manual, because a major can change behaviour the checks do not see.

### Rulesets (set by the maintainer in Settings → Rules → Rulesets)

An agent cannot read or change these; the table is the intended configuration, so check the UI before relying on it.

| Ruleset | Rules | Bypass |
| --- | --- | --- |
| `develop-locked` | Restrict deletions | none |
| `develop-ci-gates` | Require a pull request (0 approvals) · Require status checks · branches up to date | Repository admin |
| `main-locked` | Restrict deletions · Block force pushes | none |
| `main-ci-gates` | Require a pull request (0 approvals) · Require status checks · branches up to date | Repository admin |

**Required status checks:** every job in `tests.yml`, `lint.yml` and `assets.yml`, and CodeQL's `Analyze` jobs, by job name.

A required check must run on every PR to that branch: no `paths:` filter, and no job-level `if:` that can skip it. Otherwise every PR waits forever on a check that never reports.

Force push stays allowed on `develop`, because the post-release sync is a reset.

## Issues, pull requests and the merge queue

The same standard as Free Form Certificate (its `CLAUDE.md` → "Issues, pull requests and the merge queue"). The layout lives in the templates — `.github/ISSUE_TEMPLATE/` (bug, feature, task) and `.github/PULL_REQUEST_TEMPLATE.md` (plus `PULL_REQUEST_TEMPLATE/release.md`, reached with `?template=release.md`); the rules around them are here.

- **An issue before the PR.** Every PR names the issue it closes. Exempt, and only these: a trivial docs or chore change, a Dependabot PR, the `release: X.Y.Z` bump and the CHANGELOG SHA backfill. An agent opens the issue itself, in English, from the task template.
- **Titles.** Issue: `Area: the problem in one sentence`. PR: `type(scope): summary`, `type` one of `feat`, `fix`, `docs`, `test`, `refactor`, `chore` — it becomes the squash subject on `develop`. Release titles keep their own shape.
- **Labels: one type, one area.** Type is `bug`, `enhancement`, `task`, `documentation` or `security`; area is an `area:` label (`area:infra` for CI, tooling and releases). `duplicate`, `invalid` and `wontfix` say why something closed unmerged, and `dependencies` and the ecosystem labels belong to Dependabot, whose config applies them. An agent cannot create a label, only apply one that exists.
- **A PR carries the labels of the issue it closes.** The agent's tool opens a PR with no labels and cannot set them at creation, so the agent applies them as the next step, before marking it ready. Every issue and every PR carries its type and its area; a PR that only names its issue in the body is unlabelled until someone labels it, which is how the alignment PRs of 2026-10-12 went out bare in three repositories.
- **One merge at a time.** Only one PR is ready with auto-merge armed; the others wait as drafts. After a merge the next PR takes `develop` by a merge, never a rebase; `CHANGELOG.md` conflicts keep both bullets, translation catalogues are recompiled rather than hand-edited, the touched tests run again, and only then is it flipped to ready and armed.
- **After each merge** the agent closes the issue by hand, ticking or naming each acceptance criterion.
- **Branches.** Settings → General → "Automatically delete head branches" is on, so GitHub deletes a merged PR's branch. Whatever survives, the agent lists at the end of the batch for the maintainer to delete; local worktrees the agent removes itself.

## Versioning and CHANGELOG

- **The version** lives in three places, all updated in the same commit:
  - the `Version:` header in `site-pwa.php`;
  - `SITE_PWA_VERSION`, defined just below it in the same file. `Plugin::VERSION` reads it, and the unit bootstrap reads it from the file's text;
  - `Stable tag` in `readme.txt`.
- **The floors** (PHP 8.3, WordPress 6.8) live in the plugin header, `readme.txt`, `Plugin::REQUIRES_PHP` / `REQUIRES_WP` and `phpcs.xml.dist`. `composer.json` declares the PHP floor twice: in `require.php`, and in `config.platform.php`, which makes Composer resolve dev dependencies as if it ran on the floor, so none can quietly require a newer PHP.
- **`PluginIdentityTest`** fails when any of those disagree.
- **Feature PRs never bump the version.**
  - Their CHANGELOG entry goes under `## [Unreleased]`.
  - Entries are grouped by `Added` / `Changed` / `Fixed` / `Removed` / `Security` / `Deprecated`, and no other heading.
  - Append the bullet at the end of its heading.
- **A bullet** is:
  - a bold lead sentence;
  - the PR or issue reference;
  - then one or two short sentences, aiming for 300 characters.

  A released heading reads `` ## [X.Y.Z] (YYYY-MM-DD) — `<short-sha>` ``, the sha being the release commit on `main`.

## Releases

1. **On `develop`,** through a dedicated `release: X.Y.Z` PR:
   - bump the three version sites;
   - rename `[Unreleased]` to `## [X.Y.Z] (YYYY-MM-DD)`;
   - add a fresh `[Unreleased]` above it;
   - read `git diff origin/main...origin/develop -- readme.txt languages/readme-pt_BR.txt`: a change on one side only is a translation left behind (see "Translations").
2. **Open the `develop → main` PR.** Keep it draft until the maintainer confirms the production release.
3. **After it lands on `main`,** tag that commit (`vX.Y.Z`) and push the tag. `.github/workflows/release.yml` then:
   - checks the tag against the header version;
   - builds the zip through `bin/build-release-zip.sh` and `.distignore`;
   - publishes a GitHub Release whose notes are that CHANGELOG section, marked as the latest. The plugin's updater reads `releases/latest`, and GitHub records the zip's SHA-256 digest, which the updater checks.

   The Lint workflow runs the same build against the newest tag on every PR, so a broken `.distignore` or CHANGELOG section fails there first.

   **Pushing the tag publishes a production release, so an agent hands that command to the maintainer and does not run it.** Verify `HEAD` equals `origin/main` before tagging.
4. **Sync `develop` with `main`:**
   - after a squash merge, reset it (`git reset --hard origin/main`, then a force-with-lease push);
   - after a merge commit, fast-forward it.
5. **Backfill the sha** through a normal PR to `develop`: append `` — `<short-sha>` `` to the new heading. This must come after step 4, which would discard it.

The zip ships no Composer or npm dependency. The autoloader is inline in the main plugin file. Anything new at the repository root that should not ship goes into `.distignore`.

## Deploy to testes

Every push to `develop` goes to the testes site: `.github/workflows/deploy-develop.yml` rsyncs the working tree over SSH with `--delete`, leaving out what `.distignore` leaves out of the release zip, so testes runs what a release ships. It can also be run by hand (Actions → Deploy develop to testes → Run workflow).

- **Secrets, set in this repository** (GitHub secrets are per repository, so Free Form Certificate's do not reach here): `TESTES_SSH_HOST` (host name only), `TESTES_SSH_USER`, `TESTES_SSH_KEY` (a private key with no passphrase), `TESTES_SSH_PORT` (optional, default 22) and `TESTES_REMOTE_PATH`. The same key FFC deploys with works, if its public half is on the host.
- **The path is checked before anything is sent.** It must be absolute and end in `/wp-content/plugins/site-pwa`, because `--delete` empties whatever directory it is pointed at. Telling testes from production on one hosting account stays the secret's job.
- **After the rsync, `.github/scripts/testes-smoke.php` runs on the host** from a scratch directory and is removed. It boots WordPress and fails the job when the plugin is not active, when its live `SITE_PWA_VERSION` differs from the commit's, or when the worker's rewrite rule is missing. It also fails when the boot ends before the verdict, because `wp_die()` on an unreachable database exits 0. It reports whether the app is switched on without judging it, since that is a setting. A timeout (no answer in 120 s) is a warning, not a failure: the rsync already succeeded. A host whose PHP CLI is below the plugin's floor skips with an explanation.
- **After the smoke, the contract with Free Form Certificate is checked on the host:** the deploy fetches `site-pwa-integration-check.php` from that repository's `develop` and runs it `--read-only`. It writes nothing, says SKIPPED where Free Form Certificate is not active, and fails the job like the smoke, a timeout only warning.
- **The first deploy fails the smoke on purpose until the plugin is activated once** on the testes site; that is the check doing its job, not a broken deploy.
- **A merge reaches the browser without a version bump:** `Plugin::assetVersion()` adds each file's time to `?ver=`. `SCRIPT_DEBUG` on testes only swaps the minified assets for the readable ones.

## Quality gates

These run in CI on every PR and on pushes to `main` and `develop`:
- PHPUnit `unit` suite on PHP 8.3 and 8.4, and the functional suite against a real WordPress and MySQL (`phpunit.functional.xml.dist`). The functional suite runs on the latest WordPress and on **the declared floor**: the `floor` leg reads `Requires at least` from the plugin header, resolves it to that branch's newest patch release and swaps the WordPress test library to the same branch, so moving the floor moves the test. A floor nothing runs is a claim, not a requirement.
- PHPStan level 8, and PHPCS with WPCS and PHPCompatibilityWP.
- ESLint over `assets/js` and Stylelint over `assets/css`.
- **Verify minified assets are up to date**: CI runs `npm run build` and fails when an `assets/**/*.min.*` file changes or appears. Run `npm run build` after editing any file under `assets/css` or `assets/js`, and commit the `.min` and `.map` beside it.
- Vitest over `tests/js`; the JS floor counts every script under `assets/js`.
- `composer validate --strict` and `composer audit --locked`.
- The release build against the newest tag.
- Coverage floors. The PHP floor is `COVERAGE_FLOOR_LINES` in `tests.yml`, checked against the merged line coverage of the unit and functional suites (`bin/coverage-merge.php`). The JS floor is `thresholds.lines` in `vitest.config.mjs`, which counts every file in `assets/js`. The rule is the same in the four plugins (Free Form Certificate, Total Mail Queue, Email Signature Generator, Institutional Email) and here: **a floor is the highest of 90%, the measured figure minus 5 points, and its current value.** So it is never below 90%, never more than 5 points behind what is measured, and never lowered — the one exception is an honest re-measure after deleting covered product code, recorded beside the floor. Raise it in the PR that delivers the gain, and only once the measured figure is above it.

**The contract with Free Form Certificate is checked with both plugins running** (rpgmem/ffcertificate#2875). `ffc-integration.yml` installs a throwaway WordPress with this checkout beside Free Form Certificate's `develop` and runs that repository's `.github/scripts/site-pwa-integration-check.php --write`, which asks this plugin's own classes what the consumer gave them: the `$api` each consumer speaks against `Screens::API_VERSION` and `Home::API_VERSION`, the screens registered for an administrator with none refused, the `ffc` look sources, and the dark root class. The check belongs to the consumer, which knows what it registers, and Free Form Certificate's CI runs the same file against this repository's `develop`. It runs on pull requests, on `develop`, daily and on demand, and is **not** a required check: a red run can be the other repository. A change that raises `$api` or renames anything a consumer reads turns it red, which is the point: raise `$api` only as `docs/screens.md` says, and keep the old shape working until the consumer ships.

Two guards read the code rather than test it:
- `ReadmeUpgradeNoticeTest`: the Upgrade Notice holds one entry, for the Stable tag, at most 300 characters, pointing at `CHANGELOG.md`, and the updater's own parser returns it.
- `SuppressionTest`: every `phpcs:ignore` or `phpcs:disable` names a sniff and gives a reason after `--`; a `@phpstan-ignore` names an identifier with a reason, and the `-line` forms are refused.

A browser script under test is loaded so that V8 attributes coverage to its file, never through `new Function()`. A script that exports what it tests (`module.exports` behind a `typeof module` guard) is `require()`d through `createRequire`; one that only runs for its effects is read and run with `vm.runInThisContext()` under its real file name.

There is no deploy to the testes site yet: the plugin has nothing to see there until the app shell lands, and the deploy workflow arrives with it.

Locally:

```bash
composer install && npm ci
vendor/bin/phpunit --testsuite unit
# The functional suite needs MySQL. A cloud session's container has MariaDB with no
# service unit, so `service mariadb start` fails; the environment's setup script starts
# it with mysqld_safe and the CI credentials (root / root). If it is down:
(nohup mysqld_safe >/dev/null 2>&1 &)
bash bin/install-wp-tests.sh wp_site_pwa_tests root root 127.0.0.1 false latest
vendor/bin/phpunit -c phpunit.functional.xml.dist
vendor/bin/phpstan analyse --no-progress
vendor/bin/phpcs
npm run lint
npm run test:coverage
npm run build   # after editing assets/css or assets/js
```

## Updates

`Update\GithubUpdater` (ported from Institutional Email) feeds WordPress's own update check from `releases/latest`:

- **The asset.** It picks the `site-pwa-*.zip` asset.
- **The checksum.** It verifies the asset's SHA-256 digest before WordPress installs it.
- **"View details".** The tabs come from the offered release's `readme.txt` (or `languages/readme-pt_BR.txt` for a pt_BR administrator), with the banner and icon under `assets/img/brand/`. `GithubUpdater::SCREENSHOTS` is empty until a screen ships; a screenshot joins `docs/screenshots/`, that list and a caption in both readmes together (`PluginDetailsAssetsTest`).
- **The release's own metadata.** `Requires at least`, `Tested up to`, `Requires PHP` and the Upgrade Notice come from the offered release's own `readme.txt`.
- **Caching.** It caches for 12 hours in the `site_pwa_github_update` site transient, with ETag requests. `uninstall.php` deletes it.
- **Registration.** It is registered outside `is_admin()`, because WordPress also scans from cron.
- **The `releases/latest` consequence.** A release published by hand for an old tag must never be marked latest, which is why `release.yml` sets `make_latest: false` for `workflow_dispatch`.

## Translations

`languages/` holds the `.pot`, and per locale the `.po`, `.mo` and `.l10n.php`. After changing a translatable string, run `bin/i18n.sh` (needs GNU gettext): it re-extracts the `.pot`, merges it into each `.po` and recompiles. Translate the new entries in the `.po`, then run it again.

- **Never edit a compiled catalogue by hand**, and never compile one with a tool outside the repository. `msgfmt` writes the `.mo` and `bin/po-to-l10n.php` the `.l10n.php`; a fix that reaches one and not the other depends on which file WordPress loaded. Before #72 the committed `.l10n.php` had come from a script outside the repository, in a format the committed compiler did not write.
- **`bin/po-catalogue.php` is the one `.po` reader.** The compiler and the tests both use it, so they cannot disagree about what an entry is. It handles the shapes this catalogue does not carry yet (a context, a plural, a fuzzy entry); `PoCatalogueTest` exercises them on a synthetic file.
- **The `.l10n.php` is in `wp i18n make-php`'s shape, byte for byte** — the same keys in the same order Loco and WP-CLI write, so a catalogue compiled here, saved from Loco or made by WP-CLI is the same file. WP-CLI reads the text domain from the `.po`'s `X-Domain` header, which is why the header is there; keep it. The reader sits inside PHPStan's and PHPCS's paths like the plugin's own code, which is what found it typed wrong when it first went in (#74).
- **`TranslationCatalogueAgreementTest`** fails when the three files of a locale disagree, in either direction, or when the `.l10n.php` is not byte for byte what the compiler writes. Its self-check recounts the `.po`'s entries by a different route, so a reader that read nothing fails instead of passing.
- **`languages/readme-pt_BR.txt` is the readme "View details" shows a pt_BR administrator.** A PR that changes `readme.txt` updates it in the same PR. `PluginDetailsAssetsTest` holds the two to the same structure (tab sections, the count of other sections, the screenshot captions) and cannot see the content: a changed sentence in English passes CI with the translation still saying the old thing (#71).

## Code

- Namespace `SitePwa`; no global functions. A class maps to a kebab-case file under `src/`, and `AutoloaderTest` fails when one does not.
- **CSS lives in `assets/css` and JS in `assets/js`, never inline**, each minified by `npm run build` and enqueued as the `.min` build unless `SCRIPT_DEBUG` is on.
- Escape on output; check a nonce and a capability on every request entry point; sanitize every setting on save.
- **Every option the plugin writes is deleted in `uninstall.php`**, in the same change that adds it; `UninstallTest` fails on an option it was not told about.
- **No personal data in a cache.** The service worker caches the offline page, the site-down page (#150) and the app's stylesheet, and nothing else: an app page goes network-first and is never stored, because it may carry a user's data or a nonce. The offline page is built with no user data and no nonce for that reason, and `AppRoutesTest` pins it. This is a decision of the umbrella issue, not an optimisation to revisit.

## The app's routes and the service worker

- **Routes.** Every app page lives under one prefix, `/app/` unless `site_pwa_app_prefix` says otherwise; the worker script is `/site-pwa-sw.js` at the site root, because a worker reaches only the paths at and below its own file. `App\Routes` owns the rewrite rules. Bump `Routes::REVISION` when they change: an install updated from GitHub runs no activation hook, and the revision is what flushes them.
- **What the worker touches** is decided by `route()` in `assets/js/sw.js`, a pure function the Vitest suite drives: a navigation under the app path is answered network-first with the offline page as fallback, and with the precached site-down page in place of a 502, 503 or 504 (`down()`, #150); a precached file comes from the cache; everything else, posts, `wp-admin`, `wp-login`, the REST API and `admin-ajax` included, is not answered at all. A new kind of request the worker should handle starts with a case there.
- **A return to the app checks the release** (#84). `assets/js/register.js` reads the page's release (the worker's cache name) from `data-release`; after `AWAY` (30 minutes, fixed) out of sight it calls `registration.update()`, asks the newest worker over a `MessageChannel` (`site-pwa-release`) and reloads once when the answer differs, unless `SitePwa.busy()` holds or `<html>` carries `site-pwa-locked`. The hook is public contract (`docs/screens.md`): renaming it breaks consumers.
- **Off means cleaned up, not abandoned.** While the app is off the worker URL keeps answering, with `assets/js/sw-retire.js`, which deletes the app's caches and unregisters itself. A 404 there would leave every installed copy running the last worker it saw.
- **One worker per root.** A known plugin that registers its own root worker (`App\Conflicts::KNOWN`, filterable) keeps the app off until the replacement is confirmed; the settings screen also asks the browser what it holds. A push service shares the root through `site_pwa_sw_imports`, kept only for same-site URLs and loaded with `importScripts()` before the app's code. The three outcomes are documented in both readmes.
- **An app session is marked, and may skip another plugin's forced sign-out** (`App\Sessions`, #138). A sign-in from the app (its own sign-in, or the WordPress login returning to the app) stores `site_pwa` in the session's information through `attach_session_information`, so every request with that cookie is known to come from the app. With `keep_app_sessions` on, a known plugin's own filter (`Sessions::FORCED_LOGOUT`, AIOS's `aios_get_last_login_time` today) answers empty for such a session, and `Lock::required()` defaults to true for it. **Every handled collision with another plugin is listed in `docs/compatibility.md`**: a new one joins it in the same PR.
- **The login URL is always `wp_login_url()`**; `LoginUrlTest` refuses `wp-login.php` in the PHP and the templates, because a site that moves its login page filters that function.
- **The frame is the app's own document** (`App\Frame`, `templates/frame.php`). It calls `wp_head()` and `wp_footer()` so other plugins' assets and shortcodes work, and takes the active theme's stylesheets and scripts out (anything served from the theme's directories, plus `global-styles`). A screen needs a signed-in user; a signed-out visitor goes to `wp_login_url()` with the screen as `redirect_to`. The bottom navigation is `App\Navigation`: Home, up to `Screens::NAV_SLOTS` registered `nav` screens, and More, which also holds the account.
- **Every extension point is shaped the same way** (`docs/screens.md` "How every extension point is shaped", learned on #131): the app owns the structure and a consumer names the place it joins and its order; a missing place falls back to somewhere visible, a place one entry can hold says what happens when two ask; new keys are additive, so `$api` stays. A heading drawn twice, or two plugins after one place, is the sign a point lacks it.
- **Other plugins register screens through an action, never a function** (`App\Screens`, `docs/screens.md`). `site_pwa_register_screens` fires once, lazily, the first time the app asks, with the registry and `Screens::API_VERSION`. A consumer hooks it and needs no `function_exists()`: without the app the action never fires. Raise the version only for a change that breaks a consumer of the previous one. The app gates every appearance on the screen's capability: navigation, home, More and `/app/s/<id>/`. An unknown, forbidden or URL-only screen gets the same 404 "not available" page, so the app never says which. A screen's markup is the consumer's and is not escaped by the app, as with a shortcode. A URL screen must be on this site (`Screens::sameSite()`).
- **The invite to install is decided in the browser, never on the server** (`App\Invite`, `assets/js/install.js`). PHP prints the card (app home) and the banner (site pages; `site_banner` turns it on, `site_banner_guests` extends it to visitors who are not signed in, who reach the app through the login) **hidden**. The banner's markup is the same for every visitor who is not signed in and holds no personal data, so a page cache can store it safely. The script reveals them only on a phone or tablet, outside the installed app, and not within 30 days of a dismissal. Android gets the browser's own install dialog, and only after `beforeinstallprompt` has fired, so there is never a dead button; iOS Safari gets the two steps; any other browser gets nothing. Dismissals live in `localStorage`, so nothing personal is stored on the server. The `site_banner` checkbox posts a hidden 0 before it, so unticking it is a real false while a never-saved install keeps the default on. The frame prints its own `<title>` when the theme does not declare `title-tag`, because a block theme declares it only inside its own template.
- **A post in the app is `/app/?p=ID`, and only the app sees that URL** (`App\Content`). The `request` filter turns the home route with `p` into the `post` route and names the post type, so the main query loads the post before any plugin enqueues (shortcode assets depend on it). Everything that leaves the app (canonical, Share, Copy link, Open on the site) carries the permalink. A post the user may not read is one "not available" screen with a 404, never a hint at which case it is. A layout that depends on the theme (page-builder meta in `Content::BUILDER_META`, or a page template) redirects to the permalink; `site_pwa_opens_in_app` decides either way.
- **The look is `App\Identity`, and only the accent and the corners travel.** It returns the accent, the cards' corner and the controls' corner, from the plugin's own settings or from the source picked in `identity_source`, which a plugin offers through `site_pwa_identity_sources` (Free Form Certificate offers its Public Design under `ffc`; this plugin names no other plugin, #48). A source returns null while its design is off, which means "use the own look", not "use the source's defaults". The accent is printed on `:root` and the dark palette overrides it on the body, because the dark accent is chosen for a dark ground, as FFC scopes its own design. The same values reach the frame, the offline page, the login, the manifest's `theme_color` and the worker's cache key, so the precached offline page is replaced when the look changes. Every value is validated in `Identity::current()`, which is what makes the CSS it prints safe.
- **Light or dark is `App\Scheme`, and its default is the source registered as `ffc`.** The frame and the offline page carry `site-pwa-scheme-<light|dark|auto>` on `<body>`, and `app.css` redefines the colour tokens under the dark class, and under the auto class inside `prefers-color-scheme: dark`, so nothing in the app reads the media query on its own. The setting `color_scheme` takes `auto`, `light`, `dark` or a source id offered through `site_pwa_scheme_sources` (Free Form Certificate offers its Dark Mode as `ffc`, the default); a source that is gone or answers nothing usable means `auto`. The classes the app adds to `<html>` when the person turns it dark on More come from `site_pwa_dark_root_classes`, so a plugin's own dark palette follows without this plugin naming it. It exists because the frame followed the device while the FFC screens inside it followed FFC's own setting, so a phone in dark mode drew a dark header around a light screen. The value joins the worker's cache key, as the look does.
- **News and pages are server-rendered from the main settings** (`App\News`, `App\AppPages`). `/app/news/` is a signed-in screen under More, `news_per_page` posts a page through `?pg=` (not `paged`, which the main query would read); the home screen takes `news_home_count`, and 0 hides its section. `news_categories` empty means every category; its order is the order of the chips. `news_tags` narrows the categories, and never becomes a chip. With `news_sticky_first`, the matching sticky posts lead and a page is a window on that one list (`News::page()` runs its own two queries, because WordPress's sticky handling applies to the blog's home query only). A cleared number field keeps its default, never 0. `app_pages` stores `id => opens on the site`; the form posts `id => [show, site]` and a page without `show` is dropped. A page marked for the site links to its permalink with the `open` icon; the rest open at `/app/?p=ID`. The excerpt is `get_the_excerpt()`, which strips shortcodes and blocks.
- **Who may use the app is `App\Access`** (#105). `access` is an ordered scale, `off` / `testers` / `everyone`; a setting saved before it existed carries `enabled` alone, read as off or everyone, and `enabled` stays in the shape, derived, for every reader that asks whether the app runs at all. In `testers`, `Access::allows()` holds only for the accounts in `testers` and for `manage_options`, never for a visitor: to anyone else every app route except the worker, the manifest and the offline page answers null (the theme's 404), a signed-out screen request goes to `wp_login_url()` (never the app's sign-in, which carries the manifest), the site banner is not printed, and `Pages::render()` drops the manifest link and the registration, so no browser offers to install. Gate a new app page on `Access::allows()`, not `Settings::enabled()`.
- **Invite links are `App\Invites`** (#106), in the non-autoloaded `site_pwa_invites` option, allowed by the `invites` setting and only in `testers` mode. `/app/install/?invite=<token>` is the one app page a non-tester reaches: an active invite shows a signed-out visitor the invitation with `wp_login_url()` back to it, and records a signed-in account on the invite; anything else is the same null as every other app page. **The account is kept on the invite, never copied into `testers`**, so a save of the settings screen opened before someone joined cannot drop them, and revoking the invite ends their access (`Access::isTester()` reads both). Expiry and the use limit stop new joins only. The screen's forms post to `admin-post.php` (`Admin\InvitesPanel`), outside the settings form, each checking `manage_options` and its nonce.
- **Who opens the installed app is `App\Usage`** (#112). It counts openings, never installs: a phone does not tell the site that the app was removed, and nothing runs while it is closed. `assets/js/usage.js` posts to `site-pwa/v1/seen` (REST nonce, `Access::allows()`) only when the page runs installed, once a day by `localStorage` and again by the server, which writes at most once per UTC day and kind. Per account it keeps two user meta keys, `site_pwa_seen_at` (a Unix UTC timestamp) and `site_pwa_seen_platform` (`android` / `ios` / `desktop`), and nothing else: no history, IP, model or device id. They join the privacy exporter and eraser and the policy guide, go with the account, and `uninstall.php` deletes them from every account. The screen is the App usage tab (`Admin\UsagePanel`), `manage_options`; its CSV goes through `admin-post.php` with a nonce and neutralises a cell that opens with a formula character.
- **Plugins hidden in the app are `App\Mute`** (#114). The frame calls `wp_head()`, `wp_footer()` and `the_content`, which also lets in other plugins' widgets. `muted_plugins` holds plugin basenames the administrator picks; inside the frame only (`Frame::active()`), a muted plugin's enqueued assets are dequeued by source under its directory, and its callbacks on `Mute::HOOKS` are removed by the file that declares them (Reflection), late on `wp` and again at the start of `wp_head` and `wp_footer`. A plugin with a callback on any `site_pwa_*` hook is protected, never offered and never muted, so a consumer's screens cannot be switched off; this plugin names no other plugin. A single-file plugin keeps its assets, because nothing tells them apart. `news_show_date` and `news_show_category` (default on) blank the date and the category in `News::page()`, and the templates print no meta line when both are empty.
- **Web Push is written on PHP's own OpenSSL, and nothing ships for it** (`SitePwa\Push`, #117). `Ec` holds the P-256 operations (a key pair, the 65-byte point, ECDH, ES256 as raw r || s), `Encryption` the `aes128gcm` body of RFC 8291 (one record, an ephemeral key and a salt per message), `Vapid` the RFC 8292 header (12-hour token, the site's URL as subject, never an email), `Keys` the pair in the non-autoloaded `site_pwa_vapid` option, made once and never rotated (rotating invalidates every subscription), and `Sender` the POST. **`minishlink/web-push` is a `require-dev` dependency and must stay one**: `PushCryptoTest` holds the body to its `deterministicEncrypt()` byte for byte and decrypts it back as a browser does, the same proof FFC gives its QR encoder. `Sender::allowed()` takes an endpoint only on HTTPS and on a host in `Sender::HOSTS` (filterable through `site_pwa_push_hosts`), and posts with `wp_safe_remote_post()`, because the endpoint comes from a browser.
- **Push notifications are sent through an action, like screens** (`Push\Dispatch`, #117, `docs/screens.md` "Sending notifications"). `do_action( 'site_pwa_push', $user_ids, $message, $type )` queues a WP-Cron event; delivery checks `Access::allows()` and `Types::wants()` per account, and deletes a subscription a push service answers 404/410 to. `Dispatch::message()` makes the message plain, short and same-site, because it shows on a locked screen. Subscriptions are per account and device in the `site_pwa_push` user meta (an endpoint moves to the account that last turned it on, so one person's notices never reach the next person on a shared phone), each person's choice of kinds in `site_pwa_push_types`; both join the privacy export and erasure (the export leaves the endpoint out) and `uninstall.php` deletes them. Push is off until the `push` setting turns it on. The REST routes under `site-pwa/v1/push/` act on the signed-in account only and take no user id. The worker shows any push it receives, the site's JSON or not, because some browsers penalise a silent push, and a tap opens only a same-site URL. On Preferences the push panel is "On this device", the first block of the one Notifications section the app owns (`Frame::NOTIFICATIONS_SECTION`); a plugin's block joins it, or any other section, by naming it as `parent` in `site_pwa_preference_sections` (#131).
- **A notice can be sent by hand** (`Push\Notices`, `Admin\NoticesPage`, #146). Tools → App notice, gated on `Notices::CAP` (`site_pwa_send_notices`, granted through `user_has_cap` to whoever has `manage_options`, grantable to any role; `uninstall.php` removes it from every role). It goes through `Dispatch::queue()` as the kind `site_pwa_notice`, which each person can turn off like any other, to the accounts that use the app (a subscription or `Usage::META_AT`) narrowed to a role or the testers. `notices_per_day` limits the site's day, scheduled ones included; a scheduled notice is a single `site_pwa_notice_send` event, cancellable. The record (`site_pwa_notices`, the last `Notices::KEEP`, not autoloaded) names the sender and the count, never the recipients.
- **What was sent is kept for the account** (`Push\Inbox`, #145). `Dispatch::run()` adds each message to the `site_pwa_inbox` user meta of every account it is for (`Access::allows()` and `Types::wants()`), before and whether or not a device takes it; the test message goes through `deliver()` and is not kept. At most `Inbox::MAX`, newest first; More → Notifications (`/app/notifications/`) lists them, and opening it stores the time in `site_pwa_inbox_seen`, which marks the rest read. It does not feed the icon badge: a consumer's own count already covers what its notices are about. Both keys join the privacy export and erasure and `uninstall.php`.
- **Sent and opened are counted, never who** (`Push\Stats`, #142). `Dispatch::run()` passes `$count` to `deliver()`, which adds `open` (a signed address, `Stats::openUrl()`) to each account's payload and counts one *sent* when a device took it; the test message is neither. A tap posts to the public `site-pwa/v1/push/opened`, which counts one *opened* per signed id within `Stats::OPEN_DAYS` and answers 204 either way. Daily totals per kind in the non-autoloaded `site_pwa_push_stats` option, kept `Stats::DAYS`. Counting installs was decided against: the route would be public and inflatable.
- **A new post announces itself** (`Push\NewPosts`, #140). The first publish of a public `post` without a password in one of `push_news_categories` queues `site_pwa_push` to `Subscriptions::accountIds()`, in batches of `NewPosts::BATCH`, with the title, a trimmed excerpt, `Content::url()` and the featured image at `medium_large` (#153; `image` is same-site only, checked by `Dispatch::message()` and again by `picture()` in the worker). The `_site_pwa_announced` post meta (deleted by `uninstall.php`) keeps a post taken back to draft from being announced twice. The kind `site_pwa_news` is declared only while a category is chosen.
- **The installed app's icon carries shortcuts and a count** (#141). `Manifest::shortcuts()` lists the `nav` screens whose capability is `read` and that are not required, by position, then News, `Manifest::SHORTCUTS` at most: the manifest is one file fetched without cookies, so a shortcut can never depend on the person. The count is `App\Badge`: consumers put theirs under their own key in `site_pwa_badge`, the app sums them (to `Badge::MAX`), and `assets/js/badge.js` asks `GET site-pwa/v1/badge` on opening and on every return, then calls `setAppBadge()` or `clearAppBadge()`. A push message may carry `badge`, which the worker applies. It stays out of `site_pwa_home`, which builds the whole home screen.
- **Settings → Site PWA is FFC's settings layout** (#120): a vertical menu card (`SettingsPage::tabs()`, each entry a `?tab=` link), panels of `.card`s whose `h2` opens with an `Icons` drawing, and a side column with Save (a `form=` button) and the app's status. **The form tabs share the one `options.php` form and switch in the browser** (`assets/js/admin-tabs.js`), because `Settings::sanitize()` reads an absent key as its default: a form per tab would reset every other tab on save. The script keeps `?tab=` and `_wp_http_referer` on the open tab, and opens the tab of a required field left empty. Invite links and App usage sit outside the form, with forms of their own. Without JavaScript every panel shows.
- **The icons are Free Form Certificate's registry, copied, never required** (#124). `App\Icons::PATHS` is generated between `// ffc-icons:begin` and `// ffc-icons:end` by `php bin/sync-ffc-icons.php <FFC's class-ffc-icons.php>`, never edited by hand; `ffc-integration.yml` runs it with `--check` against FFC's `develop`. A meaning FFC lacks joins FFC's registry first. `Icons::ALIASES` keeps the names the screen contract accepted before. The settings screen follows FFC's Dark Mode through `Admin\Theme` while `FFC_VERSION` is defined, and stays light otherwise.
- **Diagnostics is `Admin\Diagnostics`** (#152). Each check returns `pass` / `warning` / `fail` / `skip` with what to do; the manifest and worker fetches run only on the button (`admin-post.php`, nonce, `manage_options`), through `wp_safe_remote_get()` to the site's own URLs, and their verdict travels back in the redirect's `site_pwa_reach` query argument, never stored. A new requirement of the app gets a check there.
- **Documentation travels with the change, in the same PR** (#122). Settings → Site PWA → Documentation is `Admin\Documentation`: one partial per topic under `templates/docs/`, listed in `Documentation::topics()`, each topic naming the settings tab it documents. A PR that changes what an administrator sees or configures updates that topic, with its strings in the pt_BR catalogues; quote a field by the label the screen prints. `DocumentationTest` fails when a settings tab has no topic, a listed topic has no file or a file is not listed. It proves a topic exists, never that it is right.
- **The loading bar and the offline notice are the frame's** (`assets/js/shell.js`, #149, #150): both are printed hidden, the bar with the app's path in `data-app-path`, so the script holds no strings. The bar follows only a same-window navigation under the app's path, after `DELAY`, and gives up after `GIVE_UP`. Pull to refresh (#144) is the same script: installed app only (`installed()`), a touch that starts at the top of the page and of anything scrolled under it, a reload past `THRESHOLD`, never while `blocked()` (the busy hook or `site-pwa-locked`); its sign `.site-pwa-pull` is printed hidden too.
- **Reading is the device's, like the appearance** (#159). `Frame::textScript()` puts `site-pwa-text-<115|130|150>` on `<html>` before the first paint from `Frame::TEXT_KEY` in `localStorage`, and `app.css` sets the root's `font-size` from it; every other size in `app.css` is `max(px, rem)`, FFC's shape, so a new one is written that way. The Read aloud switch is `Frame::READ_ALOUD_KEY` (`1`, off by default). The frame prints the button hidden on a post and on a screen with `read_aloud` (`Frame::readsAloud()`); `assets/js/read-aloud.js` shows it only with the switch on and a voice in the site's language, speaks one block at a time with `speechSynthesis` and stops on `pagehide`. Nothing about either reaches the server. **Contrast is the device's too** (#160): `Frame::contrastScript()` puts `Frame::contrastRootClasses()` (`site-pwa-contrast-high`, then `site_pwa_contrast_root_classes`) on `<html>` from `Frame::CONTRAST_KEY` (`high` / `normal`, absent follows `prefers-contrast: more`), and `app.css` redefines colour tokens only, per scheme; the light accent is `Identity::accentHigh()` (`--site-pwa-accent-high`, 7:1 on white). Every border is `var(--site-pwa-line)`, 2px in high contrast, and `HighContrastPaletteTest` measures every pair of both palettes at 7:1 from the sheet itself.
- **There is no navigation preload, by decision** (#151): the worker's scope is the site root, so a preload would fire for every page of the site, and the worker would either let the server answer each page twice or have to answer pages that are not the app's.
- **The offline page is its own small document** without `wp_head()`, because the worker keeps a copy; its CSS and JS are linked directly, with a PHPCS ignore saying so.
- **The login is WordPress's, restyled, never replaced.** `assets/css/login.css` holds one `@media (display-mode: standalone)` block and nothing outside it (`FrameTest` pins that), so a browser tab is untouched and two-factor or captcha plugins keep their place in the form. Headless Chromium cannot emulate `display-mode`; a screenshot of it applies the same rules unwrapped.
