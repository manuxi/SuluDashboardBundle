# Changelog

## 1.8.0 - 2026-12-17

### Added

- Extension point for the tile "Open drafts": other bundles can add their kinds of content (events, reviews, ...) with a service that implements the new `OpenItemsProviderInterface` (resource key, title, icon, edit view, security context, `getOpenItems()`). It is found by autoconfiguration (tag `sulu_dashboard.open_items_provider`). The entries appear in the table, the kind of content gets an entry in the type filter, and the pen button opens the edit view of the bundle. The tile checks the view permission of the provider, gives every provider its own limit of 50 entries, logs and skips a failing provider and rejects reserved or duplicate keys. Without providers nothing changes. The component `OpenItems` also treats a saved filter for a kind of content that is gone as "all types". See [docs/widgets.en.md](docs/widgets.en.md).

## 1.7.0 - 2026-12-17

### Added

- Data for the tab "Bundles": `sulu:dashboard:system-check` asks Composer a second time, `composer outdated --locked --direct --format=json` without `--patch-only`, and keeps every direct package of the project with a newer version, a simple update (`semver-safe-update`, inside the constraint of the `composer.json`) as well as one that needs a change of it (`update-possible`, usually a new major version). The new `ComposerPackagesRunner` reuses `ComposerCommand`, `ComposerEnvironment`, `ComposerJson` and `ComposerFailure` (GitHub token, network, PHP warnings on STDOUT), `ComposerOutdatedRunner` is unchanged. The console command prints one line, for example `Bundles: 6 updates (5 within your constraints)`, or the reason if the run failed.
- `SystemCheck` has the new nullable fields `packages`, `packagesError` and `packagesErrorCode`; a result saved by an earlier version loads with `null`.
- `InstalledPackages` reads the direct packages as they are installed right now (all types, no filter) from `vendor/composer/installed.json` and `installed.php`: name, version, reference, type, origin (`dist`, `vcs`, `path`, `inline`), alias (`dev-main as 1.6.5`), source address. No shell, no network, no folder of the disk and no password in the result.
- Configuration `sulu_dashboard.bundles.tab` (default `true`; `false` removes the second Composer run) and `sulu_dashboard.bundles.highlight_vendors` (default empty, vendor prefixes such as `acme/` for the tab to list first). See [docs/system.en.md](docs/system.en.md).
- The tab "Bundles" for administrators (permission `sulu.settings.dashboard_system`, after "System", priority -20): which packages the project requires directly and which have a newer version. Three tiles of the group `bundles`, pinned, arranged with "Customize" like those of "System": **Updates** (simple updates in green, "update without changing the composer.json", apart from new major versions in yellow, with a link "Changes" to the release notes at GitHub or GitLab; packages that changed after the check get a section of their own instead of a wrong "update available"), **Installed packages** (live from `vendor/composer/installed.json`: version, alias, origin Release / Git repository / own definition / local folder) and **Notices** (a package from a local folder or a development version is red in production, abandoned packages, versions with an alias, a check that never ran or failed with the reason, age of the check). `sulu_dashboard.bundles.highlight_vendors` lists the packages of the named vendors first and in bold. `sulu_dashboard.bundles.tab: false` removes the tab, its tiles and the second Composer run. New classes `BundlesTabProvider`, `BundlesTileWidget`, `BundlesTileData` and `ChangesLink`, new components `BundlesUpdates` and `BundlesInstalled` (the notices reuse `SystemFacts`), texts in de, en and nl. See [docs/bundles.en.md](docs/bundles.en.md).
- The tile "Condition" of the tab "System" gets the rows **Bundle updates** (green: all up to date; yellow: the number of updates and how many of them need no change of the `composer.json`, packages that changed after the check, or a check that could not run, always with a pointer to the tab "Bundles") and, only if there is one, a red row **Local or development packages** for a package from a local folder or in a development version on a server in `prod`. Both rows use the data of the tab "Bundles" (new `BundlesTileData::statusRows()` and `problems()`, so the tab and the tile say the same) and are left out with `sulu_dashboard.bundles.tab: false`. Texts in de, en and nl. See [docs/system.en.md](docs/system.en.md).

### Documentation

