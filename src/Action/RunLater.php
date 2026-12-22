<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Contracts\Http\HttpError;
use Crab\Deck\Access;
use Crab\Deck\Person;
use Crab\Queue\Retry;

/**
 * Does one row of an action that was put off. It is a job of the
 * application's queue, in a worker that has described the same panel, and is
 * found there by the place it was begun from. How a row went is told to
 * whoever began it. The job itself fails only when the row is to be tried
 * again, so that the queue gives it back after a pause.
 *
 * While it runs the queue keeps the job this worker's. It is given to another
 * one only when this one died or was held up for long.
 *
 * @internal
 */
#[Retry(tries: self::MOST + 1, backoff: [10, 60, 300])]
final readonly class RunLater
{
    /**
     * How often a row may be begun at most. The queue has one more, for a worker that dies with the last.
     */
    public const int MOST = 10;

    public function __construct(
        private Runs $runs,
        private Finder $finder,
        private Doer $doer,
        private Access $access,
    ) {}

    public function handle(string $run, int $place): void
    {
        $task = $this->runs->task($run, $place);
        if ($task === null) {
            return;
        }
        $person = $this->access->person($task['person']);
        $found = $person === null ? null : $this->found(Spot::of($task['spot']), $person);
        $action = $found?->act;
        $tries = $action instanceof Action ? $action->tries() : 1;
        $turn = $this->runs->take($run, $place, $tries);
        if ($turn === null) {
            return;
        }
        if ($found === null) {
            $this->runs->ended(
                $run,
                $place,
                $turn,
                $person === null ? 'Whoever began it may not use the panel any more.' : Doer::GONE,
            );
            return;
        }
        try {
            $why = $this->doer->later($found, $task['key'], $task['sent']);
        } catch (\Throwable $error) {
            if ($turn < $tries && $this->runs->putBack($run, $place, $turn)) {
                throw $error;
            }
            $why = $this->doer->broke($action, $error);
        }
        $this->runs->ended($run, $place, $turn, $why);
    }

    private function found(Spot $spot, Person $person): ?Found
    {
        try {
            return $this->finder->action($spot, $person);
        } catch (HttpError) {
            return null;
        }
    }
}
