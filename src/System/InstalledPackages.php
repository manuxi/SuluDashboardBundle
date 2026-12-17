<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\System;

use Throwable;

/**
 * The direct packages of the project as they are installed right now, read from vendor/composer/installed.json (and
 * vendor/composer/installed.php for an alias), no shell and no network, so it is cheap enough for every request. "Direct"
 * means what the composer.json of the project requires ("require" and "require-dev", without php, ext-* and the like),
 * all types, no filter for bundles; the packages these pull in are never listed. Where a package comes from
 * (origin) says what an update means: "dist" is a normal release from Packagist or another Composer repository, "vcs"
 * a version built from a Git repository the project names, "inline" a package the composer.json defines itself and
 * "path" a folder on the disk (a version of a checkout, not meant for a server).
 *
 * @phpstan-type Package array{name: string, version: string, reference: string|null, type: string|null, origin: string, alias: string|null, source: string|null, homepage: string|null}
 */
final class InstalledPackages
{
    public const ORIGIN_DIST = 'dist';
    public const ORIGIN_VCS = 'vcs';
    public const ORIGIN_PATH = 'path';
    public const ORIGIN_INLINE = 'inline';

    private const VCS_TYPES = ['vcs', 'git', 'github', 'gitlab', 'bitbucket', 'git-bitbucket', 'hg', 'svn', 'fossil', 'perforce', 'forgejo'];

    /** @var list<Package>|null */
    private ?array $packages = null;

    /**
     * @param string      $projectDir the folder with composer.json
     * @param string|null $vendorDir  null: "config.vendor-dir" of the composer.json, else "vendor" in the project folder
     */
    public function __construct(
        private readonly string $projectDir,
        private readonly ?string $vendorDir = null,
    ) {
    }

    /**
     * The direct packages, sorted by name. An empty list if the files cannot be read (no vendor folder, no installed.json).
     *
     * @return list<Package>
     */
    public function all(): array
    {
        return $this->packages ??= $this->read();
    }

