<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\System;

/**
 * @phpstan-type Packages list<array{package: string, installed: string, latest: string, status: string, abandoned: bool, replacement: string|null, latestReleaseDate: string|null, source: string|null}>
 */
interface PackagesRunnerInterface
{
    /** The newer version stays inside the version the project has chosen in its composer.json: "composer update <package>" is enough. */
    public const STATUS_SAFE = 'semver-safe-update';

    /** The newer version needs a change of composer.json, usually a new major version. */
    public const STATUS_POSSIBLE = 'update-possible';

    /**
     * The direct packages of the project that have a newer version (also a new major version). Needs Composer and the
     * internet, so only the console command asks for it.
     *
     * @return Packages|null null if the check could not run (no internet, Composer missing); an empty list means: nothing newer
     */
    public function run(): ?array;
}
