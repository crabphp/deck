# An admin panel for Crab — design

Status: fifth version, 2027-01-01, with the interface of 0.2; before it the fourth, 2026-12-22: tables, forms and infolists are apart, as in Filament. Made after reading all 124 Filament files of Rebit. Nothing is built. The code shows how it should feel; none of it has been run. How it is built, and in what order: `plan.md`.

Working name: **Deck** (`crabphp/deck`).

## What it is

You write PHP classes. Deck serves what they describe, and the data, as JSON, and one React app, shipped already built, draws every screen. Whoever makes an admin with it writes no JavaScript.

Rebit is its first user and its test: Deck is done when Rebit's admin runs on it with nothing lost.

1. **Simple first, and never a wall.** A resource of five lines works. Each step to more control is small, and none throws away what was there.
2. **Nothing goes in until a real screen needs it.**
3. **The server decides.** Whatever the browser asks is checked again.

## What Rebit's admin really does

| | |
| --- | --- |
| 13 resources | two of them on the same model: players, and players who asked to be deleted |
| 8 related lists | a player's games, a game's saves, some with their own query |
| Actions | on a row, on many, in a page's header; that run, that open a link; with a form, a confirmation or neither; the same one in two places |
| Forms | fields that fill in or show others, lists of related rows inside a form, uploads |
| Detail pages | sections, a side column, big numbers, closed technical parts, small tables, JSON |
| 2 dashboards and Growth | 23 parts on one page, a filter for all of them, loaded as they are scrolled to |
| Charts | bars and lines only |
| Own HTML | one file of three lines |

Rebit's admin uses no tabs, wizards, exports, imports, soft deletes, table totals or grouping, no editing inside a table, no rich text and no search over everything. **Version one has none of them.**

Version 0.2, of 2027-01-01, has three of these after all, as whoever owns Deck asked for them and approved how they look: views of a list as tabs, a file of its rows for whoever may take them away, and a search over everything. What was said of them holds: the server decides each time, and nothing of it is there unless a list or a person has it.

It also has no interface of its own making: watching a replay is a link to the client. So own React components are not needed for Rebit, and wait until something is.

## What the reading changed

| The second version said | What Rebit shows | Now |
| --- | --- | --- |
| Fields are written once for all | A list shows 15 values one way, a form edits 7 in another | **Table, form and infolist are apart.** What shows a value is shared by the first and last; what edits one is only for forms |
| Only what a model has | Players are sorted by storage used and last seen, which no column holds | A computed value can say **how to sort by it** |
| Resources are Tide models only | Reports, storage tables and room participants are rows made by PHP | Resources are models; **any table can take rows from a closure** |
| An action is a class | Most are three lines | A class or a **closure**, with services given by type |
| A form is a list of fields | A title writes the slug; a date shows when "publish" is on | **Live fields**, answered by PHP |
| Own React components | Nobody uses one | Later |

## Three parts of a resource

```php
final class Users extends Resource
{
    public string $model = User::class;

    public function table(Table $table): Table
    {
        return $table
            ->columns(
                Text::make('name')->searchable(),
                Text::make('plan')->badge(['pro' => 'amber'])->sortable(),
                Text::make('details')->limit(60),
            )
            ->filters(SelectFilter::make('plan'))
            ->actions(BanUser::action())
            ->defaultSort('id', 'desc');
    }

    public function form(Form $form): Form
    {
        return $form->schema(TextInput::make('name')->required(), Select::make('plan'));
    }

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema(
            Section::make('Plan')->schema(Text::make('plan')->badge(['pro' => 'amber'])),
        );
    }
}
```

