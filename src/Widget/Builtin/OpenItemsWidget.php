<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\Widget\Builtin;

use LogicException;
use Manuxi\SuluDashboardBundle\Content\ContentReader;
use Manuxi\SuluDashboardBundle\Widget\OpenItemsProviderInterface;
use Manuxi\SuluDashboardBundle\Widget\PinnedDashboardWidgetInterface;
use Manuxi\SuluDashboardBundle\Widget\WidgetColumns;
use Manuxi\SuluDashboardBundle\Widget\WidgetTypes;
use Psr\Log\LoggerInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Throwable;

/**
 * "Open drafts": pages and articles that are not live as edited, plus the entries of every
 * {@see OpenItemsProviderInterface} (events, testimonials, ...). Rendered by the React component "sulu_open_items"
 * (table with filters and sorting).
 */
final class OpenItemsWidget extends AbstractBuiltinWidget implements PinnedDashboardWidgetInterface
{
    public const LIMIT = 50;

    /** keys of the kinds of content that the tile reads itself */
    private const RESERVED = [ContentReader::PAGES, ContentReader::ARTICLES];

    /**
     * @param iterable<OpenItemsProviderInterface> $providers
     */
    public function __construct(
        private readonly ContentReader $reader,
        private readonly iterable $providers = [],
        private readonly ?SecurityCheckerInterface $securityChecker = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function getKey(): string
    {
        return 'sulu_open_items';
    }

    public function getTitle(): string
    {
        return 'sulu_dashboard.open_items';
    }

    public function getType(): string
    {
        return WidgetTypes::CUSTOM;
    }

    /**
     * Core tile: stays where it is when the columns are balanced.
     */
    public function isPinned(): bool
    {
        return true;
    }

    public function getColumn(): string
    {
        return WidgetColumns::MAIN;
    }

    public function getPriority(): int
    {
        return 100;
    }

    /**
     * "types" are the kinds of content of the providers (filter, icon, edit view); pages and articles are known to the
     * component. Pages and articles together are limited to LIMIT entries, every provider has its own LIMIT, so a
     * kind of content with few changes does not vanish behind many pages.
     */
    public function getData(string $locale): array
    {
        $items = $this->reader->openItems($locale, self::LIMIT);
        $types = [];

        foreach ($this->providers as $provider) {
            $key = $provider->getResourceKey();

            if (\in_array($key, self::RESERVED, true) || isset($types[$key])) {
                throw new LogicException(\sprintf('The open items provider "%s" uses the key "%s", which is already taken. Keys must be unique and "%s" are reserved.', $provider::class, $key, implode('" and "', self::RESERVED)));
            }

            if (!$this->mayView($provider, $locale)) {
                continue;
            }

            try {
                $rows = $provider->getOpenItems($locale, self::LIMIT);
            } catch (Throwable $exception) {
                // one faulty bundle must not take the pages and articles down with it
                $this->logger?->error(\sprintf('The open items provider "%s" failed: %s', $provider::class, $exception->getMessage()), ['exception' => $exception]);

                continue;
            }

            $types[$key] = [
                'resourceKey' => $key,
                'title' => $provider->getTitle(),
                'icon' => $provider->getIcon(),
                'view' => $provider->getEditView(),
            ];

            foreach (\array_slice($rows, 0, self::LIMIT) as $row) {
                $items[] = $this->item($key, $row);
            }
        }

        if ([] === $types) {
            return ['items' => $items];
        }

        usort($items, static fn (array $a, array $b): int => (strtotime((string) ($b['changed'] ?? '')) ?: 0) <=> (strtotime((string) ($a['changed'] ?? '')) ?: 0));

        return ['items' => $items, 'types' => array_values($types)];
    }

    private function mayView(OpenItemsProviderInterface $provider, string $locale): bool
    {
        $context = $provider->getSecurityContext();

        return null === $context
            || null === $this->securityChecker
            || $this->securityChecker->hasPermission(new SecurityCondition($context, $locale), PermissionTypes::VIEW);
    }

    /**
     * Same shape as the rows of pages and articles, so the component treats all alike.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function item(string $resourceKey, array $row): array
    {
        $editAttributes = $row['editAttributes'] ?? [];

        return [
            'resourceKey' => $resourceKey,
            'id' => (string) ($row['id'] ?? ''),
            'webspace' => null,
            'template' => '',
            'group' => null,
            'groupTitle' => null,
            'typeTitle' => isset($row['typeTitle']) && '' !== $row['typeTitle'] ? (string) $row['typeTitle'] : null,
            'title' => (string) ($row['title'] ?? ''),
            'workflowPlace' => (string) ($row['workflowPlace'] ?? 'unpublished'),
            'changed' => (string) ($row['changed'] ?? ''),
            'changerId' => isset($row['changerId']) ? (int) $row['changerId'] : null,
            'changer' => (string) ($row['changer'] ?? ''),
            'editAttributes' => \is_array($editAttributes) ? $editAttributes : [],
        ];
    }
}
