# From Filament to Deck

How what Rebit's admin is written with in Filament is written in Deck. It is for whoever moves it. How Deck is meant to feel is in [design.md](design.md), and working examples of nearly all of this are in [demo/app/Admin](../demo/app/Admin).

## What is different

- **You write PHP and nothing else.** No Blade, no Livewire, no JavaScript.
- **A table, a form and an infolist are apart**, as in Filament, but one `Text` shows a value in a table and in an infolist. There is no `TextColumn` and `TextEntry`.
- **Each is described once a worker**, not once a request. Whatever depends on the person, the row or the moment is a closure. Nothing of a request is kept in a property or a static: a worker answers many at once.
- **Closures take what they name by type**: the row by its model, `Person`, `Data`, `State`, and any service. `$record` is `User $user`, `$get` and `$set` are `State $state`, and `app(Thing::class)` is a parameter `Thing $thing`. `$value` is the value itself, where Filament says `$state`. In a table of PHP rows the row is `$row`.
- **A mistake stops the server from starting**, with the class, the part and the name. `php cua deck:check` tells the same without serving.
- **What a person may do is asked of one class**, `Access`, and not of policies: `may($person, 'see' | 'create' | 'edit' | 'delete' | an action's name, $resourceOrPage, $row)`. Which rows of a resource they see is a condition on the query, in `rows()`.
- **Icons are Hugeicons' free set**, by the names at https://hugeicons.com/icons: `heroicon-o-users` is `user-group`. A name that is none is refused with the closest.

## Resources

| Filament | Deck |
| --- | --- |
| `protected static ?string $model` | `public string $model = User::class;` |
| `$navigationGroup`, `$navigationIcon`, `$navigationLabel`, `$modelLabel` | `public string $group`, `$mark`, `$label`, `$one` |
| `getNavigationBadge()` | `public function badge(TicketQuery $tickets): int`. 0 shows none |
| `getEloquentQuery()` | `public function query(UserQuery $users): UserQuery`. It says which rows, never their order |
| `$recordTitleAttribute`, `getRecordTitle()` | `public string $title = 'username';` or `public function title(User $user): string` |
| `canCreate()`, `canEdit()`, `canDelete()` | `public array $can = ['create', 'edit', 'delete'];`. Left out, rows can only be looked at. Who may is asked of `Access` |
| `getPages()`, the page classes | Nothing. A list, a page, and the forms are there by `$can` |
| `getRelations()`, a relation manager | `Related::make('games', Games::class)` in the infolist |
| A relation manager of rows that have no resource | A resource with `public bool $menu = false;`, shown with `Related` |
| `mutateFormDataBeforeCreate()` | `public function saving(array $values, State $state, Person $person): array` |
| `UserResource::getUrl('view', [...])` | `Users::to($id)`. A page: `Growth::to()`, a part of it `Growth::to('money')`, and set, `Growth::to('money', ['window' => '7'])` |

## Tables