| Family | Classes | Where |
| --- | --- | --- |
| Layout | `Section`, `Columns`, `Aside`, `Note` | forms, infolists, pages, confirmations |
| Showing a value | `Text`, `Image`, `Icon`, `Code`, `Computed` | tables and infolists |
| Editing a value | `TextInput`, `Textarea`, `MarkdownEditor`, `Select`, `Toggle`, `Radio`, `DatePicker`, `DateTimePicker`, `Upload`, `Repeater` | forms alone |
| Data | `Table`, `Related`, `Stats`, `Chart` | infolists and pages |

Filament has `TextColumn` and `TextEntry`, which do the same work, so a badge's colours are written twice. Here one `Text` serves both, and **each place builds its own**: cut short in the table, whole in the infolist, with nothing holding them together unless you want it.

What only a table can do (`searchable`, `sortable`, `toggleable`) is refused in an infolist when the server starts, with the resource and the name. Nothing is ever quietly ignored.

## Flexible at every size

1. **Say nothing.** A part that is left out is made from the model: its columns, their types, its relations.
2. **Settle it where it is.** Each option takes a value, or a closure given the row and any service by type.
3. **Share by plain PHP.** A method or a class of yours returns a component: `PlanBadge::make()`. There is no registry to learn.
4. **Make your own component** by extending `Text`, `TextInput` or `Action`, still in PHP.
5. **Split what grows.** `table()` may hand its `$table` to a class of its own.
6. **Leave the resource behind.** A `Page` holds any blocks, and a `Table` takes rows from any closure.

## Showing a value

`Text::make('plan')` takes how it is written from the model's property: a number, an enum's label, a date, yes or no.

| For | |
| --- | --- |
| All | `label` `badge` `color` `icon` `limit` `mono` `copyable` `link` `help` `tooltip` `placeholder` `fileSize` `since` `dateTime` `big` `format(fn)` `visible(fn)` |
| Tables | `searchable` `sortable` `toggleable` |

**Paths** follow relations: `reporter.username`. Deck loads what the shown paths need with one query a relation.

**Computed values** are asked for all rows of the page at once, as `$rows`, so a list cannot ask once a row. They are given back by the rows' keys, or as a list in the rows' order. One that people sort by says how:

```php
Computed::make('storage', fn (array $rows, Storage $storage): array => $storage->used(array_column($rows, 'id')))
    ->fileSize()
    ->sortBy('(select coalesce(sum(size), 0) from media where media.user_id = users.id)')
```

Tide has no such expressions, and needs none: Deck asks the query builder for the page's ids in that order, then Tide for the models. The expression is the developer's own text; nothing a browser sends reaches it.

## Lists

```php
public function query(UserQuery $users): UserQuery
{
    return $users->askedToBeDeleted();      // a second resource on the same model
}

public function table(Table $table): Table
{
    return $table->filters(
        SelectFilter::make('plan'),
        SelectFilter::make('status')
            ->options(['draft', 'scheduled', 'published'])
            ->query(fn (NewsQuery $news, string $status) => $news->withStatus($status))
            ->default('draft'),
        ToggleFilter::make('no_boxart')->query(fn (GameQuery $games) => $games->withoutBoxart()),
        YesNoFilter::make('banned_at')->label('Banned'),
    );
}
```

A row opens beside its list, with all of its page in it, or what `rowLink()` says. Search, sort, filters and page are in the address, so a list can be sent to someone. `searchable()` takes a closure for a search of its own, as a player's number has.

## Actions

```php
$table
    ->actions(self::ban(), self::unban(), LinkAction::make('Open as user')->url(fn (User $user): string => ...)->newTab())
    ->bulkActions(Action::make('find-boxart')->queued()->run(FindBoxart::class))
    ->headerActions(CreateAction::make());

$infolist->actions(self::ban(), self::unban(), EditAction::make());

public static function ban(): Action
{
    return Action::make('ban')
        ->danger()
        ->confirm('Ban this user?', 'They are signed out everywhere and can no longer use Rebit.')
        ->schema(TextInput::make('reason')->help('Shown to the user when they sign in.'))
        ->visible(fn (User $user, Staff $staff): bool => $user->banned_at === null && !$staff->has($user))
        ->run(BanUser::class)
        ->done('User banned');
}
```

