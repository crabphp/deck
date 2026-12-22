<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

use Crab\Contracts\Database\Field;
use Crab\Deck\Color;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\DescribedColumn;

/**
 * A value shown as a mark, with the word it stands for said to whoever
 * cannot see it: Icon::make('is_host')->yesNo().
 */
class Icon extends Show
{
    public function is(): string
    {
        return 'icon';
    }

    /**
     * A tick for yes and a cross for no.
     */
    public function yesNo(): static
    {
        return $this->with('yesNo', true);
    }

    /**
     * @param string|array<string|int, string>|\Closure $icon The name of an icon of Hugeicons, "user-group", or one for each value.
     */
    public function icon(string|array|\Closure $icon): static
    {
        return $this->with('icon', $icon);
    }

    /**
     * @param Color|string|array<string|int, Color|string>|\Closure $color A colour, or one for each value.
     */
    public function color(Color|string|array|\Closure $color): static
    {
        return $this->with('color', $color);
    }

    protected function check(Place $place, DescribedColumn $column): void
    {
        $yesNo = $this->option('yesNo', false) === true;
        if ($yesNo && !in_array($column->type, [Field::BOOL, Field::MIXED], true)) {
            throw $place->mistake("{$this->named()} is yesNo(), and the property is {$column->type}, not bool.");
        }
        if ($yesNo === ($this->option('icon') !== null)) {
            throw $place->mistake(
                "{$this->named()} needs either yesNo() or icon(), which says the mark for each value.",
            );
        }
        foreach ($yesNo ? [Icons::YES, Icons::NO] : [] as $icon) {
            $place->icon($icon);
        }
        $this->checkMap($place, $column, 'icon', $place->icon(...));
        $this->checkMap($place, $column, 'color', Color::named(...));
    }

    protected function write(mixed $value, Given $given): array
    {
        $yesNo = $this->option('yesNo', false) === true;
        $icon = match (true) {
            !$yesNo => $this->choice('icon', $value, $given),
            $value === true => Icons::YES,
            default => Icons::NO,
        };
        $color = $this->choice('color', $value, $given) ?? ($yesNo && $value === true ? Color::Green : null);
        return self::said([
            'text' => $this->text($value, $given),
            'icon' => $icon === null ? null : (string) $icon,
            'color' => $color === null ? null : Color::named($color)->value,
        ]);
    }
}
