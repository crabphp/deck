<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Tide\Model;
use Crab\Tide\ModelQuery;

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
     * Which rows of a resource they may see, said as conditions on the query of them:
     *
     *     if ($person->id !== 'admin') {
     *         $rows->where('project_id', $this->projectOf($person));
     *     }
     *
     * Every read of the resource starts with it, so that what they may not see is neither listed nor found, and is not
     * counted either. Leave it empty where whoever sees a resource sees all of it. It adds no order and no limit.
     *
     * @param ModelQuery<Model> $rows
     */
    public function rows(Person $person, Resource $resource, ModelQuery $rows): void;

    /**
     * @param string $do "see", "create", "edit", "delete", "export" for a table that is exportable(), or an action's name.
     * @param Model|null $row The row it is about. Without one it is asked whether the person may do it at all: an
     *     action is not shown over a list to whom that is refused, and is asked for again with each row. Which rows they
     *     see is not asked here: rows() says it.
     */
    public function may(Person $person, string $do, Resource|Page $on, ?Model $row): bool;
}
