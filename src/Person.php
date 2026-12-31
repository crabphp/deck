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
     * @param string|null $stamp What ends every session of theirs when it changes, such as the hash of their password.
     *     Sessions keep only a hash of it, and it is never sent.
     * @param string|null $picture The address of a picture of theirs, shown beside the name.
     */
    public function __construct(
        public string $id,
        public string $name,
        #[\SensitiveParameter]
        public ?string $stamp = null,
        public ?string $picture = null,
    ) {}
}
