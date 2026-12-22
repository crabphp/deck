<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Action\Act;
use Crab\Deck\Action\Doer;
use Crab\Deck\Action\Finder;
use Crab\Deck\Action\Once;
use Crab\Deck\Action\Spot;
use Crab\Deck\Refused;

/**
 * Does an action, once however often it is sent.
 */
final readonly class DoAct
{
    public function __construct(
        private Finder $finder,
        private Doer $doer,
        private Once $once,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Request $request): array
    {
        $person = Gate::person($request);
        $sent = Body::of($request, [
            'resource',
            'page',
            'on',
            'action',
            'at',
            'owner',
            'part',
            'keys',
            'values',
            'once',
        ]);
        $keys = $sent['keys'] ?? null;
        if (
            !is_array($keys)
            || !array_is_list($keys)
            || array_filter($keys, static fn(mixed $key): bool => !is_string($key)) !== []
        ) {
            throw new Refused('"keys" takes a list of the rows\' keys.');
        }
        $spot = Spot::of($sent);
        if ($spot->action === null) {
            throw new Refused('Nothing says which action is meant.');
        }
        $values = Body::values($sent, false);
        return $this->once->do(
            $person,
            $sent['once'] ?? null,
            [$spot->toArray(), $keys, $values],
            fn(): array => $this->doer->do(
                $this->finder->action(
                    $spot->at === Act::PAGE && $spot->page === null ? $spot->about($keys[0] ?? '') : $spot,
                    $person,
                ),
                $keys,
                $values,
            ),
            fn(): bool => $this->finder->hides($spot, $person, $keys) === [],
        );
    }
}
