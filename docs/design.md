# An admin panel for Crab — design

Status: third version, 2026-12-22, after reading all 124 Filament files of Rebit. Nothing is built. The code shows how it should feel; none of it has been run. How it is built, and in what order: `plan.md`.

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

It also has no interface of its own making: watching a replay is a link to the client. So own React components are not needed for Rebit, and wait until something is.

## What the reading changed

| The second version said | What Rebit shows | Now |
| --- | --- | --- |
| Fields are written once | The same value is cut to 60 letters in a list and whole on its page | Written once, and **changed where it is placed** |
| Only what a model has | Players are sorted by storage used and last seen, which no column holds | A computed value can say **how to sort by it** |
| Resources are Tide models only | Reports, storage tables and room participants are rows made by PHP | Resources are models; **any table can take rows from a closure** |
| An action is a class | Most are three lines | A class or a **closure**, with services given by type |
| A form is a list of fields | A title writes the slug; a date shows when "publish" is on | **Live fields**, answered by PHP |
| Own React components | Nobody uses one | Later |

## Everything on a screen is a block

A page, a form, a dashboard and a confirmation are all lists of blocks, and blocks hold blocks. There is one set of them to learn, and each works wherever it makes sense.

| Kind | Blocks |
| --- | --- |
| Layout | `Section`, `Columns`, `Aside` |
| Values | `Field` and its kinds |
| Data | `Table`, `Related`, `Stats`, `Chart` |
| Other | `Note`, for a sentence |

## Four steps, from least to most control

```php
// 1. The model says enough.
final class Games extends Resource
{
    public string $model = Game::class;
}

// 2. Name the fields and what they can do.
public function fields(): array
{
    return [
        Field::make('title')->searchable(),
        Field::make('system')->filterable(),
        Field::make('user.username')->label('Owner')->link(Users::class),
    ];
}

// 3. Choose and change them for one screen.
public function list(): array
{
    return ['id', 'title', $this->field('details')->limit(60), 'user.username'];
}

// 4. Build the screen from blocks.
public function page(Game $game): array { return [Section::make('Files')->with(Table::make(...))]; }
```

`$this->field('details')` gives a copy, so a change for the list does not reach the page. A field that only one screen has is written there.

## Fields

`Field::make('plan')` takes its kind from the model's property: text, number, yes or no, enum, date, JSON, a relation. `Image`, `LongText`, `Markdown`, `Upload`, `Repeat` and `Computed` are named, as no type says them.

| For | |
| --- | --- |
| Showing | `label` `badge` `color` `icon` `limit` `mono` `copyable` `link` `help` `tooltip` `placeholder` `fileSize` `since` `dateTime` `show(fn)` |
| Lists | `searchable` `sortable` `filterable` `hidden`, until the person asks for it |
| Forms | `rules` `required` `unique` `default` `options` `live` `clean(fn)` |
| All | `visible(fn)` |

Each also takes a closure where Filament's do: `->color(fn (string $status) => ...)`.

**Paths** follow relations: `reporter.username`. Deck loads what the shown paths need with one query a relation.

**Computed values** are asked for all rows of the page at once, so a list cannot ask once a row. One that people sort by says how:

```php
Computed::make('storage', fn (array $users, Storage $storage): array => $storage->used(array_column($users, 'id')))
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

public function filters(): array
{
    return [
        'plan',                             // a field, with its own kind of filter
        Filter::options('status', ['draft', 'scheduled', 'published'])
            ->apply(fn (NewsQuery $news, string $status) => $news->withStatus($status))
            ->default('draft'),
        Filter::toggle('no_boxart', fn (GameQuery $games) => $games->withoutBoxart()),
        Filter::yesNo('banned_at')->label('Banned'),
    ];
}
```

A row opens its page, or `rowLink()`. Search, sort, filters and page are in the address, so a list can be sent to someone. A field can search its own way, as a player's number does.

## Actions

An action is written once and can be placed on rows, on many rows, in a page's header, in a list's header, on a dashboard.

```php
public function actions(): array
{
    return [
        Action::make('ban')
            ->danger()
            ->confirm('Ban this user?', 'They are signed out everywhere and can no longer use Rebit.')
            ->form(Field::make('reason')->help('Shown to the user when they sign in.'))
            ->visible(fn (User $user, Staff $staff): bool => $user->banned_at === null && !$staff->has($user))
            ->run(BanUser::class)
            ->done('User banned'),

        Action::make('unban')->confirm()
            ->visible(fn (User $user): bool => $user->banned_at !== null)
            ->run(fn (User $user, Bans $bans) => $bans->lift($user->id)),

        Action::link('Open as user', fn (User $user): string => ...)->newTab(),

        Action::make('find-boxart')->onMany()->queued()->run(FindBoxart::class),
    ];
}
```

