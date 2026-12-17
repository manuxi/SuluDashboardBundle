<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\System;

/**
 * Turns the address of a repository as Composer knows it ("git@github.com:acme/pkg.git", "https://user:secret@host/x.git")
 * into one that is safe to show and to link: https (or http) only, no user name or password, no ".git" at the end. Anything
 * else (a path on the disk, "ssh://", a very long text) gives null.
 */
final class RepositoryUrl
{
    private const MAX_LENGTH = 300;

    public static function web(mixed $url): ?string
    {
        if (!\is_string($url)) {
            return null;
        }

        $url = trim($url);
        if (1 === preg_match('#^[\w.\-]+@([\w.\-]+):(?!//)(.+)$#', $url, $match)) {
            $url = 'https://' . $match[1] . '/' . ltrim($match[2], '/');
        }

        $parts = parse_url($url);
        if (false === $parts || !\in_array($parts['scheme'] ?? '', ['https', 'http'], true) || !\is_string($parts['host'] ?? null) || '' === $parts['host']) {
            return null;
        }

        $path = (string) preg_replace('/\.git$/', '', rtrim($parts['path'] ?? '', '/'));
        $result = $parts['scheme'] . '://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path;

        return 1 === preg_match('#^[\x21-\x7E]+$#', $result) && \strlen($result) <= self::MAX_LENGTH ? $result : null;
    }

    /**
     * The same repository in a form that can be compared: no scheme, no "www.", lower case, no ".git".
     */
    public static function key(mixed $url): ?string
    {
        $web = self::web($url);

        return null === $web ? null : strtolower((string) preg_replace('#^https?://(www\.)?#i', '', $web));
    }
}
