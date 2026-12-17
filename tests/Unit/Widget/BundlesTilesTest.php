<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\Tests\Unit\Widget;

use FilesystemIterator;
use InvalidArgumentException;
use Manuxi\SuluDashboardBundle\Admin\DashboardAdmin;
use Manuxi\SuluDashboardBundle\System\AuditResult;
use Manuxi\SuluDashboardBundle\System\FailedMessages;
use Manuxi\SuluDashboardBundle\System\InstalledPackages;
use Manuxi\SuluDashboardBundle\System\PendingMigrations;
use Manuxi\SuluDashboardBundle\System\RuntimeInfo;
use Manuxi\SuluDashboardBundle\System\SystemCheck;
use Manuxi\SuluDashboardBundle\System\SystemCheckStore;
use Manuxi\SuluDashboardBundle\System\SystemVersions;
use Manuxi\SuluDashboardBundle\Tab\TabRegistry;
use Manuxi\SuluDashboardBundle\Widget\Bundles\BundlesTabProvider;
use Manuxi\SuluDashboardBundle\Widget\Bundles\BundlesTileData;
use Manuxi\SuluDashboardBundle\Widget\Bundles\BundlesTileWidget;
use Manuxi\SuluDashboardBundle\Widget\Bundles\ChangesLink;
use Manuxi\SuluDashboardBundle\Widget\System\SystemTabProvider;
use Manuxi\SuluDashboardBundle\Widget\System\SystemTileData;
use Manuxi\SuluDashboardBundle\Widget\WidgetRegistry;
use Manuxi\SuluDashboardBundle\Widget\WidgetTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * The tab "Bundles" and its tiles: group, permission, columns, and what each tile hands to the browser.
 */
class BundlesTilesTest extends TestCase
{
    private const NOW = 1_800_000_000;

    private const SAFE = ['package' => 'acme/one', 'installed' => '1.8.7', 'latest' => '1.10.0', 'status' => 'semver-safe-update', 'abandoned' => false, 'replacement' => null, 'latestReleaseDate' => null, 'source' => 'https://github.com/acme/one/tree/v1.8.7'];
    private const MAJOR = ['package' => 'other/two', 'installed' => '3.6.2', 'latest' => '4.0.0', 'status' => 'update-possible', 'abandoned' => false, 'replacement' => null, 'latestReleaseDate' => null, 'source' => 'https://example.com/two'];

    private string $directory;

    private SystemCheckStore $store;

