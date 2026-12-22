<?php

declare(strict_types=1);

namespace Crab\Deck\Show;

use Crab\Contracts\Database\Field;
use Crab\Deck\Block;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Tide\DescribedColumn;
use Crab\Tide\Description;
use Crab\Tide\Model;

/**
 * What shows one value of a row, in a table and in an infolist alike. It
 * names a property of the model, or one of a model it belongs to:
 * "author.name". How the value is written comes from the property's type,
 * and format() says otherwise.
 */
abstract class Show extends Block
{
    /**
     * @var class-string<Model>|null The row's class; null until prepared.
     */
    private ?string $model = null;
    private ?DescribedColumn $column = null;

    /**
     * @var array{relations: list<string>, counts: list<string>}
     */
    private array $loads = ['relations' => [], 'counts' => []];

    final public function __construct(
        protected readonly string $name,
    ) {}

    public static function make(string $name): static
    {
        return new static($name);
    }

    public function label(string|\Closure $label): static
    {
        return $this->with('label', $label);
    }

    /**
     * A line under the value.
     */
    public function help(string|\Closure $help): static
    {
        return $this->with('help', $help);
    }

    /**
     * More words for whoever points at the value.
     */
    public function tooltip(string|\Closure $tooltip): static
    {
        return $this->with('tooltip', $tooltip);
    }

    /**
     * What stands where there is no value.
     */
    public function placeholder(string|\Closure $placeholder): static
    {
        return $this->with('placeholder', $placeholder);
    }

    /**
     * How the value is written, in place of what its type says. The closure
     * is given it as $value, and is not asked when there is none.
     */
    public function format(\Closure $format): static
    {
        return $this->with('format', $format);
    }

    public function named(): string
    {
        return parent::named() . " \"{$this->name}\"";
    }

    public function prepare(Place $place): static
    {
        $copy = parent::prepare($place);
        $model = $place->model ?? throw $place->mistake(
            "{$this->named()} shows a value of a row, and there is none here.",
        );
        $copy->model = $model->model;
        $copy->column = $copy->find($place, $model);
        $copy->check($place, $copy->column);
        return $copy;
    }

    /**
     * The relations and counts the row must be read with.
     *
     * @return array{relations: list<string>, counts: list<string>}
     */
    public function loads(): array
    {
        return $this->loads;
    }

    public function draw(Given $given): ?array
    {
        if (!$this->shown($given)) {
            return null;
        }
        $given = $given->and('value', $this->read($given));
        return [
            'is' => $this->is(),
            'name' => $this->name,
            'label' => (string) $this->value('label', $given, Words::label($this->name)),
            ...self::said(['help' => $this->value('help', $given), ...$this->describe()]),
            ...$this->drawValue($given),
        ];
    }

    /**
     * The value as the browser is sent it.
     *
     * @return array<string, mixed>
     */
    abstract protected function write(mixed $value, Given $given): array;

    /**
     * What the block says beside its value: "mono", "big".
     *
     * @return array<string, mixed>
     */
    protected function describe(): array
    {
        return [];
    }

    /**
     * Refuses the options that make no sense for the property's type.
     */
    protected function check(Place $place, DescribedColumn $column): void {}

    protected function names(): array
    {
        return ['value'];
    }

    protected function belongs(): string
    {
        return 'it shows a value, for a table or an infolist. A form has inputs, such as TextInput.';
    }

    protected function text(mixed $value, Given $given): string
    {
        $column = $this->column ?? throw new \LogicException("{$this->named()} was drawn before it was prepared.");
        return $this->option('format') === null ? Words::of($value, $column) : (string) $this->value('format', $given);
    }

    protected function address(Given $given): ?string
    {
        $link = $this->value('link', $given);
        return $link === null ? null : Address::ofLink((string) $link);
    }

    /**
     * An option that is one thing for every value, or one for each: a map by the value, or a closure.
     */
    protected function choice(string $option, mixed $value, Given $given): mixed
    {
        $choice = $this->value($option, $given);
        if (!is_array($choice)) {
            return $choice;
        }
        $key = match (true) {
            $value instanceof \BackedEnum => $value->value,
            is_bool($value) => (int) $value,
            is_int($value), is_string($value) => $value,
            default => null,
        };
        return $key === null ? null : $choice[$key] ?? null;
    }

