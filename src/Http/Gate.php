<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Handler;
use Crab\Contracts\Http\Middleware;
use Crab\Contracts\Http\Request;
use Crab\Deck\Person;
use Crab\Deck\Session\SignedIn;
use Crab\Http\ErrorResponse;
use Psr\Http\Message\ResponseInterface;

/**
 * Around everything the panel says of the application: lets a known person
 * through, and puts them on the request.
 *
 * The interface says in "Deck-Person" whose screen asks. In another tab of the
 * same browser someone else may have signed in since, and what one person
 * began is not done in the name of the next.
 */
final readonly class Gate implements Middleware
{
    private const string ATTRIBUTE = 'deck.person';

    public function __construct(
        private SignedIn $signedIn,
    ) {}

    public function handle(Request $request, Handler $next): ResponseInterface
    {
        $person = $this->signedIn->person($request);
        if ($person === null) {
            return ErrorResponse::make($request, 401, 'Sign in to use the panel.');
        }
        $asks = $request->getHeaderLine('Deck-Person');
        return $asks !== '' && rawurldecode($asks) !== $person->id
            ? ErrorResponse::make($request, 409, 'Someone else is signed in here now. Load the page again.')
            : $next->handle($request->withAttribute(self::ATTRIBUTE, $person));
    }

    /**
     * Who makes a request that came through here.
     */
    public static function person(Request $request): Person
    {
        $person = $request->getAttribute(self::ATTRIBUTE);
        return $person instanceof Person
            ? $person
            : throw new \LogicException('This route of the panel is not behind ' . self::class . '.');
    }
}
