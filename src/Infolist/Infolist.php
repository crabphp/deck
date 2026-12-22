<?php

declare(strict_types=1);

namespace Crab\Deck\Infolist;

use Crab\Deck\Block;
use Crab\Deck\Given;
use Crab\Deck\Layout\Group;
use Crab\Deck\Layout\Layout;
use Crab\Deck\Place;
use Crab\Deck\Show\Computed;
use Crab\Deck\Show\Show;
use Crab\Deck\Table\Part;
use Crab\Tide\Model;
use Crab\Tide\ModelQuery;

/**
 * One row, laid out to be read. It is described once and draws every row:
 * the row is an argument.
 */
final class Infolist
{
    /**
     * The families of block that may stand in an infolist.
     */
    public const array FAMILIES = [Layout::class, Show::class, Part::class];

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

    /**
     * @var list<array{Computed, list<Block>}> The computed values, each with the layouts it is in.
     */
    private array $computed = [];

    /**
     * The property that is the row's key.
     */
    private string $key = '';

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
        $copy->computed = self::computed($copy->blocks);
        $copy->key = $place->model->key->name ?? '';
        return $copy;
    }

    /**
     * The row of this key, of those the query reaches, with what the shown
     * values need: a query for itself and one for each relation.
     */
    public function read(ModelQuery $query, int|string $key): ?Model
    {
        if ($this->relations !== []) {
            $query = $query->with(...$this->relations);
        }
        if ($this->counts !== []) {
            $query = $query->withCount(...$this->counts);
        }
        return $query->find($key);
    }

    /**
     * @param Given $given Who asks, without the row.
     * @return list<array<string, mixed>>
     */
    public function draw(Model $row, Given $given): array
    {
        $alone = $given;
        $given = $given->with($row);
        foreach ($this->computed as [$computed, $around]) {
            // What is not shown is not worked out.
            $shown = array_filter([...$around, $computed], static fn(Block $block): bool => !$block->shown($given))
            === [];
            $key = $row->{$this->key};
            $given = $given->and(
                $computed->place(),
                $shown ? $computed->compute([$key => $row], $alone)[$key] ?? null : null,
            );
        }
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
     * What loads later and has this place, when it is shown to this person for this row; null otherwise.
     */
    public function part(string $id, Model $row, Given $given): ?Part
    {
        $given = $given->with($row);
        $blocks = $this->blocks;
        $at = '';
        foreach (explode('.', $id) as $step) {
            $at = $at === '' ? $step : "{$at}.{$step}";
            $found = array_find($blocks, static fn(Block $block): bool => $block->id() === $at);
            if ($found === null || !$found->shown($given)) {
                return null;
            }
            if ($found instanceof Part) {
                return $at === $id ? $found : null;
            }
            $blocks = $found instanceof Group ? $found->blocks() : [];
        }
        return null;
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

    /**
     * @param list<Block> $blocks
     * @param list<Block> $around
     * @return list<array{Computed, list<Block>}>
     */
    private static function computed(array $blocks, array $around = []): array
    {
        $all = [];
        foreach ($blocks as $block) {
            if ($block instanceof Computed) {
                $all[] = [$block, $around];
            }
            if ($block instanceof Group) {
                $all = [...$all, ...self::computed($block->blocks(), [...$around, $block])];
            }
        }
        return $all;
    }
}