| Filament | Deck |
| --- | --- |
| `TextColumn::make('user.username')` | `Text::make('user.username')`. What is on a path is loaded by itself; `modifyQueryUsing(->with())` is not needed |
| `->label()`, `->placeholder()`, `->tooltip()`, `->limit()`, `->copyable()`, `->badge()`, `->color()`, `->icon()` | The same |
| `->color(fn (string $state) => match (...))` | `->badge(['pro' => 'amber', 'free' => 'gray'])` or `->badge(fn (Plan $value): string => ...)`. Colours are `gray` `amber` `green` `orange` `red` `blue`: `success` is `green`, `warning` `amber`, `danger` `red`, `info` `blue` |
| `->searchable()`, `->sortable()`, `->toggleable()` | The same. `->toggleable(isToggledHiddenByDefault: true)` is `->toggleable(shown: false)` |
| `->searchable(query: fn ...)` | `->searchable(fn (UserQuery $users, string $search) => ...)` |
| `->sortable(query: fn ...)` on what no column holds | `Computed::make(...)->sortBy('(select ... )')` |
| `->state(fn (User $record) => ...)` in a **table** | `Computed::make('storage', fn (array $rows, Storage $storage): array => ...)`, asked once for all rows of the page |
| `->formatStateUsing(fn ($state) => ...)` | `->format(fn (int $value): string => ...)` |
| `->dateTime()`, `->since()` | The same. `->since()` says the date itself to whoever points at it |
| `->timezone('Asia/Ho_Chi_Minh')` | `'zone' => 'Asia/Ho_Chi_Minh'` once in `config/deck.php`. For one value `->zone('UTC')` |
| `->url(fn ...)`, `->openUrlInNewTab()` | `->link(fn (Game $game): string => Users::to($game->user_id))`. |
| `->fontFamily(FontFamily::Mono)` | `->mono()` |
| `Number::fileSize()` | `->fileSize()` |
| `->numeric()`, `->alignEnd()` | Nothing. Numbers are written with thousands and stand at the right |
| `->description(fn ...)` under a value | A column of its own |
| `->wrap()` | Nothing |
| `->counts('saves')` | `#[Count('saves')] public int $saves_count;` in the model, and `Text::make('saves_count')` |
| `IconColumn::make()->boolean()` | `Icon::make()->yesNo()`. Of a date or a text it says whether there is one |
| `ImageColumn::make('avatar')->defaultImageUrl(...)` | `Image::make('avatar')->fallback(fn (User $user): string => ...)` |
| `->recordUrl(fn ...)` | `$table->rowLink(fn (User $user): string => Users::to($user->id))` |
| `->defaultSort('id', 'desc')`, `->emptyStateHeading()` | `->defaultSort('id', 'desc')`, `->empty('...')` |
| `->description()` of a table | `->text('...')` |
| `->paginated([25])` | `->perPage(25)`. Lists do not count their rows unless `->counted()` |
| `->records(fn () => [...])` | `Table::make('Seats')->rows(fn (Room $room, Replays $replays): array => ...)`, in an infolist or on a page |

### What 0.2 has

| Filament | Deck |
| --- | --- |
| `getTabs()` of a list page | `->views(View::make('Paying')->filter('plan', ['plus', 'pro']))` |
| `->description()` of a column | `->under('email')` |
| `ImageColumn` beside the name | `->picture('avatar')` of the name |
| `Summarizer` | `->summary(fn (GameQuery $games): array => [...])` |
| `ExportAction` | `->exportable()`, and `Access::may()` for `export` |
| `->multiple()` of a `SelectFilter` | the same |
| global search, `$recordTitleAttribute` | there by itself, `public bool $inSearch = false;` leaves one out |
| `ViewAction` in a slide-over | there by itself, `->opensPage()` leads to the page at once |

### Filters

| Filament | Deck |
| --- | --- |
| `SelectFilter::make('plan')->options([...])` | `SelectFilter::make('plan')`. An enum's cases are there by themselves |
| `->relationship('host', 'username')->searchable()->preload()` | `SelectFilter::make('host.username')`. More than 50 are searched on the server |
| `->getOptionLabelFromRecordUsing(fn ...)->searchable(['username', 'email'])` | `->optionLabel(fn (User $user): string => $user->username ?? $user->email, 'username', 'email')` |
| `->query(fn (Builder $query, array $data) => ...)` | `->query(fn (NewsQuery $news, string $value) => $news->withStatus($value))` |
| `TernaryFilter::make('banned_at')->nullable()` | `YesNoFilter::make('banned_at')` |
| `Filter::make('no_boxart')->toggle()->query(...)` | `ToggleFilter::make('no_boxart')->query(fn (GameQuery $games) => ...)` |

## Actions

