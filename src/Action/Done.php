<?php

declare(strict_types=1);

namespace Crab\Deck\Action;

/**
 * How an action ended, for one that has more to say than done():
 *
 *     return Done::saying('Boxart found');
 *     return Done::to(Players::to($player->id), 'Player made');
 *
 * What is seen is asked for again in any case. For what could not be done, throw a Failed.
 */
final readonly class Done
{
    /**
     * @param string|null $message What is said; what done() says when null.
     * @param string|null $to Where to go: an address under the panel's, "/r/players/7", or a whole one.
     */
    public function __construct(
        public ?string $message = null,
        public ?string $to = null,
    ) {}

    public static function saying(string $message): self
    {
        return new self($message);
    }

    public static function to(string $to, ?string $message = null): self
    {
        return new self($message, $to);
    }
}