    /**
     * Refuses a map that names what is not there, or an enum's case that does not exist.
     */
    protected function checkMap(Place $place, DescribedColumn $column, string $option, \Closure $known): void
    {
        $choice = $this->option($option);
        try {
            $all = is_array($choice) ? $choice : [$choice];
            // A closure has become a Call by now, and is only known when it answers.
            array_map($known, array_filter($all, static fn(mixed $one): bool => is_string($one)));
        } catch (\LogicException $error) {
            throw $place->mistake("{$option}() of {$this->named()}: {$error->getMessage()}");
        }
        if (!is_array($choice) || $column->enum === null) {
            return;
        }
        $enum = $column->enum;
        $cases = array_map(static fn(\BackedEnum $case): string => (string) $case->value, $enum::cases());
        $wrong = array_diff(array_map(strval(...), array_keys($choice)), $cases);
        if ($wrong !== []) {
            throw $place->mistake(
                "{$option}() of {$this->named()} names \"" . reset($wrong) . "\", which {$enum} does not have.",
            );
        }
    }

    /**
     * @return array{value: array<string, mixed>|null, placeholder?: string}
     */
    private function drawValue(Given $given): array
    {
        $value = $given->named('value');
        if ($value === null || $value === '') {
            return ['value' => null, ...self::said(['placeholder' => $this->value('placeholder', $given)])];
        }
        return ['value' => [...$this->write($value, $given), ...self::said(['tip' => $this->tip($value, $given)])]];
    }

    /**
     * What is said to whoever points at the value.
     */
    protected function tip(mixed $value, Given $given): ?string
    {
        $tip = $this->value('tooltip', $given);
        return $tip === null ? null : (string) $tip;
    }

    /**
     * The property's value, by way of the models on its path.
     */
    private function read(Given $given): mixed
    {
        $on = $given->typed(
            $this->model ?? throw new \LogicException("{$this->named()} was drawn before it was prepared."),
        );
        foreach (explode('.', $this->name) as $step) {
            if ($on === null) {
                return null;
            }
            $on = $on->{$step};
        }
        return $on;
    }

    /**
     * Follows the path in the models' descriptions, and notes what must be loaded for it.
     */
    private function find(Place $place, Description $model): DescribedColumn
    {
        $steps = explode('.', $this->name);
        $last = array_pop($steps);
        foreach ($steps as $step) {
            $relation = $model->relations[$step] ?? null;
            if ($relation === null || $relation->hidden) {
                throw $place->mistake("{$this->named()}: {$model->model} has no relation \"{$step}\" to show.");
            }
            if ($relation->related === null || $relation->kind->many()) {
                throw $place->mistake(
                    "{$this->named()}: {$model->model}::\${$step} is not one model of one class, so it has no one value to show.",
                );
            }
            $model = Description::of($relation->related);
        }
        $count = $model->counts[$last] ?? null;
        if ($count !== null && !$count->hidden) {
            if ($steps !== []) {
                throw $place->mistake(
                    "{$this->named()}: a count is shown of the row itself, not of a model it belongs to.",
                );
            }
            $this->loads['counts'][] = $last;
            return new DescribedColumn($last, $last, Field::INT, false, null, false, null, false);
        }
        $column = $model->columns[$last] ?? null;
        if ($column === null) {
            $has = array_filter($model->columns, static fn(DescribedColumn $column): bool => !$column->hidden);
            throw $place->mistake(
                "{$this->named()}: {$model->model} has no \"{$last}\" to show; it has "
                . implode(', ', array_keys($has))
                . '.',
            );
        }
        if ($column->hidden) {
            throw $place->mistake("{$this->named()}: {$model->model}::\${$last} is #[Hidden], and is never shown.");
        }
        if ($steps !== []) {
            $this->loads['relations'][] = implode('.', $steps);
        }
        return $column;
    }
}