| Filament | Deck |
| --- | --- |
| `->recordActions([...])`, `->toolbarActions([BulkActionGroup::make([...])])`, `->headerActions([...])` | `$table->actions(...)`, `->bulkActions(...)`, `->headerActions(...)` |
| `getHeaderActions()` of a view page | `$infolist->actions(...)`; beside one part, `Section::make()->actions(...)` |
| `Action::make('ban')->action(fn (User $record, array $data) => ...)` | `Action::make('ban')->run(fn (User $user, Data $data, Person $person) => ...)`, or `->run(BanUser::class)`, a class with `handle()` |
| `->requiresConfirmation()->modalHeading()->modalDescription()` | `->confirm('Ban this user?', 'They are signed out everywhere.')` |
| `->schema([...])` or `->form([...])`, `->fillForm()` | `->schema(...)`, `->fill(...)` |
| `->successNotificationTitle('Banned')` | `->done('Banned')`, or a text or `Done::saying()` that `run()` gives back |
| `Notification::make()->danger()->send(); $action->halt();` | `throw new Failed('Why')`, or at a field `throw Failed::under('reason', 'Why')` |
| `->url(...)->openUrlInNewTab()` | `LinkAction::make('open')->url(fn (User $user): string => ...)->newTab()` |
| `->visible()`, `->disabled()`, `->color('danger')`, `->iconButton()` | `->visible()`, `->enabled()`, `->danger()`, `->quiet()` |
| `ViewAction`, `EditAction`, `CreateAction`, `DeleteAction`, `DeleteBulkAction` | The same; most are there by `$can`. Many: `->bulkActions(DeleteAction::make())` |
| A bulk action that sends jobs | `->queued()`: a job a row, and the panel shows how far it is |

## Infolists

| Filament | Deck |
| --- | --- |
| `Section::make('Library')->description(...)->columns(4)->collapsed()` | `Section::make('Library')->text(...)->columns(4)->closed()` |
| `Grid::make(3)` with a wide and a narrow side | The main blocks as they are, and `Aside::make('Record')->schema(...)` |
| `Grid::make(2)` | `Columns::make(2)->schema(...)` |
| `TextEntry::make('name')->size(TextSize::Large)` | `Text::make('name')->big()` |
| `TextEntry::make('body')->markdown()->prose()` | `Text::make('body')->markdown()`. With `league/commonmark` in the application that writes it, in the editor's preview too |
| `->state(fn (User $record) => ...)` | `Text::make('recorded')->state(fn (User $user, Storage $storage) => ...)`. A model's own property needs none |
| `->helperText(fn ...)` | `->help(fn (User $user): string => ...)` |
| `->badge()` on a list of flags | One `Text` a flag: `Text::make('admin')->state('Admin')->badge('amber')->visible(fn (User $user): bool => $user->isAdmin())` |
| `RepeatableEntry`, `KeyValueEntry` | `Table::make('Files')->rows(fn (Game $game): array => ...)->columns(...)` |
| JSON in a `TextEntry` | `Code::make('payload')->copyable()` |
| `->hiddenLabel()` | Nothing. A label is always there, for those who hear the page |
| A widget on a view page | `Stats::make(...)` or `Chart::line(...)` in the infolist; the closure is given the row |

## Forms

