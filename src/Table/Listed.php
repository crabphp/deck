<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Deck\Call;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Resource;
use Crab\Tide\Description;
use Crab\Tide\Model;

/**
 * Whose rows a table has: the resource, what it and its rows are called, and what it says of saving one.
 *
 * @internal
 */
final readonly class Listed
{
    /**
     * @param string $name In addresses: "battle-results".
     * @param string $label In the menu: "Battle results".
     * @param string $one What one row is called: "Battle result".
     * @param Call|string|null $title The method that titles a row, or the property that does.
     * @param Call|null $saving What the resource adds to a row that is saved.
     */
    public function __construct(
        public string $name,
        public Resource $resource,
        public Description $model,
        public string $label,
        public string $one,
        private Call|string|null $title = null,
        public ?Call $saving = null,
    ) {}

    /**
     * Its list, under the panel's address.
     */
    public function address(): string
    {
        return "/r/{$this->name}";
    }

    /**
     * The page of a row of its.
     */
    public function to(Model $row): string
    {
        return $this->address() . '/' . rawurlencode((string) $this->keyOf($row));
    }

    public function keyOf(Model $row): int|string
    {
        $key = $this->model->key ?? throw new \LogicException("{$this->model->model} has no key.");
        return $row->{$key->name};
    }

    /**
     * What a row is called: "Ada Nguyen", or "Player 7" when nothing says more.
     */
    public function titleOf(Model $row, Given $given): string
    {
        $title = match (true) {
            $this->title instanceof Call => $this->title->with($given->with($row)),
            $this->title === null => null,
            default => $row->{$this->title},
        };
        $title = trim((string) $title);
        return $title === '' ? "{$this->one} {$this->keyOf($row)}" : $title;
    }

    /**
     * Several of its rows, as words in a sentence: "1 game", "7 games".
     */
    public function counted(int $count): string
    {
        return mb_strtolower($count === 1 ? $this->one : $this->label);
    }

    /**
     * Refuses an action that needs what the resource does not say can be done.
     */
    public function mustBeAble(string $what, Place $place, string $named): void
    {
        if (!in_array($what, $this->resource->can, true)) {
            throw $place->mistake(
                "{$named}: "
                . $this->resource::class
                . " does not say that its rows can be {$what}"
                . ($what === 'edit' ? 'ed' : 'd')
                . "; add \"{$what}\" to its \$can.",
            );
        }
    }
}
