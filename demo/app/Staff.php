<?php

declare(strict_types=1);

namespace Demo;

use Crab\Contracts\Auth\PasswordHasher;
use Crab\Deck\Access;
use Crab\Deck\Page;
use Crab\Deck\Person;
use Crab\Deck\Resource;
use Crab\Tide\Model;
use Demo\Admin\Players;
use Demo\Admin\Tickets;
use Demo\Admin\Welcome;

/**
 * Two people, both with the password "password": admin, who may see
 * everything, and support, who may see players and tickets only.
 */
final readonly class Staff implements Access
{
    private const array NAMES = ['admin' => 'Ada Admin', 'support' => 'Sam Support'];
    private const string HASH = '$2y$12$M16R3DzZFLVJhfcnbLTP9eTzsCGaN2/TYdTMp6CFE5W6yn4XqytnS';

    public function __construct(
        private PasswordHasher $passwords,
    ) {}

    public function signIn(string $name, #[\SensitiveParameter] string $password): ?Person
    {
        // Checked for a name nobody has, too, so that it takes as long.
        return $this->passwords->verify($password, self::HASH) ? $this->person(mb_strtolower($name)) : null;
    }

    public function person(string $id): ?Person
    {
        $name = self::NAMES[$id] ?? null;
        return $name === null ? null : new Person($id, $name);
    }

    public function may(Person $person, string $do, Resource|Page $on, ?Model $row): bool
    {
        return $person->id === 'admin' || in_array($on::class, [Welcome::class, Players::class, Tickets::class], true);
    }
}
