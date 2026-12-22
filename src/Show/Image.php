<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

use Crab\Deck\Given;

/**
 * A picture whose address the property holds, or format() makes of it:
 *
 *     Image::make('avatar')->format(fn (string $value, Storage $storage): string => $storage->url($value))
 */
class Image extends Show
{
    public function is(): string
    {
        return 'image';
    }

    public function link(string|\Closure $link): static
    {
        return $this->with('link', $link);
    }

    protected function write(mixed $value, Given $given): array
    {
        return self::said([
            // What the picture is, for whoever cannot see it.
            'text' => (string) $this->value('label', $given, Words::label($this->name)),
            'image' => Address::ofImage($this->text($value, $given)),
            'link' => $this->address($given),
        ]);
    }
}
