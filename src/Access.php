<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Tide\Model;

/**
 * Who may use the panel, and what each may do. The application answers it,
 * and binds its answer in the container; without one Deck does not start, so
 * that a panel is never open by mistake.
 */
interface Access
{
    public function signIn(string $name, #[\SensitiveParameter] string $password): ?Person;

    /**
     * The person of this id, asked on each request, so that someone no
     * longer allowed is out at once; null when they may not use the panel.
     */
    public function person(string $id): ?Person;

    /**
     * @param string $do "see", "create", "edit", "delete", or an action's name.
     * @param Model|null $row The row it is about. Without one it is asked whether the person may do it at all: an
     *     action is not shown over a list to whom that is refused, and is asked for again with each row.
     */
    public function may(Person $person, string $do, Resource|Page $on, ?Model $row): bool;
}
