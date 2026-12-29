# Changelog

All notable changes to `filament-command-palette` will be documented in this file.


## 2.9

### Fixed

- **Security:** `HasPaletteCommands` commands ran for users who could not open the page. The page and record key come from the browser and were only checked to be registered, so a signed-in user could send another page and any record key, and run a command without its own `->authorize()`. Commands are now listed and run only when the user could open that page with that record.
- **Security:** stepping into a record listed `getGlobalSearchResultActions()` that were hidden or unauthorized, with their URLs. The preview pane already left them out.
- **Security:** a `javascript:`, `data:` or `vbscript:` URL on a command or a record's result action was followed. These URLs are now dropped on the server and refused in the browser.
- **Security:** a resource's own `getGlobalSearchResults()` was ignored, so records it left out were still found.
- **Security:** sending an unknown command id with a search term ran a record search without the rate limit or the maximum length.
- **Security:** `PanelAccess` let in users without `FilamentUser` outside local, where Filament's own middleware returns a 403.
- Current page commands never appeared on panels with a topbar or sidebar, because the palette took those for the page. The page's record was never found either.
- `mountAction()` commands did nothing unless the page used `ListensForPaletteActions`. They now work on any page, and mount the action once.
- After a command that stayed on the page, reopening the palette with the keyboard did not focus the search.
- Records found through a column that is not on the row, such as an email, were returned by the server but not shown.
- Global-search actions with a closure that takes the record, such as `->url(fn ($record) => ...)`, were missing.
- Pages in the navigation were listed twice, and so was the publish-views page.
- With Scout, records outside the resource's query (another tenant's, for example) used up the result limit. Scout is now asked for more when that happens.

### Changed

- The current page's record is looked up by its primary key, the key Livewire sends, and is loaded once per request.
- `filament-command-palette:trigger-action` is sent once, by the server, instead of also being fired again by the script.

## 2.8

### Added

- The chevron on a row is now a button: click or tap it to step inside and see the row's actions, the same as Tab. Clicking the rest of the row still opens it. ([#5](https://github.com/usamamuneerchaudhary/filament-command-palette/issues/5))
- `CommandItem::quick()` shows a record action as a button on the record's row in search results, so it runs in one click. For commands from `getPaletteRecordActions()`, up to three per row.
- Shift+Tab in the search input goes back one level.

### Fixed

- **Security:** commands hidden by the panel's `->authorize()` gate or by `visible()` were left out of the list, but a signed-in user could still run one on a record, or in a submenu, by sending its id. The same checks now apply when a command runs. Commands with their own `->authorize()` were not affected.
- A record action that shared an id with a command on the current page ran the page's command instead. The record's own action now runs, and nothing runs if the record is gone.
- A command with `children()` returned from `getPaletteRecordActions()` was listed inside the record but never opened.
- With `cacheFor()` on and `cache.serializable_classes` set to `false`, browser events from cached commands carried an extra `__PHP_Incomplete_Class_Name` key.
- Shift+Tab stepped inside the highlighted row, the same as Tab.
- The footer's shortcut hints were cut off at the default width. They now wrap.
- The footer and the `?` list showed `⌘` on Windows and Linux. They now show `Ctrl`.
- Going back from a submenu after a search highlighted the first result instead of the row you had stepped into.
- When a submenu failed to load, the search was cleared and record search stayed limited to that resource. The search is now put back as it was, and a notification says the command is not available.
- Going back or closing the palette while a submenu was loading could show that submenu's commands in the wrong place.
- A record search still running when you stepped inside a row could add its results to the submenu.
- Tab could move focus to the page behind the palette when there were no results.

### Changed

- The `preview` template no longer shows a chevron on a highlighted row that has nothing inside it.
- `getPaletteRecordActions()` now also runs for each matching record while searching, to find its quick actions.

## 2.7

### Fixed

- Two different failures inside vendor code could still be grouped as one. In an app the palette itself lives in `vendor/`, so the first frame outside `vendor/` was often `public/index.php` for every failure. Errors are now grouped by where they were thrown as well as by that frame.
- The per-panel recents and pins that 2.6 stopped reading were left in the browser, so a previous user's history stayed in localStorage on a shared machine. The palette now removes them when it starts.

### Changed

- The Composer download no longer includes tests, CI config, screenshots, artwork or development config. It is under 300 KB instead of about 1.9 MB.

## 2.6

### Fixed

