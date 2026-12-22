<?php

declare(strict_types=1);

namespace Crab\Deck\Infolist;

use Crab\Deck\Action\Act;
use Crab\Deck\Action\DeleteAction;
use Crab\Deck\Action\EditAction;
use Crab\Deck\Block;
use Crab\Deck\Given;
use Crab\Deck\Layout\Group;
use Crab\Deck\Layout\Layout;
use Crab\Deck\Layout\Section;
use Crab\Deck\Page;
use Crab\Deck\Place;
use Crab\Deck\Resource;
use Crab\Deck\Show\Computed;
use Crab\Deck\Show\Show;
use Crab\Deck\Table\Part;
use Crab\Deck\Table\Table;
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
     * @var list<Act>|null Null when nothing was said of them.
     */
    private ?array $actions = null;
    private ?Resource $resource = null;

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

    /**
     * What can be done to the row, at the head of its page. Left out, it is what the resource's $can says: to edit and
     * to delete it. Called with nothing, there is none.
     */
    public function actions(Act ...$actions): self
    {
        $copy = clone $this;
        $copy->actions = array_values($actions);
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
        $copy->resource = $place->listed?->resource;
        $can = $copy->resource->can ?? [];
        $acts = $this->actions ?? [
            ...(in_array('edit', $can, true) ? [EditAction::make()] : []),
            ...(in_array('delete', $can, true) ? [DeleteAction::make()] : []),
        ];
        $copy->actions = Table::prepared($acts, $place->pageActions());
        self::checkNames($copy->blocks, $copy->actions, $place);
        return $copy;
    }

    /**
     * Refuses two actions of one name on a page, and two parts of one anchor.
     *
     * @internal
     * @param list<Block> $blocks
     * @param list<Act> $actions
     */
    public static function checkNames(array $blocks, array $actions, Place $place): void
    {
        $names = [];
        foreach ([...$actions, ...self::inSections($blocks)] as $act) {
            if (isset($names[$act->name])) {
                throw $place->mistake("two actions of the page are called \"{$act->name}\"; name one otherwise.");
            }
            $names[$act->name] = true;
        }
        $anchors = self::anchors($blocks);
        foreach (array_count_values($anchors) as $anchor => $times) {
            if ($times > 1) {
                throw $place->mistake("two parts of the page have the anchor \"{$anchor}\"; name one otherwise.");
            }
        }
    }

    /**
     * @param list<Block> $blocks
     * @return list<string>
     */
    private static function anchors(array $blocks): array
    {
        $anchors = [];
        foreach ($blocks as $block) {
            $its = match (true) {
                $block instanceof Part => [$block->anchored()],
                $block instanceof Group => self::anchors($block->blocks()),
                default => [],
            };
            $anchors = [...$anchors, ...array_filter($its, is_string(...))];
        }
        return $anchors;
    }

    /**
     * What can be done to this row, at the head of its page.
     *
     * @param Given $given Who asks, without the row.
     * @return list<array<string, mixed>>
     */
    public function acts(Model $row, Given $given): array
    {
        return self::drawActs($this->actions ?? [], $row, $given->with($row), $this->resource);
    }

    /**
     * An action at the head of the page or in a section that this person sees for this row.
     */
    public function action(string $name, Model $row, Given $given): ?Act
    {
        $shown = [...($this->actions ?? []), ...self::inSections($this->blocks, $given->with($row))];
        return array_find($shown, static fn(Act $act): bool => $act->name === $name);
    }

    /**
     * @internal
     * @param list<Act> $acts
     * @param Model|null $row Null on a page that is about none.
     * @param Given $given With the row.
     * @return list<array<string, mixed>>
     */
    public static function drawActs(array $acts, ?Model $row, Given $given, Resource|Page|null $on): array
    {
        $drawn = [];
        foreach ($on === null ? [] : $acts as $act) {
            $one = $act->onPage($given, $on, $row);
            if ($one !== null) {
                $drawn[] = $one;
            }
        }
        return $drawn;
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
        return self::partOf($this->blocks, $id, $given->with($row));
    }

    /**
     * @internal
     * @param list<Block> $blocks
     */
    public static function partOf(array $blocks, string $id, Given $given): ?Part
    {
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
     * The actions of the sections, of those shown when it is said for whom.
     *
     * @internal
     * @param list<Block> $blocks
     * @return list<Act>
     */
    public static function inSections(array $blocks, ?Given $given = null): array
    {
        $acts = [];
        foreach ($blocks as $block) {
            if (!$block instanceof Group || $given !== null && !$block->shown($given)) {
                continue;
            }
            $its = $block instanceof Section ? $block->acts() : [];
            $acts = [...$acts, ...$its, ...self::inSections($block->blocks(), $given)];
        }
        return $acts;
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
