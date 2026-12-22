<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Action\Act;
use Crab\Deck\Action\Doer;
use Crab\Deck\Action\Finder;
use Crab\Deck\Action\Spot;

/**
 * Deletes a row as the action on its page does, which may do it in a way of its own. A page without one deletes nothing.
 */
final readonly class DeleteRow
{
    public function __construct(
        private Finder $finder,
        private Doer $doer,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(string $resource, string $key, Request $request): array
    {
        $spot = new Spot($resource, $key, 'delete', Act::PAGE);
        return $this->doer->do($this->finder->action($spot, Gate::person($request)), [$key], null);
    }
}