- One action serves in all the places it is put: a table's rows, many rows, a header, an infolist, a `Section`, a dashboard.
- `run()` takes a closure or a class with `handle()`. Both are given the row, the form's values as `Data`, the person, and any service by its type.
- **After:** a message, `Done::saying()`, `Done::to(Players::to($id))`, or, thrown, `new Failed('Why')` and `Failed::under('reason', 'Why')` for a field of its form. What is seen is fresh in any case.
- `queued()` makes a Crab job for each row and shows how far it is. It is for what takes long, such as boxart for 200 games.
- `visible()` and `enabled()` are asked again for each row when it runs. A button pressed twice does its work once.
- What `$can` allows has its buttons by itself: `CreateAction` at the table's head, `EditAction` and `DeleteAction` on a row's page. Naming others in `headerActions()` or the infolist's `actions()` takes their place.
- On a row's page one button is the main one: the first action without a colour that goes on with the row, such as Reply or Edit. One that only asks for a yes, opens a new tab or is `quiet()` is passed over, and `color('gray')` keeps any other plain. A page of your own has none.
- In a related list `CreateAction` opens the form in a dialog, without the field that says whose the row is.

## Infolists

```php
return $infolist->schema(
    Section::make()->schema(Text::make('title')->big(), Text::make('status')->badge(), Text::make('author.name')),
    Section::make('Technical details')->closed()->columns(4)->schema(Text::make('id'), Text::make('slug')->mono()),
    Table::make('Participants')
        ->rows(fn (Room $room, Replays $replays): array => $replays->seats($room))
        ->columns(Text::make('seat'), Text::make('player'), Icon::make('host')->yesNo()),
    Aside::make('Record')->schema(Text::make('id'), Text::make('created_at')->since()),
    Related::make('comments', Comments::class),
);
```

`Related` is the other resource's own list with a condition: its columns, filters and actions come with it, but for the column that would say in each row whose it is. `->query()` changes which rows, and `->table(fn (Table $table) => ...)` anything else of it.

## Forms

```php
return $form->schema(
    Section::make('Content')->schema(
        TextInput::make('title')->required()->live(
            fn (State $state) => $state->isNew() && !$state->byHand('slug') ? $state->set('slug', Slug::of($state->title)) : null,
        ),
        TextInput::make('slug')->required()->unique(),
        MarkdownEditor::make('body')->required(fn (State $state): bool => $state->is_published),
    ),
    Aside::make('Publishing')->schema(
        Toggle::make('is_published')->live(),
        DateTimePicker::make('published_at')->visible(fn (State $state): bool => $state->is_published),
        Upload::make('cover')->images()->max('12 MB')->place(...)->store(StoreCover::class)->current(fn (News $news): ?string => $news->coverUrl()),
    ),
);
```

- **Live fields.** When one changes, the form's values go to PHP, and what is to be set, shown or required comes back. This is where Livewire is strong, and it stays all PHP. What is only shown or hidden by a yes-or-no field is done in the browser at once.
- **Rows inside a form:** `Repeater::make('releases')->schema(TextInput::make('version'), TextInput::make('sha1'))->min(1)` writes a `HasMany`: new rows added, missing ones deleted, in one transaction with the form.
- **Choosing another model:** `Select::make('player.name')` offers players and writes `player_id`; `Select::make('tags.name')` writes the links of a table between. When there are more than 50 they are searched on the server.
- **Uploads** go to a Crab `Disk`, or to a class of yours when a file has a row of its own, as Rebit's covers do: `store(StoreCover::class)`, and `current()` for the one a row has. The class takes `?File $file` when a file may be taken away. `place()` puts the file where it is to be before the transaction, and Deck keeps a note of it until a row has it.
- **Saving** is the model's `save()`, unless the resource says `saveWith()`. What people do not fill in, such as the author, is set in `saving()`. Only the fields that were changed are written, so two people who change different fields lose nothing.

