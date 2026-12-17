<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\Tests\Unit\DependencyInjection;

use Manuxi\SuluDashboardBundle\DependencyInjection\Compiler\DashboardTabPass;
use Manuxi\SuluDashboardBundle\DependencyInjection\Compiler\DashboardWidgetPass;
use Manuxi\SuluDashboardBundle\DependencyInjection\SuluDashboardExtension;
use Manuxi\SuluDashboardBundle\System\ComposerPackagesRunner;
use Manuxi\SuluDashboardBundle\System\InstalledPackages;
use Manuxi\SuluDashboardBundle\System\SystemChecker;
use Manuxi\SuluDashboardBundle\Widget\Builtin\OpenItemsWidget;
use Manuxi\SuluDashboardBundle\Widget\Bundles\BundlesTabProvider;
use Manuxi\SuluDashboardBundle\Widget\Bundles\BundlesTileData;
use Manuxi\SuluDashboardBundle\Widget\Bundles\BundlesTileWidget;
use Manuxi\SuluDashboardBundle\Widget\OpenItemsProviderInterface;
use Manuxi\SuluDashboardBundle\Widget\System\SystemTileData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

class BundlesExtensionTest extends TestCase
{
    /**
     * @param list<array<string, mixed>> $configs
     */
    private function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', []);
        (new SuluDashboardExtension())->load($configs, $container);

        return $container;
    }

    public function testTheCheckAsksForTheNewerVersionsOfThePackagesWhileTheTabIsOn(): void
    {
        $container = $this->load([]);

        $argument = $container->getDefinition(SystemChecker::class)->getArgument(6);
        $this->assertInstanceOf(Reference::class, $argument);
        $this->assertSame(ComposerPackagesRunner::class, (string) $argument);
        $this->assertTrue($container->getParameter('sulu_dashboard.bundles.tab'));
        $this->assertSame([], $container->getParameter('sulu_dashboard.bundles.highlight_vendors'));
    }

    public function testWithoutTheTabThereIsNoSecondComposerRun(): void
    {
        $container = $this->load([['bundles' => ['tab' => false, 'highlight_vendors' => ['acme/']]]]);

        $this->assertNull($container->getDefinition(SystemChecker::class)->getArgument(6));
        $this->assertFalse($container->getParameter('sulu_dashboard.bundles.tab'));
        $this->assertSame(['acme/'], $container->getParameter('sulu_dashboard.bundles.highlight_vendors'));
    }

    public function testTheTileConditionGetsTheRowsOfTheTabOnlyWhileTheTabIsOn(): void
    {
        $with = $this->load([])->getDefinition(SystemTileData::class)->getArgument(11);
        $this->assertInstanceOf(Reference::class, $with);
        $this->assertSame(BundlesTileData::class, (string) $with);

        $this->assertNull($this->load([['bundles' => ['tab' => false]]])->getDefinition(SystemTileData::class)->getArgument(11), 'the rows would point to a tab that is not there');
    }

    public function testTheRunnerAndTheLiveListAreServices(): void
    {
        $container = $this->load([]);

        $runner = $container->getDefinition(ComposerPackagesRunner::class);
        $this->assertSame('%kernel.project_dir%', $runner->getArgument(0));
        $this->assertNotContains('--patch-only', array_map('strval', $runner->getArguments()));
        $this->assertSame('%kernel.project_dir%', $container->getDefinition(InstalledPackages::class)->getArgument(0));
    }

    public function testTheTabAndItsTilesAreRegisteredWhileTheTabIsOn(): void
    {
        $container = $this->load([]);

        $this->assertTrue($container->hasDefinition(BundlesTabProvider::class));
        $this->assertSame([DashboardTabPass::TAG => [[]]], $container->getDefinition(BundlesTabProvider::class)->getTags());
        foreach (array_keys(BundlesTileWidget::TILES) as $name) {
            $definition = $container->getDefinition(BundlesTileWidget::KEY_PREFIX . $name);
            $this->assertArrayHasKey(DashboardWidgetPass::TAG, $definition->getTags());
            $this->assertSame($name, $definition->getArgument(1));
        }
        $data = $container->getDefinition(BundlesTileData::class);
        $this->assertSame('%sulu_dashboard.bundles.highlight_vendors%', $data->getArgument(2), 'the option reaches the tiles');
        $this->assertSame('%kernel.environment%', $data->getArgument(3));
    }

    public function testWithoutTheTabThereAreNeitherTabNorTiles(): void
    {
        $container = $this->load([['bundles' => ['tab' => false]]]);

        $this->assertFalse($container->hasDefinition(BundlesTabProvider::class));
        foreach (array_keys(BundlesTileWidget::TILES) as $name) {
            $this->assertFalse($container->hasDefinition(BundlesTileWidget::KEY_PREFIX . $name), $name);
        }
    }

    public function testOpenItemsProvidersAreTaggedAutomaticallyAndHandedToTheTile(): void
    {
        $container = $this->load([]);

        $tag = SuluDashboardExtension::OPEN_ITEMS_PROVIDER_TAG;
        $this->assertTrue($container->getAutoconfiguredInstanceof()[OpenItemsProviderInterface::class]->hasTag($tag));

        $iterator = $container->getDefinition(OpenItemsWidget::class)->getArgument(1);
        $this->assertInstanceOf(TaggedIteratorArgument::class, $iterator);
        $this->assertSame($tag, $iterator->getTag());
    }
}
