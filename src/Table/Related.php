<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Deck\Access;
use Crab\Deck\Call;
use Crab\Deck\Given;
use Crab\Deck\Person;
use Crab\Deck\Place;
use Crab\Deck\Resource;
use Crab\Deck\Show\Words;

/**
 * The list of another resource, of the rows that belong to the one the page
 * is about: Related::make('games', Games::class). Its columns, filters and
 * search come with it, and whoever may not see that resource does not see
 * this either. A column that says of each row whose it is, is left out here,
 * unless table() names the columns.
 *
 * It is named after a relation of the model. Named after none, query() says which rows. On a page that is about no
 * row it is the resource's own list, all of it or what query() keeps, under a name of your own:
 *
 *     Related::make('new_players', Players::class)
 *         ->query(fn (PlayerQuery $players, Data $filters) => $players->since($filters->window))
 *         ->table(fn (Table $table) => $table->columns(Text::make('name'))->filters()->perPage(10))
 */
final class Related extends Part
{
    /**
     * The table as it is shown here; null until prepared.
     */
    private ?Table $table = null;
    private ?Resource $of = null;

    /**
     * @var (\Closure(Table): Table)|null
     */
    private ?\Closure $change = null;

    /**
     * @param class-string<Resource> $resource
     */
    private function __construct(
        private readonly string $name,
        private readonly string $resource,
    ) {}

    /**
     * @param class-string<Resource> $resource
     */
    public static function make(string $name, string $resource): self
    {
        return new self($name, $resource);
    }

    public function is(): string
    {
        return 'related';
    }

    /**
     * Which of the rows, given their query and the row the page is about:
     *
     *     ->query(fn (GameQuery $games, Player $player) => $games->where('is_public', true))
     */
    public function query(\Closure $query): self
    {
        return $this->with('query', $query);
    }

    /**
     * Changes the other resource's table for this place:
     *
     *     ->table(fn (Table $table) => $table->columns(Text::make('title'))->perPage(10))
     *
     * @param \Closure(Table): Table $table
     */
    public function table(\Closure $table): self
    {
        $copy = clone $this;
        $change = $this->change;
        $copy->change = $change === null ? $table : static fn(Table $first): Table => $table($change($first));
        return $copy;
    }

    public function named(): string
    {
        return "Related \"{$this->name}\"";
    }

    protected function called(): string
    {
        return Words::label($this->name);
    }

    public function prepare(Place $place): static
    {
        $other = $place->resources[$this->resource] ?? throw $place->mistake(
            "{$this->named()} shows {$this->resource}, which is not in the panel; give it to DeckPlugin too.",
        );
        if ($this->option('report') !== null) {
            throw $place->mistake("{$this->named()} has report(), and its rows are read from the database.");
        }
        $model = $place->model;
        if ($model === null && $place->page === null) {
            throw $place->mistake("{$this->named()} belongs to a row, and there is none here.");
        }
        $relation = $model?->relations[$this->name] ?? null;
        if (
            $model !== null
            && $relation !== null
            && ($relation->related !== $other->model->model || !$relation->kind->many())
        ) {
            throw $place->mistake(
                "{$this->named()}: {$model->model}::\${$this->name} is not a list of {$other->model->model}, which {$this->resource} shows.",
            );
        }
        if ($model !== null && $relation === null && $this->option('query') === null) {
            throw $place->mistake(
                "{$this->named()}: {$model->model} has no relation \"{$this->name}\"; name one, or say which rows with query().",
            );
        }
        $copy = parent::prepare($place);
        $owner = $relation === null ? null : new Owner($relation, $other->model, $place->listed);
        $table = $this->change === null ? $other->undone : ($this->change)($other->undone);
        if ($owner !== null && $table->hasColumnsOf($other->undone)) {
            // Nobody named the columns for this place, and one that says the same in each row says nothing.
            $table = $table->withoutOwner($owner->fixed(), $other->model);
        }
        $further = $copy->option('query');
        $copy->of = $other->resource;
        $copy->table = $table->of(
            $other->listed,
            $other->source->of($model?->model, $relation?->name, $further instanceof Call ? $further : null),
            $place->in("{$place->in}, {$this->named()}")->relatedTo($owner),
        );
        return $copy;
    }

    public function shown(Given $given): bool
    {
        $access = $given->named('access');
        return (
            $this->of !== null
            && $access instanceof Access
            && $access->may($given->typed(Person::class), 'see', $this->of, null)
            && parent::shown($given)
        );
    }

    /**
     * The table as it is here, to do something to its rows.
     *
     * @internal
     */
    public function shownTable(): Table
    {
        return $this->table ?? throw new \LogicException("{$this->named()} was asked before it was prepared.");
    }

    protected function made(Given $given, Asked $asked): array
    {
        $text = $this->value('text', $given);
        return $this->shownTable()->read($given, $asked, $this->title($given), $text === null ? null : (string) $text);
    }

    protected function call(string $option, \Closure $closure, Place $place): Call
    {
        $other = $place->resources[$this->resource] ?? null;
        return $option === 'query' && $other !== null
            ? $place->giving([$other->model->query, ...$place->types])->call($closure, "query() of {$this->named()}")
            : parent::call($option, $closure, $place);
    }

    protected function belongs(): string
    {
        return 'it is the list of a resource, for an infolist or a page.';
    }
}