- Widgets: the prefix `sulu_` is a convention, not checked; defaults of the tag attributes `column` (`main`) and `priority` (0).
- New page [docs/bundles.en.md](docs/bundles.en.md) (also in German) for the tab "Bundles"; [docs/tabs.en.md](docs/tabs.en.md) tells it from the tab "Extensions".
- Tabs: title and view type must not be empty, violations stop with a `LogicException`.
- `composer.json`: support links.

## 1.6.5 - 2026-12-16

### Fixed

- `sulu:dashboard:system-check` no longer fails when PHP prints a warning at start-up on STDOUT (for example "PHP Warning: Version warning: Imagick was compiled against ImageMagick version ... in Unknown on line 0" on some shared hosts). The JSON of Composer behind it was not read, so the command said "The security check could not run: composer audit failed" and "Updates: could not be checked" although Composer had answered. A `composer.phar` is now started with `php -d display_startup_errors=0 -d display_errors=stderr` (`ComposerCommand::PHP_OPTIONS`), and `ComposerAuditRunner` and `ComposerOutdatedRunner` read the output with the new `ComposerJson::decode()`: if the output is no JSON as a whole, it is read again from the first line that starts with `{`. This works for every way of starting Composer, also for a start script set as `composer_binary`; such a script can pass the two `-d` options to PHP itself. See [docs/system.en.md](docs/system.en.md).

## 1.6.4 - 2026-11-21

### Fixed

- The hint for a large `var/log` now says to run `sulu:dashboard:system-check` again after cleaning up, like the hint for the cache. The sizes come from the last check, so the old figure stayed without a word about it (de, en, nl).

## 1.6.3 - 2026-11-20

### Fixed

- A failed update check no longer says only "exit code 1" or "exit code 100". `ComposerFailure::reason()` takes the real reason out of verbose Composer output: the exception block ("In X.php line N:") with its last lines, else the lines that are no progress messages ("Reading", "Executing command", "Downloading", "[200] ...").
- A GitHub repository of the project without a token (the API answers 403, the fallback `git clone` over SSH fails for the user of the web server) is named: "Composer needs a GitHub token for a repository of the project ...", with the way out (`auth.json` with `github-oauth`, `sulu_dashboard.system.composer_home`, or run the command over SSH). See the new section in [docs/system.en.md](docs/system.en.md).
- A failed update check is no longer silent: the tile "Versions" gets a warning row "Updates: not checked" with the reason (for a missing GitHub token a translated text with the way out). `SystemCheck::$updatesErrorCode` and the new interface `ReportsFailureCode::failureCode()` carry the code `github_auth` (de, en, nl).
- Composer started from a console command that runs in the web process (URL cron) no longer inherits `SHELL_VERBOSITY` and prints only the reason, not every step: `ComposerEnvironment` sets `SHELL_VERBOSITY=0`.

## 1.6.2 - 2026-11-20

### Fixed

- `sulu:dashboard:system-check` from a web request: Composer still stopped with "The APPDATA or COMPOSER_HOME environment variable must be set" although `APPDATA` was set for PHP. The Symfony process hands the child only the variables of `getenv()` that are also in `$_SERVER`, and a web server does not put `APPDATA` there. `ComposerEnvironment` now passes a usable home (`APPDATA` and `LOCALAPPDATA` on Windows, otherwise `HOME`) and a `COMPOSER_HOME` set by the server on explicitly.

## 1.6.1 - 2026-11-19

### Fixed

- `sulu:dashboard:system-check` from a web request (URL cron): `composer audit` and `composer outdated` stopped with "The APPDATA or COMPOSER_HOME environment variable must be set" because the PHP of a web server has no home directory (no `HOME`, on Windows no `APPDATA`/`LOCALAPPDATA`). The bundle now starts Composer with `COMPOSER_HOME` and `COMPOSER_CACHE_DIR` in `var/sulu-dashboard/composer` where the environment has no usable home (a `COMPOSER_HOME` set by the server is respected), with `COMPOSER_NO_INTERACTION=1` and, on Windows, a `SystemRoot` if it is missing. The new option `sulu_dashboard.system.composer_home` (default `null`) sets a folder that is always used.
- The reason of a failed check is no longer lost: the shortened error output of Composer (300 characters at most; no colours, no paths, no secrets) is saved with the result (`AuditResult::$detail`, `SystemCheck::$updatesError`), printed by the command ("Composer said: ...", "Updates: could not be checked: ...") and shown in the tile "Security vulnerabilities". Before, "composer outdated needs internet access" was printed for every failure.
- A failure of the network is told apart (`AuditResult::ERROR_NETWORK`): "Composer cannot fetch the security database. Check the network access of the web PHP or run the command over SSH." (de, en, nl).

