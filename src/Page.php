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
     * What it is called in the menu; made from the class's name when empty.
     */
    public string $label = '';

    /**
     * The heading it stands under in the menu; none when empty.
     */
    public string $group = '';

    /**
     * Its mark in the menu, a name of Show\Mark; none when empty: "home".
     */
    public string $mark = '';

    /**
     * @return list<Block>
     */
    abstract public function content(): array;
}