| Filament | Deck |
| --- | --- |
| `TextInput::make()->required()->maxLength(255)->email()->unique(ignoreRecord: true)` | `TextInput::make()->required()->max(255)->email()->unique()` |
| `->alphaDash()`, `->regex('/^x$/')` | `->regex('^[\w-]+$', 'takes letters, digits, dashes and underscores')` |
| `->rule(...)` | `->rules(new Rule())` of Crab's |
| `->dehydrateStateUsing(fn ($state) => strtolower($state))` | `->clean(fn (string $value): string => strtolower($value))` |
| `Textarea`, `Toggle`, `DatePicker`, `DateTimePicker`, `MarkdownEditor`, `Radio` | The same. `->inline()` puts a `Radio`'s choices in a line. Dates are written in the panel's zone |
| `Select::make('user_id')->relationship('user', 'username')->searchable()` | `Select::make('user.username')`, with `->optionLabel()` as in a filter |
| `->live(onBlur: true)->afterStateUpdated(fn (Get $get, Set $set) => ...)` | `->live(fn (State $state) => $state->set('slug', Slug::of($state->title)))`. `$state->byHand('slug')` says whether the person wrote it, and `$state->isNew()` whether the form makes a row |
| `->visible(fn (Get $get) => $get('is_published'))` | `->visible(fn (State $state): bool => $state->is_published)`, and `->live()` on `is_published` |
| `FileUpload::make()->image()->disk('cloud')->directory('boxarts')->maxSize(12288)` | `Upload::make()->images()->disk('cloud')->folder('boxarts')->max('12 MB')` |
| `->imageEditor()`, `->imageEditorAspectRatios(['16:9'])` | `->cut()`, `->cut(16, 9)` |
| `SpatieMediaLibraryFileUpload` | `Upload::make('cover')->images()->place(...)->store(StoreCover::class)->current(fn (News $news): ?string => $news->coverUrl())` |
| `Repeater::make('releases')->relationship()->minItems(1)->simple(...)` | `Repeater::make('releases')->schema(...)->min(1)`. One field alone has no frame. Only what this form changed is written, and only rows it was opened with are deleted |

## Pages, widgets and reports

A `Page` is what a dashboard, a report and a page with a table are in Filament. The first class given to `DeckPlugin` is where people arrive.

| Filament | Deck |
| --- | --- |
| `Dashboard` with `getWidgets()` and `getColumns()` | A `Page` whose `content()` has the parts. They stand beside one another where there is room; `->wide()` is `columnSpan('full')` |
| `$sort` of a widget | Its place in `content()` |
| `HasFiltersForm`, `filtersForm()` | `public function filters(): array { return [SelectFilter::make('window')->options([...])->default('30')]; }`. They are in the address. Closures are given them as `Data $filters`: `$filters->window` is a text, a `ToggleFilter` true or false, a `YesNoFilter` also null |
| `->selectablePlaceholder(false)` | A default. On a page such a filter always has a value |
| `getHeaderActions()` of a page | `public function actions(): array` |
| `$subheading` | `public string $text = '...';` |
| `StatsOverviewWidget`, `Stat::make('New', $n)->description()->descriptionIcon()->chart()->color()->url()` | `Stats::make('Money', fn (Data $filters, GrowthReport $growth): array => [Stat::make('New', $n)->text()->mark()->trend([...])->color()->link()])` |
| "+12% vs yesterday" put together by hand | `Stat::make('New', $now)->against($before, 'yesterday')` |
| `number_format()`, `Number::fileSize()`, `'USD '.number_format($x, 2)`, `$x.'%'` | `Stat::make('Size', $bytes)->fileSize()`, `->unit('USD')`, `->unit('%')`, `->unit('hours', 'hour')`. A text is shown as it is, and null as "—" |
| `ChartWidget` with `getType()`, `labels` and `datasets` | `Chart::line('MRR', fn (...): array => ['1 Dec' => 12.5, '2 Dec' => null])`, or `Chart::bar(...)`. Several: `['labels' => [...], 'series' => ['New' => [...], 'Lost' => [...]]]`. Null is a gap |
| `backgroundColor`, `borderColor` | Nothing, or `->colors(['Lost' => 'red'])` where a colour means something |
| `'stack' => ...`, `'scales' => ['y' => ['min' => 0, 'max' => 100, 'title' => ...]]` | `->stacked()`, `->min(0)->max(100)->unit('%')` |
| Two axes, `yAxisID` | **Two charts beside each other on the same days.** Where two lines cross on two scales says nothing, and reads as if it did |
| `getFilters()` and `$filter` of a chart | `->filters(SelectFilter::make('days')->options([...])->default('30'))`. Its closures are given the page's filters and its own in one `Data` |
| A chart for each currency, found in the data | One chart with a filter: `SelectFilter::make('currency')->options(fn (GrowthReport $growth): array => $growth->currencies())->default(fn (GrowthReport $growth): ?string => $growth->currencies()[0] ?? null)` |
| Bytes divided by hand for an axis | `->fileSize()` |
| `getDescription()` | `->text(fn (Data $filters, ...): string => ...)` |
| `getHeading()` that changes | `->label(fn (Data $filters): string => ...)` |
| `$maxHeight`, `getPlaceholderHeight()` | `->height(360)` |
| `TableWidget` with `->records()` | `Table::make('Top games')->rows(fn (Data $filters, ...): array => ...)->columns(...)` |
| `TableWidget` or `HasTable` with `->query()` | `Related::make('newest', Users::class)->query(fn (UserQuery $users, Data $filters) => ...)->table(fn (Table $table) => $table->columns(...))` |
| `$pollingInterval = '60s'`, `->poll('60s')` | `->every(60)`. Not while nobody looks, and it keeps nobody signed in |
| `$isLazy` | Nothing. Every part is asked for when it comes near |
| `canView()` of a widget, `canAccess()` of a page | `->visible(fn (Person $person): bool => ...)`, and `Access::may($person, 'see', $page, null)` |
| `->id('growth-money')` and links to it | `->anchor('money')`, and `->link('#money')` on a value or a `Stat` |
| `TextEntry` in a widget's own schema | `Text::make('counted_at')->state(fn (...) => ...)`. It is written with the page, so what takes long is a `Stats` |

