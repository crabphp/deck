<?php

declare(strict_types=1);

namespace Crab\Deck\Infolist;

use Crab\Deck\Block;
use Crab\Deck\Given;
use Crab\Deck\Layout\Group;
use Crab\Deck\Layout\Layout;
use Crab\Deck\Person;
use Crab\Deck\Place;
use Crab\Deck\Show\Show;
use Crab\Tide\Model;

/**
 * One row, laid out to be read. It is described once and draws every row:
 * the row is an argument.
 */
final class Infolist
{
    /**
     * The families of block that may stand in an infolist.
     */
    public const array FAMILIES = [Layout::class, Show::class];

    /**
     * @var list<Block>
     */
    private array $blocks = [];

    /**
     * @var list<string>
     */
    private array $relations = [];

    /**
     * @var list<string>
     */
    private array $counts = [];

    public function schema(Block ...$blocks): self
    {
        $copy = clone $this;
        $copy->blocks = array_values($blocks);
        return $copy;
    }

    public function isEmpty(): bool
    {
        return $this->blocks === [];
    }

    public function prepare(Place $place): self
    {
        $copy = clone $this;
        $copy->blocks = [];
        foreach ($this->blocks as $index => $block) {
            $copy->blocks[] = $block->prepare($place->child($index));
        }
        $loads = self::loads($copy->blocks);
        $copy->relations = array_values(array_unique($loads['relations']));
        $copy->counts = array_values(array_unique($loads['counts']));
        return $copy;
    }

    /**
     * The row of this key, with what the shown values need, in one query for
     * itself and one for each relation; null when there is none.
     *
     * @param class-string<Model> $model
     */
    public function read(string $model, int|string $key): ?Model
    {
        $query = $model::query();
        if ($this->relations !== []) {
            $query = $query->with(...$this->relations);
        }
        if ($this->counts !== []) {
            $query = $query->withCount(...$this->counts);
        }
        return $query->find($key);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function draw(Model $row, Person $person): array
    {
        $given = new Given([], $row, $person);
        $drawn = [];
        foreach ($this->blocks as $block) {
            $one = $block->draw($given);
            if ($one !== null) {
                $drawn[] = $one;
            }
        }
        return $drawn;
    }

    /**
     * @param list<Block> $blocks
     * @return array{relations: list<string>, counts: list<string>}
     */
    private static function loads(array $blocks): array
    {
        $loads = ['relations' => [], 'counts' => []];
        foreach ($blocks as $block) {
            $its = match (true) {
                $block instanceof Show => $block->loads(),
                $block instanceof Group => self::loads($block->blocks()),
                default => ['relations' => [], 'counts' => []],
            };
            $loads['relations'] = [...$loads['relations'], ...$its['relations']];
            $loads['counts'] = [...$loads['counts'], ...$its['counts']];
        }
        return $loads;
    }
}
