<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Access;
use Crab\Deck\Given;
use Crab\Deck\Panel;
use Crab\Deck\Refused;
use Crab\Deck\Table\Asked;
use Crab\Http\Response;

/**
 * How many rows a list has in each of its views, or for each option of a filter. It is asked for apart from the rows, so
 * that these never wait for it.
 */
final readonly class ShowCounts
{
    public function __construct(
        private Panel $panel,
        private Access $access,
    ) {}

    public function handle(string $resource, Request $request): Response
    {
        $person = Gate::person($request);
        $described = ShowList::seen($this->panel, $this->access, $person, $resource);
        $of = $request->getQueryParams()['of'] ?? null;
        if ($of !== null && !is_string($of)) {
            throw new Refused('"of" takes the name of one filter.');
        }
        $counts = $described->table->counts(Given::to($person, $this->access), Asked::of($request, ['of']), $of);
        return Response::json((object) $counts);
    }
}
