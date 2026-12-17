<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\Widget\Bundles;

use Manuxi\SuluDashboardBundle\System\RepositoryUrl;

/**
 * The page with the release notes of a package ("Changes"): GitHub and GitLab have one at a fixed place. Built from the
 * address of the source of the package ("https://github.com/acme/pkg/tree/v1.2.0" gives "https://github.com/acme/pkg/releases").
 * Only these two hosts are linked: for any other address, or something that is no address, the result is null, so the tab
 * shows no link.
 */
final class ChangesLink
{
    private const NAME = '/^[A-Za-z0-9_.\-]+$/';

    /** the part of a GitLab address after the name of the project */
    private const GITLAB_STOP = ['-', 'tree', 'blob', 'releases', 'tags', 'commit', 'commits', 'issues', 'merge_requests'];

    public static function forSource(mixed $url): ?string
    {
        $web = RepositoryUrl::web($url);
        $parts = null === $web ? false : parse_url($web);
        if (false === $parts || isset($parts['port']) || !\is_string($parts['host'] ?? null)) {
            return null;
        }

        $host = preg_replace('/^www\./', '', $parts['host']);
        $segments = array_values(array_filter(explode('/', (string) ($parts['path'] ?? '')), static fn (string $segment): bool => '' !== $segment));

        if ('github.com' === $host && \count($segments) >= 2 && self::valid([$segments[0], $segments[1]])) {
            return 'https://github.com/' . $segments[0] . '/' . $segments[1] . '/releases';
        }

        if ('gitlab.com' === $host) {
            $project = [];
            foreach ($segments as $segment) {
                if (\in_array($segment, self::GITLAB_STOP, true)) {
                    break;
                }
                $project[] = $segment;
            }

            if (\count($project) >= 2 && self::valid($project)) {
                return 'https://gitlab.com/' . implode('/', $project) . '/-/releases';
            }
        }

        return null;
    }

    /**
     * @param list<string> $segments
     */
    private static function valid(array $segments): bool
    {
        foreach ($segments as $segment) {
            if (1 !== preg_match(self::NAME, $segment) || '.' === $segment || '..' === $segment) {
                return false;
            }
        }

        return true;
    }
}
