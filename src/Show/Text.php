<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

use Crab\Contracts\Clock\Clock;
use Crab\Contracts\Database\Field;
use Crab\Deck\Color;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\DescribedColumn;

/**
 * A value in words: Text::make('plan')->badge(['pro' => 'amber']).
 *
 * One made ready for an application is a class of its own that extends it:
 *
 *     final class PlanBadge extends Text
 *     {
 *         public static function make(string $name = 'plan'): static
 *         {
 *             return parent::make($name)->badge(['pro' => 'amber']);
 *         }
 *     }
 */
class Text extends Show
{
    /**
     * What a table shows in the same cell.
     */
    private const array BESIDE = ['under', 'tag', 'picture'];

    public function is(): string
    {
        return 'text';
    }

    /**
     * The value as a state, with a coloured mark: gray, or by a map of the
     * values, or as a closure says.
     *
     * @param Color|string|array<string|int, Color|string>|\Closure $color
     */
    public function badge(Color|string|array|\Closure $color = Color::Gray): static
    {
        return $this->with('badge', $color);
    }

    /**
     * @param Color|string|array<string|int, Color|string>|\Closure $color A colour, or one for each value.
     */
    public function color(Color|string|array|\Closure $color): static
    {
        return $this->with('color', $color);
    }

    /**
     * @param string|array<string|int, string>|\Closure $icon The name of an icon of Hugeicons, "user-group", before the value or one for each value.
     */
    public function icon(string|array|\Closure $icon): static
    {
        return $this->with('icon', $icon);
    }

    /**
     * The colour of the icon alone, where the words keep theirs.
     *
     * @param Color|string|array<string|int, Color|string>|\Closure $color A colour, or one for each value.
     */
    public function iconColor(Color|string|array|\Closure $color): static
    {
        return $this->with('iconColor', $color);
    }

    /**
     * In a table, a smaller line under it: another property by its name, a value as it is described, which may be
     * searchable(), or a closure's words:
     *
     *     Text::make('name')->searchable()->under(Text::make('email')->searchable())->picture('avatar')
     */
    public function under(string|self|\Closure $under): static
    {
        return $this->with('under', $under);
    }

    /**
     * In a table, a short word beside it, such as what kind it is of: another property by its name, a value as it is
     * described, or a closure's words.
     */
    public function tag(string|self|\Closure $tag): static
    {
        return $this->with('tag', $tag);
    }

    /**
     * In a table, a small picture before it: the property that holds its address, or an Image as it is described.
     */
    public function picture(string|Image $picture): static
    {
        return $this->with('picture', $picture);
    }

    /**
     * At most so many characters. The whole is shown to whoever points at it.
     */
    public function limit(int $limit): static
    {
        return $this->with('limit', $limit);
    }

    /**
     * For a code or a key, whose characters are read one by one.
     */
    public function mono(bool $mono = true): static
    {
        return $this->with('mono', $mono);
    }

    /**
     * For the value a page is about.
     */
    public function big(bool $big = true): static
    {
        return $this->with('big', $big);
    }

    public function copyable(bool|\Closure $copyable = true): static
    {
        return $this->with('copyable', $copyable);
    }

    public function link(string|\Closure $link): static
    {
        return $this->with('link', $link);
    }

    /**
     * A number of bytes as "1.4 MB".
     */
    public function fileSize(): static
    {
        return $this->with('fileSize', true);
    }

    /**
     * A date as "3 hours ago", with the date itself for whoever points at it.
     *
     * @param bool $short "3 h ago", for a list that has much beside it.
     */
    public function since(bool $short = false): static
    {
        return $this->with('since', static fn(Clock $clock): \DateTimeImmutable => $clock->now())->with(
            'short',
            $short,
        );
    }

    /**
     * A date in the form given, which is that of PHP's date(), and in the panel's zone or that of zone().
     */
    public function dateTime(string $format = 'j M Y, H:i'): static
    {
        return $this->with('dateTime', $format);
    }

    /**
     * The zone a date is written in, in place of the panel's, deck.zone: "Europe/Paris". A day without a time, which must
     * be the same everywhere, is written in the application's own, the one it was read in.
     */
    public function zone(string $zone): static
    {
        return $this->with('zone', new \DateTimeZone($zone));
    }

    /**
     * Text written in Markdown, shown as it is meant to look, on a page and not in a table. A tag in it stays text. A
     * MarkdownEditor's preview is made the same way.
     */
    public function markdown(): static
    {
        return $this->with('markdown', static fn(Markdown $markdown): Markdown => $markdown);
    }

    public function prepare(Place $place): static
    {
        $copy = parent::prepare($place);
        foreach (self::BESIDE as $option) {
            $one = $this->option($option);
            if ($one === null) {
                continue;
            }
            if ($place->once === null) {
                throw $place->mistake(
                    "{$this->named()} has {$option}(), which is for a table; on a page each value has a place of its own.",
                );
            }
            if ($one instanceof \Closure) {
                // It has become a Call by now.
                continue;
            }
            $show = match (true) {
                !is_string($one) => $one,
                $option === 'picture' => Image::make($one),
                default => self::make($one),
            };
            if ($show instanceof Computed) {
                throw $place->mistake(
                    "{$option}() of {$this->named()} is computed; give the words with a closure, or make it a column.",
                );
            }
            if ($show->option('sortable') !== null || $show->option('toggleable') !== null) {
                throw $place->mistake(
                    "{$option}() of {$this->named()} is sortable() or toggleable(), which only a column of its own is.",
                );
            }
            $copy = $copy->with($option, $show->prepare($place));
        }
        return $copy;
    }

    public function parts(): array
    {
        return array_values(array_filter(
            array_map(fn(string $option): mixed => $this->option($option), self::BESIDE),
            static fn(mixed $one): bool => $one instanceof Show,
        ));
    }

