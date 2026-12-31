<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Deck\Form\Form;
use Crab\Deck\Infolist\Infolist;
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
     * @param Call|null $badge What gives the number in the menu.
     * @param \ArrayObject<string, true> $icons Those its screens show, filled as they are described.
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $one,
        public ?string $group,
        public ?string $mark,
        public Resource $resource,
        public Description $model,
        public Listed $listed,
        public Source $source,
        public Table $undone,
        public Table $table,
        private ?Call $badge,
        public \ArrayObject $icons,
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
     * What a row is called at the head of its page.
     */
    public function titleOf(Model $row, Given $given): string
    {
        return $this->listed->titleOf($row, $given);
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
     * Whether this person may make a new row, by the form there is for it.
     */
    public function makes(Given $given, Access $access): bool
    {
        return (
            in_array('create', $this->resource->can, true)
            && !$this->form->isEmpty()
            && $access->may($given->typed(Person::class), 'create', $this->resource, null)
        );
    }

    /**
     * What stands around the title of a row's screens.
     *
     * @param Model $row Read with what its page needs.
     * @return array<string, mixed> A Head.
     */
    public function head(Model $row, Given $given): array
    {
        return [
            'one' => $this->one,
            'key' => (string) $this->source->keyOf($row),
            'title' => $this->titleOf($row, $given),
            ...$this->infolist->head($row, $given),
        ];
    }

    /**
     * The row of this key, with what its page needs; null when there is none within reach of this person.
     */
    public function find(string $key, Given $given): ?Model
    {
        $id = $this->source->key($key);
        return $id === null ? null : $this->infolist->read($this->source->start($given), $id);
    }
}
