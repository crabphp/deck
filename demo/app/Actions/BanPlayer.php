<?php

declare(strict_types=1);

namespace Demo\Actions;

use Crab\Contracts\Clock\Clock;
use Crab\Deck\Action\Failed;
use Crab\Validation\Data;
use Demo\Models\Plan;
use Demo\Models\Player;

final readonly class BanPlayer
{
    public function __construct(
        private Clock $clock,
    ) {}

    public function handle(Player $player, Data $data): void
    {
        if ($player->plan === Plan::Pro && $data->reason === null) {
            throw Failed::under('reason', 'Say why: this player pays for Pro, and will ask.');
        }
        $player->save(['banned_at' => $this->clock->now(), 'ban_reason' => $data->reason]);
    }
}