    public function loads(): array
    {
        $loads = parent::loads();
        foreach ($this->parts() as $part) {
            $its = $part->loads();
            $loads = [
                'relations' => [...$loads['relations'], ...$its['relations']],
                'counts' => [...$loads['counts'], ...$its['counts']],
            ];
        }
        return $loads;
    }

    /**
     * What stands with it in its cell, each as one text.
     *
     * @return array<string, string|null>
     */
    private function beside(Given $given): array
    {
        $said = [];
        foreach (self::BESIDE as $option) {
            $one = $this->option($option);
            $said[$option] = match (true) {
                $one instanceof Show => $one->cell($given)[$option === 'picture' ? 'image' : 'text'] ?? null,
                $one === null => null,
                default => (string) $this->value($option, $given),
            };
        }
        return array_filter($said, static fn(?string $one): bool => $one !== null && $one !== '');
    }

    protected function check(Place $place, DescribedColumn $column): void
    {
        $ways = [];
        foreach ([
            'format' => null,
            // What is mixed is a computed value, or one of a row PHP made: only the value itself says what it is.
            'fileSize' => [Field::INT, Field::FLOAT, Field::MIXED],
            'since' => [Field::DATE, Field::MIXED],
            'dateTime' => [Field::DATE, Field::MIXED],
            'markdown' => [Field::STRING, Field::MIXED],
        ] as $way => $types) {
            if ($this->option($way) === null) {
                continue;
            }
            $ways[] = "{$way}()";
            if ($types !== null && !in_array($column->type, $types, true)) {
                throw $place->mistake(
                    "{$this->named()} has {$way}(), which is for "
                    . implode(' or ', array_diff($types, [Field::MIXED]))
                    . ", and the property is {$column->type}.",
                );
            }
        }
        if (count($ways) > 1) {
            throw $place->mistake(
                "{$this->named()} has " . implode(' and ', $ways) . ', and is written one way; keep one.',
            );
        }
        if ($this->option('limit', 1) < 1) {
            throw $place->mistake("{$this->named()} has a limit() below 1.");
        }
        if ($place->once !== null && $this->option('big', false) === true) {
            throw $place->mistake(
                "{$this->named()} is big(), which is for the value a page is about, not for a table.",
            );
        }
        if ($this->option('markdown') !== null) {
            if ($place->once !== null) {
                throw $place->mistake(
                    "{$this->named()} is markdown(), which has headings and lists that no row of a table has room for; show it on the row's page.",
                );
            }
            foreach (['limit', 'badge', 'link', 'big', 'mono'] as $option) {
                if ($this->option($option) !== null) {
                    throw $place->mistake(
                        "{$this->named()} is markdown() and has {$option}(), which is for a line of words; keep one.",
                    );
                }
            }
        }
        $this->checkMap($place, $column, 'badge', Color::named(...));
        $this->checkMap($place, $column, 'color', Color::named(...));
        $this->checkMap($place, $column, 'iconColor', Color::named(...));
        $this->checkMap($place, $column, 'icon', $place->icon(...));
    }

    protected function isAmount(array $values): bool
    {
        return $this->option('badge') === null && ($this->option('fileSize') !== null || parent::isAmount($values));
    }

    protected function describe(): array
    {
        return ['mono' => $this->option('mono'), 'big' => $this->option('big')];
    }

    protected function text(mixed $value, Given $given): string
    {
        $wrong = match (true) {
            $this->option('fileSize') !== null => is_int($value) || is_float($value)
                ? null
                : 'fileSize() takes a number',
            $this->option('since') !== null, $this->option('dateTime') !== null => $value instanceof \DateTimeInterface
                ? null
                : 'since() and dateTime() take a date',
            default => null,
        };
        if ($wrong !== null) {
            throw new \LogicException("{$this->named()}: {$wrong}, and was given a " . get_debug_type($value) . '.');
        }
        return match (true) {
            $this->option('fileSize') !== null => Words::fileSize($value),
            $this->option('since') !== null => Words::since(
                $value,
                $this->value('since', $given),
                $this->option('short', false) === true,
            ),
            $this->option('dateTime') !== null => $this->date($value, $this->option('dateTime')),
            default => parent::text($value, $given),
        };
    }

    protected function write(mixed $value, Given $given): array
    {
        $whole = $this->text($value, $given);
        $limit = $this->option('limit');
        $badge = $this->option('badge') === null ? null : $this->choice('badge', $value, $given) ?? Color::Gray;
        $color = $this->choice('color', $value, $given);
        $icon = $this->choice('icon', $value, $given);
        $ink = $icon === null ? null : $this->choice('iconColor', $value, $given);
        return self::said([
            'text' =>
                $limit !== null && mb_strlen($whole) > $limit ? rtrim(mb_substr($whole, 0, $limit)) . '…' : $whole,
            'badge' => $badge === null ? null : Color::named($badge)->value,
            'color' => $color === null ? null : Color::named($color)->value,
            'icon' => $icon === null ? null : (string) $icon,
            'ink' => $ink === null ? null : Color::named($ink)->value,
            'link' => $this->address($given),
            'copy' => (bool) $this->value('copyable', $given, false) ? $whole : null,
            'html' => $this->value('markdown', $given)?->html($whole),
            ...$this->beside($given),
        ]);
    }

    protected function tip(mixed $value, Given $given): ?string
    {
        $tip = parent::tip($value, $given);
        if ($tip !== null) {
            return $tip;
        }
        if ($this->option('since') !== null) {
            return $this->date($value);
        }
        $limit = $this->option('limit');
        $whole = $limit === null ? '' : $this->text($value, $given);
        return $limit !== null && mb_strlen($whole) > $limit ? $whole : null;
    }
}
