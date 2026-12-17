<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\Tests\Unit\System;

use FilesystemIterator;
use Manuxi\SuluDashboardBundle\System\ComposerEnvironment;
use Manuxi\SuluDashboardBundle\System\ComposerPackagesRunner;
use Manuxi\SuluDashboardBundle\System\PackagesRunnerInterface;
use Manuxi\SuluDashboardBundle\System\RepositoryUrl;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ComposerPackagesRunnerTest extends TestCase
{
    private const WARNING = "PHP Warning:  Version warning: Imagick was compiled against ImageMagick version 1692 but version 1693 is loaded in Unknown on line 0\n";

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/sulu_dashboard_packages_' . bin2hex(random_bytes(4));
        mkdir($this->directory, 0777, true);
    }

    protected function tearDown(): void
    {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($this->directory);
    }

    public function testASimpleUpdateAndANewMajorVersionAreKeptApart(): void
    {
        $packages = ComposerPackagesRunner::parse([
            [
                'name' => 'acme/one-bundle',
                'direct-dependency' => true,
                'homepage' => null,
                'source' => 'https://github.com/acme/one-bundle/tree/v1.8.7',
                'version' => 'v1.8.7',
                'release-age' => '1 month old',
                'release-date' => '2026-11-01T10:00:00+00:00',
                'latest' => 'v1.10.0',
                'latest-status' => 'semver-safe-update',
                'latest-release-date' => '2026-12-01T10:00:00+00:00',
                'description' => 'One',
                'abandoned' => false,
            ],
            ['name' => 'acme/two-bundle', 'version' => '3.6.2', 'latest' => 'v4.0.0', 'latest-status' => 'update-possible', 'abandoned' => 'acme/three-bundle', 'source' => 'git@github.com:acme/two-bundle.git'],
        ]);

        $this->assertSame([
            [
                'package' => 'acme/one-bundle',
                'installed' => '1.8.7',
                'latest' => '1.10.0',
                'status' => 'semver-safe-update',
                'abandoned' => false,
                'replacement' => null,
                'latestReleaseDate' => '2026-12-01T10:00:00+00:00',
                'source' => 'https://github.com/acme/one-bundle/tree/v1.8.7',
            ],
            [
                'package' => 'acme/two-bundle',
                'installed' => '3.6.2',
                'latest' => '4.0.0',
                'status' => 'update-possible',
                'abandoned' => true,
                'replacement' => 'acme/three-bundle',
                'latestReleaseDate' => null,
                'source' => 'https://github.com/acme/two-bundle',
            ],
        ], $packages);
    }

    public function testEveryPackageIsKeptNotOnlySuluAndSymfony(): void
    {
        $packages = ComposerPackagesRunner::parse([
            ['name' => 'sulu/sulu', 'version' => '3.0.9', 'latest' => '3.0.10', 'latest-status' => 'semver-safe-update'],
            ['name' => 'doctrine/orm', 'version' => '3.7.0', 'latest' => '3.7.1', 'latest-status' => 'semver-safe-update'],
        ]);

        $this->assertSame(['sulu/sulu', 'doctrine/orm'], array_column($packages, 'package'));
    }

    public function testAnUnknownKindOfUpdateIsTheCarefulOne(): void
    {
        $packages = ComposerPackagesRunner::parse([
            ['name' => 'acme/a', 'version' => '1.0.0', 'latest' => '1.0.1', 'latest-status' => 'something-new'],
            ['name' => 'acme/b', 'version' => '1.0.0', 'latest' => '1.0.1'],
        ]);

        $this->assertSame(['update-possible', 'update-possible'], array_column($packages, 'status'));
    }

    public function testEntriesWithOddNamesOrVersionsAreLeftOut(): void
    {
        $packages = ComposerPackagesRunner::parse([
            ['name' => 'acme/same', 'version' => '1.0.0', 'latest' => 'v1.0.0'],
            ['name' => 'acme/branch', 'version' => 'dev-main', 'latest' => 'dev-main'],
            ['name' => 'acme/script', 'version' => '1.0.0', 'latest' => '<script>'],
            ['name' => 'no-slash', 'version' => '1.0.0', 'latest' => '1.0.1'],
            ['name' => '<b>/x', 'version' => '1.0.0', 'latest' => '1.0.1'],
            ['name' => str_repeat('a', 101) . '/x', 'version' => '1.0.0', 'latest' => '1.0.1'],
            ['version' => '1.0.0', 'latest' => '1.0.1'],
            ['name' => 'acme/no-latest', 'version' => '1.0.0'],
            'string',
            ['name' => 'acme/ok', 'version' => '1.0.0', 'latest' => '1.0.1'],
        ]);

        $this->assertSame(['acme/ok'], array_column($packages, 'package'));
    }

    public function testOddDatesAndAddressesAreDropped(): void
    {
        $packages = ComposerPackagesRunner::parse([
            ['name' => 'acme/a', 'version' => '1.0.0', 'latest' => '1.0.1', 'latest-release-date' => '<b>soon</b>', 'source' => 'file:///srv/secret', 'abandoned' => 'not a package'],
        ]);

        $this->assertNull($packages[0]['latestReleaseDate']);
        $this->assertNull($packages[0]['source']);
        $this->assertTrue($packages[0]['abandoned']);
        $this->assertNull($packages[0]['replacement']);
    }

    public function testTheAddressOfASourceLosesItsPasswordAndItsGitSuffix(): void
    {
        $this->assertSame('https://gitlab.com/acme/pkg', RepositoryUrl::web('https://user:secret@GitLab.com/acme/pkg.git'));
        $this->assertSame('https://github.com/acme/pkg', RepositoryUrl::web('git@github.com:acme/pkg.git'));
        $this->assertSame('https://github.com/acme/pkg/tree/v1.0.0', RepositoryUrl::web('https://github.com/acme/pkg/tree/v1.0.0/'));
        $this->assertNull(RepositoryUrl::web('ssh://git@github.com/acme/pkg.git'));
        $this->assertNull(RepositoryUrl::web('/srv/checkouts/pkg'));
        $this->assertNull(RepositoryUrl::web(null));
        $this->assertSame(RepositoryUrl::key('https://www.github.com/Acme/Pkg.git'), RepositoryUrl::key('git@github.com:acme/pkg'));
    }

    public function testComposerAsksForAllDirectPackagesWithoutThePatchFilter(): void
    {
        $json = json_encode(['locked' => [['name' => 'acme/a', 'version' => '1.0.0', 'latest' => '1.1.0', 'latest-status' => 'semver-safe-update']]], \JSON_PRETTY_PRINT);
        $composer = $this->fakeComposer('file_put_contents(__DIR__ . "/args.txt", implode(" ", array_slice($argv, 1))); echo ' . var_export(self::WARNING . $json, true) . ';');

        $runner = new ComposerPackagesRunner($this->directory, $composer, 30, $this->environment());
        $packages = $runner->run();

        $this->assertSame(['acme/a'], array_column($packages ?? [], 'package'));
        $this->assertNull($runner->failure());
        $this->assertSame('outdated --locked --direct --format=json --no-interaction', file_get_contents($this->directory . '/args.txt'));
    }

    public function testAnEmptyAnswerMeansNothingIsNewer(): void
    {
        $composer = $this->fakeComposer('echo \'{"locked":[]}\';');

        $this->assertSame([], (new ComposerPackagesRunner($this->directory, $composer, 30, $this->environment()))->run());
    }

    public function testAFailureHasAReasonAndNoPackages(): void
    {
        $composer = $this->fakeComposer('fwrite(STDERR, "In Foo.php line 1:\n\n  Something broke in " . __DIR__ . "\n\n\noutdated [-D|--direct]\n"); exit(1);');
        $runner = new ComposerPackagesRunner($this->directory, $composer, 30, $this->environment());

        $this->assertNull($runner->run());
        $this->assertStringContainsString('Something broke', (string) $runner->failure());
        $this->assertStringNotContainsString($this->directory, (string) $runner->failure());
        $this->assertNull($runner->failureCode());
    }

    public function testAMissingGithubTokenHasACodeThatTheTabCanTranslate(): void
    {
        $composer = $this->fakeComposer('fwrite(STDERR, "Could not authenticate against github.com\n"); exit(1);');
        $runner = new ComposerPackagesRunner($this->directory, $composer, 30, $this->environment());

        $this->assertNull($runner->run());
        $this->assertSame('github_auth', $runner->failureCode());
        $this->assertStringContainsString('auth.json', (string) $runner->failure());
    }

    public function testAMissingComposerMeansNoAnswerNotAnException(): void
    {
        $runner = new ComposerPackagesRunner(sys_get_temp_dir(), '/nonexistent/composer-' . bin2hex(random_bytes(4)));

        $this->assertNull($runner->run());
        $this->assertSame('Composer was not found.', $runner->failure());
    }

    public function testAFailureIsForgottenWhenTheNextRunWorks(): void
    {
        $runner = new ComposerPackagesRunner($this->directory, $this->fakeComposer('fwrite(STDERR, "boom\n"); exit(1);'), 30, $this->environment());
        $this->assertNull($runner->run());
        $this->assertNotNull($runner->failure());

        $this->fakeComposer('echo \'{"locked":[]}\';');

        $this->assertSame([], $runner->run());
        $this->assertNull($runner->failure());
    }

    public function testTheKindsOfUpdateAreNamedLikeComposerNamesThem(): void
    {
        $this->assertSame('semver-safe-update', PackagesRunnerInterface::STATUS_SAFE);
        $this->assertSame('update-possible', PackagesRunnerInterface::STATUS_POSSIBLE);
    }

    private function environment(): ComposerEnvironment
    {
        return new ComposerEnvironment($this->directory . '/default-home', null, static fn (string $name): bool => false, false);
    }

    private function fakeComposer(string $php): string
    {
        $file = $this->directory . '/composer.phar';
        file_put_contents($file, "<?php\n" . $php);

        return $file;
    }
}