### Added

- `ComposerEnvironment`, `ComposerFailure` and the interface `ReportsFailure` in `Manuxi\SuluDashboardBundle\System`; `ComposerAuditRunner` and `ComposerOutdatedRunner` take an optional `ComposerEnvironment` as their last argument.

## 1.6.0 - 2026-11-19

### Added

- The tile **Search engine details** (`sulu_seo`) shows under each ring (SEO title, meta description, preview image) "What is missing?" (de "Was fehlt?", nl "Wat ontbreekt?"): the pages and articles that lack exactly this detail, with type icon and title, newest change first. A click opens the form in the chosen language straight in the matching tab: the SEO tab (`sulu_page.page_edit_form.seo`, `sulu_article.article.edit_tabs_<group>.seo`) for title and description, the excerpt tab (`.excerpt`) for the preview image. Ten entries at first, "Show all" shows up to 50; one list open at a time. Only entries the user may see are listed. See [docs/built-in-widgets.en.md](docs/built-in-widgets.en.md).

### Changed

- `sulu_seo` is a `custom` tile now (React component `SeoDetails`, logic in `seo.js`, tested with `node --test tests/js/*.test.mjs`) and no `progress` tile any more. The data has `items[]` with `key`, `label`, `value`, `max` and `missing: {count, rows}`; the footer list "Add first" (up to five entries without meta description) is part of the new lists, there is no duplicate.
- `ContentReader::seoCoverage()` returns `missing` per detail (`seoTitle`, `seoDescription`, `excerptImage`) instead of one list; the limit per list defaults to 50 (was 5 for the one list). Same two queries as before.
- The result is saved in an own cache pool (`sulu_dashboard.system_cache`, `FilesystemAdapter`) in `var/sulu-dashboard`. New option `sulu_dashboard.system.storage_dir` (default `%kernel.project_dir%/var/sulu-dashboard`). Results in `cache.app` of earlier versions are not read any more: the tab says "never" until the command has run once.
- `SystemCheckStore` gets the new pool as its argument (the class is unchanged).
- Documentation: "Where the result is kept" and "Without a crontab: the system check as a URL cron" in [docs/system.en.md](docs/system.en.md) (with an example controller, hints on `proc_open` and `composer_binary`).

### Fixed

- `sulu:dashboard:system-check` exists in the admin **and** the website context (the `sulu.context: admin` tag is gone). A project without a crontab can start it from a controller in the website (URL cron) without overriding any service.
- The result of the command is no longer lost between the contexts or by `cache:clear`: it was saved in `cache.app`, which Sulu keeps separately per context (`var/cache/admin`, `var/cache/website`) and which `cache:clear` empties.

## 1.5.0 - 2026-11-19

### Added

