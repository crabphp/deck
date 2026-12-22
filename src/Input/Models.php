<?php

declare(strict_types=1);

namespace Crab\Deck\Input;

use Crab\Contracts\Database\Field;
use Crab\Contracts\Database\Query;
use Crab\Deck\Call;
use Crab\Deck\Given;
use Crab\Deck\Place;
use Crab\Deck\Show\Words;
use Crab\Tide\DescribedColumn;
use Crab\Tide\Description;
use Crab\Tide\ModelQuery;

/**
 * The rows of another model, offered to be chosen from by a Select or a
 * SelectFilter: by a property of theirs, or as a closure calls each. When
 * there are more than fit a list they are searched.
 *
 * @internal
 */
final readonly class Models
{
    /**
     * More than this are searched, and not all sent.
     */
    public const int LISTED = 50;

    /**
     * @param list<DescribedColumn> $searched
     */
    private function __construct(
        private Description $model,
        private DescribedColumn $key,
        private DescribedColumn $by,
        private ?Call $label,
        private array $searched,
        private \DateTimeZone $zone,
    ) {}

    /**
     * @param string $by The property that says what each is called.
     * @param \Closure|null $label What calls it otherwise.
     * @param list<string> $searched The properties that are searched; the one it is called by when empty.
     * @param string $named What offers them, for a message.
     */
    public static function prepare(
        Description $model,
        string $by,
        ?\Closure $label,
        array $searched,
        Place $place,
        string $named,
    ): self {
        $column = $model->columns[$by] ?? null;
        if ($column === null || $column->hidden || $model->key === null) {
            throw $place->mistake("{$named}: {$model->model} has no \"{$by}\" to be chosen by.");
        }
        $columns = [];
        foreach ($searched === [] ? [$by] : $searched as $name) {
            $one = $model->columns[$name] ?? null;
            if ($one === null || $one->hidden || $searched !== [] && !self::isSearchable($one)) {
                throw $place->mistake("{$named}: {$model->model} has no text or number \"{$name}\" to search in.");
            }
            $columns[] = $one;
        }
        return new self(
            $model,
            $model->key,
            $column,
            $label === null ? null : $place->giving([$model->model])->call($label, "optionLabel() of {$named}"),
            $columns,
            $place->zone(),
        );
    }

    /**
     * Whether there are too many to send. No order is asked for, as it takes long among very many.
     */
    public function areMany(): bool
    {
        return $this
            ->query()
            ->builder()
            ->select($this->key->column)
            ->offset(self::LISTED)
            ->limit(1)
            ->get() !== [];
    }

    /**
     * Those that have every word of a search somewhere in what is searched, or the first of all when nothing is.
     *
     * @return list<array{value: string, label: string}>
     */
    public function found(string $search): array
    {
        $query = $this->query();
        foreach (preg_split('/\s+/u', $search, 8, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            // What a pattern reads as "anything" is a letter like others here.
            $like = '%' . strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $query
                ->builder()
                ->where(function (Query $any) use ($like): void {
                    foreach ($this->searched as $column) {
                        $any->orWhereRaw(
                            '`' . str_replace('`', '``', $column->column) . "` like ? escape '!'",
                            [$like],
                        );
                    }
                });
        }
        return $this->labelled($query->orderBy($this->by->column)->orderBy($this->key->column)->limit(self::LISTED));
    }

    /**
     * Those of these keys that there are, in the order of their names.
     *
     * @param array<mixed> $values
     * @return list<array{value: string, label: string}>
     */
    public function chosen(array $values): array
    {
        $keys = $this->keys($values);
        return (
            $keys === []
                ? []
                : $this->labelled($this->query()->whereIn($this->key->column, $keys)->orderBy($this->by->column))
        );
    }

    public function has(string $value): bool
    {
        $keys = $this->keys([$value]);
        return $keys !== [] && $this->query()->where($this->key->column, $keys[0])->exists();
    }

    /**
     * As the model holds them, without what can be none.
     *
     * @param array<mixed> $values
     * @return list<int|string>
     */
    public function keys(array $values): array
    {
        $keys = [];
        foreach ($values as $value) {
            $key = $this->key->type === Field::INT ? filter_var($value, FILTER_VALIDATE_INT) : (string) $value;
            if ($key !== false && $value !== null) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    public function key(): DescribedColumn
    {
        return $this->key;
    }

    private function query(): ModelQuery
    {
        return $this->model->model::query();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function labelled(ModelQuery $query): array
    {
        $labels = [];
        if ($this->label === null) {
            foreach ($query->pluck($this->by->column, $this->key->column) as $key => $value) {
                $labels[$key] = $value === null ? '' : Words::of($value, $this->by, $this->zone);
            }
        } else {
            foreach ($query->get() as $row) {
                $labels[$row->{$this->key->name}] = (string) $this->label->with(new Given([], $row));
            }
        }
        $options = [];
        foreach ($labels as $key => $label) {
            $options[] = ['value' => (string) $key, 'label' => trim($label) === '' ? "({$key})" : $label];
        }
        return $options;
    }

    private static function isSearchable(DescribedColumn $column): bool
    {
        return in_array($column->type, [Field::STRING, Field::INT, Field::ENUM], true) && !$column->json;
    }
}
