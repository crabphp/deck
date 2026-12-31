<?php

declare(strict_types=1);

namespace Crab\Deck\Report;

use Crab\Deck\Show\Address;
use Crab\Deck\Show\Words;

/**
 * What one person wrote, in a Talk:
 *
 *     Message::make($player->name, $ticket->body, $ticket->created_at)->picture($player->avatar)
 *     Message::make($reply->staff, $reply->body, $reply->created_at)->ours()
 */
final readonly class Message
{
    /**
     * @param string $text As it was written; none of it is read as HTML.
     */
    private function __construct(
        private string $who,
        private string $text,
        private ?\DateTimeInterface $at,
        private ?string $picture = null,
        private bool $ours = false,
    ) {}

    public static function make(string $who, string $text, ?\DateTimeInterface $at = null): self
    {
        return new self($who, $text, $at);
    }

    /**
     * The address of a picture of whoever wrote it.
     */
    public function picture(?string $picture): self
    {
        return new self($this->who, $this->text, $this->at, $picture, $this->ours);
    }

    /**
     * Says that it was written for the application, and not to it.
     */
    public function ours(bool $ours = true): self
    {
        return new self($this->who, $this->text, $this->at, $this->picture, $ours);
    }

    /**
     * @internal
     * @return array<string, mixed>
     */
    public function draw(\DateTimeInterface $now, \DateTimeZone $zone): array
    {
        $picture = $this->picture === null ? null : Address::ofImage($this->picture);
        return [
            'who' => $this->who,
            'text' => $this->text,
            ...(
                $this->at === null
                    ? []
                    : ['at' => Words::since($this->at, $now), 'tip' => Words::date($this->at, $zone)]
            ),
            ...($picture === null ? [] : ['picture' => $picture]),
            ...($this->ours ? ['ours' => true] : []),
        ];
    }
}
