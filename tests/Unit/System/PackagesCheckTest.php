<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\Tests\Unit\System;

use Manuxi\SuluDashboardBundle\Command\SystemCheckCommand;
use Manuxi\SuluDashboardBundle\System\AuditResult;
use Manuxi\SuluDashboardBundle\System\AuditRunnerInterface;
use Manuxi\SuluDashboardBundle\System\PackagesRunnerInterface;
use Manuxi\SuluDashboardBundle\System\ReportsFailureCode;
use Manuxi\SuluDashboardBundle\System\StorageMeasurer;
use Manuxi\SuluDashboardBundle\System\SystemCheck;
use Manuxi\SuluDashboardBundle\System\SystemChecker;
use Manuxi\SuluDashboardBundle\System\SystemCheckStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The second Composer answer of the check (direct packages with a newer version) in the result and on the console.
 */
class PackagesCheckTest extends TestCase
{
    private const SAFE = ['package' => 'acme/one', 'installed' => '1.8.7', 'latest' => '1.10.0', 'status' => 'semver-safe-update', 'abandoned' => false, 'replacement' => null, 'latestReleaseDate' => '2026-12-01T10:00:00+00:00', 'source' => 'https://github.com/acme/one/tree/v1.8.7'];
    private const MAJOR = ['package' => 'acme/two', 'installed' => '3.6.2', 'latest' => '4.0.0', 'status' => 'update-possible', 'abandoned' => true, 'replacement' => 'acme/three', 'latestReleaseDate' => null, 'source' => null];

    private function audit(): AuditRunnerInterface
    {
        return new class implements AuditRunnerInterface {
            public function run(): AuditResult
            {
                return AuditResult::ok();
            }
        };
    }

    /**
     * @param list<array<string, mixed>>|null $packages
     */
    private function runner(?array $packages, ?string $failure = null, ?string $code = null): PackagesRunnerInterface
    {
        return new class($packages, $failure, $code) implements PackagesRunnerInterface, ReportsFailureCode {
            /**
             * @param list<array<string, mixed>>|null $packages
             */
            public function __construct(private readonly ?array $packages, private readonly ?string $failure, private readonly ?string $code)
            {
            }

            public function run(): ?array
            {
                return $this->packages;
            }

            public function failure(): ?string
            {
                return $this->failure;
            }

            public function failureCode(): ?string
            {
                return $this->code;
            }
        };
    }

    private function checker(?PackagesRunnerInterface $packages, ?SystemCheckStore $store = null): SystemChecker
    {
        return new SystemChecker($this->audit(), new StorageMeasurer(sys_get_temp_dir() . '/sulu_dashboard_none', ['var']), $store ?? new SystemCheckStore(new ArrayAdapter()), null, null, null, $packages);
    }

    public function testTheCheckKeepsThePackagesAndTheStoreGivesThemBack(): void
    {
        $store = new SystemCheckStore(new ArrayAdapter());

        $check = $this->checker($this->runner([self::SAFE, self::MAJOR]), $store)->run();

        $this->assertSame([self::SAFE, self::MAJOR], $check->packages);
        $this->assertNull($check->packagesError);
        $this->assertSame([self::SAFE, self::MAJOR], $store->load()?->packages);
    }

    public function testWithoutARunnerNothingIsKnownAboutPackages(): void
    {
        $check = $this->checker(null)->run();

        $this->assertNull($check->packages);
        $this->assertNull($check->packagesError);
        $this->assertNull($check->packagesErrorCode);
    }

    public function testAFailureKeepsItsReasonAndItsCode(): void
    {
        $check = $this->checker($this->runner(null, 'Composer needs a GitHub token', 'github_auth'))->run();

        $this->assertNull($check->packages);
        $this->assertSame('Composer needs a GitHub token', $check->packagesError);
        $this->assertSame('github_auth', $check->packagesErrorCode);
    }

    public function testAnEmptyListIsAnAnswerNotAFailure(): void
    {
        $check = $this->checker($this->runner([]))->run();

        $this->assertSame([], $check->packages);
        $this->assertNull($check->packagesError);
    }

