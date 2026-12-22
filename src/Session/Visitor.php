<?php

declare(strict_types=1);

namespace Crab\Deck\Session;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\Person;

/**
 * Whoever has a session, as long as the application's Access still knows
 * them. Without an Access of the application's there is nothing to sign in
 * to, and whoever is at this machine is let in.
 *
 * @internal
 */
final readonly class Visitor implements SignedIn
{
    public function __construct(
        private Access $access,
        private Sessions $sessions,
    ) {}

    public function person(Request $request): ?Person
    {
        if ($this->access instanceof OpenAccess) {
            return ThisMachine::asks($request) ? $this->access->person('local') : null;
        }
        $id = $this->sessions->person($request);
        if ($id === null) {
            return null;
        }
        $person = $this->access->person($id);
        if ($person === null) {
            // Not only for now: let in again later, they sign in again.
            $this->sessions->end($request);
        }
        return $person;
    }
}
