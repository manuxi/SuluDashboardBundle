<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\System;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Runs "composer outdated --locked --direct" in the project folder (without --patch-only) and keeps what the tab
 * "Bundles" shows: every direct package of the project with a newer version, a simple update as well as a new major
 * version. Only used by the console command (it asks the internet and every direct package of the project, so it takes
 * longer than the check of Sulu and Symfony, see {@see ComposerOutdatedRunner}). A failure is no error of the check: the
 * tab then says why it knows nothing about updates.
 *
 * @phpstan-import-type Packages from PackagesRunnerInterface
 */
final class ComposerPackagesRunner implements PackagesRunnerInterface, ReportsFailureCode
{
    /** The check needs a GitHub token for a repository of the project (see the section on tokens in docs/system.en.md). */
    public const ERROR_GITHUB_AUTH = 'github_auth';

    private const MAX_NAME = 100;

    private ?string $failure = null;

    private ?string $failureCode = null;

    public function __construct(
        private readonly string $projectDir,
        private readonly string $composer = 'composer',
        private readonly int $timeout = 120,
        private readonly ?ComposerEnvironment $environment = null,
    ) {
    }

    public function failureCode(): ?string
    {
        return $this->failureCode;
    }

    public function failure(): ?string
    {
        return $this->failure;
    }

    public function run(): ?array
    {
        $this->failure = null;
        $this->failureCode = null;
        $command = ComposerCommand::resolve($this->composer);
        if (null === $command) {
            $this->failure = 'Composer was not found.';

            return null;
        }

        $arguments = ['outdated', '--locked', '--direct', '--format=json', '--no-interaction'];
        $environment = $this->environment ?? new ComposerEnvironment($this->projectDir . '/var/sulu-dashboard/composer');
        $process = new Process([...$command, ...$arguments], $this->projectDir, $environment->variables(), null, $this->timeout);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            $this->failure = 'composer outdated took too long.';

            return null;
        } catch (Throwable $exception) {
            $this->failure = ComposerFailure::summarize($exception->getMessage(), $this->projectDir) ?? 'composer outdated could not be started.';

            return null;
        }

        $data = ComposerJson::decode($process->getOutput());
        if (null === $data || !\is_array($data['locked'] ?? null)) {
            $error = $process->getErrorOutput();
            $detail = ComposerFailure::reason('' !== trim($error) ? $error : $process->getOutput(), $this->projectDir)
                ?? 'exit code ' . $process->getExitCode();
            if (ComposerFailure::isGithubAuth($error)) {
                $this->failureCode = self::ERROR_GITHUB_AUTH;
                $this->failure = 'Composer needs a GitHub token for a repository of the project and the user of this PHP has none. Put an auth.json with "github-oauth" into the Composer home of this user or into the folder of sulu_dashboard.system.composer_home, or run the command over SSH. ' . $detail;
            } elseif (ComposerFailure::isNetwork($error)) {
                $this->failure = 'Composer cannot fetch the package list. Check the network access of the web PHP or run the command over SSH. ' . $detail;
            } else {
                $this->failure = $detail;
            }

            return null;
        }

        return self::parse($data['locked']);
    }

    /**
     * Keeps name, installed and latest version, the kind of update, whether the package is abandoned (and what replaces
     * it), the date of the newer release and the address of the source. An entry whose name or whose versions look
     * wrong (a branch like "dev-main", a text that is no version) is left out, like in {@see ComposerOutdatedRunner}.
     *
     * @param array<mixed> $locked the entries of "locked" in the output of composer outdated
     *
     * @return Packages
     */
    public static function parse(array $locked): array
    {
        $result = [];
        foreach ($locked as $entry) {
            if (!\is_array($entry) || !\is_string($entry['name'] ?? null) || \strlen($entry['name']) > self::MAX_NAME || 1 !== preg_match('#^[a-z0-9_.\-]+/[a-z0-9_.\-]+$#i', $entry['name'])) {
                continue;
            }

            $installed = self::version($entry['version'] ?? null);
            $latest = self::version($entry['latest'] ?? null);
            if (null === $installed || null === $latest || $installed === $latest) {
                continue;
            }

            $abandoned = $entry['abandoned'] ?? false;
            $replacement = \is_string($abandoned) && 1 === preg_match('#^[a-z0-9_.\-]+/[a-z0-9_.\-]+$#i', $abandoned) && \strlen($abandoned) <= self::MAX_NAME ? $abandoned : null;

            $result[] = [
                'package' => $entry['name'],
                'installed' => $installed,
                'latest' => $latest,
                // anything but the two known kinds is treated as the careful one: it is not known to be safe
                'status' => self::STATUS_SAFE === ($entry['latest-status'] ?? null) ? self::STATUS_SAFE : self::STATUS_POSSIBLE,
                'abandoned' => false !== $abandoned && null !== $abandoned,
                'replacement' => $replacement,
                'latestReleaseDate' => self::date($entry['latest-release-date'] ?? null),
                'source' => RepositoryUrl::web($entry['source'] ?? null),
            ];
        }

        return $result;
    }

    private static function version(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }

        $version = ltrim(trim($value), 'v');

        return 1 === preg_match('/^\d+(\.\d+){0,3}([.-][A-Za-z0-9.]+)?$/', $version) && \strlen($version) <= 40 ? $version : null;
    }

    private static function date(mixed $value): ?string
    {
        return \is_string($value) && 1 === preg_match('/^\d{4}-\d{2}-\d{2}([T ][\d:.+\-Z]{1,30})?$/', trim($value)) ? trim($value) : null;
    }
}
