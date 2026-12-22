<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Deck\Form\Form;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Show\Mark;
use Crab\Deck\Show\Sign;
use Crab\Deck\Table\Listed;
use Crab\Deck\Table\Source;
use Crab\Deck\Table\Table;
use Crab\Tide\Description;
use Crab\Tide\Model;

/**
 * A resource as the panel keeps it: its parts, checked and ready to draw.
 *
 * @internal
 */
final readonly class DescribedResource
{
    /**
     * @param string $name In addresses: "battle-results".
     * @param string $label In the menu: "Battle results".
     * @param string $one What one row is called: "Battle result".
     * @param Table $undone The table as the resource describes it, for the related lists, each of which changes it and prepares its own.
     * @param Call|string|null $title The method that titles a row, or the property that does.
     * @param Call|null $badge What gives the number in the menu.
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $one,
        public ?string $group,
        public Mark|Sign|null $mark,
        public Resource $resource,
        public Description $model,
        public Listed $listed,
        public Source $source,
        public Table $undone,
        public Table $table,
        private Call|string|null $title,
        private ?Call $badge,
        public Infolist $infolist = new Infolist(),
        public Form $form = new Form(),
    ) {}

    /**
     * The same with the rest of its parts, which may show the other resources.
     */
    public function with(Infolist $infolist, Form $form): self
    {
        return new self(...[...get_object_vars($this), 'infolist' => $infolist, 'form' => $form]);
    }

    /**
     * What a row is called at the head of its page: "Ada Nguyen", or "Player 7" when nothing says more.
     */
    public function titleOf(Model $row, Given $given): string
    {
        $title = match (true) {
            $this->title instanceof Call => $this->title->with($given->with($row)),
            $this->title === null => null,
            default => $row->{$this->title},
        };
        $title = trim((string) $title);
        return $title === '' ? "{$this->one} {$this->source->keyOf($row)}" : $title;
    }

    public function badge(Given $given): ?string
    {
        $badge = $this->badge?->with($given->with($this->source->start($given)));
        return match (true) {
            // None to see to is nothing to say.
            $badge === null, $badge === 0 => null,
            is_int($badge) => number_format($badge),
            default => (string) $badge,
        };
    }

    /**
     * The row of this key, with what its page needs; null when there is none within reach of this person.
     */
    public function find(string $key, Given $given): ?Model
    {
        $id = $this->source->key($key);
        $row = $id === null ? null : $this->infolist->read($this->source->start($given), $id);
        $access = $given->named('access');
        return $row !== null
        && $access instanceof Access
        && $access->may($given->typed(Person::class), 'see', $this->resource, $row)
            ? $row
            : null;
    }
}
