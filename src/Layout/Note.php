<?php

declare(strict_types=1);

namespace Crab\Deck\Layout;

use Crab\Deck\Color;
use Crab\Deck\Given;

/**
 * A few words to whoever reads the page: Note::make('This player asked to be deleted.')->color('red').
 */
final class Note extends Layout
{
    private function __construct() {}

    public static function make(string|\Closure $text): self
    {
        return new self()->with('text', $text);
    }

    public function is(): string
    {
        return 'note';
    }

    public function color(Color|string|\Closure $color): static
    {
        return $this->with('color', $color instanceof \Closure ? $color : Color::named($color));
    }

    public function draw(Given $given): ?array
    {
        if (!$this->present($given)) {
            return null;
        }
        $color = $this->value('color', $given);
        return [
            'is' => $this->is(),
            ...self::said(['id' => $this->conditional() ? $this->id() : null]),
            'text' => (string) $this->value('text', $given),
            ...self::said(['color' => $color === null ? null : Color::named($color)->value]),
        ];
    }
}
