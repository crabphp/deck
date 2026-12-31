<?php

declare(strict_types=1);

namespace Demo;

use Crab\Contracts\Auth\PasswordHasher;
use Crab\Deck\Access;
use Crab\Deck\Page;
use Crab\Deck\Person;
use Crab\Deck\Resource;
use Crab\Tide\Model;
use Crab\Tide\ModelQuery;
use Demo\Admin\Overview;
use Demo\Admin\Players;
use Demo\Admin\Tickets;
use Demo\Admin\Welcome;

/**
 * Two people, both with the password "password": admin, who may see
 * and do everything, and support, who may see players and tickets, and answer tickets.
 */
final readonly class Staff implements Access
{
    private const array NAMES = ['admin' => 'Ada Admin', 'support' => 'Sam Support'];
    private const string HASH = '$2y$10$RkU1jxn2XMEPY77b7aY/MuKNgnLXD/kpun0//3io.YvtlNJHfx2Ga';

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
        return $name === null
            ? null
            : new Person($id, $name, picture: $id === 'admin' ? '/avatars/28.svg' : '/avatars/9.svg');
    }

    public function rows(Person $person, Resource $resource, ModelQuery $rows): void {}

    public function may(Person $person, string $do, Resource|Page $on, ?Model $row): bool
    {
        return match (true) {
            $person->id === 'admin' => true,
            $on instanceof Tickets => in_array($do, ['see', 'reply', 'close', 'reopen'], true),
            default => $do === 'see' && ($on instanceof Players || $on instanceof Overview || $on instanceof Welcome),
        };
    }
}
