# Your own tile in 5 minutes

A tile is a small PHP class. It needs no JavaScript, no route and no template: the dashboard finds the class, loads its data when the page opens and shows it with Sulu's own components.

```
DashboardWidgetInterface
  getKey()              unique key, lower case, digits, underscores ("testimonials_stars")
  getTitle()            translation key of the admin domain, or plain text
  getType()             number | progress | list | bars | chart | custom
  getSecurityContext()  Sulu security context the user needs (view), or null
  getColumn()           row | main | side | auto
  getPriority()         order inside the column, higher first
  getData($locale)      the data in the shape of the type (see below)
```

The interface is small on purpose and only changes in major versions.

## 1. The class

```php
<?php

namespace App\Dashboard;

use Manuxi\SuluDashboardBundle\Widget\DashboardWidgetInterface;
use Manuxi\SuluDashboardBundle\Widget\WidgetColumns;
use Manuxi\SuluDashboardBundle\Widget\WidgetTypes;

final class ProjectsWidget implements DashboardWidgetInterface
{
    public function __construct(private readonly ProjectRepository $projects)
    {
    }

    public function getKey(): string { return 'projects'; }
    public function getTitle(): string { return 'app.dashboard_projects'; }
    public function getType(): string { return WidgetTypes::NUMBER; }
    public function getSecurityContext(): ?string { return 'sulu.app.projects'; }
    public function getColumn(): string { return WidgetColumns::ROW; }
    public function getPriority(): int { return 5; }

    public function getData(string $locale): array
    {
        return ['value' => $this->projects->count()];
    }
}
```

## 2. Register it

In a project nothing else is needed: with `autoconfigure: true` (the Symfony default for `src/`) every service that implements the interface becomes a tile.

Add the title to `translations/admin.en.yaml` (`app.dashboard_projects: "Projects"`). That is all.

## Texts and links in tile data

- Every text of a tile (titles, labels, rows, notes, `empty`, footer) may be an admin translation key, plain text or `['key' => ..., 'parameters' => [...]]`. Text that looks like a key (words joined by dots without spaces, such as `app.dashboard_projects`) goes through Sulu's translation, a key that does not exist is shown as it is. Anything else, such as `Berlin` or `Hall 3`, is shown unchanged. A text that must never be taken for a key although it looks like one (a version such as `8.4.27`) is passed as `['text' => '8.4.27']`.
- A link is never a URL but a Sulu view with attributes: `['view' => 'sulu_page.page_edit_form', 'attributes' => ['id' => $id, 'webspace' => 'your_webspace', 'locale' => $locale]]`.
- An error in `getData()` stays inside its tile: it is logged and the tile shows a message. Nothing is swallowed silently, and the message of the exception is never sent to the browser.

## The display types

### number

A figure with a label. The optional parts split it by state; `state` is a workflow place (`published`, `draft`, `unpublished`, `review`) and shows Sulu's publish indicator. Meant for `WidgetColumns::ROW`.

```php
return [
    'value' => 42,
    'parts' => [
        ['label' => 'app.dashboard_live', 'count' => 40, 'state' => 'published'],
        ['label' => 'app.dashboard_with_changes', 'count' => 2, 'state' => 'draft'],
    ],
];
```

### progress

Values against a maximum, as rings (default) or bars (`'display' => 'bar'`). `skin` of a bar: `progress`, `success`, `warning`, `error`.

```php
return [
    'text' => 'Characters used this month',
    'display' => 'ring',
    'items' => [
        ['label' => 'Characters', 'value' => 120000, 'max' => 500000, 'text' => '120,000 of 500,000'],
    ],
    // optional: a short list of links below, for example "Add first"
    'footer' => ['title' => 'app.dashboard_add_first', 'rows' => [['title' => 'About us', 'icon' => 'su-webspace', 'link' => ['view' => '...', 'attributes' => []]]]],
];
```

A text may also be `['key' => 'app.dashboard_hint', 'parameters' => ['count' => 3]]` for a translation with parameters.

### list