    /**
     * @return list<Package>
     */
    private function read(): array
    {
        $project = self::json($this->projectDir . '/composer.json');
        $direct = self::directNames($project);
        $vendor = $this->vendorDir ?? $this->vendorOf($project);
        $installed = self::json($vendor . '/composer/installed.json');
        $entries = $installed['packages'] ?? $installed;
        if ([] === $direct || !\is_array($entries)) {
            return [];
        }

        $aliases = self::aliases($vendor . '/composer/installed.php');
        $inline = self::inlineNames($project);
        $repositories = self::vcsRepositories($project);

        $packages = [];
        foreach ($entries as $entry) {
            if (!\is_array($entry) || !\is_string($entry['name'] ?? null) || !isset($direct[$entry['name']]) || !\is_string($entry['version'] ?? null)) {
                continue;
            }

            $name = $entry['name'];
            $source = \is_array($entry['source'] ?? null) ? $entry['source'] : [];
            $dist = \is_array($entry['dist'] ?? null) ? $entry['dist'] : [];
            $reference = $dist['reference'] ?? $source['reference'] ?? null;
            $web = RepositoryUrl::web($source['url'] ?? null);
            $alias = $aliases[$name] ?? null;

            $packages[] = [
                'name' => $name,
                'version' => $entry['version'],
                'reference' => \is_string($reference) && '' !== $reference ? $reference : null,
                'type' => \is_string($entry['type'] ?? null) && '' !== $entry['type'] ? $entry['type'] : null,
                'origin' => self::origin($name, $source, $dist, $inline, $repositories),
                'alias' => null !== $alias && $alias !== $entry['version'] ? $alias : null,
                'source' => $web,
                'homepage' => RepositoryUrl::web($entry['homepage'] ?? null),
            ];
        }

        usort($packages, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $packages;
    }

    /**
     * @param array<mixed>        $source
     * @param array<mixed>        $dist
     * @param array<string, true> $inline
     * @param array<string, true> $repositories keys of the Git repositories the composer.json names, see RepositoryUrl::key()
     */
    private static function origin(string $name, array $source, array $dist, array $inline, array $repositories): string
    {
        if (isset($inline[$name])) {
            return self::ORIGIN_INLINE;
        }

        if ('path' === ($dist['type'] ?? null)) {
            return self::ORIGIN_PATH;
        }

        $key = RepositoryUrl::key($source['url'] ?? null);

        return null !== $key && isset($repositories[$key]) ? self::ORIGIN_VCS : self::ORIGIN_DIST;
    }

    /**
     * @param array<mixed> $project
     *
     * @return array<string, true>
     */
    private static function directNames(array $project): array
    {
        $names = [];
        foreach (['require', 'require-dev'] as $section) {
            foreach (\is_array($project[$section] ?? null) ? array_keys($project[$section]) : [] as $name) {
                // php, ext-json, lib-xml, composer-plugin-api have no slash
                if (\is_string($name) && str_contains($name, '/')) {
                    $names[$name] = true;
                }
            }
        }

        return $names;
    }

    /**
     * @param array<mixed> $project
     *
     * @return array<string, true>
     */
    private static function inlineNames(array $project): array
    {
        $names = [];
        foreach (self::repositories($project) as $repository) {
            if ('package' !== ($repository['type'] ?? null)) {
                continue;
            }

            $package = $repository['package'] ?? null;
            // one package, or a list of versions of one or more packages
            foreach (\is_array($package) && !isset($package['name']) ? $package : [$package] as $definition) {
                if (\is_array($definition) && \is_string($definition['name'] ?? null)) {
                    $names[$definition['name']] = true;
                }
            }
        }

        return $names;
    }

    /**
     * @param array<mixed> $project
     *
     * @return array<string, true>
     */
    private static function vcsRepositories(array $project): array
    {
        $keys = [];
        foreach (self::repositories($project) as $repository) {
            $key = \in_array($repository['type'] ?? null, self::VCS_TYPES, true) ? RepositoryUrl::key($repository['url'] ?? null) : null;
            if (null !== $key) {
                $keys[$key] = true;
            }
        }

        return $keys;
    }

    /**
     * "repositories" is a list or, with names as keys, an object; entries like {"packagist.org": false} are no repository.
     *
     * @param array<mixed> $project
     *
     * @return list<array<mixed>>
     */
    private static function repositories(array $project): array
    {
        return array_values(array_filter(\is_array($project['repositories'] ?? null) ? $project['repositories'] : [], '\is_array'));
    }

    /**
     * @param array<mixed> $project
     */
    private function vendorOf(array $project): string
    {
        $configured = \is_array($project['config'] ?? null) ? ($project['config']['vendor-dir'] ?? null) : null;
        if (!\is_string($configured) || '' === $configured) {
            return $this->projectDir . '/vendor';
        }

        $absolute = str_starts_with($configured, '/') || 1 === preg_match('#^[A-Za-z]:[\\\\/]#', $configured);

        return $absolute ? rtrim($configured, '/\\') : $this->projectDir . '/' . trim($configured, '/\\');
    }

    /**
     * The versions a package is also known as ("dev-main as 1.6.5"): installed.php has them, installed.json has not.
     *
     * @return array<string, string> package name => the alias that is no development version, if there is one
     */
    private static function aliases(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }

        try {
            $data = (static fn () => require $file)();
        } catch (Throwable) {
            return [];
        }

        $result = [];
        foreach (\is_array($data) && \is_array($data['versions'] ?? null) ? $data['versions'] : [] as $name => $version) {
            foreach (\is_array($version) && \is_array($version['aliases'] ?? null) ? $version['aliases'] : [] as $alias) {
                if (\is_string($name) && \is_string($alias) && !str_ends_with($alias, '-dev') && !isset($result[$name])) {
                    $result[$name] = $alias;
                }
            }
        }

        return $result;
    }

    /**
     * @return array<mixed>
     */
    private static function json(string $file): array
    {
        $content = is_file($file) ? @file_get_contents($file) : false;
        $data = false === $content ? null : json_decode($content, true);

        return \is_array($data) ? $data : [];
    }
}