- The tab **Extensions** (de "Erweiterungen", nl "Extensies") for the tiles that other bundles and the project bring: a tab of tiles (group `extensions`, own setting key `sulu_dashboard.layout.extensions`, "Customize" mode, language select, no period). It stands after "Overview" and before "Visitors" and "System" (priority 10) and exists only while the user may see at least one such tile ("no extensions, no tab"). See [docs/tabs.en.md](docs/tabs.en.md) and "Where does my tile appear?" in [docs/widgets.en.md](docs/widgets.en.md).
- Rule for the assignment, decided by the bundle itself (`WidgetRegistry::groupFor()`), the other bundles stay unchanged: a tile with its own group keeps it; a tile without a group whose class is not in the namespace `Manuxi\SuluDashboardBundle\` goes to "Extensions" (for a tagged service the class of the service counts; tiles of the project count like those of other bundles). The built-in tiles stay on the overview.
- Options `sulu_dashboard.extensions.tab` (default `true`; `false` restores the old behaviour: everything on the overview) and `sulu_dashboard.extensions.keep_on_overview` (keys of tiles of other bundles that stay on the overview).
- `ConditionalDashboardTabInterface` (`isAvailable(): bool`): a tab provider can hide its tab. `sulu:dashboard:dump --group=extensions` prints the tiles of the new tab.
- The tile **Condition** (`sulu_system_status`) is the first tile of the tab "System" (wide column, pinned). A headline ("Everything is in order" or "3 items need attention", in the colour of the worst finding) and one row with Sulu's icon (ok, warning, error) per check: vulnerabilities, abandoned packages, end of PHP security support, debug mode (red in `prod`), open migrations, failed messages, a big cache or logs, and the age of the last check. It takes over what the traffic light on the overview showed, the tiles "Last check", "Database migrations" and "Failed messages" are rows of it.
- **PHP support** in "Versions" and "Condition": the end of the security support of the running PHP minor version, from a fixed table in the code (`PhpSupport::SECURITY_UNTIL`, source php.net/supported-versions.php). Yellow half a year before the end, red after it. A test fails when the PHP that runs the tests is missing from the table.
- **Newer patch release** of Sulu and Symfony in "Versions": `sulu:dashboard:system-check` also runs `composer outdated --locked --direct --patch-only` (about ten seconds, needs internet) and saves the answer (`SystemCheck::$updates`). A failure there is no error of the command, the rows then say nothing. The output of the command names the updates.
- "Environment" shows `memory_limit`, `max_execution_time`, OPcache (yellow in `prod` if it is off), the time zone and the default language of the kernel (`RuntimeInfo`, only cheap live values, no paths or secrets).
- One component for all tiles of facts (`widgets/SystemFacts.js`, logic in `facts.js`, tested with `node --test tests/js/*.test.mjs`): flush with the card title instead of Sulu's table cells with their indent, compact rows, name left, value right, grey line below, icons, the value drops under the name in a narrow column.

### Changed

- The tile **Visitors (7 days)** (`sulu_visitors`) is no longer on the overview, because the tab "Visitors" shows the same figures in more detail. New option `sulu_dashboard.log_stats.overview_tile` (default `false`; `true` registers the tile as before). Class and key stay; a saved arrangement with the key causes no error.
- Tiles of other bundles that were on the overview before (for example ratings, glossary, DeepL quota) move to the tab "Extensions". Projects that want the old place set `sulu_dashboard.extensions.tab: false` or list single keys under `keep_on_overview`.
- `WidgetRegistry` takes two optional constructor arguments (`$extensions`, `$keepOnOverview`) and has the new methods `groupFor()` and `isForeign()`; `groupOf()` is unchanged.
- All tiles of the tab "System" are pinned to their column (wide: Condition, Vulnerabilities, Storage; narrow: Versions, Environment), so the balance does not move them. The head of the Storage tile breaks cleanly in a narrow column (the facts flush left under the total). The tile "Vulnerabilities" no longer repeats the headline with the number when it has a table (the Condition says it); the hint "composer update" is a grey line under the table.
- The tiles "Versions" and "Environment" are `custom` tiles (`SystemFacts`) and no list tiles any more. Both stay in the narrow column and may be moved by the balance.
- `SystemTileData::versions()` takes the language (for the date of the PHP support), `SystemTileData` an optional last argument `RuntimeInfo`, `SystemChecker` an optional last argument `UpdateRunnerInterface`, `SystemCheck` an optional last argument `$updates`. Results of earlier versions are still read.
- The list tile takes its icons from `facts.js` (the same ones as the facts).
- Number tiles (pages, articles, snippets, media): the indicator of Sulu's lists now comes first, then the count, then the text ("(dot) 65 published"). The indicators stand in a fixed column of two dots, the counts are right-aligned with tabular figures, so nothing steps.
- Tables in tiles ("Open drafts", list tiles with links): the pen of a row is always visible, subdued, and strong on hover. Sulu hides it until the mouse is over the row, which looked like a missing first column.

### Removed

- The tile `sulu_system` on the overview (class `SystemWidget`). Saved arrangements that still name it, and the saved places of the removed tiles `sulu_system_last_check`, `sulu_system_migrations` and `sulu_system_failed_messages`, are ignored; nothing breaks. `disabled_widgets` with these keys stays valid and does nothing.
- Unused texts of the removed rows (`system_debug_in_prod`, `system_migrations_ok`, `system_migrations_pending`, `system_migrations_error`, `system_failed_found`, `system_failed_error`, `system_not_run`, `system_stale`, `system_details`, `system_abandoned_found`). The screenshot of the small tile.

## 1.4.0 - 2026-11-19

### Added

- The tile **Storage** of the tab "System" is a tile of its own now (React component `widgets/SystemStorage.js`, wide column): the total size of the measured folders, one bar per area with size and share (`public/uploads`, `var/cache`, `var/log`, `var/storage` and every other folder in `var`, the six biggest, the rest in one row), the change since the measurement before (per folder and in total, from 1 MB on), the number and size of the media of Sulu and, always, the age of the measurement ("Measured 3 hours ago by the command ..., not live."). Free disk space is left out on purpose: on shared hosting it is the space of the whole server.
- Hints for a big `var/cache` and `var/log` (yellow bar and a short message), also as a warning row in the small tile on the overview. Options `sulu_dashboard.system.cache_limit` (default 1024 MB) and `sulu_dashboard.system.log_limit` (default 512 MB), `0` turns a hint off.
- `sulu:dashboard:system-check` now reports `var` by its subfolders, reads the number and size of the media from Sulu's media tables (`MediaStatistics`, only in the command) and keeps the measurement before inside the result (`SystemCheck::$previous`). Results of earlier versions are still read; the change appears after the second run.
- Texts in de, en and nl; tests for the report (`StorageReportTest`), the measurer, the checker, the media statistics and the pure logic of the component (`tests/js/storage.test.mjs`).

### Changed

- The tiles "Database migrations" and "Failed messages" (one sentence each) are pinned to the narrow column, so the balance does not move them into the wide one. The tile "Storage" moves to the wide column and may be moved by the balance.
- `StorageMeasurer` takes a third argument `$splitPaths` (default `['var']`) and then reports the subfolders of `var` instead of one entry `var`. `SystemChecker` and `SystemTileData` take an optional last argument (`MediaStatistics`, `StorageReport`).

## 1.3.0 - 2026-11-18

### Added

- The tab "System" for administrators, a tab of tiles like "Visitors" (group `system`, own setting key `sulu_dashboard.layout.system`, "Customize" mode, no period, no language select). Tab and every tile need the permission `sulu.settings.dashboard_system`; without it there is no tab. Tiles: **Security vulnerabilities** (wide column, pinned: Sulu table with package, installed version, CVE or advisory ID, title as a link to the source in a new tab, severity, date reported, the worst first, ten rows and "Show all"; the message "No known security vulnerabilities." without findings; below it the packages that are no longer maintained), **Last check** (age, warning for never or too old, always with the command as text), **Versions**, **Environment** (red warning for debug mode in `prod`), **Storage**, **Database migrations** and **Failed messages** (the last two only where there is something to read). See [docs/system.en.md](docs/system.en.md).
- Own permission `sulu.settings.dashboard_system` (view) under Settings; it is needed besides `sulu.settings.dashboard` for the tab and for the tile on the overview.
- Command `sulu:dashboard:system-check` for a cron job: runs `composer audit --locked` (no shell, command as a list) and measures the folders, and saves the result in the cache (`cache.app` of the admin context). Nothing slow runs in a web request. It now saves per advisory the package, the installed version, the advisory ID, CVE, title, link (only `http`/`https`), severity (`critical`, `high`, `medium`, `low`, if Composer delivers it) and the date reported, up to 200 advisories, and the abandoned packages with their replacement. A result of an older version is still read (the new fields are empty until the command runs again). Exit code 1 when the check could not run, not when vulnerabilities were found.
- Options `sulu_dashboard.system.composer_binary` (default `composer`, also a path to a `composer.phar`) and `sulu_dashboard.system.max_age` (hours until the last check counts as too old, default 48).
- List tiles: rows may carry `severity` `error`, `warning` or `ok` (Sulu's icons, a green check for `ok`); the data may carry `limit` (rows before "Show all", default 10) and `header: false` (no table head, for key/value rows). `footer.title` may be left out. Texts may be `['text' => '8.4.27']` to be shown as they are, never taken for a translation key. What the list derives from its data lives in `src/Resources/js/list.js` and is tested with `node --test tests/js/*.test.mjs`.
- New requirement `symfony/process` (always present in a Sulu project); `doctrine/doctrine-migrations-bundle` and `symfony/messenger` only under `suggest`.

### Changed

- The tile `sulu_system` on the overview is small now: a traffic light with a row per problem (or "Everything is in order"), the age of the last check and a link "Details" to the tab "System". Its key stays, so saved arrangements keep working.
- For users with the system permission the dashboard is a tab view (`#/overview`, `#/system`) and the root path `/` opens the overview, as with the tab "Visitors". Without the permission nothing changes.

## 1.2.0 - 2026-11-18

### Added

- Tile groups: `GroupedDashboardWidgetInterface` (`getGroup()`). A tile with a group appears only in the tab of that group, the overview shows only tiles without a group. `WidgetRegistry::available()` takes the group as an optional argument.
- Tabs of tiles: `TilesTabProviderInterface` (extends the tab interface) builds a tab from the tiles of a group instead of a view of another bundle. The tab is the dashboard view with the tiles of its group and the options `settingKey`, `period` and `showLocale`.
- Every tab of tiles saves its arrangement under its own user setting (`sulu_dashboard.layout.<group>`); the overview keeps `sulu_dashboard.layout`. The view reads the key from the option `settingKey`.
- Period for tabs of tiles (`getPeriods()`, `getDefaultPeriod()`): a select in the toolbar (for example 7, 30, 90, 365 days) and "Custom period ..." with a bar of two date pickers (from, to) and "Apply" above the tiles. A missing day, a start after the end and more than 366 days show an error in the bar. The choice is saved per tab as a user setting at once. Tiles get the prop `period`: `{days}` or `{from, to}` (`YYYY-MM-DD`). The overview has no period.
- `showLocale(): false` hides the language select of a tab of tiles.
- The tab "Visitors" of the log statistics is made of tiles (group `visitors`, `sulu_dashboard.log_stats.tab: tiles`, the default): eight figures in the row, five charts (page views, visitors, status stacked, time of day, response time), three top lists and the table of days, with the period (7, 30, 90, 365 days or a custom one) and the "Customize" mode. `tab: view` keeps the page of the other bundle (technical fallback).
- In the mode `tiles` the dashboard also removes the view `amoifr_log_stats.dashboard` of the log statistics (`RemovesReplacedViewsInterface`); its path (`#/log-stats`) redirects to the tab through the new view `sulu_dashboard.redirect`. Only together with the replaced menu item.
- All tiles of the tab share one request per period (`logStats.js`, `logStatsStore.js`); the tile "Visitors (7 days)" uses it too. A tile that lacks fields it expects says which ones, instead of showing zeros. The expected answer is kept in `tests/fixtures/log-stats-response.json` and tested with `node --test tests/js/*.test.mjs`. `suggest` names the version `~0.1`.
- A text in tile data that is only digits and dots ("1.204") is no longer taken for a translation key.
- The period functions live in `src/Resources/js/period.js` without React and can be tested with `node --test tests/js/*.test.mjs`.
- Display type `chart` (`WidgetTypes::CHART`): a line chart (one or two series) or a bar chart (simple or stacked) drawn as SVG without a library, with rounded axis values, thinned x labels, a tooltip per point or bar, a legend from two series on, a table of the data as a fallback, an accessible name (`role="img"`) and a message for empty data. The series colours are Sulu's own palette. Data: `{kind, stacked?, labels, series: [{label, values, color?}], unit?}`, see `docs/widgets.en.md`.
- The calculations of the chart (axis, thinning, stacking) live in `src/Resources/js/chartMath.js` without React and are tested with `node --test tests/js/*.test.mjs` in CI.
- Chart colours: Sulu's palette as it is (Sass colour functions such as `mix()` are not evaluated by the admin build). The axis labels use `$doveGray` (5.1:1 instead of 3.6:1). Stacked bars get a white 1px gap, the status chart uses green, blue, yellow and red (2xx to 5xx) and the response time blue and yellow, so neighbours differ in lightness and hue. Legend, tooltips and the table of the data stay as a second way to read the values. The Sulu 3.0 admin has no dark mode, so there is nothing to follow.
- The table of days of the tab "Visitors" is pinned to the wide column. The response time of the log statistics may be empty (`null`, which Sulu's Requester turns into `undefined`); that is no missing field.
- A list tile without a meta column (for example an empty list) no longer breaks Sulu's table.
- Screenshots: `docs/img/dashboard-visitors.de.png` (updated) and `docs/img/dashboard-period.de.png` (new).

## 1.1.0 - 2026-11-14

### Added

- Balance of the columns: once the tiles have loaded (all have their data and their size has been quiet, at most five seconds), tiles move from the end of the longer column into the shorter one as long as that makes the difference smaller. The order by priority stays in each column; later changes of height move nothing; below 520 px, where Sulu's grid stacks the columns, nothing is balanced; moved tiles fade in unless the user prefers reduced motion. Option `sulu_dashboard.layout.balance` (default true).
- Column `WidgetColumns::AUTO` (tag attribute `column: auto`): no wish, the tile goes into the shorter column.
- `PinnedDashboardWidgetInterface` (tag attribute `pinned: true`): the balance never moves such a tile to the other column. "Open drafts" and "Recent activity" are pinned.
- Tiles get the prop `cache`, an object the dashboard keeps while the page is open, so a tile that moves to the other column (and is mounted again) does not request its data twice. The visitors tile uses it.
- Customize the dashboard: the toolbar button "Customize" shows a handle on every tile (Sulu's block handle, react-sortable-hoc), an eye button to hide a tile and an arrow button to move it to the other column. "Done" ends the mode, "Reset" deletes the own arrangement so the balance decides again. The row of figures can be reordered and hidden but stays a row. Hidden tiles show dimmed while arranging and do not load their data otherwise.
- The arrangement is saved with every change as the user setting `sulu_dashboard.layout`, wins over the balance, and leaves tiles that are new since then to the balance.
- "Done", "Reset" and leaving the page send the arrangement at once instead of after the 2.5 s pause of Sulu's user store.
- The layout functions live in `src/Resources/js/layout.js` without React and can be tested with `node --test tests/js/*.test.mjs`.

## 1.0.0 - 2026-11-14

First release of SuluDashboardBundle: a start page for the Sulu 3 admin and a small interface for other bundles and projects to add tiles and tabs.

### Added

- Start page of the admin (view `sulu_dashboard.dashboard`, menu item "Dashboard") built from the components of Sulu: toolbar with the language select, a row of figures and two columns. The menu item is highlighted in every view of the dashboard.
- Option `sulu_dashboard.start_page` (default true): the dashboard owns `/` and the search of Sulu moves to `/search` (name, menu item and links unchanged); with false the dashboard is on `/dashboard`. The admin class runs last (priority -1024) so the search view exists when it is moved.
- Interface `DashboardWidgetInterface` (plus the optional `ConditionalDashboardWidgetInterface`), collected by a compiler pass. Autoconfiguration tags every implementation with `sulu_dashboard.widget`; services without the interface can be tagged by hand with `key`, `title` and `type` and are checked while the container is compiled. Display types `number`, `progress` (rings or bars, optional footer list), `list` (second line, footer) and `bars`, and `custom` for own React components (JavaScript `widgetRegistry`). Every text may be plain text, an admin translation key or a key with parameters.
- Endpoint `GET /admin/api/dashboard/widgets/{key}?locale=` per tile; an error stays inside its tile, is logged and never shows the message of the exception.
- Built-in tiles: pages, articles, snippets, media, open drafts, search engine details (rings and "Add first"), translations (with "What is missing?") and recent activity. Content figures respect the webspace and article type permissions.
- Tabs: `DashboardTabProviderInterface` (tag `sulu_dashboard.tab`) adds a whole page as a tab. With at least one visible tab the dashboard becomes a tab view ("Overview" plus one tab per provider), otherwise it stays a plain view without a tab bar. Paths work with both values of `start_page`.
- A tab can take the place of a menu item of another bundle (`ReplacesNavigationItemInterface`): the item is removed from the menu, its views and deep links stay, and the menu item of the dashboard is highlighted in them. Option `sulu_dashboard.tabs.replace_navigation` (default true).
- Optional integration with `amoifr/sulu-log-stats-bundle` (only `suggest`): the tab "Visitors" replaces its menu item "Statistics", and the tile "Visitors (7 days)" shows page views, visitors and the share of error pages. Nothing is loaded without that bundle.
- Security context `sulu.settings.dashboard` (view), under Settings. Without it Sulu behaves as before.
- Command `sulu:dashboard:dump --user=<name>` prints the tiles of a user with their data as JSON; the permissions of that user apply.
- Option `sulu_dashboard.disabled_widgets`.
- Translations in German, English and Dutch; documentation in German and English with screenshots.