A short table with a link per row (pen button). Ten rows are shown, the rest on demand. `text` is an optional grey second line under the title (for example a place), `meta` a second column. An optional `footer` works as with `progress`. A row may carry `'severity' => 'error'` (red title), `'warning'` or `'ok'` (green check): Sulu's icon is shown in front of it. `'header' => false` in the data leaves out the table head, for rows that are key and value ("PHP", "8.4") where "Title" would be a wrong column heading (default: a head with "Title"). `footer.title` may be left out. `'limit' => 20` in the data sets the number of rows shown before "Show all" (default 10).

```php
return [
    'empty' => 'app.dashboard_nothing_to_do', // shown without rows
    'rows' => [
        [
            'title' => 'Contact form',
            'text' => 'Footer snippet',
            'meta' => '12 Nov 2026',
            'state' => 'unpublished',
            'link' => ['view' => 'sulu_snippet.snippet.edit_tabs', 'attributes' => ['id' => $id, 'locale' => $locale]],
        ],
    ],
    'footer' => ['title' => ['key' => 'app.dashboard_unpublished', 'parameters' => ['count' => 34]], 'rows' => [['title' => 'All unpublished', 'link' => ['view' => 'app.list', 'attributes' => []]]]],
];
```

### bars

Bars that compare values with each other, for example ratings. The longest bar is the highest value unless `max` is given.

```php
return [
    'items' => [
        ['label' => '5 stars', 'value' => 12],
        ['label' => '4 stars', 'value' => 5, 'link' => ['view' => 'app.testimonials_list', 'attributes' => []]],
    ],
];
```

### chart

A line chart (one or two series) or a bar chart (simple or stacked), drawn as SVG without a library. The chart takes the width of the tile, rounds the axis to pleasant values (always including zero), thins out the labels of the x axis when there are many, shows a tooltip per point or bar, a legend from two series on, and the numbers as a table under "Show data as a table". Without labels or series the tile says that there are no entries.

```php
return [
    'kind' => 'line',                 // line (default) | bar
    'stacked' => false,               // only for bar with at least two series
    'labels' => ['1 Nov', '2 Nov', '3 Nov'],
    'series' => [
        ['label' => 'Page views', 'values' => [120, 98, 143]],
        ['label' => 'Visitors', 'values' => [40, 35, 51], 'color' => 'green'],
    ],
    'unit' => 'ms',                   // optional, shown in the tooltips, the table and above the axis
];
```

