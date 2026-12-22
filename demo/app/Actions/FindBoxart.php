<?php

declare(strict_types=1);

namespace Demo\Actions;

use Crab\Deck\Action\Failed;
use Crab\Engine\Async\Async;
use Crab\Engine\EventLoop;
use Demo\Models\Game;

/**
 * Looks for the picture of a game's box, as slowly as a service elsewhere would answer.
 */
final readonly class FindBoxart
{
    public function handle(Game $game): void
    {
        Async::sleep(EventLoop::current(), 0.2);
        if (($game->id % 7) === 3) {
            throw new Failed('No box is known for this game.');
        }
        $game->save(['boxart' => '/avatars/' . ($game->id % 4) . '.svg']);
    }
}
