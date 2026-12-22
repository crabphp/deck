<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

use Crab\Deck\Given;

/**
 * A picture whose address the property holds, or format() makes of it:
 *
 *     Image::make('avatar')->format(fn (string $value, Storage $storage): string => $storage->url($value))
 *     Image::make('avatar')->fallback(fn (Player $player): string => Avatars::of($player->name))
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

    /**
     * The picture where there is none, by its address.
     */
    public function fallback(string|\Closure $address): static
    {
        return $this->with('fallback', $address);
    }

    public function draw(Given $given): ?array
    {
        $drawn = parent::draw($given);
        if ($drawn === null || $drawn['value'] !== null) {
            return $drawn;
        }
        $instead = $this->instead($given);
        // With a picture there, there is nothing to say of its absence.
        return $instead === null ? $drawn : [...array_diff_key($drawn, ['placeholder' => 1]), 'value' => $instead];
    }

    public function cell(Given $given): ?array
    {
        $value = $this->shown($given) ? $this->read($given) : false;
        return ($value === null || $value === '' ? $this->instead($given) : null) ?? parent::cell($given);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function instead(Given $given): ?array
    {
        $address = $this->value('fallback', $given);
        $image = $address === null || $address === '' ? null : Address::ofImage((string) $address);
        return $image === null ? null : $this->picture($image, $given);
    }

    protected function write(mixed $value, Given $given): array
    {
        return $this->picture(Address::ofImage($this->text($value, $given)), $given);
    }

    /**
     * @return array<string, mixed>
     */
    private function picture(?string $address, Given $given): array
    {
        return self::said([
            // What the picture is, for whoever cannot see it.
            'text' => (string) $this->value('label', $given, Words::label($this->name)),
            'image' => $address,
            'link' => $this->address($given),
        ]);
    }
}