- `values` has one number per label. Something that is not a number (`null`) is a gap in a line and zero in a bar.
- `color` is optional: `blue`, `green`, `yellow`, `red`, `gray` (Sulu's own colours) or a hex colour like `#52b6ca`. Without it the series take the five colours in this order.
- The title of the tile, `label` of a series and `unit` may be plain text, an admin translation key or `['key' => ..., 'parameters' => [...]]`. The labels of the x axis are shown as they are.
- More than two series work, but the chart stays readable best with up to two (line) or up to five (stacked bars).

### custom

Your own React component for everything the types above cannot show. `getData()` still delivers the data. The component is registered in the `widgetRegistry` under the key of the tile (like a view in Sulu's `viewRegistry`):

```js
import {widgetRegistry} from 'sulu-dashboard-bundle';
import Card from 'sulu-admin-bundle/components/Card';

function Projects({widget, data, locale, locales, router, options}) {
    return <Card>{data.value}</Card>;
}

widgetRegistry.add('projects', Projects);
```

Add the package to `assets/admin/package.json` (`"sulu-dashboard-bundle": "file:../../vendor/manuxi/sulu-dashboard-bundle/src/Resources/js"`) and import your file in `app.js` after `sulu-dashboard-bundle`. Use Sulu's `Card` as the frame, so the tile looks like the others.

## Place and permissions

- `WidgetColumns::ROW`: row of figures on top, all tiles of equal height.
- `WidgetColumns::MAIN` and `WidgetColumns::SIDE`: a wide (two thirds) and a narrow column, tiles stack. If one column is empty, the other uses the full width. The column is a wish, see "Balance of the columns" below.
- `WidgetColumns::AUTO`: no wish. The tile goes into the column that is shorter at that moment. Use it when the tile fits both columns.
- Choosing the column: put wide content (tables, lists with several columns) in `MAIN`, narrow content (short lists, bars, rings, status) in `SIDE`. Tiles of a column stand in the order of `getPriority()`, highest first.
- `getSecurityContext()`: the user sees the tile only with the view permission for this context. The data endpoint checks it again, so a user without permission cannot request the data either. `null` means everyone who may open the dashboard. Content of its own (pages, entries) must be filtered by the permissions of the user inside `getData()`.
- Keys starting with `sulu_` belong to the tiles of this bundle. This is a convention the code does not check; name tiles of your own with your own prefix (`app_`, `your_bundle_`).
- Switch a tile off in the configuration: `sulu_dashboard.disabled_widgets: ['sulu_activities']`.

## Where does my tile appear?

| Your tile | Place |
|---|---|
| implements `GroupedDashboardWidgetInterface` | in the tab of that group, nowhere else |
| no group, class in another bundle or in the project | in the tab **Extensions** (only if the user may see it; otherwise there is no such tab) |
| no group, class from this bundle | on the overview |

You do not have to do anything for this. If your tile should stay on the overview anyway, list its key under `sulu_dashboard.extensions.keep_on_overview`; `sulu_dashboard.extensions.tab: false` restores the old behaviour (everything on the overview). See [Tabs](tabs.en.md).

## A tile that is only shown sometimes

Implement `ConditionalDashboardWidgetInterface` (adds `isAvailable(): bool`), for example when an API key is missing.

## A tile from another bundle (optional dependency)

A bundle that brings a tile should not force the dashboard on its users. Put the dashboard only under `suggest` and load the tile services only when it is installed. `ContainerBuilder::willBeAvailable()` is Symfony's way for exactly this:

```php
// composer.json of your bundle
"suggest": { "manuxi/sulu-dashboard-bundle": "Shows a tile with ... on the dashboard" },
"require-dev": { "manuxi/sulu-dashboard-bundle": "^1.0" }
```

```php
// DependencyInjection/YourBundleExtension.php
use Manuxi\SuluDashboardBundle\Widget\DashboardWidgetInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

public function load(array $configs, ContainerBuilder $container): void
{
    // ...
    if (ContainerBuilder::willBeAvailable('manuxi/sulu-dashboard-bundle', DashboardWidgetInterface::class, ['your-vendor/your-bundle'])) {
        $loader->load('dashboard.yaml');
    }
}
```

```yaml
# Resources/config/dashboard.yaml
services:
    Your\Bundle\Dashboard\StarsWidget:
        autoconfigure: true
        arguments: ['@your_bundle.repository']
```

Without the dashboard the class `StarsWidget` is never loaded, so `implements DashboardWidgetInterface` causes no error. `willBeAvailable` is only true when the package is really installed, not when it merely lies in `vendor/` as a dev dependency of another package.

If the interface changes in a major version, a bundle can exclude old versions with `conflict`.

### Without any PHP dependency: the tag

A service that does not implement the interface can still be a tile. It needs a public method `getData(string $locale): array` and the tag `sulu_dashboard.widget` with the attributes `key`, `title` and `type` (optional: `column`, `priority`, `security_context`; without `column` the tile is in `main`, without `priority` it is 0). Instead of an attribute, the class may also have the method of the same name (`getKey()`, ...). If the dashboard is not installed, the tag is ignored.

```yaml
services:
    Your\Bundle\Dashboard\StarsWidget:
        tags:
            - { name: sulu_dashboard.widget, key: testimonials_stars, title: your_bundle.stars, type: bars, column: side, priority: 20, security_context: sulu.testimonials }
```

The compiler pass checks the tag while the container is compiled (key, type, column, duplicates) and names the service in the error message. Tiles that implement the interface are checked when the dashboard is first used (and by `sulu:dashboard:dump`).

## Adding entries to "Open drafts"

The tile "Open drafts" lists pages and articles itself. A bundle can add other kinds of content (events, reviews, ...) with a provider: the entries appear in the table, the kind of content gets an entry in the type filter, and the pen button opens the edit form of the bundle.

```php
use Manuxi\SuluDashboardBundle\Widget\OpenItemsProviderInterface;

final class OpenEventsProvider implements OpenItemsProviderInterface
{
    public function getResourceKey(): string { return 'events'; }            // unique; "pages" and "articles" are taken
    public function getTitle(): string { return 'sulu_event.events'; }       // plural name for the filter
    public function getIcon(): string { return 'su-calendar'; }              // icon of Sulu's icon font
    public function getEditView(): string { return 'sulu_event.event.edit_tabs'; }
    public function getSecurityContext(): ?string { return 'sulu.events.events'; }

    public function getOpenItems(string $locale, int $limit): array
    {
        return [
            ['id' => '7', 'title' => 'Summer fest', 'workflowPlace' => 'draft', 'changed' => '2026-12-01 10:30:00'],
        ];
    }
}
```

- `getOpenItems()` returns at most `$limit` entries that are not live (`unpublished`, `draft`, `review` or `review_draft`, as in Sulu's workflow). Required for each entry: `id`, `title`, `workflowPlace` and `changed` (`2026-12-01 10:30:00` or ISO 8601). Optional: `changerId` and `changer` (for "Only mine" and the tooltip), `typeTitle` (text of the column "Type", for example the title of the template; without it the name of the kind of content is shown) and `editAttributes` (further attributes of the edit view).
- The tile opens the view from `getEditView()` with the attributes `id` and `locale` plus the `editAttributes` of the entry.
- The tile checks the permission from `getSecurityContext()` (view) itself: without it the provider is not asked and the kind of content is not offered. `null` means everyone who may use the dashboard. Permissions of single entries (a webspace, a category) are up to the provider.
- Every provider has its own limit of 50 entries, so a kind of content with few changes does not vanish behind many pages. If a provider throws, the exception is logged and the kind of content is left out; pages and articles stay. A taken or duplicate key, however, is an error in the bundle and makes the tile fail with an error message.
- As with tiles, `autoconfigure: true` is enough; the tag is `sulu_dashboard.open_items_provider`. Unlike tiles there is no variant without the interface. So put the provider in the conditionally loaded `dashboard.yaml` (see above, `willBeAvailable` with `OpenItemsProviderInterface::class`) and the dashboard stays an optional dependency.

## Checking a tile without a login

```bash
php bin/console sulu:dashboard:dump --user=admin --locale=en
php bin/console sulu:dashboard:dump --user=admin --widget=projects
php bin/console sulu:dashboard:dump --user=admin --group=visitors
```

With `--group` it prints the tiles of a tab of tiles instead of those of the overview. The command prints the tiles the user sees with their data as JSON. An error in a tile appears as `error` and sets the exit code to 1.

## Balance of the columns

Tiles load one by one, so the two columns would end at different heights and leave a gap. That is why the dashboard balances them once, in the browser:

1. It waits until all tiles have their data and their size has been quiet for a moment (at most five seconds).
2. It measures the tiles. As long as the end of the longer column has a tile that is smaller than the difference of the two columns, that tile moves into the shorter column. The order by `getPriority()` stays inside each column.
3. That is all. Later changes of height (a list is opened, "Show all") do not move anything again, so nothing jumps while someone works. With reduced motion in the system settings, moved tiles appear without a fade.

Below a window width of 520 px Sulu's grid puts the columns under each other, and nothing is balanced.

- `isPinned()`: a tile that implements `PinnedDashboardWidgetInterface` and returns `true` is never moved to the other column. The built-in tiles "Open drafts" and "Recent activity" are pinned, so they stay where people look for them. For a tile without PHP dependency use the tag attribute `pinned: true`.
- Switch the balance off with `sulu_dashboard.layout.balance: false`. Then nothing is measured: every tile stays in its column, tiles with `auto` are spread evenly by number.
- A user who has arranged the tiles ([Customize the dashboard](customize.en.md)) is not affected: that arrangement wins. Tiles that are new since then are placed by the rules above.
- A tile with its own React component that loads more data after mounting should keep it in the `cache` prop (an object the dashboard keeps while the page is open): moving a tile to the other column mounts the component again, and the cache saves the second request.