- Two different failures could hide each other for an hour. Errors were grouped by where they were thrown, and framework exceptions are all thrown from the same place inside `vendor/` (every `QueryException` from `Connection.php`), so a second broken resource with a different SQL error went unreported. Errors are now grouped by the first frame outside `vendor/` and by the provider or resource that failed. `ErrorReporter::report()` and `fingerprint()` take an optional context class.
- Recents and pins were stored per panel, not per user, so whoever signed in next on the same browser saw the previous user's recent and pinned commands, including copy commands with record links and IDs. They are now stored per panel and per user, under a key hashed with your app key.
- A command using `requiresConfirmation()` on a record page did not receive the page's record after confirming, while the same command without confirmation did.

### Changed

- **Copy ID** copies the record's route key, the value its URLs use, instead of the primary key. Apps whose URLs use a UUID or slug get that value.
- Existing recents and pins are not carried over to the new per-user storage, so each user starts with an empty list once.

## 2.5

### Fixed

- A provider or resource that throws no longer floods your error tracker. The palette runs on every open and keystroke and wraps each provider and resource on its own, so one misconfigured resource used to report the same error on every search, for every user. The same failure is now reported at most once an hour. Change the window with `error_reporting.throttle`, or set it to `0` to report every occurrence.

## 2.4

### Added

- Multi-word search in any order: `user create` finds "Create User", and words may match different fields (`orders jane` finds Jane in Orders).
- Accent-insensitive matching: `resume` finds "Résumé". Highlighting still marks the original characters. Record search still sends the term with its accents to the database.
- `CommandItem::requiresConfirmation()` puts a confirmation modal in front of a plain `action()` closure. The closure runs after the user confirms, and only after the command is re-authorized.
- `CommandItem::copy($text)` copies text to the clipboard and shows a Filament notification.
- Copy link and Copy ID when you Tab into a record. Turn them off with `built_in_commands.copy`.
- `$dispatch('open-command-palette', { query: '#' })` opens the palette with a query already typed.
- `⇧⌫` on an empty search removes the highlighted recent. A built-in "Clear recent commands" command (`built_in_commands.clear_recents`) appears while recents are on.
- A notification when a command fails on the server, for example after the user loses permission.

### Fixed

- With `spa()`, the chord and `⌘P` keyboard listeners were never removed on `wire:navigate`, so they piled up and chords could fire more than once. The theme listener was also re-added on every visit.
- Clicking an event command, such as a theme switch, did nothing: the click sent it to the server instead of firing the browser event.
- Clicking a non-link command recorded it in recents twice.
- Filament-action and `mountAction` commands lost the search term because the palette closed before the request was sent. Commands from custom `SearchesCommands` providers could then not be found again.

### Changed

- The search helpers live in `partials/search-functions.blade.php`. If you published the views, re-publish `script.blade.php` to pick up the fixes above.

## 2.3

### Added

- Tiered drill-down: Tab on a resource or record steps inside it. Enter still opens the URL. Escape or Backspace on an empty query pops one level.
- Record results now use resolvable ids (`record:{hash}:{key}`), so View, Edit, Delete, global-search links, and `HasPaletteRecordActions` work after the search query is cleared.
- `CommandItem::filamentAction()` mounts a real Filament Action (forms, confirmation, infolists) on the palette from any page. `mountAction('name')` still asks the host page.
- Pinned commands (`mod+p`), stored per panel in the browser and shown above recents on an empty search. `->pins()`.
- `CommandItem::drillDown()` for nested options that do not turn the parent into a submenu.

### Changed

- `built_in_commands.tenants` defaults to `null` (auto): the switcher appears when the panel has tenancy.

## 2.2

### Fixed

- PHPStan analysis on Filament v5.

### Changed

- Minimum PHP version is 8.3.

## 2.1

### Added

- `HasPaletteCommands` for page- and resource-scoped commands, with the active record injected into action closures.
- `CommandItem::mountAction()` so the palette can authorize a command and then call `mountAction()` on the host Filament page.
- Nested workflows: `CommandItem::children()`, an Alpine history stack, Escape-to-pop, and a depth cap of 8.
- Two-stroke keyboard chords (`CommandItem::chord('g c')`), ignored while typing in fields or Filament forms.
- Sanitized `Htmlable` global-search titles in the preview pane, plus link-style `getGlobalSearchResultActions()`.
- Opt-in Laravel Scout integration (`->scoutIntegration()`): Scout supplies keys, Filament still owns titles, URLs and policies.
- Tenant switching is a submenu when `built_in_commands.tenants` is enabled.
- Cache keys also hash Spatie-style role and permission names, with `->cacheSignature()` for custom auth.
- `CommandItem::action(Invokable::class)` for cache-safe command classes.
- `php artisan command-palette:install` registers the plugin on discovered panel providers.
- Pest test suite with architecture tests (`strict_types`, no unmockable facades in support classes) and a focused fuzzy-search dataset.

