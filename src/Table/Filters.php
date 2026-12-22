<?php

declare(strict_types=1);

namespace Crab\Deck\Table;

use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Refused;
use Crab\Validation\Data;

/**
 * The filters of a list, a page or a chart, and what of them applies.
 *
 * @internal
 */
final readonly class Filters
{
    /**
     * @param list<Filter> $filters
     */
    private function __construct(
        private array $filters,
    ) {}

    /**
     * @param array<array-key, Filter> $filters
     */
    public static function prepare(array $filters, Place $place): self
    {
        $prepared = $names = [];
        foreach (array_values($filters) as $index => $filter) {
            if (isset($names[$filter->name()])) {
                throw $place->mistake("two filters are called \"{$filter->name()}\"; keep one.");
            }
            $names[$filter->name()] = true;
            $prepared[] = $filter->prepare($place->child($index));
        }
        return new self($prepared);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(static fn(Filter $filter): string => $filter->name(), $this->filters);
    }

    /**
     * The one of this name that this person has.
     */
    public function named(string $name, Given $given): ?Filter
    {
        return array_find(
            $this->filters,
            static fn(Filter $filter): bool => $filter->name() === $name && $filter->shown($given),
        );
    }

    /**
     * What applies of what was asked, and of the defaults of what was not.
     *
     * @param array<string, string> $asked
     * @return list<array{Filter, string|null}> The filters this person has, each with its value.
     * @throws Refused for one there is not, or a value that is not offered.
     */
    public function chosen(array $asked, Given $given): array
    {
        $chosen = [];
        foreach ($this->filters as $filter) {
            if (!$filter->shown($given)) {
                continue;
            }
            $chosen[] = [$filter, $filter->chosen($asked[$filter->name()] ?? null, $given)];
            unset($asked[$filter->name()]);
        }
        if ($asked !== []) {
            throw new Refused('There is no filter ' . Refused::quoted((string) array_key_first($asked)) . ' here.');
        }
        return $chosen;
    }

    /**
     * As the browser is sent them.
     *
     * @param list<array{Filter, string|null}> $chosen
     * @return list<array<string, mixed>>
     */
    public static function draw(array $chosen, Given $given): array
    {
        return array_map(static fn(array $one): array => $one[0]->drawChosen($one[1], $given), $chosen);
    }

    /**
     * As closures are given them, by name: a text, or true and false. One this person does not have is null.
     *
     * @param list<array{Filter, string|null}> $chosen
     * @param Data|null $also Those of what it stands on.
     */
    public function data(array $chosen, ?Data $also = null): Data
    {
        $values = array_fill_keys($this->names(), null);
        foreach ($chosen as [$filter, $value]) {
            $values[$filter->name()] = $filter->holds($value);
        }
        return new Data([...($also?->toArray() ?? []), ...$values]);
    }
}
