<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Deck\Form\Form;
use Crab\Deck\Given;
use Crab\Deck\Layout\Columns;
use Crab\Deck\Place;
use Crab\Deck\Refused;
use Crab\Deck\Show\Words;
use Crab\Deck\Table\Owner;
use Crab\Tide\DescribedColumn;
use Crab\Tide\Description;
use Crab\Tide\Model;
use Crab\Tide\RelationKind;

/**
 * The rows of another model that belong to this one, written with it: new
 * ones are added, changed ones changed, and those that are left out deleted.
 *
 *     Repeater::make('releases')
 *         ->schema(TextInput::make('version')->required(), TextInput::make('sha1')->required()->unique())
 *         ->min(1)
 *
 *     Repeater::make('hashes')->schema(TextInput::make('hash')->required())
 *
 * It is named after a HasMany of the model. Its fields are the same for all
 * rows: none is live, and none comes or goes as another is filled in.
 */
class Repeater extends Input
{
    /**
     * Rows in one form. More are not filled in by hand.
     */
    private const int MOST = 200;

    /**
     * @var list<Input>
     */
    private array $inputs = [];
    private ?Description $rows = null;
    private ?Owner $owner = null;

    public function is(): string
    {
        return 'repeater';
    }

    /**
     * The fields of one row. A single one is shown without a frame around each row.
     */
    public function schema(Input ...$inputs): static
    {
        $copy = clone $this;
        $copy->inputs = array_values($inputs);
        return $copy;
    }

    public function min(int $rows): static
    {
        return $this->with('min', $rows);
    }

    public function max(int $rows): static
    {
        return $this->with('max', $rows);
    }

    /**
     * How many fields stand beside one another where there is room.
     */
    public function columns(int $columns): static
    {
        return $this->with('columns', $columns);
    }

    /**
     * What the button says that adds a row.
     */
    public function add(string $label): static
    {
        return $this->with('add', $label);
    }

    /**
     * @return list<Input>
     */
    public function inputs(): array
    {
        return $this->inputs;
    }

    /**
     * Its fields that this person has.
     *
     * @return list<Input>
     */
    public function inputsFor(Given $given): array
    {
        return array_values(array_filter($this->inputs, static fn(Input $input): bool => $input->shown($given)));
    }

    public function isAfter(): bool
    {
        return true;
    }

    public function mayBeBlank(): bool
    {
        return true;
    }

    public function isRequired(Given $given): bool
    {
        return $this->option('min', 0) > 0 || parent::isRequired($given);
    }

    /**
     * What each row must have, as the form's state says it: "releases.sha1".
     *
     * @return list<string>
     */
    public function requiredOf(Given $given): array
    {
        $required = array_filter($this->inputsFor($given), static fn(Input $input): bool => $input->isRequired($given));
        return array_values(array_map(fn(Input $input): string => "{$this->name}.{$input->name}", $required));
    }

