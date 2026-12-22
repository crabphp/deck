<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Deck\DescribedResource;
use Crab\Deck\Given;
use Crab\Deck\Table\Listed;
use Crab\Deck\Table\Source;
use Crab\Deck\Table\Table;
use Crab\Tide\Model;

/**
 * An action this person has, with whose rows it is for and how they are found.
 *
 * @internal
 */
final readonly class Found
{
    /**
     * @param Given $given Who asks, with the row that a list inside a page stands on.
     * @param DescribedResource $page The resource whose page or list it is on.
     * @param Table|null $table The table it is on; null for one of a page.
     */
    public function __construct(
        public Act $act,
        public Spot $spot,
        public Given $given,
        public DescribedResource $page,
        public ?Table $table,
    ) {}

    /**
     * Whose rows it is for.
     */
    public function listed(): Listed
    {
        return $this->table?->listed() ?? $this->page->listed;
    }

    public function source(): Source
    {
        return $this->table?->source() ?? $this->page->source;
    }

    /**
     * The rows of these keys, in reach of this person and as the action's closures would read them, by the keys as they
     * were sent.
     *
     * @param list<string> $keys
     * @return array<string, Model>
     */
    public function rows(array $keys): array
    {
        if ($this->table === null) {
            $row = $this->page->find($keys[0] ?? '', $this->given);
            return $row === null ? [] : [$keys[0] => $row];
        }
        $ids = array_filter(array_map($this->source()->key(...), $keys), static fn(mixed $id): bool => $id !== null);
        $rows = [];
        foreach ($this->table->rowsOf(array_values($ids), $this->given) as $id => $row) {
            $rows[(string) $id] = $row;
        }
        return $rows;
    }
}
