<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\Widget\Bundles;

use Closure;
use Manuxi\SuluDashboardBundle\System\ComposerPackagesRunner;
use Manuxi\SuluDashboardBundle\System\InstalledPackages;
use Manuxi\SuluDashboardBundle\System\PackagesRunnerInterface;
use Manuxi\SuluDashboardBundle\System\SystemCheck;
use Manuxi\SuluDashboardBundle\System\SystemCheckStore;
use Manuxi\SuluDashboardBundle\Widget\System\SystemTileData;

/**
 * The data of the tab "Bundles" (one method per tile).
 *
 * Two sources: the installed packages are read live (InstalledPackages, cheap, nothing runs), the newer versions come from
 * the result of the console command (sulu:dashboard:system-check, cron). Composer does not say which commit the result was
 * made for, so a package whose installed version is no longer the one of the result is marked "changed since the check":
 * it never gets a wrong "update available". Packages the user named in sulu_dashboard.bundles.highlight_vendors come first
 * and are marked in both lists.
 *
 * @phpstan-import-type Package from InstalledPackages
 */
final class BundlesTileData
{
    /** names shown in a row of the notices before "and n more" */
    private const MAX_NAMES = 5;

    /** @var list<string> */
    private array $highlight;

    /**
     * @param list<string> $highlightVendors prefixes such as "acme/": the packages whose name starts with one are listed first
     */
    public function __construct(
        private readonly InstalledPackages $installed,
        private readonly SystemCheckStore $store,
        array $highlightVendors,
        private readonly string $environment,
        private readonly int $maxAgeHours = 48,
        private readonly ?Closure $now = null,
    ) {
        $this->highlight = array_values(array_filter(array_map(static fn (string $prefix): string => strtolower(trim($prefix)), $highlightVendors), static fn (string $prefix): bool => '' !== $prefix));
    }

    /**
     * Tile "Updates": the direct packages with a newer version, a simple update (kind "safe": inside the constraint of the
     * composer.json) apart from a new major version (kind "major", needs a change of the composer.json), and the packages
     * that changed after the check (kind "changed").
     *
     * state: never | unavailable (the check could not run, "reason" and "detail" say why) | ok (nothing newer) | updates.
     *
     * @return array<string, mixed>
     */
    public function updates(): array
    {
        $check = $this->store->load();
        $data = [
            'state' => 'never',
            'command' => SystemTileData::COMMAND,
            'checkedAt' => null === $check ? null : date('c', $check->checkedAt),
            'reason' => null,
            'detail' => null,
            'counts' => ['total' => 0, 'safe' => 0, 'major' => 0, 'changed' => 0],
            'updates' => [],
        ];

        if (null === $check || (null === $check->packages && null === $check->packagesError)) {
            return $data;
        }

        if (null === $check->packages) {
            $data['state'] = 'unavailable';
            if (ComposerPackagesRunner::ERROR_GITHUB_AUTH === $check->packagesErrorCode) {
                $data['reason'] = 'sulu_dashboard.system_updates_error_github_auth';
            } else {
                $data['detail'] = $check->packagesError;
            }

            return $data;
        }

        $updates = $this->updateEntries($check);
        foreach ($updates as $update) {
            ++$data['counts'][$update['kind']];
        }
        $data['counts']['total'] = $data['counts']['safe'] + $data['counts']['major'];
        $data['state'] = [] === $updates ? 'ok' : 'updates';
        $data['updates'] = $updates;

        return $data;
    }

    /**
     * Tile "Installed packages": the direct packages as they are installed right now. "problem": a package from a folder of
     * the disk or a development version on a server in production.
     *
     * @return array<string, mixed>
     */
    public function installed(): array
    {
        $packages = [];
        foreach ($this->installed->all() as $package) {
            $packages[] = [
                'name' => $package['name'],
                'version' => $package['version'],
                'alias' => $package['alias'],
                'origin' => $package['origin'],
                'highlight' => $this->isHighlighted($package['name']),
                'problem' => $this->isProblem($package),
            ];
        }

        usort($packages, static fn (array $a, array $b): int => [!$a['highlight'], $a['name']] <=> [!$b['highlight'], $b['name']]);

        return ['total' => \count($packages), 'packages' => $packages];
    }

