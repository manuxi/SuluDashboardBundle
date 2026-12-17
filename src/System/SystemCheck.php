<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\System;

/**
 * What the console command found out: the expensive checks, with the time they ran. The measurement before it
 * ("previous") is kept so that the tile can show what changed since then.
 *
 * @phpstan-type Storage list<array{path: string, bytes: int}>
 * @phpstan-type Media array{count: int, bytes: int}
 * @phpstan-type Previous array{checkedAt: int, storage: Storage, media: Media|null}
 * @phpstan-type Updates list<array{package: string, installed: string, latest: string}>
 *
 * @phpstan-import-type Packages from PackagesRunnerInterface
 */
final class SystemCheck
{
    /**
     * @param Storage       $storage
     * @param Media|null    $media             number and size of the media of Sulu; null if they could not be read
     * @param Previous|null $previous          the measurement before this one; null at the first run
     * @param Updates|null  $updates           newer patch releases of Sulu and Symfony; null if that check could not run (or an older result)
     * @param string|null   $updatesError      why it could not run (shortened, without paths); null if it ran
     * @param string|null   $updatesErrorCode  a code the tile can translate, see ComposerOutdatedRunner::ERROR_GITHUB_AUTH; null if there is none
     * @param Packages|null $packages          direct packages with a newer version, also a new major version (tab "Bundles"); null if that check could not run, is switched off (sulu_dashboard.bundles.tab) or the result is older than version 1.7
     * @param string|null   $packagesError     why it could not run (shortened, without paths); null if it ran
     * @param string|null   $packagesErrorCode a code the tab can translate, see ComposerPackagesRunner::ERROR_GITHUB_AUTH; null if there is none
     */
    public function __construct(
        public readonly int $checkedAt,
        public readonly AuditResult $audit,
        public readonly array $storage,
        public readonly ?array $media = null,
        public readonly ?array $previous = null,
        public readonly ?array $updates = null,
        public readonly ?string $updatesError = null,
        public readonly ?string $updatesErrorCode = null,
        public readonly ?array $packages = null,
        public readonly ?string $packagesError = null,
        public readonly ?string $packagesErrorCode = null,
    ) {
    }

    /**
     * @return array{checkedAt: int, audit: array<string, mixed>, storage: Storage, media: Media|null, previous: Previous|null, updates: Updates|null, updatesError: string|null, updatesErrorCode: string|null, packages: Packages|null, packagesError: string|null, packagesErrorCode: string|null}
     */
    public function toArray(): array
    {
        return [
            'checkedAt' => $this->checkedAt,
            'audit' => $this->audit->toArray(),
            'storage' => $this->storage,
            'media' => $this->media,
            'previous' => $this->previous,
            'updates' => $this->updates,
            'updatesError' => $this->updatesError,
            'updatesErrorCode' => $this->updatesErrorCode,
            'packages' => $this->packages,
            'packagesError' => $this->packagesError,
            'packagesErrorCode' => $this->packagesErrorCode,
        ];
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $audit = \is_array($data['audit'] ?? null) ? AuditResult::fromArray($data['audit']) : null;
        if (!\is_int($data['checkedAt'] ?? null) || null === $audit) {
            return null;
        }

        $previous = null;
        if (\is_array($data['previous'] ?? null) && \is_int($data['previous']['checkedAt'] ?? null)) {
            $previous = [
                'checkedAt' => $data['previous']['checkedAt'],
                'storage' => self::storage($data['previous']['storage'] ?? null),
                'media' => self::media($data['previous']['media'] ?? null),
            ];
        }

        return new self($data['checkedAt'], $audit, self::storage($data['storage'] ?? null), self::media($data['media'] ?? null), $previous, self::updates($data['updates'] ?? null), \is_string($data['updatesError'] ?? null) && '' !== $data['updatesError'] ? $data['updatesError'] : null, \is_string($data['updatesErrorCode'] ?? null) && '' !== $data['updatesErrorCode'] ? $data['updatesErrorCode'] : null, self::packages($data['packages'] ?? null), \is_string($data['packagesError'] ?? null) && '' !== $data['packagesError'] ? $data['packagesError'] : null, \is_string($data['packagesErrorCode'] ?? null) && '' !== $data['packagesErrorCode'] ? $data['packagesErrorCode'] : null);
    }

    /**
     * @return Storage
     */
    private static function storage(mixed $value): array
    {
        $storage = [];
        foreach (\is_array($value) ? $value : [] as $entry) {
            if (\is_array($entry) && \is_string($entry['path'] ?? null) && \is_int($entry['bytes'] ?? null)) {
                $storage[] = ['path' => $entry['path'], 'bytes' => $entry['bytes']];
            }
        }

        return $storage;
    }

    /**
     * @return Media|null
     */
    private static function media(mixed $value): ?array
    {
        if (\is_array($value) && \is_int($value['count'] ?? null) && \is_int($value['bytes'] ?? null)) {
            return ['count' => $value['count'], 'bytes' => $value['bytes']];
        }

        return null;
    }

    /**
     * @return Updates|null
     */
    private static function updates(mixed $value): ?array
    {
        if (!\is_array($value)) {
            return null;
        }

        $updates = [];
        foreach ($value as $entry) {
            if (\is_array($entry) && \is_string($entry['package'] ?? null) && \is_string($entry['installed'] ?? null) && \is_string($entry['latest'] ?? null)) {
                $updates[] = ['package' => $entry['package'], 'installed' => $entry['installed'], 'latest' => $entry['latest']];
            }
        }

        return $updates;
    }

    /**
     * @return Packages|null
     */
    private static function packages(mixed $value): ?array
    {
        if (!\is_array($value)) {
            return null;
        }

        $packages = [];
        foreach ($value as $entry) {
            if (!\is_array($entry) || !\is_string($entry['package'] ?? null) || !\is_string($entry['installed'] ?? null) || !\is_string($entry['latest'] ?? null)) {
                continue;
            }

            $packages[] = [
                'package' => $entry['package'],
                'installed' => $entry['installed'],
                'latest' => $entry['latest'],
                'status' => PackagesRunnerInterface::STATUS_SAFE === ($entry['status'] ?? null) ? PackagesRunnerInterface::STATUS_SAFE : PackagesRunnerInterface::STATUS_POSSIBLE,
                'abandoned' => true === ($entry['abandoned'] ?? false),
                'replacement' => \is_string($entry['replacement'] ?? null) ? $entry['replacement'] : null,
                'latestReleaseDate' => \is_string($entry['latestReleaseDate'] ?? null) ? $entry['latestReleaseDate'] : null,
                'source' => \is_string($entry['source'] ?? null) ? $entry['source'] : null,
            ];
        }

        return $packages;
    }
}