    /**
     * What is chosen in the rows of what is searched, by "releases.system".
     *
     * @param list<array{key: string|null, values: array<string, mixed>}> $value
     * @return array<string, list<array{value: string, label: string}>>
     */
    public function chosen(array $value, Given $given): array
    {
        $options = [];
        foreach ($this->inputsFor($given) as $input) {
            if (!$input instanceof Select || !$input->isSearched()) {
                continue;
            }
            $chosen = array_map(static fn(array $row): mixed => $row['values'][$input->name] ?? null, $value);
            $options["{$this->name}.{$input->name}"] = $input->chosen(array_values(array_filter(
                $chosen,
                is_string(...),
            )));
        }
        return $options;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function start(Given $given): array
    {
        $row = ['values' => $this->startOfRow($given)];
        return array_fill(0, max(0, $this->option('min', 0)), $row);
    }

    public function read(Model $row): array
    {
        return $this->send(array_map(fn(Model $one): array => [
            'key' => (string) $this->keyOf($one),
            'values' => array_combine(
                array_map(static fn(Input $input): string => $input->name, $this->inputs),
                array_map(static fn(Input $input): mixed => $input->accept($input->read($one)), $this->inputs),
            ),
        ], $this->rowsOf($row)));
    }

    /**
     * @return list<array{key: string|null, values: array<string, mixed>}>
     */
    public function accept(mixed $sent): array
    {
        if ($sent === null) {
            return [];
        }
        if (!is_array($sent) || !array_is_list($sent)) {
            throw new \InvalidArgumentException('takes a list of rows');
        }
        if (count($sent) > self::MOST) {
            throw new \InvalidArgumentException('takes at most ' . self::MOST . ' rows');
        }
        $names = array_map(static fn(Input $input): string => $input->name, $this->inputs);
        $rows = $keys = [];
        foreach ($sent as $row) {
            $values = is_array($row) ? $row['values'] ?? null : null;
            $key = is_array($row) ? $row['key'] ?? null : null;
            if (
                !is_array($values)
                || $key !== null && !is_string($key)
                || array_diff_key($row, ['key' => 1, 'values' => 1]) !== []
            ) {
                throw new \InvalidArgumentException('takes rows of a key and values');
            }
            if ($key !== null && in_array($key, $keys, true)) {
                throw new \InvalidArgumentException('has a row twice');
            }
            if ($key !== null) {
                $keys[] = $key;
            }
            $unknown = array_diff(array_map(strval(...), array_keys($values)), $names);
            if ($unknown !== []) {
                throw new \InvalidArgumentException('has no field ' . Refused::quoted(reset($unknown)));
            }
            $accepted = [];
            // One this person does not have is not sent, and is then not written.
            foreach ($this->in($values) as $input) {
                $accepted[$input->name] = $input->accept($values[$input->name]);
            }
            $rows[] = ['key' => $key, 'values' => $accepted];
        }
        return $rows;
    }

    /**
     * The rows without the fields this person does not have.
     *
     * @param list<array{key?: string|null, values: array<string, mixed>}> $rows
     * @return list<array{key?: string|null, values: array<string, mixed>}>
     */
    public function only(array $rows, Given $given): array
    {
        $names = array_flip(array_map(static fn(Input $input): string => $input->name, $this->inputsFor($given)));
        return array_map(static fn(array $row): array => [
            ...$row,
            'values' => array_intersect_key($row['values'], $names),
        ], $rows);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function send(mixed $value): array
    {
        if ($value === null) {
            return [];
        }
        if (!is_array($value)) {
            throw $this->cannotHold($value);
        }
        return array_map(
            function (mixed $row): array {
                if (!is_array($row)) {
                    throw $this->cannotHold($row);
                }
                // What set() gives has the fields themselves, and what the form holds has them beside the key.
                $values = isset($row['values']) && is_array($row['values']) ? $row['values'] : $row;
                $sent = [];
                foreach ($this->inputs as $input) {
                    $sent[$input->name] = $input->send($values[$input->name] ?? null);
                }
                return [...(isset($row['key'], $row['values']) ? ['key' => $row['key']] : []), 'values' => $sent];
            },
            array_values($value),
        );
    }

    public function cleaned(mixed $value, Given $given): array
    {
        $rows = is_array($value) ? $value : [];
        foreach ($rows as $index => $row) {
            foreach ($this->in($row['values']) as $input) {
                $rows[$index]['values'][$input->name] = $input->cleaned($row['values'][$input->name], $given);
            }
        }
        return $rows;
    }

    /**
     * What was done to the rows since the form was opened: each that was there then has "changed", the fields that hold
     * something else now, and those that were left out are told by their keys. Nothing else is written, as what this
     * form does not know of may be another person's work.
     *
     * @param list<array{key: string|null, values: array<string, mixed>}> $rows
     * @param list<array{key: string|null, values: array<string, mixed>}> $opened As the form had them.
     * @return array{list<array<string, mixed>>, list<string>}
     * @throws Refused for a row the form was not opened with.
     */
    public function since(array $rows, array $opened, Given $given): array
    {
        $before = [];
        foreach ($this->cleaned($opened, $given) as $row) {
            if ($row['key'] === null) {
                continue;
            }

            $before[$row['key']] = $row['values'];
        }
        foreach ($rows as $index => $row) {
            if ($row['key'] === null) {
                continue;
            }
            $was = $before[$row['key']] ?? throw new Refused(
                "The field \"{$this->name}\" has a row that was not in it when the form was opened.",
            );
            $changed = array_filter(
                $this->in($row['values']),
                static fn(Input $input): bool => (
                    !array_key_exists($input->name, $was)
                    || $input->send($row['values'][$input->name]) !== $input->send($was[$input->name])
                ),
            );
            $rows[$index]['changed'] = array_map(
                static fn(Input $input): string => $input->name,
                array_values($changed),
            );
        }
        $gone = array_diff(
            array_map(strval(...), array_keys($before)),
            array_filter(array_column($rows, 'key'), is_string(...)),
        );
        return [$rows, array_values($gone)];
    }

    /**
     * Which of the fields that this form changes in its rows were changed by someone else since it was opened, and which
     * rows it takes away.
     *
     * @param list<array{key: string|null, values: array<string, mixed>, changed?: list<string>}> $value
     * @param list<string> $gone
     * @param list<array{key: string|null, values: array<string, mixed>}> $opened
     * @return array{array<string, list<string>>, list<array<string, mixed>>} What is said at each field, and what the form
     *     was opened with where only those hold what they do now.
     */
    public function meanwhile(array $value, array $gone, array $opened, Model $row, Given $given): array
    {
        $now = array_column($this->accept($this->only($this->read($row), $given)), 'values', 'key');
        $mine = [];
        foreach ($value as $index => $item) {
            if ($item['key'] === null) {
                continue;
            }

            $mine[$item['key']] = [$index, $item];
        }
        $wrong = [];
        foreach ($opened as $at => $had) {
            $is = $now[$had['key'] ?? ''] ?? null;
            if ($is === null) {
                continue;
            }
            [$index, $item] = $mine[$had['key']] ?? [null, null];
            $isGone = in_array($had['key'], $gone, true);
            foreach ($this->in($had['values']) as $input) {
                $name = $input->name;
                $holds = $input->send($is[$name] ?? null);
                if (
                    !$isGone && !in_array($name, $item['changed'] ?? [], true)
                    || $holds === $input->send($had['values'][$name])
                    || !$isGone && $holds === $input->send($item['values'][$name] ?? null)
                ) {
                    continue;
                }
                $opened[$at]['values'][$name] = $is[$name];
                $said = Form::meanwhile($input->heading($given), $input->inWords($holds, $given));
                $wrong[$isGone ? $this->name : "{$index}.{$name}"][] = $isGone
                    ? "In a row that is taken away here, {$said}"
                    : $said;
            }
        }
        $paths = array_map(fn(int|string $path): string => $path === $this->name
            ? $path
            : "{$this->name}.{$path}", array_keys($wrong));
        return [array_combine($paths, array_values($wrong)), $this->send($opened)];
    }

    public function problems(mixed $value, Checking $checking): array
    {
        $rows = is_array($value) ? $value : [];
        $label = $this->heading($checking->given);
        [$min, $max] = [$this->option('min', 0), $this->option('max')];
        $problems = [];
        $count = count($rows);
        if ($count < $min) {
            $problems[''] = ["{$label} must have at least " . ($min === 1 ? 'one row' : "{$min} rows") . '.'];
        } elseif ($max !== null && $count > $max) {
            $problems[''] = ["{$label} must have at most " . ($max === 1 ? 'one row' : "{$max} rows") . '.'];
        }
        $known = $checking->row === null ? [] : $this->rowsOf($checking->row);
        $keys = [];
        foreach ($known as $row) {
            $keys[(string) $this->keyOf($row)] = $this->keyOf($row);
        }
        $inputs = $this->inputsFor($checking->given);
        $gone = $checking->gone[$this->name] ?? [];
        foreach ($rows as $index => $row) {
            if (!($row['key'] !== null && !isset($keys[$row['key']]))) {
                continue;
            }

            $problems["{$index}.{$inputs[0]->name}"] = [
                'This row was deleted by someone else meanwhile. Take it away here too, or add it anew.',
            ];
        }
        foreach ($inputs as $input) {
            $seen = [];
            $writes = static fn(array $row): bool => in_array($input->name, $row['changed'] ?? [$input->name], true);
            // What these had may be another's now.
            $freed = [...$gone, ...array_filter(array_column(array_filter($rows, $writes), 'key'), is_string(...))];
            $besides = array_values(array_intersect_key($keys, array_flip($freed)));
            $within = new Checking($checking->given, null, $checking->files, $checking->form, $besides);
            foreach ($rows as $index => $row) {
                if (isset($problems["{$index}.{$input->name}"])) {
                    continue;
                }
                $one = $row['values'][$input->name] ?? null;
                $found = match (true) {
                    !$writes($row) => [],
                    !$input->isBlank($one) => $input->problems($one, $within)[''] ?? [],
                    $input->isRequired($checking->given), !$input->mayBeBlank() => [
                        "{$input->heading($checking->given)} is required.",
                    ],
                    default => [],
                };
                if ($found === [] && $input instanceof Written && $input->isUnique() && !$input->isBlank($one)) {
                    $same = mb_strtolower((string) $one);
                    $found = isset($seen[$same]) ? ["{$input->heading($checking->given)} is in this form twice."] : [];
                    $seen[$same] = true;
                }
                if ($found !== []) {
                    $problems["{$index}.{$input->name}"] = $found;
                }
            }
        }
        return $problems;
    }

    /**
     * The rows as an action or an event is told of them.
     *
     * @return list<array<string, mixed>>
     */
    public function typed(mixed $value): array
    {
        return array_map($this->values(...), is_array($value) ? $value : []);
    }

    /**
     * Writes the rows, once the one they belong to is there. Those taken away go first, as a new one may have what was
     * theirs alone.
     *
     * @param list<array{key: string|null, values: array<string, mixed>, changed?: list<string>}> $value
     * @param list<string> $gone The keys of those that are taken away.
     */
    public function write(Model $row, array $value, array $gone, Given $given): void
    {
        $owner = $this->owner ?? throw new \LogicException("{$this->named()} was written before it was prepared.");
        $known = [];
        foreach ($this->rowsOf($row) as $one) {
            $known[(string) $this->keyOf($one)] = $one;
        }
        foreach (array_intersect_key($known, array_flip($gone)) as $one) {
            $one->delete();
        }
        $fixed = $owner->values($given->with($row));
        foreach ($value as $item) {
            $one = $item['key'] === null ? $this->fresh() : $known[$item['key']] ?? null;
            // One that another person deleted meanwhile is not made again.
            $values = $this->values($item);
            if ($one?->stored() === true) {
                $values = array_intersect_key($values, array_flip($item['changed'] ?? array_keys($values)));
            }
            if ($one !== null && (!$one->stored() || $values !== [])) {
                $one->save([...$values, ...($one->stored() ? [] : $fixed)]);
            }
        }
    }

    public function prepare(Place $place): static
    {
        $copy = parent::prepare($place);
        $rows = $copy->rows ?? throw new \LogicException("{$this->named()} has no model.");
        if ($this->inputs === []) {
            throw $place->mistake("{$this->named()} has no fields; name them with schema().");
        }
        $inside = $place->in("{$place->in}, {$this->named()}")->rowsOf($rows);
        $copy->inputs = $names = [];
        foreach ($this->inputs as $index => $input) {
            $many = $input instanceof Select && $input->isMany();
            if ($input instanceof self || $input instanceof Upload || $many) {
                throw $inside->mistake(
                    "{$input->named()} cannot stand in a Repeater, whose rows hold one value in each field.",
                );
            }
            if ($input->isLive()) {
                throw $inside->mistake(
                    "{$input->named()} is live(), and the fields of a Repeater are the same for all its rows.",
                );
            }
            $prepared = $input->prepare($inside->child($index));
            if ($prepared instanceof Select && $prepared->isMany()) {
                throw $inside->mistake(
                    "{$input->named()} cannot stand in a Repeater, whose rows hold one value in each field.",
                );
            }
            if ($prepared->isHidden()) {
                throw $inside->mistake("{$input->named()} writes what is #[Hidden], and a row is written whole.");
            }
            if (isset($names[$prepared->name])) {
                throw $inside->mistake("two fields write \"{$prepared->name}\"; keep one.");
            }
            $names[$prepared->name] = true;
            $copy->inputs[] = $prepared;
        }
        return $copy;
    }

    protected function find(Place $place, Description $model): ?DescribedColumn
    {
        $relation = $model->relations[$this->name] ?? null;
        $kinds = [RelationKind::HasMany, RelationKind::MorphMany];
        if ($relation === null || $relation->related === null || !in_array($relation->kind, $kinds, true)) {
            throw $place->mistake(
                "{$this->named()}: {$model->model} has no HasMany \"{$this->name}\" whose rows it could write.",
            );
        }
        $this->rows = Description::of($relation->related);
        if ($this->rows->key === null) {
            throw $place->mistake("{$this->named()}: {$this->rows->model} has no key to tell its rows apart by.");
        }
        $this->owner = new Owner($relation, $this->rows);
        return null;
    }

    protected function describe(Given $given): array
    {
        $in = array_map(static fn(Input $input): ?array => $input->draw($given), $this->inputsFor($given));
        return [
            'in' => array_values(array_filter($in)),
            'columns' => $this->option('columns'),
            'simple' => count($in) === 1,
            'add' => $this->option('add') ?? 'Add ' . mb_strtolower(Words::label(self::one($this->name))),
            'min' => $this->option('min'),
            'max' => $this->option('max'),
            'start' => (object) $this->startOfRow($given),
        ];
    }

    protected function check(Place $place, ?DescribedColumn $column): void
    {
        if ($place->model === null) {
            throw $place->mistake(
                "{$this->named()} writes rows that belong to one, and the form of an action writes none.",
            );
        }
        foreach (['default', 'rules', 'clean'] as $option) {
            if ($this->option($option) !== null) {
                throw $place->mistake("{$this->named()} has {$option}(), which is for the fields in it.");
            }
        }
        if ($this->option('columns') !== null) {
            Columns::check($this->option('columns'), $place, $this->named());
        }
        [$min, $max] = [$this->option('min', 0), $this->option('max', self::MOST)];
        if ($min < 0 || $max < 1 || $min > $max || $max > self::MOST) {
            throw $place->mistake(
                "{$this->named()} has from {$min} to {$max} rows; there are from 0 to " . self::MOST . '.',
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function startOfRow(Given $given): array
    {
        $start = [];
        foreach ($this->inputsFor($given) as $input) {
            $start[$input->name] = $input->start($given);
        }
        return $start;
    }

    /**
     * @return list<Model>
     */
    private function rowsOf(Model $row): array
    {
        return $row
            ->related($this->name)
            ->orderBy((string) $this->rows?->key?->column)
            ->get();
    }

    private function fresh(): Model
    {
        $class = $this->rows->model ?? throw new \LogicException(
            "{$this->named()} was written before it was prepared.",
        );
        return new $class();
    }

    private function keyOf(Model $row): int|string
    {
        return $row->{(string) $this->rows?->key?->name};
    }

    /**
     * @param array{key: string|null, values: array<string, mixed>} $row
     * @return array<string, mixed>
     */
    private function values(array $row): array
    {
        $values = [];
        foreach ($this->in($row['values']) as $input) {
            $values[$input->name] = $input->typed($row['values'][$input->name]);
        }
        return $values;
    }

    /**
     * The fields that a row has a value for.
     *
     * @param array<array-key, mixed> $values
     * @return list<Input>
     */
    private function in(array $values): array
    {
        return array_values(array_filter($this->inputs, static fn(Input $input): bool => array_key_exists(
            $input->name,
            $values,
        )));
    }

    /**
     * One of what the relation has several of: "releases" as "release", "hashes" as "hash", "entries" as "entry".
     */
    private static function one(string $name): string
    {
        return (string) preg_replace(['/ies$/', '/(?<=ch|sh|ss|x)es$/', '/(?<!s)s$/'], ['y', '', ''], $name, 1);
    }
}
