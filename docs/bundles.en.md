# The tab "Bundles"

For administrators: which packages the project installs directly, and which of them have a newer version. The tab answers "What is installed, and what is outdated?", while the tab [System](system.en.md) answers "Is the server healthy?". It stands after "System" and, like it, only appears for users with the permission `sulu.settings.dashboard_system`, because lists of versions help an attacker. Nothing of it is on the overview.

**Not the tab "Extensions":** "Extensions" shows tiles that other bundles bring (ratings, glossary ...). "Bundles" shows the Composer packages of the project themselves: versions, not content.

## Layout

Like "System", the tab is made of tiles (group `bundles`). With "Customize" they can be arranged, hidden and reset; the arrangement is saved per user (`sulu_dashboard.layout.bundles`). The tab has neither a period nor a language select. The tiles are pinned to their column.

| Tile | Column | Content |
|---|---|---|
| Updates (`sulu_bundles_updates`) | wide, first | the direct packages with a newer version, see below |
| Installed packages (`sulu_bundles_installed`) | wide | all direct packages as they are installed right now: name, version, origin |
| Notices (`sulu_bundles_notices`) | narrow | what deserves a look, see below |

"Direct" means what the `composer.json` of the project requires (`require` and, where it is installed, `require-dev`; without `php` and `ext-*`), all types, no filter for bundles: Sulu and Symfony packages as well as your own bundles. Packages these pull in are never listed.

## The tile "Updates"

The headline says how many updates there are and how many of them need no change of the `composer.json` ("6 updates, 5 of them without changing the composer.json"). Below, the packages are in up to three sections, each a table with the package, "installed → latest" and a link "Changes":

- **Update without changing the composer.json** (green): the newer version stays inside the constraint of your `composer.json`. One command is enough: `composer update vendor/package`.
- **New major version** (yellow): the constraint has to change, often the code of the site as well. Read the changes first.
- **Changed since the check** (only if it applies): the installed version is no longer the one the check knew, for example because someone ran `composer update` afterwards. These packages are not counted as updates and get no "update available" until the check has run again.

"Changes" links to the release notes of the package: `…/releases` at GitHub, `…/-/releases` at GitLab, opened in a new tab. It is built from the source address Composer reports; for any other host there is no link. Each section shows ten rows, with "Show all" for the rest. Without any update the tile says "All packages are up to date." and when it was checked.

The list comes from the last run of `sulu:dashboard:system-check` (see [System](system.en.md), "A second Composer run"). Until it has run, the tile says that the check never ran and names the command; if the run failed it says why (a missing GitHub token has a text with the way out).

## The tile "Installed packages"

All direct packages as they are installed right now (read from `vendor/composer/installed.json`, no cron job needed), each with its version and its origin:

| Origin | Meaning |
|---|---|
| Release | a normal version from Packagist or another Composer repository |
| Git repository | built from a Git repository that your `composer.json` names |
| Own definition | a package the `composer.json` defines itself (`"type": "package"`) |
| Local folder | a folder on the disk (`path` repository) |

A development version that Composer treats as a release (`dev-main as 1.6.5`) shows the version and, below it in grey, "counts as 1.6.5". The tile shows the first 15 rows, with "Show all" for the rest. Packages of the vendors in `highlight_vendors` come first and are bold.

## The tile "Notices"

A tile of facts like "Condition" of the tab System: a headline ("Everything is in order" or "2 items need attention") and one row per finding. Rows appear only where they apply:

- **Check for new versions:** never ran or failed (with the reason).
- **Packages from a local folder** and **development versions** (`dev-…`): **red in production**, because a server should run published versions. On a development machine they are normal and shown without a colour.
- **No longer maintained:** abandoned direct packages (from `composer audit` and from the check of versions), yellow.
- **Changed since the check:** see above, yellow, with the command to run the check again.
- **Versions with an alias:** which development versions count as which release (information).
- **Last check:** how long ago it ran, yellow when it is older than `sulu_dashboard.system.max_age` hours.

The tile "Condition" of the tab [System](system.en.md) repeats two of these findings so that they are seen without opening this tab: a row **Bundle updates** (the number, and how many of them need no change of the `composer.json`) and, in production only, a red row for packages from a local folder or in a development version. They disappear together with the tab (`sulu_dashboard.bundles.tab: false`).

## Configuration

```yaml
sulu_dashboard:
    bundles:
        tab: true                  # false: no tab and no second Composer run in sulu:dashboard:system-check
        highlight_vendors: []      # vendor prefixes listed first and in bold, e.g. ['acme/'] for your own bundles; empty: nobody
```

`highlight_vendors` works in "Updates" and "Installed packages": the packages whose name starts with one of the prefixes come first. The default is empty; nothing about your vendors is built in.

## Permission and what is shown

The same permission as the tab System: `sulu.settings.dashboard_system`. Without it there is no tab, and the tiles are neither listed nor served by the API. Shown are package names, versions, the kind of origin and a link to a public release page; no paths of the server, no addresses with user names, no tokens.
