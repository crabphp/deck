<?php

declare(strict_types=1);

namespace Demo\Models;

/**
 * What a post is about, and the sections there are for it.
 */
enum Kind: string
{
    case Announcement = 'announcement';
    case Release = 'release';
    case Event = 'event';

    /**
     * @return array<string, string>
     */
    public function sections(): array
    {
        return match ($this) {
            self::Announcement => ['company' => 'Company', 'policy' => 'Rules and policy'],
            self::Release => ['client' => 'Client', 'server' => 'Server', 'cores' => 'Cores'],
            self::Event => ['tournament' => 'Tournaments', 'stream' => 'Streams', 'meeting' => 'Meetings'],
        };
    }
}