    protected function setUp(): void
    {
        $this->store = new SystemCheckStore(new ArrayAdapter());
        $this->directory = sys_get_temp_dir() . '/sulu_dashboard_bundles_' . bin2hex(random_bytes(4));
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
     * A project with five direct packages: two releases, one from a folder (a development version with an alias), one from
     * a Git repository the project names, and one in a version that is not the one the saved check knew.
     *
     * @param array<string, string> $versions package => installed version, overrides the defaults
     */
    private function project(array $versions = []): InstalledPackages
    {
        $versions += ['acme/one' => 'v1.8.7', 'other/two' => '3.6.2', 'acme/folder' => 'dev-fix/x', 'acme/vcs' => 'dev-main', 'plain/three' => '2.0.0'];
        file_put_contents($this->directory . '/composer.json', json_encode([
            'require' => ['php' => '^8.2', 'acme/one' => '^1.0', 'other/two' => '^3.0', 'acme/folder' => '*', 'acme/vcs' => '*', 'plain/three' => '^2.0'],
            'repositories' => [['type' => 'path', 'url' => '../folder'], ['type' => 'vcs', 'url' => 'https://github.com/acme/vcs']],
        ]));

        $entries = [];
        foreach ($versions as $name => $version) {
            $entry = ['name' => $name, 'version' => $version, 'type' => 'library', 'source' => ['type' => 'git', 'url' => 'https://github.com/' . $name . '.git', 'reference' => 'abc']];
            if ('acme/folder' === $name) {
                $entry['dist'] = ['type' => 'path', 'url' => '/somewhere/folder', 'reference' => 'abc'];
            }
            $entries[] = $entry;
        }
        file_put_contents($this->directory . '/vendor/composer/installed.json', json_encode(['packages' => $entries]));
        file_put_contents($this->directory . '/vendor/composer/installed.php', '<?php return ' . var_export(['versions' => ['acme/folder' => ['aliases' => ['1.6.5']]]], true) . ';');

        return new InstalledPackages($this->directory);
    }

    /**
     * @param list<string> $highlight
     */
    private function data(?InstalledPackages $installed = null, string $environment = 'prod', array $highlight = [], int $maxAgeHours = 48): BundlesTileData
    {
        return new BundlesTileData($installed ?? $this->project(), $this->store, $highlight, $environment, $maxAgeHours, static fn (): int => self::NOW);
    }

    /**
     * @param list<array<string, mixed>>|null $packages
     */
    private function save(?array $packages, ?string $error = null, ?string $code = null, ?AuditResult $audit = null, int $age = 3600): void
    {
        $this->store->save(new SystemCheck(self::NOW - $age, $audit ?? AuditResult::ok(), [], null, null, null, null, null, $packages, $error, $code));
    }

    private function tile(string $name, ?BundlesTileData $data = null): BundlesTileWidget
    {
        return new BundlesTileWidget($data ?? $this->data(), $name);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function row(array $data, string $title): array
    {
        foreach ($data['rows'] as $row) {
            if ($row['title'] === $title) {
                return $row;
            }
        }

        $this->fail('no row ' . $title);
    }

    public function testTheTabIsATabOfTilesOfTheGroupBundlesBehindTheTabSystem(): void
    {
        $tab = new BundlesTabProvider();

        $this->assertSame('bundles', $tab->getKey());
        $this->assertSame('bundles', $tab->getGroup());
        $this->assertSame('sulu_dashboard.bundles', $tab->getTitle());
        $this->assertSame(DashboardAdmin::VIEW, $tab->getViewType());
        $this->assertSame([], $tab->getPeriods());
        $this->assertFalse($tab->showLocale());
        $this->assertSame(-20, $tab->getPriority());
        $this->assertLessThan((new SystemTabProvider())->getPriority(), $tab->getPriority());
        $this->assertSame(DashboardAdmin::SYSTEM_SECURITY_CONTEXT, $tab->getSecurityContext());
    }

    public function testTheTabExistsOnlyForUsersWithTheSystemPermissionAndOnlyWhileTheOptionIsOn(): void
    {
        $without = $this->createMock(SecurityCheckerInterface::class);
        $without->method('hasPermission')->willReturnCallback(static fn (mixed $subject): bool => DashboardAdmin::SECURITY_CONTEXT === $subject);
        $with = $this->createMock(SecurityCheckerInterface::class);
        $with->method('hasPermission')->willReturn(true);

        $tab = new BundlesTabProvider();
        $this->assertSame([], (new TabRegistry([$tab], $without))->available());
        $this->assertSame([$tab], (new TabRegistry([$tab], $with))->available());

        $this->assertSame([], (new TabRegistry([new BundlesTabProvider(false)], $with))->available());
    }

    public function testEveryTileBelongsToTheGroupNeedsThePermissionAndKeepsItsColumn(): void
    {
        $without = $this->createMock(SecurityCheckerInterface::class);
        $without->method('hasPermission')->willReturnCallback(static fn (mixed $subject): bool => DashboardAdmin::SECURITY_CONTEXT === $subject);
        $with = $this->createMock(SecurityCheckerInterface::class);
        $with->method('hasPermission')->willReturn(true);

        $tiles = array_map(fn (string $name): BundlesTileWidget => $this->tile($name), array_keys(BundlesTileWidget::TILES));

        $this->assertCount(3, $tiles);
        foreach ($tiles as $tile) {
            $this->assertSame('bundles', $tile->getGroup());
            $this->assertSame(DashboardAdmin::SYSTEM_SECURITY_CONTEXT, $tile->getSecurityContext());
            $this->assertSame(WidgetTypes::CUSTOM, $tile->getType());
            $this->assertTrue($tile->isPinned());
            $this->assertStringStartsWith('sulu_bundles_', $tile->getKey());
        }

        $this->assertSame('main', $this->tile('updates')->getColumn());
        $this->assertSame('main', $this->tile('installed')->getColumn());
        $this->assertSame('side', $this->tile('notices')->getColumn());
        $this->assertGreaterThan($this->tile('installed')->getPriority(), $this->tile('updates')->getPriority());

        $registry = new WidgetRegistry($tiles, $without);
        $this->assertSame([], $registry->available('bundles'));
        $this->assertNull($registry->find('sulu_bundles_updates'));

        $registry = new WidgetRegistry($tiles, $with);
        $this->assertCount(3, $registry->available('bundles'));
        $this->assertSame([], $registry->available(), 'the tiles of the tab are not on the overview');
        $this->assertSame('sulu_bundles_updates', $registry->available('bundles')[0]->getKey());
    }

    public function testAnUnknownTileIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BundlesTileWidget($this->data(), 'nope');
    }

    public function testWithoutAResultTheUpdatesSayThatTheCheckNeverRanAndNameTheCommand(): void
    {
        $data = $this->tile('updates')->getData('en');

        $this->assertSame('never', $data['state']);
        $this->assertSame([], $data['updates']);
        $this->assertSame('php bin/adminconsole sulu:dashboard:system-check', $data['command']);
        $this->assertNull($data['checkedAt']);
    }

    public function testAResultFromBeforeTheTabCountsAsNeverChecked(): void
    {
        $this->save(null);

        $this->assertSame('never', $this->tile('updates')->getData('en')['state']);
    }

    public function testNothingNewerIsOkAndSaysWhenItWasChecked(): void
    {
        $this->save([]);

        $data = $this->tile('updates')->getData('en');

        $this->assertSame('ok', $data['state']);
        $this->assertSame(date('c', self::NOW - 3600), $data['checkedAt']);
    }

    public function testSimpleUpdatesAndNewMajorVersionsAreCountedApartAndTheLinkPointsToTheReleases(): void
    {
        $this->save([self::MAJOR, self::SAFE]);

        $data = $this->tile('updates')->getData('en');

        $this->assertSame('updates', $data['state']);
        $this->assertSame(['total' => 2, 'safe' => 1, 'major' => 1, 'changed' => 0], $data['counts']);
        $this->assertSame([
            ['package' => 'acme/one', 'installed' => '1.8.7', 'latest' => '1.10.0', 'kind' => 'safe', 'highlight' => false, 'link' => 'https://github.com/acme/one/releases'],
            ['package' => 'other/two', 'installed' => '3.6.2', 'latest' => '4.0.0', 'kind' => 'major', 'highlight' => false, 'link' => 'https://github.com/other/two/releases'],
        ], $data['updates'], 'the address of the package is no GitHub address, so the live source (GitHub) is taken');
    }

    public function testAPackageThatChangedAfterTheCheckIsNotCountedAsAnUpdate(): void
    {
        $this->save([self::SAFE, self::MAJOR]);

        $data = $this->tile('updates', $this->data($this->project(['acme/one' => 'v1.9.0'])))->getData('en');

        $this->assertSame(['total' => 1, 'safe' => 0, 'major' => 1, 'changed' => 1], $data['counts']);
        $this->assertSame('changed', $data['updates'][0]['kind']);
        $this->assertSame('acme/one', $data['updates'][0]['package']);
    }

    public function testTheLeadingVOfAVersionDoesNotMakeItChanged(): void
    {
        $this->save([self::SAFE]);

        $data = $this->tile('updates', $this->data($this->project(['acme/one' => '1.8.7'])))->getData('en');

        $this->assertSame('safe', $data['updates'][0]['kind']);
    }

    public function testAPackageThatIsNoDirectPackageAnyMoreIsLeftOut(): void
    {
        $this->save([self::SAFE, ['package' => 'gone/away'] + self::MAJOR]);

        $data = $this->tile('updates')->getData('en');

        $this->assertSame(['acme/one'], array_column($data['updates'], 'package'));
    }

    public function testWithoutAReadableListOfInstalledPackagesTheResultIsTakenAsItIs(): void
    {
        $this->save([self::SAFE]);

        $data = $this->tile('updates', $this->data(new InstalledPackages($this->directory . '/missing')))->getData('en');

        $this->assertSame('safe', $data['updates'][0]['kind']);
    }

    public function testTheHighlightedVendorsComeFirstInEveryTile(): void
    {
        $this->save([self::SAFE, self::MAJOR]);
        $data = $this->data(null, 'prod', ['Other/']);

        $updates = $this->tile('updates', $data)->getData('en')['updates'];
        $this->assertSame(['other/two', 'acme/one'], array_column($updates, 'package'));
        $this->assertSame([true, false], array_column($updates, 'highlight'));

        $installed = $this->tile('installed', $data)->getData('en');
        $this->assertSame('other/two', $installed['packages'][0]['name']);
        $this->assertTrue($installed['packages'][0]['highlight']);
        $this->assertSame(['acme/folder', 'acme/one', 'acme/vcs', 'plain/three'], array_column(\array_slice($installed['packages'], 1), 'name'));
    }

    public function testAFailedCheckSaysWhyAndATokenProblemHasATextOfItsOwn(): void
    {
        $this->save(null, 'Composer needs a token.', 'github_auth');
        $data = $this->tile('updates')->getData('en');
        $this->assertSame('unavailable', $data['state']);
        $this->assertSame('sulu_dashboard.system_updates_error_github_auth', $data['reason']);
        $this->assertNull($data['detail']);

        $this->save(null, 'composer outdated failed');
        $data = $this->tile('updates')->getData('en');
        $this->assertSame('unavailable', $data['state']);
        $this->assertNull($data['reason']);
        $this->assertSame('composer outdated failed', $data['detail']);
    }

    public function testTheInstalledPackagesAreTheLiveOnesWithOriginAliasAndProblems(): void
    {
        $installed = $this->tile('installed', $this->data(null, 'prod'))->getData('en');

        $this->assertSame(5, $installed['total']);
        $byName = array_column($installed['packages'], null, 'name');
        $this->assertSame('v1.8.7', $byName['acme/one']['version']);
        $this->assertSame('dist', $byName['acme/one']['origin']);
        $this->assertFalse($byName['acme/one']['problem']);
        $this->assertSame('path', $byName['acme/folder']['origin']);
        $this->assertSame('1.6.5', $byName['acme/folder']['alias']);
        $this->assertTrue($byName['acme/folder']['problem'], 'a folder of the disk in production');
        $this->assertSame('vcs', $byName['acme/vcs']['origin']);
        $this->assertTrue($byName['acme/vcs']['problem'], 'a development version in production');

        $development = $this->tile('installed', $this->data(null, 'dev'))->getData('en');
        $this->assertNotContains(true, array_column($development['packages'], 'problem'), 'on a development machine they are normal');
    }

    public function testTheNoticesAreRedForAFolderOrADevelopmentVersionInProduction(): void
    {
        $this->save([]);

        $notices = $this->tile('notices')->getData('en');

        $this->assertSame('error', $notices['status']);
        $path = $this->row($notices, 'sulu_dashboard.bundles_path');
        $this->assertSame('error', $path['severity']);
        $this->assertSame(['key' => 'sulu_dashboard.bundles_count', 'parameters' => ['count' => 1]], $path['value']);
        $this->assertSame('sulu_dashboard.bundles_path_prod_hint', $path['text']['key']);
        $this->assertSame('acme/folder', $path['text']['parameters']['names']);
        $development = $this->row($notices, 'sulu_dashboard.bundles_dev');
        $this->assertSame('error', $development['severity']);
        $this->assertSame('acme/vcs', $development['text']['parameters']['names'], 'the folder is not named twice');
    }

    public function testOutsideProductionTheyAreNothingToWorryAbout(): void
    {
        $this->save([]);

        $notices = $this->tile('notices', $this->data(null, 'dev'))->getData('en');

        $this->assertNull($this->row($notices, 'sulu_dashboard.bundles_path')['severity']);
        $this->assertSame('sulu_dashboard.bundles_path_hint', $this->row($notices, 'sulu_dashboard.bundles_path')['text']['key']);
        $this->assertNull($this->row($notices, 'sulu_dashboard.bundles_dev')['severity']);
        $this->assertSame('ok', $notices['status']);
        $this->assertSame('sulu_dashboard.system_all_good', $notices['headline']);
    }

    public function testTheNoticesNameAnAliasAChangedPackageAndAnAbandonedOne(): void
    {
        $this->save(
            [['abandoned' => true, 'replacement' => 'acme/successor'] + self::MAJOR, self::SAFE],
            audit: AuditResult::ok([['package' => 'plain/three', 'replacement' => null], ['package' => 'not/direct', 'replacement' => null]]),
        );

        $notices = $this->tile('notices', $this->data($this->project(['acme/one' => 'v1.9.0']), 'dev'))->getData('en');

        $this->assertSame('warning', $notices['status']);
        $this->assertSame('acme/folder (1.6.5)', $this->row($notices, 'sulu_dashboard.bundles_alias')['text']['parameters']['names']);
        $changed = $this->row($notices, 'sulu_dashboard.bundles_changed');
        $this->assertSame('warning', $changed['severity']);
        $this->assertSame('acme/one', $changed['text']['parameters']['names']);
        $this->assertSame('php bin/adminconsole sulu:dashboard:system-check', $changed['text']['parameters']['command']);
        $abandoned = $this->row($notices, 'sulu_dashboard.bundles_abandoned');
        $this->assertSame('warning', $abandoned['severity']);
        $this->assertSame('other/two, plain/three', $abandoned['text']['parameters']['names'], 'only direct packages');
        $this->assertSame(['key' => 'sulu_dashboard.system_attention', 'parameters' => ['count' => 2]], $notices['headline']);
    }

    public function testManyNamesAreCutAfterFive(): void
    {
        $names = ['a/1', 'a/2', 'a/3', 'a/4', 'a/5', 'a/6', 'a/7'];
        $require = array_fill_keys($names, '*');
        file_put_contents($this->directory . '/composer.json', json_encode(['require' => $require]));
        file_put_contents($this->directory . '/vendor/composer/installed.json', json_encode(['packages' => array_map(static fn (string $name): array => ['name' => $name, 'version' => 'dev-main', 'dist' => ['type' => 'path', 'url' => '/x']], $names)]));
        $this->save([]);

        $notices = $this->tile('notices', $this->data(new InstalledPackages($this->directory)))->getData('en');

        $this->assertSame('a/1, a/2, a/3, a/4, a/5, … +2', $this->row($notices, 'sulu_dashboard.bundles_path')['text']['parameters']['names']);
    }

    public function testTheNoticesSayThatTheCheckNeverRanOrFailed(): void
    {
        $never = $this->tile('notices', $this->data(null, 'dev'))->getData('en');
        $this->assertSame('warning', $this->row($never, 'sulu_dashboard.bundles_check')['severity']);
        $this->assertSame('sulu_dashboard.bundles_check_never', $this->row($never, 'sulu_dashboard.bundles_check')['value']);
        $this->assertSame('sulu_dashboard.system_never', $this->row($never, 'sulu_dashboard.system_last_check')['value']);

        $this->save(null, 'composer outdated failed');
        $failed = $this->tile('notices', $this->data(null, 'dev'))->getData('en');
        $row = $this->row($failed, 'sulu_dashboard.bundles_check');
        $this->assertSame('sulu_dashboard.bundles_check_failed', $row['value']);
        $this->assertSame(['text' => 'composer outdated failed'], $row['text']);

        $this->save(null, 'x', 'github_auth');
        $token = $this->tile('notices', $this->data(null, 'dev'))->getData('en');
        $this->assertSame('sulu_dashboard.system_updates_error_github_auth', $this->row($token, 'sulu_dashboard.bundles_check')['text']);
    }

    public function testTheLastRowSaysHowOldTheCheckIsAndWarnsWhenItIsTooOld(): void
    {
        $this->save([], age: 3 * 3600);
        $fresh = $this->row($this->tile('notices', $this->data(null, 'dev'))->getData('en'), 'sulu_dashboard.system_last_check');
        $this->assertSame('ok', $fresh['severity']);
        $this->assertSame(['key' => 'sulu_dashboard.system_age_hours', 'parameters' => ['count' => 3]], $fresh['value']);

        $this->save([], age: 3 * 86400);
        $old = $this->row($this->tile('notices', $this->data(null, 'dev'))->getData('en'), 'sulu_dashboard.system_last_check');
        $this->assertSame('warning', $old['severity']);
        $this->assertSame('sulu_dashboard.system_stale_hint', $old['text']['key']);
    }

    /**
     * The tile "Condition" of the tab "System" with the rows of this tab.
     *
     * @return array<string, mixed>
     */
    private function condition(?BundlesTileData $bundles): array
    {
        return (new SystemTileData(
            new SystemVersions('8.4.1', '7.4.2', '3.0.9'),
            'prod',
            false,
            $this->store,
            new PendingMigrations(),
            new FailedMessages(),
            48,
            null,
            static fn (): int => self::NOW,
            null,
            new RuntimeInfo('256M', 30, true, 'UTC', 'en'),
            $bundles,
        ))->status('en');
    }

    /**
     * @param array<string, mixed> $status
     *
     * @return list<string>
     */
    private function titles(array $status): array
    {
        return array_column($status['rows'], 'title');
    }

    public function testTheConditionHasNoRowAboutBundlesWithoutTheTab(): void
    {
        $this->save([self::SAFE]);

        $status = $this->condition(null);

        $this->assertNotContains('sulu_dashboard.bundles_status_updates', $this->titles($status));
        $this->assertNotContains('sulu_dashboard.bundles_status_problem', $this->titles($status));
    }

    public function testTheConditionSaysNothingAboutUpdatesBeforeTheFirstCheckButStillNamesWhatDoesNotBelongOnTheServer(): void
    {
        $status = $this->condition($this->data());

        $titles = $this->titles($status);
        $this->assertNotContains('sulu_dashboard.bundles_status_updates', $titles, 'the row "Last check" already says that nothing was checked');
        $this->assertContains('sulu_dashboard.bundles_status_problem', $titles, 'this needs no check, it is read live');
    }

    public function testAResultFromBeforeTheTabGivesNoRowOfUpdatesEither(): void
    {
        $this->save(null);

        $this->assertNotContains('sulu_dashboard.bundles_status_updates', $this->titles($this->condition($this->data())));
    }

    public function testTheConditionIsGreenForBundlesWhenNothingIsNewerAndPointsNowhere(): void
    {
        $this->save([]);

        $status = $this->condition($this->data(null, 'dev'));

        $row = $this->row($status, 'sulu_dashboard.bundles_status_updates');
        $this->assertSame('ok', $row['severity']);
        $this->assertSame('sulu_dashboard.bundles_status_updates_none', $row['value']);
        $this->assertNull($row['text']);
        $this->assertNotContains('sulu_dashboard.bundles_status_problem', $this->titles($status), 'on a development machine folders are normal');
        $this->assertSame('ok', $status['status']);
        $this->assertSame('sulu_dashboard.system_all_good', $status['headline']);
    }

    public function testTheRowIsYellowWithTheNumberOfUpdatesAndHowManyNeedNoChangeOfTheComposerJson(): void
    {
        $this->save([self::SAFE, self::MAJOR]);

        $status = $this->condition($this->data(null, 'dev'));

        $row = $this->row($status, 'sulu_dashboard.bundles_status_updates');
        $this->assertSame('warning', $row['severity']);
        $this->assertSame(['key' => 'sulu_dashboard.bundles_status_updates_count', 'parameters' => ['count' => 2]], $row['value']);
        $this->assertSame(['key' => 'sulu_dashboard.bundles_status_updates_hint', 'parameters' => ['safe' => 1]], $row['text'], 'the hint names the tab');
        $this->assertSame('warning', $status['status']);
        $this->assertSame(['key' => 'sulu_dashboard.system_attention', 'parameters' => ['count' => 1]], $status['headline']);
    }

    public function testTheRowComesRightAfterThePackagesAndTheRedRowAfterIt(): void
    {
        $this->save([self::SAFE]);

        $titles = $this->titles($this->condition($this->data()));

        $this->assertSame(
            ['sulu_dashboard.system_vulnerabilities', 'sulu_dashboard.system_packages', 'sulu_dashboard.bundles_status_updates', 'sulu_dashboard.bundles_status_problem', 'sulu_dashboard.system_php_support', 'sulu_dashboard.system_debug'],
            \array_slice($titles, 0, 6),
        );
    }

    public function testPackagesThatChangedAfterTheCheckAreNoUpdateButSayThatTheResultIsOutOfDate(): void
    {
        $this->save([self::SAFE]);

        $row = $this->row($this->condition($this->data($this->project(['acme/one' => 'v1.9.0']), 'dev')), 'sulu_dashboard.bundles_status_updates');

        $this->assertSame('warning', $row['severity']);
        $this->assertSame('sulu_dashboard.bundles_changed', $row['value']);
        $this->assertSame('sulu_dashboard.bundles_status_updates_changed_hint', $row['text']['key']);
        $this->assertSame('php bin/adminconsole sulu:dashboard:system-check', $row['text']['parameters']['command']);
    }

    public function testAFailedCheckIsNotShownAsNoUpdates(): void
    {
        $this->save(null, 'composer outdated failed');
        $row = $this->row($this->condition($this->data(null, 'dev')), 'sulu_dashboard.bundles_status_updates');
        $this->assertSame('warning', $row['severity']);
        $this->assertSame('sulu_dashboard.system_updates_unchecked', $row['value']);
        $this->assertSame(['text' => 'composer outdated failed'], $row['text']);

        $this->save(null, 'x', 'github_auth');
        $row = $this->row($this->condition($this->data(null, 'dev')), 'sulu_dashboard.bundles_status_updates');
        $this->assertSame('sulu_dashboard.system_updates_error_github_auth', $row['text']);
    }

    public function testAFolderOrADevelopmentVersionInProductionMakesTheConditionRed(): void
    {
        $this->save([]);

        $status = $this->condition($this->data());

        $row = $this->row($status, 'sulu_dashboard.bundles_status_problem');
        $this->assertSame('error', $row['severity']);
        $this->assertSame(['key' => 'sulu_dashboard.bundles_count', 'parameters' => ['count' => 2]], $row['value']);
        $this->assertSame('sulu_dashboard.bundles_status_problem_hint', $row['text']['key']);
        $this->assertSame('acme/folder, acme/vcs', $row['text']['parameters']['names'], 'the folder and the development version, by name');
        $this->assertSame('error', $status['status']);
    }

    public function testTheProblemsAreTheSamePackagesTheTileOfTheTabMarksRed(): void
    {
        $data = $this->data();

        $marked = array_column(array_filter($data->installed()['packages'], static fn (array $package): bool => $package['problem']), 'name');

        $this->assertSame($marked, $data->problems());
        $this->assertSame([], $this->data(null, 'dev')->problems());
    }

    /**
     * @return iterable<string, array{mixed, string|null}>
     */
    public static function changesLinks(): iterable
    {
        yield 'GitHub, tag' => ['https://github.com/acme/pkg/tree/v1.2.0', 'https://github.com/acme/pkg/releases'];
        yield 'GitHub, ssh address' => ['git@github.com:acme/pkg.git', 'https://github.com/acme/pkg/releases'];
        yield 'GitHub, www and capitals' => ['https://www.GitHub.com/Acme/Pkg', 'https://github.com/Acme/Pkg/releases'];
        yield 'GitLab, subgroup and tree' => ['https://gitlab.com/group/sub/pkg/-/tree/main', 'https://gitlab.com/group/sub/pkg/-/releases'];
        yield 'GitLab, plain' => ['https://gitlab.com/group/pkg.git', 'https://gitlab.com/group/pkg/-/releases'];
        yield 'another host' => ['https://example.com/acme/pkg', null];
        yield 'a host that only ends like GitHub' => ['https://evilgithub.com/acme/pkg', null];
        yield 'GitHub with a user name' => ['https://user:secret@github.com/acme/pkg', 'https://github.com/acme/pkg/releases'];
        yield 'GitHub with a port' => ['https://github.com:8443/acme/pkg', null];
        yield 'GitHub without a repository' => ['https://github.com/acme', null];
        yield 'GitHub, odd characters' => ['https://github.com/acme/p%20kg', null];
        yield 'a folder' => ['/home/x/pkg', null];
        yield 'nothing' => [null, null];
        yield 'not a string' => [42, null];
    }

    #[DataProvider('changesLinks')]
    public function testTheLinkToTheChangesOnlyExistsForGitHubAndGitLab(mixed $source, ?string $expected): void
    {
        $this->assertSame($expected, ChangesLink::forSource($source));
    }
}
