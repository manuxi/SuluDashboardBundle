<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\System;

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\PhpExecutableFinder;

/**
 * Finds the command that starts Composer, as a list for a process (no shell): the binary, or PHP and a composer.phar.
 * PHP is started with its warnings on STDERR: a warning at the start of PHP (for example an extension built against
 * another library version) would otherwise land on STDOUT in front of the JSON of Composer.
 */
final class ComposerCommand
{
    /** @var list<string> */
    public const PHP_OPTIONS = ['-d', 'display_startup_errors=0', '-d', 'display_errors=stderr'];

    /**
     * @return list<string>|null null if Composer was not found
     */
    public static function resolve(string $composer): ?array
    {
        if (str_ends_with($composer, '.phar')) {
            $php = (new PhpExecutableFinder())->find(false);

            return false !== $php && is_file($composer) ? [$php, ...self::PHP_OPTIONS, $composer] : null;
        }

        $binary = is_file($composer) ? $composer : (new ExecutableFinder())->find($composer);

        return null === $binary ? null : [$binary];
    }
}