    /**
     * Tile "Notices": the things worth a look, as rows of a tile of facts (see SystemTileData): a check that never ran or
     * failed, packages from a folder of the disk or in a development version (red in production), packages that are no
     * longer maintained, versions with an alias, packages that changed after the check, and the age of the check.
     *
     * status: ok | warning | error, like the tile "Condition" of the tab "System".
     *
     * @return array<string, mixed>
     */
    public function notices(): array
    {
        $check = $this->store->load();
        $live = $this->installed->all();
        $prod = $this->isProduction();
        $rows = [];

        if (null === $check || (null === $check->packages && null === $check->packagesError)) {
            $rows[] = $this->row(SystemTileData::SEVERITY_WARNING, 'sulu_dashboard.bundles_check', 'sulu_dashboard.bundles_check_never', ['key' => 'sulu_dashboard.bundles_check_never_hint', 'parameters' => ['command' => SystemTileData::COMMAND]]);
        } elseif (null === $check->packages) {
            $reason = ComposerPackagesRunner::ERROR_GITHUB_AUTH === $check->packagesErrorCode ? 'sulu_dashboard.system_updates_error_github_auth' : ['text' => (string) $check->packagesError];
            $rows[] = $this->row(SystemTileData::SEVERITY_WARNING, 'sulu_dashboard.bundles_check', 'sulu_dashboard.bundles_check_failed', $reason);
        }

        $paths = $this->names(array_filter($live, static fn (array $package): bool => InstalledPackages::ORIGIN_PATH === $package['origin']));
        if ([] !== $paths) {
            $rows[] = $this->row($prod ? SystemTileData::SEVERITY_ERROR : null, 'sulu_dashboard.bundles_path', $this->count(\count($paths)), $this->namesText($prod ? 'sulu_dashboard.bundles_path_prod_hint' : 'sulu_dashboard.bundles_path_hint', $paths));
        }

        $development = $this->names(array_filter($live, static fn (array $package): bool => InstalledPackages::ORIGIN_PATH !== $package['origin'] && self::isDevelopment($package['version'])));
        if ([] !== $development) {
            $rows[] = $this->row($prod ? SystemTileData::SEVERITY_ERROR : null, 'sulu_dashboard.bundles_dev', $this->count(\count($development)), $this->namesText($prod ? 'sulu_dashboard.bundles_dev_prod_hint' : 'sulu_dashboard.bundles_dev_hint', $development));
        }

        $abandoned = $this->abandoned($check, $live);
        if ([] !== $abandoned) {
            $rows[] = $this->row(SystemTileData::SEVERITY_WARNING, 'sulu_dashboard.bundles_abandoned', $this->count(\count($abandoned)), $this->namesText('sulu_dashboard.bundles_abandoned_hint', $abandoned));
        }

        $changed = null === $check ? [] : array_column(array_filter($this->updateEntries($check), static fn (array $update): bool => 'changed' === $update['kind']), 'package');
        if ([] !== $changed) {
            $rows[] = $this->row(SystemTileData::SEVERITY_WARNING, 'sulu_dashboard.bundles_changed', $this->count(\count($changed)), $this->namesText('sulu_dashboard.bundles_changed_hint', $changed, ['command' => SystemTileData::COMMAND]));
        }

        $aliases = [];
        foreach ($live as $package) {
            if (null !== $package['alias']) {
                $aliases[] = $package['name'] . ' (' . $package['alias'] . ')';
            }
        }
        if ([] !== $aliases) {
            $rows[] = $this->row(null, 'sulu_dashboard.bundles_alias', $this->count(\count($aliases)), $this->namesText('sulu_dashboard.bundles_alias_hint', $aliases));
        }

        $rows[] = $this->lastCheckRow($check);

        $errors = \count(array_filter($rows, static fn (array $row): bool => SystemTileData::SEVERITY_ERROR === $row['severity']));
        $warnings = \count(array_filter($rows, static fn (array $row): bool => SystemTileData::SEVERITY_WARNING === $row['severity']));

        return [
            'status' => $errors > 0 ? SystemTileData::SEVERITY_ERROR : ($warnings > 0 ? SystemTileData::SEVERITY_WARNING : SystemTileData::SEVERITY_OK),
            'headline' => $errors + $warnings > 0
                ? ['key' => 'sulu_dashboard.system_attention', 'parameters' => ['count' => $errors + $warnings]]
                : 'sulu_dashboard.system_all_good',
            'rows' => $rows,
        ];
    }

