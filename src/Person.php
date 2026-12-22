<?php

declare(strict_types=1);

namespace Crab\Deck;

/**
 * Whoever uses the panel, as the application's Access knows them. Closures
 * are given it by its type.
 */
final readonly class Person
{
    /**
     * @param string $id What tells this person from every other, for Access::person().
     * @param string $name Shown in the panel.
     */
    public function __construct(
        public string $id,
        public string $name,
    ) {}
}