### Changed

- Minimum PHP version is 8.3.

## 2.0

### Security

- Pages and resources are now filtered by `canAccess()`, `canViewAny()` and `canCreate()`. v1 advertised every registered page and resource to every authenticated user, which both produced 403s on selection and exposed the panel's structure.
- Actions are re-authorized on the server immediately before running. The client sends only a command id; URLs, closures and permissions are resolved from a freshly built registry.
- The Livewire `panelId` is locked. Commands, record search and actions resolve the current Filament panel and refuse users who fail `canAccessPanel()`.
- Panel-switch commands omit panels the user cannot access.
- Record search honours `min_characters`, caps query length, and is rate-limited per user.
- Result labels are HTML-escaped before match highlighting is applied.
- The publish-views page is restricted to the `local` environment. It stays registered by default (`include_publish_views_command`) because `canAccess()` is local-only.

### Fixed

- `custom_commands` closures in the config file broke `php artisan config:cache` with "Your configuration files are not serializable". Commands now register on the plugin; a test guards the shipped config against regressions. The config key still works but is deprecated.
- Nested navigation items deeper than one level were silently dropped; flattening is now properly recursive with a depth guard.
- Result rendering was quadratic in the number of results on every keystroke.
- Bare navigation items returned alongside groups were ignored.
- Tenant-scoped resource URLs could be guessed incorrectly; the current tenant is now passed explicitly. Resources whose `isScopedToTenant` default is true are still listed on panels that do not use tenancy.
- README requirements did not match the composer constraints.
- Selected-row styling now uses the shared `.is-selected` class instead of Filament gray utilities that did not follow dark mode.
- Same-origin result clicks and Enter follow the panel's `spa()` setting via `Alpine.navigate()`, so middle-click and cmd-click keep a real `href`.
- CSS loads on panels that register the plugin, not on every Filament panel in the app.

### Added

- Record search built on Filament's global search API, debounced and server-side.
- `CommandItem::action()` for server closures and `CommandItem::dispatch()` for browser events.
- `keywords()`, `visible()`, `authorize()`, `priority()`, `badge()`, `id()` on `CommandItem`.
- Fuzzy matching with match highlighting, replacing substring filtering.
- Frecency-ranked recent commands, stored per panel in the browser.
- Search modes: `>` actions, `#` records, `?` help.
- Fluent per-panel plugin API; two panels can now differ in every option.
- `CommandProvider` and `SearchesCommands` contracts, with a configurable pipeline.
- Built-in commands: theme switching, sign out, profile, panel and tenant switching.
- `CommandPaletteOpened` and `CommandExecuted` events. `CommandExecuted` carries a serializable command array and `userId`, not a `CommandItem` with closures.
- Full translation coverage and a `command-palette-translations` publish tag.
- Optional command list caching, keyed by panel, user, tenant and locale.
- CI: [Slipway](https://github.com/usamamuneerchaudhary/laravel-slipway) compiles GitHub Actions from `slipway.php` (PHP 8.3–8.5, Pint, Larastan, PHPUnit).

### Changed

- Commands load on first open instead of being base64-encoded into every page response.
- Icons are sent once by name rather than as pre-rendered SVG on every row.
- Templates rewritten around shared search, states and results partials: combobox ARIA, focus trapping, Home/End, a live region, and translated empty/placeholder copy.
- CSS rebuilt on custom properties, using Filament's `--primary-*` channels, with RTL logical properties, reduced-motion and forced-colors support.
- `CommandRegistry::getCommands()` and `getAllCommands()` replaced by `all()`, `search()`, `find()` and `payload()`.
- `CommandItem` constructor is now label-only; ids are generated.

### Removed

- `Support\Commands\NavigationCommands`, replaced by three focused providers.

## 1.4 - 2026-07-10

- Added `groups` and `preview` templates.

## 1.3 - 2026-07-07

- Added Laravel 13 support.

## 1.2 - 2026-02-18

- Version constraint cleanup.

## 1.1 - 2026-02-18

- Filament v4 support.

## 1.0 - 2026-02-18

- Initial release, including a command to publish the palette views.