    public function testAResultOfAnEarlierVersionStillLoadsWithoutPackages(): void
    {
        $old = (new SystemCheck(1_800_000_000, AuditResult::ok(), [], null, null, [['package' => 'sulu/sulu', 'installed' => '3.0.9', 'latest' => '3.0.10']], 'a reason', 'github_auth'))->toArray();
        unset($old['packages'], $old['packagesError'], $old['packagesErrorCode']);

        $check = SystemCheck::fromArray($old);

        $this->assertNotNull($check);
        $this->assertNull($check->packages);
        $this->assertNull($check->packagesError);
        $this->assertNull($check->packagesErrorCode);
        $this->assertSame('3.0.10', $check->updates[0]['latest'] ?? null, 'what the earlier version knew is untouched');
        $this->assertSame('a reason', $check->updatesError);
    }

    public function testTheResultOfThePackagesSurvivesTheRoundTripAndBrokenEntriesAreDropped(): void
    {
        $check = new SystemCheck(1_800_000_000, AuditResult::ok(), [], null, null, null, null, null, [self::SAFE, self::MAJOR], null, null);
        $this->assertSame([self::SAFE, self::MAJOR], SystemCheck::fromArray($check->toArray())?->packages);

        $broken = $check->toArray();
        $broken['packages'] = ['x', ['package' => 'a/b'], ['package' => 'c/d', 'installed' => '1', 'latest' => '2', 'status' => 'nonsense', 'abandoned' => 'yes', 'source' => 7]];
        $this->assertSame(
            [['package' => 'c/d', 'installed' => '1', 'latest' => '2', 'status' => 'update-possible', 'abandoned' => false, 'replacement' => null, 'latestReleaseDate' => null, 'source' => null]],
            SystemCheck::fromArray($broken)?->packages,
        );

        $broken['packages'] = 'text';
        $this->assertNull(SystemCheck::fromArray($broken)?->packages);
    }

    public function testTheErrorOfThePackagesSurvivesTheRoundTrip(): void
    {
        $check = new SystemCheck(1_800_000_000, AuditResult::ok(), [], null, null, null, null, null, null, 'curl error 6', 'github_auth');

        $loaded = SystemCheck::fromArray($check->toArray());

        $this->assertNotNull($loaded);
        $this->assertSame('curl error 6', $loaded->packagesError);
        $this->assertSame('github_auth', $loaded->packagesErrorCode);
    }

    public function testTheCommandCountsTheUpdatesAndThoseWithinTheConstraints(): void
    {
        $tester = new CommandTester(new SystemCheckCommand($this->checker($this->runner([self::SAFE, self::MAJOR, self::SAFE]))));

        $this->assertSame(0, $tester->execute([]));
        $this->assertStringContainsString('Bundles: 3 updates (2 within your constraints)', $tester->getDisplay());
    }

    public function testTheCommandSaysUpdateForASingleOne(): void
    {
        $tester = new CommandTester(new SystemCheckCommand($this->checker($this->runner([self::MAJOR]))));

        $tester->execute([]);

        $this->assertStringContainsString('Bundles: 1 update (0 within your constraints)', $tester->getDisplay());
    }

    public function testTheCommandSaysWhenNothingIsNewer(): void
    {
        $tester = new CommandTester(new SystemCheckCommand($this->checker($this->runner([]))));

        $tester->execute([]);

        $this->assertStringContainsString('Bundles: no newer version of a direct package.', $tester->getDisplay());
    }

    public function testTheCommandNamesTheReasonWhenTheCheckFails(): void
    {
        $tester = new CommandTester(new SystemCheckCommand($this->checker($this->runner(null, 'composer outdated took too long.'))));

        $this->assertSame(0, $tester->execute([]), 'the other checks worked, so the command works');
        $this->assertStringContainsString('Bundles: could not be checked: composer outdated took too long.', $tester->getDisplay());
    }

    public function testTheCommandSaysNothingAboutBundlesWithoutARunner(): void
    {
        $tester = new CommandTester(new SystemCheckCommand($this->checker(null)));

        $tester->execute([]);

        $this->assertStringNotContainsString('Bundles:', $tester->getDisplay());
    }
}
