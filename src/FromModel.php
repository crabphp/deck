<?php

declare(strict_types=1);

namespace Crab\Deck;

use Crab\Contracts\Database\Field;
use Crab\Deck\Form\Form;
use Crab\Deck\Infolist\Infolist;
use Crab\Deck\Input\DateTimePicker;
use Crab\Deck\Input\Select;
use Crab\Deck\Input\Textarea;
use Crab\Deck\Input\TextInput;
use Crab\Deck\Input\Toggle;
use Crab\Deck\Layout\Aside;
use Crab\Deck\Layout\Section;
use Crab\Deck\Show\Code;
use Crab\Deck\Show\Icon;
use Crab\Deck\Show\Show;
use Crab\Deck\Show\Text;
use Crab\Deck\Show\Words;
use Crab\Deck\Table\Filter;
use Crab\Deck\Table\Related;
use Crab\Deck\Table\SelectFilter;
use Crab\Deck\Table\Table;
use Crab\Deck\Table\YesNoFilter;
use Crab\Tide\Description;
use Crab\Tide\Model;
use Crab\Tide\RelationKind;

/**
 * The parts a resource says nothing of, made from its model: a table, its
 * filters, an infolist and a form. Nothing that is #[Hidden] is ever in them.
 *
 * @internal
 */
