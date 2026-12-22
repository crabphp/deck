<?php

declare(strict_types=1);

namespace Crab\Deck\Session;

use Crab\Deck\Access;
use Crab\Deck\Page;
use Crab\Deck\Person;
use Crab\Deck\Resource;
use Crab\Tide\Model;

/**
 * Everything to everyone, for an application being made that has no Access
 * yet. It stands only while app.debug is on, and Gate then answers this
 * machine alone.
 *
 * @internal
 */
final readonly class OpenAccess implements Access
{
    public function signIn(string $name, #[\SensitiveParameter] string $password): Person
    {
        return $this->person($name);
    }

    public function person(string $id): Person
    {
        return new Person($id, 'You');
    }

    public function may(Person $person, string $do, Resource|Page $on, ?Model $row): bool
    {
        return true;
    }
}