### One report behind several parts

Each part is a request of its own, and a page asks for several at once. What they share is therefore kept in Crab's cache, by a class of yours; [demo/app/GrowthReport.php](../demo/app/GrowthReport.php) is one to copy. It gives what is kept at once and has it renewed behind the answer, and the first time one caller works it out while the others wait. Within one part, `->report(fn (Data $filters, GrowthReport $growth): array => $growth->money($filters->window))` asks for it once and gives it to all its closures as `$report`.

```php
Stats::make('Money', fn (array $report): array => [
    Stat::make('New Pro', $report['new'])->against($report['new_before'], 'the window before'),
    Stat::make('MRR', $report['mrr'])->unit('USD'),
])
    ->text(fn (array $report): string => "{$report['from']} to {$report['to']}")
    ->report(fn (Data $filters, GrowthReport $growth): array => $growth->money($filters->window))
    ->anchor('money')
    ->wide(),
```

"Refresh" is an action of the page that has the cache forget: `Action::make('refresh')->mark('refresh')->run(fn (GrowthReport $growth) => $growth->forget())->done('Counted again')`. What is seen is then asked for again by itself.

### A page that is a table

Rebit's Recap lists players by what no column holds:

```php
public function content(): array
{
    $last = '(select max(occurred_at) from product_events where product_events.user_id = users.id and name = \'%s\')';
    return [
        Stats::make('', fn (Recaps $recaps): array => $recaps->counts()),
        Related::make('recaps', Users::class)
            ->query(fn (UserQuery $users) => $users->openedARecap())
            ->table(fn (Table $table) => $table
                ->columns(
                    Text::make('username')->label('Player')->searchable(),
                    Computed::make('platform', fn (array $rows, Recaps $recaps): array => $recaps->platforms($rows))->badge(),
                    Computed::make('opened', fn (array $rows, Recaps $recaps): array => $recaps->last('recap_opened', $rows))
                        ->dateTime()->placeholder('—')->sortBy(sprintf($last, 'recap_opened')),
                )
                ->filters()->actions()->bulkActions()->headerActions()
                ->defaultSort('opened', 'desc')
                ->empty('No recap opened yet'))
            ->wide(),
    ];
}
```

`filters()`, `actions()` and the others with nothing in them take away those the resource's own list has.

## On large tables

- A list is quick when its order has an index. `sortable()` on a column without one reads the whole table each time, and so does a count, a relation's column or `sortBy()`: with millions of rows give these to nobody, or keep the value in a column.
- A search looks for words anywhere in the text, so no index helps it. `searchable(fn (GameQuery $games, string $search) => ...)` can search in a way that has one.
- `counted()` counts every time.

What was measured is in the report of [step 4](steps/4-report-php.md).
