<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

use Crab\Contracts\Http\HttpError;
use Crab\Deck\Access;

/**
 * Does one row of an action that was put off. It is a job of the
 * application's queue, in a worker that has described the same panel, and is
 * found there by the place it was begun from. It never throws for the row,
 * whose failure is told to whoever began it, so the queue has nothing to try again.
 *
 * @internal
 */
final readonly class RunLater
{
    public function __construct(
        private Runs $runs,
        private Finder $finder,
        private Doer $doer,
        private Access $access,
    ) {}

    public function handle(string $run, int $place): void
    {
        $task = $this->runs->take($run, $place);
        if ($task === null) {
            return;
        }
        $this->runs->ended($run, $place, $this->done($task));
    }

    /**
     * @param array{person: string, spot: array<string, string>, sent: array<string, mixed>|null, key: string|null} $task
     */
    private function done(array $task): ?string
    {
        $person = $this->access->person($task['person']);
        if ($person === null) {
            return 'Whoever began it may not use the panel any more.';
        }
        try {
            $found = $this->finder->action(Spot::of($task['spot']), $person);
        } catch (HttpError) {
            return Doer::GONE;
        }
        return $this->doer->later($found, $task['key'], $task['sent']);
    }
}
