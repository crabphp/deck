<?php

declare(strict_types=1);

namespace Crab\Deck\Report;

use Crab\Contracts\Clock\Clock;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Refused;
use Crab\Deck\Table\Asked;
use Crab\Deck\Table\Part;

/**
 * What was written to one another, the first first:
 *
 *     Talk::make('Conversation', fn (Ticket $ticket): array => [
 *         Message::make($ticket->player->name, $ticket->body, $ticket->created_at),
 *         ...array_map(fn (Reply $reply) => Message::make($reply->staff, $reply->body, $reply->created_at)->ours(), $ticket->replies),
 *     ])
 *
 * The closure is given the row of a row's page, the person and any service. With an action that is open() the answer is
 * written right under it.
 */
final class Talk extends Part
{
    private ?\DateTimeZone $zone = null;

    private function __construct(
        private readonly string $title,
    ) {}

    /**
     * @param string $title May be empty, when the page is about nothing else.
     */
    public static function make(string $title, \Closure $messages): self
    {
        return new self($title)
            ->with('messages', $messages)
            ->with('now', static fn(Clock $clock): \DateTimeImmutable => $clock->now());
    }

    public function is(): string
    {
        return 'talk';
    }

    /**
     * What is said when nobody has written anything.
     */
    public function empty(string|\Closure $words): self
    {
        return $this->with('empty', $words);
    }

    public function named(): string
    {
        return "Talk \"{$this->title}\"";
    }

    public function prepare(Place $place): static
    {
        $copy = parent::prepare($place);
        $copy->zone = $place->zone();
        return $copy;
    }

    protected function called(): string
    {
        return $this->title;
    }

    protected function made(Given $given, Asked $asked): array
    {
        $this->takesNoList($asked);
        if ($asked->filters !== []) {
            throw new Refused('What was written has no filter of its own.');
        }
        $zone = $this->zone ?? throw new \LogicException("{$this->named()} was asked before it was prepared.");
        $now = $this->value('now', $given);
        $messages = [];
        foreach ((array) $this->value('messages', $given) as $message) {
            if (!$message instanceof Message) {
                throw new \LogicException(
                    "{$this->named()} gives a "
                    . get_debug_type($message)
                    . ' among its messages; give Message::make(...).',
                );
            }
            $messages[] = $message->draw($now, $zone);
        }
        return [
            'title' => $this->title($given),
            ...self::said(['text' => $this->value('text', $given), 'empty' => $this->value('empty', $given)]),
            'messages' => $messages,
        ];
    }

    protected function belongs(): string
    {
        return 'it is what was written to one another, for an infolist or a page.';
    }
}
