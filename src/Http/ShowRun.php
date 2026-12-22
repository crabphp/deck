<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Action\Finder;
use Crab\Deck\Action\Runs;
use Crab\Deck\Action\Spot;
use Crab\Http\HttpException;

/**
 * How far an action is that goes on after its answer.
 */
final readonly class ShowRun
{
    public function __construct(
        private Runs $runs,
        private Finder $finder,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(string $run, Request $request): array
    {
        $person = Gate::person($request);
        return $this->runs->told($run, $person, fn(Spot $spot, array $keys): array => $this->finder->hides(
            $spot,
            $person,
            $keys,
        )) ?? throw new HttpException(404, 'There is no such run.');
    }
}
