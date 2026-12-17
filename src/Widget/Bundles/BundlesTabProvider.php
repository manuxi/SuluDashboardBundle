<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\Widget\Bundles;

use Manuxi\SuluDashboardBundle\Admin\DashboardAdmin;
use Manuxi\SuluDashboardBundle\Tab\ConditionalDashboardTabInterface;
use Manuxi\SuluDashboardBundle\Tab\TilesTabProviderInterface;

/**
 * The tab "Bundles": which direct packages of the project are installed and which have a newer version, as tiles of the
 * group "bundles" that the user can arrange, hide and reset like the tiles of the overview. Same permission as the tab
 * "System" ({@see DashboardAdmin::SYSTEM_SECURITY_CONTEXT}): lists of versions help an attacker, so editors do not see
 * them. No period, no language. Without sulu_dashboard.bundles.tab there is no tab.
 */
final class BundlesTabProvider implements TilesTabProviderInterface, ConditionalDashboardTabInterface
{
    public const KEY = 'bundles';

    public const GROUP = 'bundles';

    public function __construct(private readonly bool $enabled = true)
    {
    }

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getTitle(): string
    {
        return 'sulu_dashboard.bundles';
    }

    public function getViewType(): string
    {
        return DashboardAdmin::VIEW;
    }

    public function getViewOptions(): array
    {
        return [];
    }

    public function getSecurityContext(): string
    {
        return DashboardAdmin::SYSTEM_SECURITY_CONTEXT;
    }

    /**
     * After the tab "System" (priority -10).
     */
    public function getPriority(): int
    {
        return -20;
    }

    public function getGroup(): string
    {
        return self::GROUP;
    }

    public function getPeriods(): array
    {
        return [];
    }

    public function getDefaultPeriod(): int
    {
        return 0;
    }

    public function showLocale(): bool
    {
        return false;
    }

    public function isAvailable(): bool
    {
        return $this->enabled;
    }
}
