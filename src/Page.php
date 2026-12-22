<?php

declare(strict_types=1);

namespace Crab\Deck;

/**
 * A page of the panel that is about no one row. Like a resource it is
 * described once a worker, and holds nothing of a request.
 */
abstract class Page
{
    /**
     * @return list<Block>
     */
    abstract public function content(): array;
}
