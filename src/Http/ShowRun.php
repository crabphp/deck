<?php

declare(strict_types=1);

namespace Crab\Deck\Http;

use Crab\Contracts\Http\Request;
use Crab\Deck\Action\Runs;
use Crab\Http\HttpException;

/**
 * How far an action is that goes on after its answer.
 */
final readonly class ShowRun
{
    public function __construct(
        private Runs $runs,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(string $run, Request $request): array
    {
        return $this->runs->told($run, Gate::person($request)) ?? throw new HttpException(404, 'There is no such run.');
    }
}