- `run()` takes a closure or a class with `handle()`. Both are given the row, the form's values as `Data`, the person, and any service by its type, as Crab's own actions are.
- **Where:** on a row and its page unless told: `onList()`, `onMany()`, `onPage()`. Any of them can also be named in a `Section`.
- **After:** a message, `Done::saying()`, a refresh, going elsewhere, or an error under a field of its form.
- `queued()` makes a Crab job for each row and shows how far it is. It is for what takes long, such as boxart for 200 games.
- `visible()` is asked again for each row when it runs.

## Pages

```php
public function page(News $news): array
{
    return [
        Section::make()->with($this->field('title')->big(), 'status', 'author.name'),
        Section::make('Technical details')->closed()->columns(4)->with('id', 'slug'),
        Table::make('Participants')
            ->rows(fn (Room $room, Replays $replays): array => $replays->seats($room))
            ->columns('seat', 'player', Field::make('host')->yesNo()),
        Aside::make('Record')->with('id', $this->field('created_at')->since()),
        Related::make('comments', Comments::class),
    ];
}
```

`Related` is the other resource's own list with a condition: its columns, filters and actions come with it. `->query()` changes which rows, and `->list()` which columns.

## Forms

```php
public function form(): array
{
    return [
        Section::make('Content')->with(
            Field::make('title')->required()->live(
                fn (Form $form) => $form->isNew() ? $form->set('slug', Slug::of($form->title)) : null,
            ),
            Field::make('slug')->required()->unique(),
            Markdown::make('body')->required(fn (Form $form): bool => $form->is_published),
        ),
        Aside::make('Publishing')->with(
            Field::make('is_published')->live(),
            Field::make('published_at')->visible(fn (Form $form): bool => $form->is_published),
            Upload::make('cover')->images()->max('12 MB')->store(StoreCover::class),
        ),
    ];
}
```

- **Live fields.** When one changes, the form's values go to PHP, and what is to be set, shown or required comes back. This is where Livewire is strong, and it stays all PHP. What is only shown or hidden by a yes-or-no field is done in the browser at once.
- **Rows inside a form:** `Repeat::make('releases')->with('version', 'sha1', 'asset_base_url')->min(1)` writes a `HasMany`: new rows added, missing ones deleted, in one transaction with the form.
- **Uploads** go to a Crab `Disk`, or to a class of yours when a file has a row of its own, as Rebit's covers do.
- **Saving** is the model's `save()`, unless the resource says `saveWith()`. What people do not fill in, such as the author, is set in `saving()`.

**A resource can only be looked at until it says more:** `public array $can = ['create', 'edit', 'delete'];`. Rebit's battle results write nine methods to get what is here the default.

## Dashboards and reports

```php
final class Growth extends Page
{
    public function filters(): array { return [Filter::options('window', ['7', '30', '90', 'all'])->default('30')]; }

    public function content(): array
    {
        return [
            Stats::make('Money', fn (Data $filters, GrowthReport $report): array => $report->money($filters->window)),
            Chart::line('MRR', fn (Data $filters, GrowthReport $report): array => $report->mrr($filters->window))->unit('USD'),
            Table::make('Top games')->rows(fn (...) => ...)->columns('title', 'hours'),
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
    public function user(Request $request): ?Person;
    public function may(Person $person, string $do, Resource|Page $on, ?Model $row): bool;
}
```

- `$do` is `see`, `create`, `edit`, `delete` or an action's name.
- Only what a shown field names is sent. A property that is `#[Hidden]` in its model is never sent, even when a field names it by mistake.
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

- **It grows.** Filament has hundreds of options, and Rebit uses a small part of them. The list in "Fields" is the limit, and a new one needs a screen.
- **Live fields feel slow**, as each asks the server. Only fields marked `live()` do, after a short pause, and the last answer wins.
- **`sortBy()` on a large table is slow**, as it is in Filament now. Deck says so in its documentation, and a kept column is the cure.
- **PHP and React disagree.** One schema describes the blocks, types for React are made from it, and a test draws each kind.

## To decide

1. The name.
2. Sign-in: a page of its own (suggested), or the application's.
3. Look: the shared design in `design/` (suggested), or one of its own.
