<?php

declare(strict_types=1);

namespace Crab\Deck\Session;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\Person;

/**
 * Who makes a request while Deck has no sign-in, which the next step
 * brings: with an Access of the application, nobody yet; without one, whoever
 * is at this machine.
 *
 * @internal
 */
final readonly class BeforeSignIn implements SignedIn
{
    public function __construct(
        private Access $access,
    ) {}

    public function person(Request $request): ?Person
    {
        return $this->access instanceof OpenAccess && self::isLocal($request) ? $this->access->person('local') : null;
    }

    /**
     * Whether the browser is on this machine and asked for it by its own
     * name. A page of another site can have its name point here, and would
     * otherwise read the panel through the visitor's browser.
     */
    private static function isLocal(Request $request): bool
    {
        $host = strtolower($request->getUri()->getHost());
        $ip = $request->ip();
        return (
            in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
            && ($ip === '::1' || str_starts_with($ip, '127.'))
        );
    }
}