    /**
     * The rows this tab adds to the tile "Condition" of the tab "System" (the same data as the tiles of this tab, so both say
     * the same): "Bundle updates" (green: all up to date, yellow: the number and how many of them need no change of the
     * composer.json, yellow: the check could not run) and, only if there is one, a red row for packages from a folder of the
     * disk or in a development version on a server in production. Without a result of the check there is no row of updates
     * (the tile "Condition" already says that nothing was checked).
     *
     * @return list<array<string, mixed>>
     */
    public function statusRows(): array
    {
        $rows = [];

        $updates = $this->updatesStatusRow();
        if (null !== $updates) {
            $rows[] = $updates;
        }

        $problems = $this->problems();
        if ([] !== $problems) {
            $rows[] = $this->row(SystemTileData::SEVERITY_ERROR, 'sulu_dashboard.bundles_status_problem', $this->count(\count($problems)), $this->namesText('sulu_dashboard.bundles_status_problem_hint', $problems));
        }

        return $rows;
    }

    /**
     * The names of the packages from a folder of the disk or in a development version, on a server in production only.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $names = [];
        foreach ($this->installed->all() as $package) {
            if ($this->isProblem($package)) {
                $names[] = $package['name'];
            }
        }
        sort($names);

        return $names;
    }

    /**
     * @return array<string, mixed>|null null: nothing to say yet (the check never ran or is older than the tab)
     */
    private function updatesStatusRow(): ?array
    {
        $title = 'sulu_dashboard.bundles_status_updates';
        $updates = $this->updates();

        if ('unavailable' === $updates['state']) {
            return $this->row(SystemTileData::SEVERITY_WARNING, $title, 'sulu_dashboard.system_updates_unchecked', $updates['reason'] ?? ['text' => (string) $updates['detail']]);
        }

        if ('ok' === $updates['state']) {
            return $this->row(SystemTileData::SEVERITY_OK, $title, 'sulu_dashboard.bundles_status_updates_none');
        }

        if ('updates' !== $updates['state']) {
            return null;
        }

        $counts = $updates['counts'];
        if (0 === $counts['total']) {
            // only packages that changed after the check: no update is known, but the result is out of date
            return $this->row(SystemTileData::SEVERITY_WARNING, $title, 'sulu_dashboard.bundles_changed', ['key' => 'sulu_dashboard.bundles_status_updates_changed_hint', 'parameters' => ['command' => SystemTileData::COMMAND]]);
        }

        return $this->row(SystemTileData::SEVERITY_WARNING, $title, ['key' => 'sulu_dashboard.bundles_status_updates_count', 'parameters' => ['count' => $counts['total']]], ['key' => 'sulu_dashboard.bundles_status_updates_hint', 'parameters' => ['safe' => $counts['safe']]]);
    }

    /**
     * The newer versions of the result, matched against what is installed now. A package that is no longer a direct package
     * is left out (the result is older than a change of the composer.json). Without a readable list of the installed
     * packages nothing can be matched, so the result is taken as it is.
     *
     * @return list<array{package: string, installed: string, latest: string, kind: string, highlight: bool, link: string|null}>
     */
    private function updateEntries(SystemCheck $check): array
    {
        $live = [];
        foreach ($this->installed->all() as $package) {
            $live[$package['name']] = $package;
        }

        $entries = [];
        foreach ($check->packages ?? [] as $update) {
            $package = $live[$update['package']] ?? null;
            if ([] !== $live && null === $package) {
                continue;
            }

            $changed = null !== $package && self::plain($package['version']) !== self::plain($update['installed']);
            $link = ChangesLink::forSource($update['source']) ?? ChangesLink::forSource($package['source'] ?? null) ?? ChangesLink::forSource($package['homepage'] ?? null);

            $entries[] = [
                'package' => $update['package'],
                'installed' => $update['installed'],
                'latest' => $update['latest'],
                'kind' => $changed ? 'changed' : (PackagesRunnerInterface::STATUS_SAFE === $update['status'] ? 'safe' : 'major'),
                'highlight' => $this->isHighlighted($update['package']),
                'link' => $link,
            ];
        }

        usort($entries, static fn (array $a, array $b): int => [!$a['highlight'], $a['package']] <=> [!$b['highlight'], $b['package']]);

        return $entries;
    }

