<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\Session\OpenAccess;
use Crab\Deck\Session\Sessions;
use Crab\Deck\Session\Tries;
use Crab\Engine\Async\Async;
use Crab\Engine\EventLoop;
use Crab\Http\HttpException;
use Crab\Http\Response;
use Crab\Validation\Data;
use Crab\Validation\Fields;
use Crab\Validation\RejectUnknown;

/**
 * Signing in. A name nobody has and a password that is wrong are answered
 * alike, and as late: whatever the application's Access takes for either,
 * a refusal is not sent before a fixed time has passed.
 */
final readonly class SignIn
{
    /**
     * @param float $refusedAfter Seconds, longer than a password takes to check.
     */
    public function __construct(
        private Access $access,
        private Sessions $sessions,
        private Tries $tries,
        private ShowPanel $panel,
        private float $refusedAfter = 0.6,
    ) {}

    public function handle(
        Request $request,
        #[RejectUnknown, Fields(['name' => 'string', 'password' => 'string']), \SensitiveParameter]
        Data $given,
    ): Response {
        if ($this->access instanceof OpenAccess) {
            throw new HttpException(
                422,
                'This panel has no sign-in yet: its application does not say who may use it, so it answers only the machine it runs on.',
            );
        }
        $start = hrtime(true);
        [$name, $password] = [trim($given->name), $given->password];
        $this->tries->count($request->ip(), $name);
        // A password longer than any is not worth its hashing.
        $person =
            $name === '' || $password === '' || strlen($password) > 1_000 || strlen($name) > 1_000
                ? null
                : $this->access->signIn($name, $password);
        if ($person === null) {
            $passed = (hrtime(true) - $start) / 1e9;
            Async::sleep(EventLoop::current(), max(0.0, $this->refusedAfter - $passed));
            throw new HttpException(422, 'That name and password do not go together.');
        }
        $this->tries->forget($name);
        $cookie = $this->sessions->begin($request, $person->id, $person->stamp);
        return Response::json($this->panel->of($person))->withCookie($cookie);
    }
}
