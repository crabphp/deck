<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Deck\Block;
use Crab\Deck\Given;

/**
 * What a page loads later, when it comes into view: the page has its place
 * and its title, and the browser asks for the rest by that place. The place
 * is looked up again in what the resource describes, for this person and
 * this row, so none can be made up.
 */
abstract class Part extends Block
{
    abstract public function title(Given $given): string;

    /**
     * What is in it.
     *
     * @return array<string, mixed>
     */
    abstract public function answer(Given $given, Asked $asked): array;

    public function draw(Given $given): ?array
    {
        return (
            $this->shown($given) ? ['is' => $this->is(), 'id' => $this->id(), 'title' => $this->title($given)] : null
        );
    }
}
