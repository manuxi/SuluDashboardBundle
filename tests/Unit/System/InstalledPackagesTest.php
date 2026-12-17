<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\Tests\Unit\System;

use FilesystemIterator;
use Manuxi\SuluDashboardBundle\System\InstalledPackages;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class InstalledPackagesTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/sulu_dashboard_installed_' . bin2hex(random_bytes(4));
        mkdir($this->directory . '/vendor/composer', 0777, true);
    }

    protected function tearDown(): void
    {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($this->directory);
    }

    /**
     * A project that has every kind of origin: Packagist (dist), a Git repository it names (vcs), a folder (path), a package
     * of its own composer.json (inline), a development version with an alias, and packages it only pulls in.
     */
    private function project(): void
    {
        $this->write('composer.json', [
            'require' => [
                'php' => '^8.2',
                'ext-json' => '*',
                'sulu/sulu' => '^3.0',
                'acme/from-git' => '^1.0',
                'acme/from-folder' => '*',
                'acme/inline' => '^1.5',
                'acme/aliased' => '*',
                'acme/not-installed' => '^1.0',
            ],
            'require-dev' => ['phpunit/phpunit' => '^11.0'],
            'repositories' => [
                ['type' => 'vcs', 'url' => 'git@github.com:Acme/from-git.git'],
                ['type' => 'path', 'url' => '../folder'],
                ['type' => 'package', 'package' => ['name' => 'acme/inline', 'version' => '1.5.7', 'dist' => ['url' => 'https://example.com/inline.zip', 'type' => 'zip']]],
                ['packagist.org' => false],
                'broken',
            ],
        ]);

        $this->write('vendor/composer/installed.json', [
            'packages' => [
                ['name' => 'symfony/console', 'version' => 'v7.4.0', 'type' => 'library'],
                [
                    'name' => 'sulu/sulu',
                    'version' => '3.0.11',
                    'source' => ['type' => 'git', 'url' => 'https://github.com/sulu/sulu.git', 'reference' => 'aaa'],
                    'dist' => ['type' => 'zip', 'url' => 'https://api.github.com/repos/sulu/sulu/zipball/aaa', 'reference' => 'aaa'],
                    'type' => 'library',
                    'homepage' => 'https://sulu.io/',
                ],
                [
                    'name' => 'acme/from-git',
                    'version' => 'v1.2.0',
                    'source' => ['type' => 'git', 'url' => 'https://github.com/acme/from-git.git', 'reference' => 'bbb'],
                    'dist' => ['type' => 'zip', 'url' => 'https://api.github.com/repos/acme/from-git/zipball/bbb', 'reference' => 'bbb'],
                    'type' => 'symfony-bundle',
                ],
                [
                    'name' => 'acme/from-folder',
                    'version' => 'dev-fix/something',
                    'dist' => ['type' => 'path', 'url' => '/home/someone/checkouts/from-folder', 'reference' => 'ccc'],
                    'type' => 'symfony-bundle',
                ],
                [
                    'name' => 'acme/inline',
                    'version' => '1.5.7',
                    'dist' => ['type' => 'zip', 'url' => 'https://example.com/inline.zip'],
                    'type' => 'sulu-bundle',
                ],
                [
                    'name' => 'acme/aliased',
                    'version' => 'dev-main',
                    'source' => ['type' => 'git', 'url' => 'https://user:secret@github.com/acme/aliased.git', 'reference' => 'ddd'],
                    'type' => 'symfony-bundle',
                ],
                ['name' => 'phpunit/phpunit', 'version' => '11.5.0', 'type' => 'library'],
                'broken',
                ['name' => 'acme/no-version'],
            ],
        ]);

        file_put_contents($this->directory . '/vendor/composer/installed.php', '<?php return ' . var_export([
            'versions' => [
                'acme/aliased' => ['pretty_version' => 'dev-main', 'version' => 'dev-main', 'aliases' => ['1.6.5', '1.6.x-dev']],
                'acme/from-git' => ['pretty_version' => 'v1.2.0', 'version' => '1.2.0.0', 'aliases' => []],
                'sulu/sulu' => ['pretty_version' => '3.0.11', 'version' => '3.0.11.0', 'aliases' => ['9999999-dev']],
            ],
        ], true) . ";\n");
    }

    public function testOnlyTheDirectPackagesAreListedWhateverTheirType(): void
    {
        $this->project();

        $names = array_column((new InstalledPackages($this->directory))->all(), 'name');

        $this->assertSame(['acme/aliased', 'acme/from-folder', 'acme/from-git', 'acme/inline', 'phpunit/phpunit', 'sulu/sulu'], $names, 'sorted, no symfony/console, no php, no package that is not installed, a package of type "library" included');
    }

    public function testTheOriginTellsWhereAPackageComesFrom(): void
    {
        $this->project();

        $origins = array_column((new InstalledPackages($this->directory))->all(), 'origin', 'name');

        $this->assertSame([
            'acme/aliased' => 'dist',
            'acme/from-folder' => 'path',
            'acme/from-git' => 'vcs',
            'acme/inline' => 'inline',
            'phpunit/phpunit' => 'dist',
            'sulu/sulu' => 'dist',
        ], $origins);
    }

    public function testNameVersionReferenceTypeAndAddressesAreRead(): void
    {
        $this->project();

        $sulu = array_column((new InstalledPackages($this->directory))->all(), null, 'name')['sulu/sulu'];

        $this->assertSame([
            'name' => 'sulu/sulu',
            'version' => '3.0.11',
            'reference' => 'aaa',
            'type' => 'library',
            'origin' => 'dist',
            'alias' => null,
            'source' => 'https://github.com/sulu/sulu',
            'homepage' => 'https://sulu.io',
        ], $sulu);
    }

    public function testAnAliasIsShownButABranchAliasIsNot(): void
    {
        $this->project();

        $packages = array_column((new InstalledPackages($this->directory))->all(), null, 'name');

        $this->assertSame('dev-main', $packages['acme/aliased']['version']);
        $this->assertSame('1.6.5', $packages['acme/aliased']['alias']);
        $this->assertNull($packages['sulu/sulu']['alias'], '9999999-dev is a branch alias, no version');
        $this->assertNull($packages['acme/from-git']['alias']);
    }

    public function testNeitherAPasswordNorAFolderOfTheDiskLeavesTheClass(): void
    {
        $this->project();

        $packages = array_column((new InstalledPackages($this->directory))->all(), null, 'name');

        $this->assertSame('https://github.com/acme/aliased', $packages['acme/aliased']['source']);
        $this->assertNull($packages['acme/from-folder']['source']);
        $this->assertStringNotContainsString('checkouts', (string) json_encode($packages));
        $this->assertStringNotContainsString('secret', (string) json_encode($packages));
    }

    public function testAPackageThatIsDefinedTwiceInTheRepositoriesIsInlineWithAListOfVersions(): void
    {
        $this->write('composer.json', [
            'require' => ['acme/inline' => '*'],
            'repositories' => [['type' => 'package', 'package' => [['name' => 'acme/inline', 'version' => '1.0.0'], ['name' => 'acme/inline', 'version' => '1.1.0']]]],
        ]);
        $this->write('vendor/composer/installed.json', ['packages' => [['name' => 'acme/inline', 'version' => '1.1.0']]]);

        $this->assertSame(['inline'], array_column((new InstalledPackages($this->directory))->all(), 'origin'));
    }

    public function testRepositoriesAsAnObjectWithNamesAreRead(): void
    {
        $this->write('composer.json', [
            'require' => ['acme/from-git' => '*'],
            'repositories' => ['mine' => ['type' => 'git', 'url' => 'https://github.com/acme/from-git'], 'packagist.org' => false],
        ]);
        $this->write('vendor/composer/installed.json', ['packages' => [['name' => 'acme/from-git', 'version' => '1.0.0', 'source' => ['type' => 'git', 'url' => 'https://github.com/acme/from-git.git']]]]);

        $this->assertSame(['vcs'], array_column((new InstalledPackages($this->directory))->all(), 'origin'));
    }

    public function testTheOldFormatOfInstalledJsonIsRead(): void
    {
        $this->write('composer.json', ['require' => ['acme/old' => '*']]);
        // Composer 1 wrote the list of packages without a "packages" key
        $this->write('vendor/composer/installed.json', [['name' => 'acme/old', 'version' => '1.0.0']]);

        $this->assertSame(['acme/old'], array_column((new InstalledPackages($this->directory))->all(), 'name'));
    }

    public function testAnotherVendorFolderIsFoundThroughTheComposerJson(): void
    {
        mkdir($this->directory . '/libs/composer', 0777, true);
        $this->write('composer.json', ['require' => ['acme/moved' => '*'], 'config' => ['vendor-dir' => 'libs']]);
        $this->write('libs/composer/installed.json', ['packages' => [['name' => 'acme/moved', 'version' => '2.0.0']]]);

        $this->assertSame(['acme/moved'], array_column((new InstalledPackages($this->directory))->all(), 'name'));
        $this->assertSame([], (new InstalledPackages($this->directory, $this->directory . '/nothing-here'))->all());
    }

    public function testMissingOrBrokenFilesGiveAnEmptyListNotAnException(): void
    {
        $this->assertSame([], (new InstalledPackages($this->directory))->all(), 'no composer.json');

        $this->write('composer.json', ['require' => ['acme/a' => '*']]);
        $this->assertSame([], (new InstalledPackages($this->directory))->all(), 'no installed.json');

        file_put_contents($this->directory . '/vendor/composer/installed.json', '{ broken');
        $this->assertSame([], (new InstalledPackages($this->directory))->all(), 'broken installed.json');

        $this->write('vendor/composer/installed.json', ['packages' => [['name' => 'acme/a', 'version' => '1.0.0']]]);
        file_put_contents($this->directory . '/vendor/composer/installed.php', '<?php throw new \RuntimeException("no");');
        $this->assertSame(['acme/a'], array_column((new InstalledPackages($this->directory))->all(), 'name'), 'a broken installed.php only costs the aliases');
    }

    public function testTheRunningProjectCanBeRead(): void
    {
        // this very checkout: composer.json of the bundle and its vendor folder
        $packages = array_column((new InstalledPackages(\dirname(__DIR__, 3)))->all(), null, 'name');

        $this->assertArrayHasKey('symfony/console', $packages);
        $this->assertArrayNotHasKey('php', $packages);
        $this->assertNotSame('', $packages['symfony/console']['version']);
    }

    /**
     * @param array<mixed> $data
     */
    private function write(string $file, array $data): void
    {
        file_put_contents($this->directory . '/' . $file, json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES));
    }
}
