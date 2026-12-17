<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\Widget\Bundles;

use InvalidArgumentException;
use Manuxi\SuluDashboardBundle\Admin\DashboardAdmin;
use Manuxi\SuluDashboardBundle\Widget\GroupedDashboardWidgetInterface;
use Manuxi\SuluDashboardBundle\Widget\PinnedDashboardWidgetInterface;
use Manuxi\SuluDashboardBundle\Widget\WidgetColumns;
use Manuxi\SuluDashboardBundle\Widget\WidgetTypes;

/**
 * One tile of the tab "Bundles". One class, registered once per entry of {@see TILES}; the data comes from
 * {@see BundlesTileData}. All of them need the permission {@see DashboardAdmin::SYSTEM_SECURITY_CONTEXT}.
 */
final class BundlesTileWidget implements GroupedDashboardWidgetInterface, PinnedDashboardWidgetInterface
{
    public const KEY_PREFIX = 'sulu_bundles_';

    /**
     * Name => [title, type, column, priority]. All tiles are React components: the updates (widgets/BundlesUpdates.js),
     * the installed packages (widgets/BundlesInstalled.js) and the notices, a tile of facts like "Condition" of the tab
     * "System" (widgets/SystemFacts.js).
     *
     * @var array<string, array{string, string, string, int}>
     */
    public const TILES = [
        'updates' => ['sulu_dashboard.bundles_updates', WidgetTypes::CUSTOM, WidgetColumns::MAIN, 100],
        'installed' => ['sulu_dashboard.bundles_installed', WidgetTypes::CUSTOM, WidgetColumns::MAIN, 90],
        'notices' => ['sulu_dashboard.bundles_notices', WidgetTypes::CUSTOM, WidgetColumns::SIDE, 100],
    ];

    public function __construct(
        private readonly BundlesTileData $data,
        private readonly string $name,
    ) {
        if (!isset(self::TILES[$name])) {
            throw new InvalidArgumentException(\sprintf('Unknown bundles tile "%s". Known: %s.', $name, implode(', ', array_keys(self::TILES))));
        }
    }

    public function getKey(): string
    {
        return self::KEY_PREFIX . $this->name;
    }

    public function getTitle(): string
    {
        return self::TILES[$this->name][0];
    }

    public function getType(): string
    {
        return self::TILES[$this->name][1];
    }

    public function getSecurityContext(): string
    {
        return DashboardAdmin::SYSTEM_SECURITY_CONTEXT;
    }

    public function getColumn(): string
    {
        return self::TILES[$this->name][2];
    }

    public function getPriority(): int
    {
        return self::TILES[$this->name][3];
    }

    /**
     * Every tile keeps its column (wide: updates, installed packages; narrow: notices): the balance never moves them.
     * Only the arrangement of the user changes it.
     */
    public function isPinned(): bool
    {
        return true;
    }

    public function getGroup(): string
    {
        return BundlesTabProvider::GROUP;
    }

    public function getData(string $locale): array
    {
        return match ($this->name) {
            'updates' => $this->data->updates(),
            'installed' => $this->data->installed(),
            default => $this->data->notices(),
        };
    }
}