final readonly class FromModel
{
    /**
     * Columns shown at first. The rest are there to be asked for.
     */
    private const int SHOWN = 7;
    private const int CUT = 60;

    /**
     * The properties that say what a row is called, the likeliest first.
     */
    private const array TITLES = ['name', 'title', 'username', 'subject', 'label', 'email'];

    /**
     * When a row was made and changed, which is told apart from what it is.
     */
    private const array TIMES = ['created_at', 'updated_at'];

    /**
     * What is likely to have several lines.
     */
    private const array LONG = ['body', 'bio', 'content', 'description', 'summary', 'text', 'message', 'notes'];

    /**
     * @param array<class-string<Resource>, Resource> $resources Those of the panel.
     */
    public function __construct(
        private Description $model,
        private array $resources = [],
    ) {}

    /**
     * The property that says what a row is called, if one does.
     */
    public static function title(Description $model): ?string
    {
        foreach (self::TITLES as $name) {
            $column = $model->columns[$name] ?? null;
            if ($column !== null && !$column->hidden && $column->type === Field::STRING) {
                return $name;
            }
        }
        return null;
    }

    public function table(Table $table): Table
    {
        $title = self::title($this->model);
        $columns = $later = [];
        // What has no name of its own is looked for by those of the rows it belongs to.
        foreach ($this->shown() as $name => $show) {
            $column = $this->model->columns[$name] ?? null;
            if ($column?->json === true) {
                continue;
            }
            if ($show::class === Text::class && $column?->type === Field::STRING) {
                $show = $show->limit(self::CUT);
            }
            $show = $show->sortable($column?->type !== Field::CAST)->searchable(
                $name === $title || $title === null && str_contains($show->name(), '.'),
            );
            if (in_array($name, self::TIMES, true)) {
                $later[] = $show;
                continue;
            }
            $columns[] = $show;
        }
        $columns = [...$columns, ...$later];
        $first = array_shift($columns);
        $rest = array_map(
            static fn(Show $show, int $index): Show => $show->toggleable($index < (self::SHOWN - 1)),
            $columns,
            array_keys($columns),
        );
        $table = $table->columns(...$first === null ? [] : [$first], ...$rest);
        return $table->hasFilters() ? $table : $table->filters(...$this->filters());
    }

    public function infolist(Infolist $infolist): Infolist
    {
        $main = $record = $code = [];
        $leads = $this->leads();
        foreach ($this->shown() as $name => $show) {
            if (isset($leads[$name]) && $show instanceof Text) {
                $show = $show->link($leads[$name]);
            }
            if ($show instanceof Code) {
                $code[] = $show;
            } elseif ($name === $this->model->key?->name || in_array($name, self::TIMES, true)) {
                $record[] = $show;
            } else {
                $main[] = $show;
            }
        }
        $blocks = $main === [] ? [] : [Section::make()->columns(2)->schema(...$main)];
        foreach ($this->model->relations as $name => $relation) {
            if ($relation->hidden || !$relation->kind->many()) {
                continue;
            }
            $resource = $this->resourceOf($relation->related);
            if ($resource !== null) {
                $blocks[] = Related::make($name, $resource::class);
            }
        }
        if ($code !== []) {
            $blocks[] = Section::make('Technical details')->closed()->schema(...$code);
        }
        return $infolist->schema(...$blocks, ...$record === [] ? [] : [Aside::make('Record')->schema(...$record)]);
    }

    /**
     * A field for each property people may write: all but the key, the times, and what is a list or hidden. What the row
     * belongs to is chosen by what it is called.
     */
    public function form(Form $form): Form
    {
        $belongs = [];
        foreach ($this->model->relations as $name => $relation) {
            if ($relation->hidden || $relation->kind !== RelationKind::BelongsTo || $relation->related === null) {
                continue;
            }
            $related = Description::of($relation->related);
            $title = $related->key === null ? null : self::title($related);
            if ($title !== null) {
                $belongs[$relation->keys()->local] = Select::make("{$name}.{$title}")->placeholder('None');
            }
        }
        $inputs = [];
        foreach ($this->model->columns as $name => $column) {
            $isKey = $name === $this->model->key?->name;
            if ($column->hidden || $isKey || $column->type === Field::CAST || in_array($name, self::TIMES, true)) {
                continue;
            }
            $input = $belongs[$column->column] ?? match ($column->type) {
                Field::BOOL => Toggle::make($name)->label(self::asked($name)),
                Field::ENUM => Select::make($name)->placeholder('Choose one'),
                Field::DATE => DateTimePicker::make($name),
                default => in_array($name, self::LONG, true) ? Textarea::make($name) : TextInput::make($name),
            };
            $inputs[] = $input->required(!$column->nullable && $column->type !== Field::BOOL);
        }
        return $inputs === [] ? $form : $form->schema(Section::make()->schema(...$inputs));
    }

    /**
     * Each property that may be shown, by name, as its type is best shown.
     *
     * @return array<string, Show>
     */
    private function shown(): array
    {
        $belongs = $this->belongs();
        $shown = [];
        foreach ($this->model->columns as $name => $column) {
            if ($column->hidden) {
                continue;
            }
            $shown[$name] = match (true) {
                $name === $this->model->key?->name => Text::make($name)->mono(),
                isset($belongs[$name]) => $belongs[$name],
                $column->json => Code::make($name)->copyable(),
                $column->type === Field::BOOL => Icon::make($name)->label(self::asked($name))->yesNo(),
                $column->type === Field::ENUM => Text::make($name)->badge(),
                default => Text::make($name),
            };
        }
        foreach ($this->model->counts as $name => $count) {
            $relation = $this->model->relations[$count->relation] ?? null;
            if ($count->hidden || $relation === null || $relation->hidden) {
                continue;
            }
            $shown[$name] = Text::make($name)
                ->label(Words::label($count->relation))
                ->visible($this->seesModel($relation->related));
        }
        return $shown;
    }

    /**
     * The models the row belongs to, by the property that holds their key: each is shown by what it is called, to
     * those who may see it.
     *
     * @return array<string, Show>
     */
    private function belongs(): array
    {
        $belongs = [];
        foreach ($this->model->relations as $name => $relation) {
            $key = $this->model->columns["{$name}_id"] ?? null;
            if ($relation->hidden || $relation->kind !== RelationKind::BelongsTo || $key === null) {
                continue;
            }
            $related = $relation->related === null ? null : Description::of($relation->related);
            $title = $related === null ? null : self::title($related);
            if ($title !== null) {
                $belongs[$key->name] = Text::make("{$name}.{$title}")
                    ->label(Words::label($name))
                    ->visible($this->seesModel($relation->related));
            }
        }
        return $belongs;
    }

    /**
     * The page of what the row belongs to, by the property that holds its key, when a resource shows it. In a table the
     * row itself is what leads somewhere.
     *
     * @return array<string, \Closure>
     */
    private function leads(): array
    {
        $leads = [];
        foreach ($this->model->relations as $name => $relation) {
            $resource = $this->resourceOf($relation->related);
            if ($resource === null || $relation->kind !== RelationKind::BelongsTo) {
                continue;
            }
            $key = "{$name}_id";
            $leads[$key] = static fn(Model $row): string => $resource::to($row->{$key});
        }
        return $leads;
    }

    /**
     * Whether someone may see another model's rows: when a resource of the panel shows them, as that one says.
     *
     * @param class-string<Model>|null $model
     */
    private function seesModel(?string $model): bool|\Closure
    {
        $resource = $this->resourceOf($model);
        return $resource === null
            ? true
            : static fn(Person $person, Access $access): bool => $access->may($person, 'see', $resource, null);
    }

    /**
     * The first resource of the panel that shows this model.
     *
     * @param class-string<Model>|null $model
     */
    private function resourceOf(?string $model): ?Resource
    {
        return array_find(
            $this->resources,
            static fn(Resource $resource): bool => isset($resource->model) && $resource->model === $model,
        );
    }

    /**
     * @return list<Filter>
     */
    private function filters(): array
    {
        $filters = [];
        foreach ($this->model->columns as $name => $column) {
            if ($column->hidden) {
                continue;
            }
            $filter = match ($column->type) {
                Field::ENUM => SelectFilter::make($name),
                Field::BOOL => YesNoFilter::make($name)->label(self::asked($name)),
                default => null,
            };
            if ($filter !== null) {
                $filters[] = $filter;
            }
        }
        return $filters;
    }

    /**
     * A yes or no as a label: "is_verified" as "Verified".
     */
    private static function asked(string $name): string
    {
        return Words::label((string) preg_replace('/^is_(?=.)/', '', $name));
    }
}
