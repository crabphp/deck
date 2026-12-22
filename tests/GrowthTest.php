<?php

declare(strict_types=1);

namespace Crab\Deck\Tests;

use Crab\Contracts\Async\Async;
use Crab\Deck\Tests\Support\DemoTestCase;
use Demo\GrowthReport;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The demo's report, on both databases: every part of it, in every period.
 */
final class GrowthTest extends DemoTestCase
{
    #[DataProvider('drivers')]
    public function testEveryPartAnswersInEveryPeriod(string $driver): void
    {
        $this->start($driver);
        $admin = $this->as('admin');
        foreach (['growth' => ['7', '30', '90', 'all'], 'welcome' => ['']] as $page => $windows) {
            foreach ($windows as $window) {
                $screen = $admin->get("/admin/api/p/{$page}" . ($window === '' ? '' : "?filter[window]={$window}"));
                $ids = self::ids($screen->assertStatus(200)->json('blocks'));
                self::assertGreaterThanOrEqual($page === 'growth' ? 13 : 4, count($ids));
                foreach ($ids as $id) {
                    $on = $window === '' ? '' : "&on[window]={$window}";
                    $part = $admin->get("/admin/api/part?page={$page}&id={$id}{$on}");
                    self::assertSame(200, $part->status, "{$page} {$id} {$window}: " . json_encode($part->json()));
                }
            }
        }
    }

    public function testWhatSeveralPartsNeedAtOnceIsAskedOfTheDatabaseOnce(): void
    {
        $this->start();
        $report = $this->app->container->get(GrowthReport::class);
        $first = $report->systems();
        $asked = count($this->statements);
        self::assertSame($first, $report->systems());
        self::assertCount($asked, $this->statements);
        $report->forget();
        $this->app->container->get(Async::class)->all(array_fill(0, 5, static fn(): array => $report->systems()));
        self::assertCount(2 * $asked, $this->statements);
    }

    /**
     * @param list<array<string, mixed>> $blocks
     * @return list<string>
     */
    private static function ids(array $blocks): array
    {
        $ids = [];
        foreach ($blocks as $block) {
            $own = in_array($block['is'], ['stats', 'chart', 'table', 'related'], true) ? [$block['id']] : [];
            $ids = [...$ids, ...$own, ...self::ids($block['in'] ?? [])];
        }
        return $ids;
    }
}
