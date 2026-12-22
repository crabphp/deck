<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Deck\DescribedPage;
use Crab\Deck\DescribedResource;
use Crab\Deck\Given;
use Crab\Deck\Page;
use Crab\Deck\Resource;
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
     * @param DescribedResource|DescribedPage $page The resource whose page or list it is on, or the page that is about no row.
     * @param Table|null $table The table it is on; null for one of a page.
     */
    public function __construct(
        public Act $act,
        public Spot $spot,
        public Given $given,
        public DescribedResource|DescribedPage $page,
        public ?Table $table,
    ) {}

    /**
     * Whether it is about no row: in a table's head, or on a page that is about none.
     */
    public function isOfNone(): bool
    {
        return $this->spot->at === Act::HEADER || $this->table === null && $this->page instanceof DescribedPage;
    }

    /**
     * What a person must be allowed to do it on.
     */
    public function on(): Resource|Page
    {
        return $this->page instanceof DescribedPage && $this->table === null
            ? $this->page->page
            : $this->listed()->resource;
    }

    /**
     * Whose rows it is for.
     */
    public function listed(): Listed
    {
        return $this->table?->listed() ?? $this->resource()->listed;
    }

    public function source(): Source
    {
        return $this->table?->source() ?? $this->resource()->source;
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
            $row = $this->resource()->find($keys[0] ?? '', $this->given);
            return $row === null ? [] : [$keys[0] => $row];
        }
        $ids = array_filter(array_map($this->source()->key(...), $keys), static fn(mixed $id): bool => $id !== null);
        $rows = [];
        foreach ($this->table->rowsOf(array_values($ids), $this->given) as $id => $row) {
            $rows[(string) $id] = $row;
        }
        return $rows;
    }

    private function resource(): DescribedResource
    {
        return $this->page instanceof DescribedResource
            ? $this->page
            : throw new \LogicException("The page {$this->page->name} is about no row.");
    }
}
