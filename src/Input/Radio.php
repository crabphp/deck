<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Deck\Color;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\DescribedColumn;

/**
 * One of a few values, all of them in sight.
 */
class Radio extends Choice
{
    public function is(): string
    {
        return 'radio';
    }

    /**
     * Puts the choices beside one another, for a few short ones.
     */
    public function inline(bool $inline = true): static
    {
        return $this->with('inline', $inline);
    }

    /**
     * Puts each choice in a box of its own, with a few words about it when it has some:
     *
     *     Radio::make('plan')->cards(['free' => '$0 / month', 'pro' => '$9.99 / month'])
     *
     * @param array<string|int, string> $texts By the choices' values.
     */
    public function cards(array $texts = []): static
    {
        return $this->with('cards', $texts);
    }

    /**
     * @param array<string|int, string> $icons The names of icons of Hugeicons, by the choices' values.
     * @param array<string|int, Color|string> $colors
     */
    public function icons(array $icons, array $colors = []): static
    {
        return $this->with('icons', $icons)->with('colors', $colors);
    }

    protected function describe(Given $given): array
    {
        [$texts, $icons, $colors] = [
            $this->option('cards', []),
            $this->option('icons', []),
            $this->option('colors', []),
        ];
        return [
            'options' => array_map(static fn(array $option): array => [
                ...$option,
                ...self::said([
                    'text' => $texts[$option['value']] ?? null,
                    'icon' => $icons[$option['value']] ?? null,
                    'ink' => isset($colors[$option['value']]) ? Color::named($colors[$option['value']])->value : null,
                ]),
            ], $this->offered($given)),
            'inline' => $this->option('inline'),
            'cards' => $this->option('cards') === null ? null : true,
        ];
    }

    protected function check(Place $place, ?DescribedColumn $column): void
    {
        parent::check($place, $column);
        try {
            array_map($place->icon(...), $this->option('icons', []));
            array_map(Color::named(...), $this->option('colors', []));
        } catch (\LogicException $error) {
            throw $place->mistake("icons() of {$this->named()}: {$error->getMessage()}");
        }
        if ($this->changing()) {
            throw $place->mistake("{$this->named()} offers what depends on the form; use a Select, which may change.");
        }
    }
}
