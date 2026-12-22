<?php

declare(strict_types=1);

namespace Crab\Deck\Layout;

use Crab\Deck\Block;
use Crab\Deck\Given;
use Crab\Deck\Place;

/**
 * A layout with blocks in it.
 */
abstract class Group extends Layout
{
    /**
     * @var list<Block>
     */
    private array $blocks = [];

    public function schema(Block ...$blocks): static
    {
        $copy = clone $this;
        $copy->blocks = array_values($blocks);
        return $copy;
    }

    /**
     * @return list<Block>
     */
    public function blocks(): array
    {
        return $this->blocks;
    }

    /**
     * The same layout with these in it, which are prepared.
     *
     * @internal
     * @param list<Block> $blocks
     */
    public function holding(array $blocks): static
    {
        $copy = clone $this;
        $copy->blocks = $blocks;
        return $copy;
    }

    public function prepare(Place $place): static
    {
        $copy = parent::prepare($place);
        $copy->blocks = [];
        foreach ($this->blocks as $index => $block) {
            $copy->blocks[] = $block->prepare($place->child($index));
        }
        return $copy;
    }

    public function draw(Given $given): ?array
    {
        if (!$this->present($given)) {
            return null;
        }
        $in = array_values(array_filter(
            array_map(static fn(Block $block): ?array => $block->draw($given), $this->blocks),
            static fn(?array $block): bool => $block !== null,
        ));
        if ($in === [] && $this->blocks !== [] && !$this->conditional()) {
            // Nothing in it is for this person or this row, and an empty box says only that something is kept from them.
            return null;
        }
        return [
            'is' => $this->is(),
            ...self::said(['id' => $this->conditional() ? $this->id() : null, ...$this->describe($given)]),
            'in' => $in,
        ];
    }

    /**
     * What it says of itself, beside the blocks in it.
     *
     * @return array<string, mixed>
     */
    abstract protected function describe(Given $given): array;
}
