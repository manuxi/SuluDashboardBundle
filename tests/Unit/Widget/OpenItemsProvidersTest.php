<?php

declare(strict_types=1);

namespace Manuxi\SuluDashboardBundle\Tests\Unit\Widget;

use Closure;
use LogicException;
use Manuxi\SuluDashboardBundle\Content\ContentReader;
use Manuxi\SuluDashboardBundle\Widget\Builtin\OpenItemsWidget;
use Manuxi\SuluDashboardBundle\Widget\OpenItemsProviderInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;

/**
 * The tile "Open drafts" with providers of other bundles: their entries and their type reach the data, permissions and
 * faulty providers are handled, pages and articles stay as they are.
 */
class OpenItemsProvidersTest extends TestCase
{
    /**
     * @param list<array<string, mixed>> $rows
     */
    private function provider(string $key, array $rows, ?string $context = null, ?Closure $read = null): OpenItemsProviderInterface
    {
        return new class($key, $rows, $context, $read) implements OpenItemsProviderInterface {
            /**
             * @param list<array<string, mixed>> $rows
             */
            public function __construct(private readonly string $key, private readonly array $rows, private readonly ?string $context, private readonly ?Closure $read)
            {
            }

            public function getResourceKey(): string
            {
                return $this->key;
            }

            public function getTitle(): string
            {
                return 'test.' . $this->key;
            }

            public function getIcon(): string
            {
                return 'su-calendar';
            }

            public function getEditView(): string
            {
                return 'test.' . $this->key . '.edit';
            }

            public function getSecurityContext(): ?string
            {
                return $this->context;
            }

            public function getOpenItems(string $locale, int $limit): array
            {
                return null !== $this->read ? ($this->read)($locale, $limit) : $this->rows;
            }
        };
    }

    private function reader(): ContentReader
    {
        $reader = $this->createMock(ContentReader::class);
        $reader->method('openItems')->willReturn([
            ['resourceKey' => 'pages', 'id' => 'p1', 'title' => 'About', 'changed' => '2026-11-05 10:00:00'],
            ['resourceKey' => 'articles', 'id' => 'a1', 'title' => 'Post', 'changed' => '2026-11-01 10:00:00'],
        ]);

        return $reader;
    }

    private function checker(string ...$allowed): SecurityCheckerInterface
    {
        $checker = $this->createMock(SecurityCheckerInterface::class);
        $checker->method('hasPermission')->willReturnCallback(
            static fn (mixed $subject, string $permission): bool => PermissionTypes::VIEW === $permission
                && $subject instanceof SecurityCondition
                && \in_array($subject->getSecurityContext(), $allowed, true),
        );

        return $checker;
    }

    public function testWithoutProvidersTheDataIsUnchanged(): void
    {
        $data = (new OpenItemsWidget($this->reader()))->getData('de');

        $this->assertSame(['pages:p1', 'articles:a1'], array_map(static fn (array $item): string => $item['resourceKey'] . ':' . $item['id'], $data['items']));
        $this->assertArrayNotHasKey('types', $data);
    }

    public function testProviderEntriesAreMergedNewestFirstAndDescribeTheirType(): void
    {
        $events = $this->provider('events', [
            ['id' => '7', 'title' => 'Summer fest', 'workflowPlace' => 'draft', 'changed' => '2026-11-03T08:00:00+00:00', 'changerId' => 4, 'changer' => 'Erika Muster', 'typeTitle' => 'Concert', 'editAttributes' => ['x' => 1]],
            ['id' => '8', 'title' => 'Fair', 'changed' => '2026-11-06 12:00:00'],
        ]);

        $data = (new OpenItemsWidget($this->reader(), [$events]))->getData('de');

        $this->assertSame(['events:8', 'pages:p1', 'events:7', 'articles:a1'], array_map(static fn (array $item): string => $item['resourceKey'] . ':' . $item['id'], $data['items']));
        $this->assertSame([['resourceKey' => 'events', 'title' => 'test.events', 'icon' => 'su-calendar', 'view' => 'test.events.edit']], $data['types']);

        $summer = $data['items'][2];
        $this->assertSame(['Summer fest', 'draft', 4, 'Erika Muster', 'Concert', ['x' => 1]], [$summer['title'], $summer['workflowPlace'], $summer['changerId'], $summer['changer'], $summer['typeTitle'], $summer['editAttributes']]);

        $fair = $data['items'][0];
        $this->assertSame(['unpublished', null, '', null, []], [$fair['workflowPlace'], $fair['changerId'], $fair['changer'], $fair['typeTitle'], $fair['editAttributes']], 'missing details get neutral values');
    }

    public function testEveryProviderGetsTheLocaleAndItsOwnLimit(): void
    {
        $seen = [];
        $events = $this->provider('events', [], null, static function (string $locale, int $limit) use (&$seen): array {
            $seen = [$locale, $limit];

            return [];
        });

        (new OpenItemsWidget($this->reader(), [$events]))->getData('en');

        $this->assertSame(['en', OpenItemsWidget::LIMIT], $seen);
    }

    public function testAProviderWithoutPermissionIsNeitherAskedNorOffered(): void
    {
        $asked = false;
        $events = $this->provider('events', [], 'sulu.events', static function () use (&$asked): array {
            $asked = true;

            return [];
        });
        $reviews = $this->provider('reviews', [['id' => '1', 'title' => 'Great', 'changed' => '2026-11-02 10:00:00']], 'sulu.reviews');

        $data = (new OpenItemsWidget($this->reader(), [$events, $reviews], $this->checker('sulu.reviews')))->getData('de');

        $this->assertFalse($asked);
        $this->assertSame(['reviews'], array_column($data['types'], 'resourceKey'));
        $this->assertContains('reviews:1', array_map(static fn (array $item): string => $item['resourceKey'] . ':' . $item['id'], $data['items']));
    }

    public function testAFailingProviderIsSkippedAndThePagesStay(): void
    {
        $broken = $this->provider('events', [], null, static function (): array {
            throw new RuntimeException('table missing');
        });
        $fine = $this->provider('reviews', [['id' => '1', 'title' => 'Great', 'changed' => '2026-11-02 10:00:00']]);

        $data = (new OpenItemsWidget($this->reader(), [$broken, $fine]))->getData('de');

        $this->assertSame(['reviews'], array_column($data['types'], 'resourceKey'), 'the failing kind is not offered');
        $this->assertCount(3, $data['items']);
    }

    public function testProviderAmountIsLimitedPerProvider(): void
    {
        $rows = [];
        for ($i = 0; $i < OpenItemsWidget::LIMIT + 5; ++$i) {
            $rows[] = ['id' => (string) $i, 'title' => 'E' . $i, 'changed' => '2026-11-02 10:00:00'];
        }

        $data = (new OpenItemsWidget($this->reader(), [$this->provider('events', $rows)]))->getData('de');

        $this->assertCount(2 + OpenItemsWidget::LIMIT, $data['items']);
    }

    #[DataProvider('takenKeys')]
    public function testReservedAndDuplicateKeysAreRejected(string $first, string $second): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('already taken');

        (new OpenItemsWidget($this->reader(), [$this->provider($first, []), $this->provider($second, [])]))->getData('de');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function takenKeys(): iterable
    {
        yield 'pages' => ['pages', 'events'];
        yield 'articles' => ['events', 'articles'];
        yield 'twice' => ['events', 'events'];
    }
}