**A resource can only be looked at until it says more:** `public array $can = ['create', 'edit', 'delete'];`. Rebit's battle results write nine methods to get what is here the default.

## Dashboards and reports

```php
final class Growth extends Page
{
    public function filters(): array { return [SelectFilter::make('window')->options(['7', '30', '90', 'all'])->default('30')]; }

    public function content(): array
    {
        return [
            Stats::make('Money', fn (Data $filters, GrowthReport $report): array => $report->money($filters->window)),
            Chart::line('MRR', fn (Data $filters, GrowthReport $report): array => $report->mrr($filters->window))->unit('USD'),
            Table::make('Top games')->rows(fn (...) => ...)->columns(Text::make('title'), Text::make('hours')),
        ];
    }
}
```

- Each part is asked for on its own, when it comes into view, so a slow one holds up nothing.
- `Stats` have a small chart and a comparison. A part can have a filter of its own, `every(60)` seconds, and `visible()`.
- A report's page can be printed or sent by its address, filters and all.

## Who may do what

The application answers one interface. Without it Deck does not start, so an admin is never open by mistake.

```php
interface Access
{
    public function signIn(string $name, string $password): ?Person;
    public function person(string $id): ?Person;      // asked on each request
    public function rows(Person $person, Resource $resource, ModelQuery $rows): void;   // adds conditions: which rows they see
    public function may(Person $person, string $do, Resource|Page $on, ?Model $row): bool;
}
```

- Which rows someone sees is part of every query, so a row that is not theirs is neither listed, found nor counted. `may()` is asked with a row only for what is done to it.
- `$do` is `see`, `create`, `edit`, `delete` or an action's name.
- Only what a shown field names is sent. A property that is `#[Hidden]` in its model is never sent, even when a component names it by mistake.
- Sorting and filtering are only by what allows it. Unknown names are refused and never reach SQL.
- Changes are protected against requests from other sites, and each sends an event with who, what and which row.

## How it works

- One prefix, such as `/admin`, serves the app and its JSON.
- Closures stay on the server. The browser gets blocks and values, already formatted, as plain JSON, and one component for each kind of block draws them.
- **Services come by type in every closure.** This was one of Filament's best ideas, and Crab's container already does it for actions.
- Lists page without counting everything, as counting a large table is slow. A resource can ask for the number.
- Resources are Tide models. `Table`, `Stats` and `Chart` take what any closure returns, so the query builder is always at hand.

## Order of work

| Step | What | Done when |
| --- | --- | --- |
| 1 | Sign-in, access, lists, pages, related lists | the demo's players and games can be looked at |
| 2 | Actions, forms, live fields | a ban, a reply and a news post work |
| 3 | Uploads, rows inside forms, queued actions | a ROM release and a cover can be edited |
| 4 | Dashboards, charts, reports | a page like Growth works |
| 5 | Rebit's 13 resources and 3 pages | every Filament screen has its match, checked side by side |
| 6 | Documentation, then public | Rebit has run on it for a while |

Each step ends with something to click. After step 1 comes the question whether it feels simpler than Filament. If not, change the design then.

## What could go wrong

- **It grows.** Filament has hundreds of options, and Rebit uses a small part of them. The lists of options here are the limit, and a new one needs a screen.
- **Live fields feel slow**, as each asks the server. Only fields marked `live()` do, after a short pause, and the last answer wins.
- **`sortBy()` on a large table is slow**, as it is in Filament now. Deck says so in its documentation, and a kept column is the cure.
- **PHP and React disagree.** One schema describes the blocks, types for React are made from it, and a test draws each kind.

## To decide

1. The name.
2. Sign-in: a page of its own (suggested), or the application's.
3. Look: the shared design in `design/` (suggested), or one of its own.