    /**
     * Packages the audit and the check of updates call abandoned, as far as they are direct packages.
     *
     * @param list<Package> $live
     *
     * @return list<string>
     */
    private function abandoned(?SystemCheck $check, array $live): array
    {
        if (null === $check) {
            return [];
        }

        $direct = array_column($live, 'name');
        $names = [];
        foreach ($check->audit->abandoned as $entry) {
            if (\in_array($entry['package'], $direct, true)) {
                $names[] = $entry['package'];
            }
        }
        foreach ($check->packages ?? [] as $update) {
            if ($update['abandoned']) {
                $names[] = $update['package'];
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * @return array<string, mixed>
     */
    private function lastCheckRow(?SystemCheck $check): array
    {
        $title = 'sulu_dashboard.system_last_check';
        $parameters = ['command' => SystemTileData::COMMAND];

        if (null === $check) {
            return $this->row(SystemTileData::SEVERITY_WARNING, $title, 'sulu_dashboard.system_never', ['key' => 'sulu_dashboard.bundles_check_never_hint', 'parameters' => $parameters]);
        }

        $age = max(0, $this->time() - $check->checkedAt);

        return $age > $this->maxAgeHours * 3600
            ? $this->row(SystemTileData::SEVERITY_WARNING, $title, SystemTileData::ageText($age), ['key' => 'sulu_dashboard.system_stale_hint', 'parameters' => $parameters])
            : $this->row(SystemTileData::SEVERITY_OK, $title, SystemTileData::ageText($age), ['key' => 'sulu_dashboard.system_refresh_hint', 'parameters' => $parameters]);
    }

    private function isHighlighted(string $name): bool
    {
        $name = strtolower($name);
        foreach ($this->highlight as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A package from a folder of the disk or in a development version on a server in production.
     *
     * @param Package $package
     */
    private function isProblem(array $package): bool
    {
        return $this->isProduction() && (InstalledPackages::ORIGIN_PATH === $package['origin'] || self::isDevelopment($package['version']));
    }

    private function isProduction(): bool
    {
        return 'prod' === $this->environment;
    }

    private static function isDevelopment(string $version): bool
    {
        return str_starts_with($version, 'dev-') || str_ends_with($version, '-dev');
    }

    /**
     * "v1.8.7" and "1.8.7" are the same version.
     */
    private static function plain(string $version): string
    {
        return (string) preg_replace('/^v(?=\d)/i', '', trim($version));
    }

    /**
     * @param iterable<Package> $packages
     *
     * @return list<string>
     */
    private function names(iterable $packages): array
    {
        $names = [];
        foreach ($packages as $package) {
            $names[] = $package['name'];
        }

        return $names;
    }

    /**
     * A text with the names of some packages: the first ones, then "+ n" (no words, so every language reads it).
     *
     * @param list<string>          $names
     * @param array<string, string> $parameters
     *
     * @return array{key: string, parameters: array<string, string>}
     */
    private function namesText(string $key, array $names, array $parameters = []): array
    {
        $shown = \array_slice($names, 0, self::MAX_NAMES);
        $more = \count($names) - \count($shown);

        return ['key' => $key, 'parameters' => ['names' => implode(', ', $shown) . ($more > 0 ? ', … +' . $more : '')] + $parameters];
    }

    /**
     * @return array{key: string, parameters: array{count: int}}
     */
    private function count(int $count): array
    {
        return ['key' => 'sulu_dashboard.bundles_count', 'parameters' => ['count' => $count]];
    }

    private function time(): int
    {
        return null === $this->now ? time() : (int) ($this->now)();
    }

    /**
     * @param string|array<string, mixed>      $title
     * @param string|array<string, mixed>|null $value
     * @param string|array<string, mixed>|null $text
     *
     * @return array<string, mixed>
     */
    private function row(?string $severity, string|array $title, string|array|null $value = null, string|array|null $text = null): array
    {
        return ['title' => $title, 'value' => $value, 'text' => $text, 'severity' => $severity];
    }
}
