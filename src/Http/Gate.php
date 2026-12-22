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
 * through, and puts them on the request. What it answers is kept by no cache.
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
        $response = $person === null
            ? ErrorResponse::make($request, 401, 'Sign in to use the panel.')
            : $next->handle($request->withAttribute(self::ATTRIBUTE, $person));
        return $response->withHeader('Cache-Control', 'no-store')->withHeader('X-Content-Type-Options', 'nosniff');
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
