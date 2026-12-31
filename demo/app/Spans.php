<?php

declare(strict_types=1);

namespace Demo;

use Crab\Contracts\Clock\Clock;
use Crab\Tide\ModelQuery;

/**
 * How long ago something was, in the few steps a filter offers.
 */
final readonly class Spans
{
    public const array OPTIONS = [
        'day' => 'Last 24 hours',
        'week' => '1–7 days ago',
        'month' => '7–30 days ago',
        'older' => 'Over 30 days ago',
        'never' => 'Never',
    ];

    /**
     * From how many days ago, and to how many.
     */
    private const array DAYS = ['day' => [0, 1], 'week' => [1, 7], 'month' => [7, 30], 'older' => [30, null]];

    public function __construct(
        private Clock $clock,
    ) {}

    /**
     * Keeps the rows whose date is in one of these spans.
     *
     * @param list<string> $spans
     */
    public function keep(ModelQuery $rows, string $column, array $spans): void
    {
        $rows->where(function (ModelQuery $any) use ($column, $spans): void {
            foreach ($spans as $span) {
                if ($span === 'never') {
                    $any->orWhereNull($column);
                    continue;
                }
                [$from, $to] = self::DAYS[$span];
                $any->orWhere(function (ModelQuery $one) use ($column, $from, $to): void {
                    // What is still to come is counted with the last day.
                    $from === 0 ? $one->whereNotNull($column) : $one->where($column, '<=', $this->ago($from));
                    if ($to !== null) {
                        $one->where($column, '>', $this->ago($to));
                    }
                });
            }
        });
    }

    private function ago(int $days): string
    {
        return $this->clock->now()->modify("-{$days} days")->format('Y-m-d H:i:s');
    }
}
