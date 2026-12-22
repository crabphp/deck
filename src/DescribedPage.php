<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Deck\Action\Act;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Table\Filters;
use Crab\Deck\Table\Part;

/**
 * A page as the panel keeps it: its parts, checked and ready to draw.
 *
 * @internal
 */
final readonly class DescribedPage
{
    /**
     * @param list<Block> $blocks
     * @param list<Act> $actions
     * @param \ArrayObject<string, true> $icons Those it shows, filled as it is described.
     */
    public function __construct(
        public string $name,
        public string $label,
        public ?string $group,
        public Page $page,
        public ?string $mark = null,
        public array $blocks = [],
        public ?Filters $filters = null,
        public array $actions = [],
        public \ArrayObject $icons = new \ArrayObject(),
    ) {}

    /**
     * The same with what is on it, which may show the resources of the panel.
     *
     * @param list<Block> $blocks
     * @param list<Act> $actions
     */
    public function with(array $blocks, Filters $filters, array $actions, ?string $mark): self
    {
        return new self(...[
            ...get_object_vars($this),
            'blocks' => $blocks,
            'filters' => $filters,
            'actions' => $actions,
            'mark' => $mark,
        ]);
    }

    /**
     * What closures are given here: who asks, and what the page is narrowed by.
     *
     * @param array<string, string> $asked The filters as the address has them.
     */
    public function given(array $asked, Given $given): Given
    {
        return $this->filters === null
            ? $given
            : $given->with($this->filters->data($this->filters->chosen($asked, $given)));
    }

    /**
     * @param array<string, string> $asked The filters as the address has them.
     * @return array<string, mixed> A Screen.
     */
    public function draw(array $asked, Given $given): array
    {
        $chosen = $this->filters?->chosen($asked, $given) ?? [];
        $filters = Filters::draw($chosen, $given);
        $with = $this->filters === null ? $given : $given->with($this->filters->data($chosen));
        $drawn = array_map(static fn(Block $block): ?array => $block->draw($with), $this->blocks);
        return [
            'title' => $this->label,
            ...($this->page->text === '' ? [] : ['text' => $this->page->text]),
            ...($filters === [] ? [] : ['filters' => $filters]),
            'blocks' => array_values(array_filter($drawn, static fn(?array $block): bool => $block !== null)),
            'actions' => Infolist::drawActs($this->actions, null, $with, $this->page),
        ];
    }

    /**
     * What loads later and has this place, when it is shown to this person; null otherwise.
     *
     * @param Given $given With what the page is narrowed by.
     */
    public function part(string $id, Given $given): ?Part
    {
        return Infolist::partOf($this->blocks, $id, $given);
    }

    /**
     * An action at its head or in a section that this person sees.
     *
     * @param Given $given With what the page is narrowed by.
     */
    public function action(string $name, Given $given): ?Act
    {
        return array_find(
            [...$this->actions, ...Infolist::inSections($this->blocks, $given)],
            static fn(Act $act): bool => $act->name === $name,
        );
    }
}
