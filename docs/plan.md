# Deck — architecture and plan

2026-12-22. Read `design.md` first: it says how Deck feels to write. This says how it is built, in what order, and who does what. Nothing is built yet.

## 1. The shape

```text
Browser                         Crab worker
┌──────────────────────┐  JSON  ┌───────────────────────────────────────────┐
│ React app            │ ─────> │ Http      routes, sign-in, origin, limits │
│  draws blocks        │        │   ↓                                       │
│  keeps the address   │ <───── │ Panel     resources, pages, menu, access  │
│  knows no resource   │        │   ↓                                       │
└──────────────────────┘        │ Blocks    fields, tables, stats, charts   │
                                │   ↓                                       │
                                │ Data      Tide models, or any closure     │
                                └───────────────────────────────────────────┘
```

Each layer knows only the one below. React knows blocks and nothing of Rebit, players or games.

### The one rule that is easy to break

A Crab worker answers many requests at once with the same objects. So:

- **A resource is described once a worker, and never holds a request.** `table()`, `form()` and `infolist()` are called once and kept, and so are their columns, filters and actions.
- **What depends on the person or the row is a closure**, called for each request: `visible()`, `color()`, `options()`, `run()`. A part that differs with the row says so with `visible()`.
- Blocks are immutable. `->limit(60)` returns a changed copy.

A test asks for two people's pages at once in one worker and checks that nothing crosses.

## 2. The package

```text
deck/
  src/
    DeckPlugin.php        settings, routes, commands
    Panel.php             all resources and pages, and the menu
    Resource.php  Page.php
    Access.php  Person.php        what the application answers
    Call.php                      closures and their arguments
    Layout/       Section Columns Aside Note
    Show/         Text Image Icon Code Computed, for tables and infolists
    Input/        TextInput Select Toggle Upload Repeater ..., for forms
    Table/        Table Related and the filters, the query, the sorted keys
    Form/         Form State Live Save
    Infolist/     Infolist
    Action/       Action LinkAction Done, running and queued
    Report/       Stats Chart
    Http/         one class for each address
    Session/      sign-in, its table, OwnOrigin
    Commands/     deck:install  deck:check  make:resource
  ui/                     React and TypeScript, for those who work on Deck
  resources/dist/         the built app, committed: nobody who installs Deck needs Node
  demo/                   a small application: players, games, tickets, news, a report
  tests/
```

Needs PHP 8.4, `crabphp/framework` and `crabphp/tide`. The interface uses React and nothing else at run time. Look and charts come from `design/`.

## 3. Two things to add to Crab first

| Where | What | Why |
| --- | --- | --- |
| **Tide** | A public description of a model: its columns, their types, its key, relations and counts | Deck needs it for every field. Today only `ModelMap` knows, and it is internal |
| **Deck**, `Call` | Calls a closure or a class with the row, the person, the form's values, and services by type | Crab gives actions the request, body and user, but services only in constructors. If it proves itself it moves to the framework |

`Call` reads a signature once and keeps the plan. An argument it cannot give is an error when the server starts, not when someone clicks.

## 4. What the browser and server say

All under the panel's path. Every answer is JSON, and every value is already formatted.

| | Address | For |
| --- | --- | --- |
| GET | `/api/panel` | who this is, the menu with its numbers |
| POST, DELETE | `/api/session` | signing in and out |
| GET | `/api/r/{resource}` | a list: `q`, `sort`, `filter[..]`, `after` |
| GET | `/api/counts/{resource}` | how many rows each view has, or with `of` each choice of a filter |
| POST | `/api/export/{resource}` | the rows as a file, for whoever may |
| GET | `/api/search` | `q` in every list this person may see |
| GET | `/api/r/{resource}/{key}` | a page |
| GET | `/api/r/{resource}/new`, `/{key}/edit` | a form |
| POST, PATCH, DELETE | `/api/r/{resource}[/{key}]` | saving and deleting |
| POST | `/api/live` | a live field changed |
| POST | `/api/act` | an action, on no row, one or many |
| GET | `/api/part` | one table, chart or numbers of a page, when it comes into view |
| POST | `/api/files` | a file for a form; it waits an hour to be saved |

A block, and a value in it:

```json
{ "is": "section", "title": "Library", "columns": 4, "in": [
    { "is": "text", "name": "plan", "label": "Plan", "value": { "text": "Pro", "badge": "amber" } }
] }
```

- A value is `text`, and what applies of `badge`, `color`, `icon`, `link`, `tip`, `copy`, `image`, `code`, `ink`, and in a list `under`, `tag` and `picture`.
- The row that is open beside a list, `?open=7`, is the interface's own, and is never sent.
- A block that loads later has only an `id`: the place it has on the page. The server finds it again in what the resource describes, so nothing is kept between requests and nothing can be made up.
- `ui/src/protocol.ts` is written by `deck:check` from the PHP blocks. When they differ, the check fails.

## 5. How the hard parts work

**Lists.** One query for the page's rows, with `select()`, `with()` and `withCount()` for the shown fields, and one for each computed field. Never one a row: tests count the queries. Pages go by cursor and say whether there is more.

**Sorting by what no column holds.** The query builder gives the page's keys in that order, then Tide the models.

**Live fields.** On a change, after 250 ms, the browser sends the form's values. PHP runs the closures and answers what is set, shown, required and offered. Answers carry a number, and an older one is dropped. A field shown by a yes-or-no one is switched in the browser at once.

**Actions.** The server loads the rows by key through the resource's own `query()`, so a row out of its reach cannot be named. It asks `may()` and `visible()` for each, checks the form, then runs. One that fails for some rows says which. Queued ones are a Crab job a row, with a row in `deck_runs` for how far it is.

**Saving.** Form values are checked with Crab's rules. Only the form's fields are taken: a name that is not on it is refused. The model, its repeated rows and its files are written in one transaction. The browser says what each changed field held when the form was opened: when the row holds something else by now, someone else changed it, and nothing is written until the person has seen that.

**Signing in.** Deck has a table of its own, `deck_sessions`: the hash of a random token, the person, and when it ends. The cookie is `__Host-`, HttpOnly and SameSite. Signing out, or a person no longer allowed, ends it at once. Attempts are limited by address and by name.

```php
interface Access
{
    public function signIn(string $name, string $password): ?Person;
    public function person(string $id): ?Person;      // asked on each request
    public function rows(Person $person, Resource $resource, ModelQuery $rows): void;   // adds conditions: which rows they see
    public function may(Person $person, string $do, Resource|Page $on, ?Model $row): bool;
}
```

**Requests from other sites** are refused by `Sec-Fetch-Site` and `Origin`, as Crab's `CookieAuth` does. A strict content policy lets no script run but Deck's.

## 6. What it must reach

| | Limit |
| --- | --- |
| A list of 25 rows with two relations and a count | at most 5 queries |
| What Deck itself adds to a request, without the database | under 5 ms |
| The built app | under 150 KB, compressed |
| A keyboard and a screen reader | everything can be reached and named |
| A phone | every screen works at 390 px |

These are targets. Each step measures them and says what it found.

## 7. Steps

| | What is built | Done when |
| --- | --- | --- |
| **0. Foundation** | Tide's description, `Call`, the block and value types, the protocol, an empty panel that runs, the demo's tables | `deck:check` passes, and a hand-written page of each block is drawn |
| **0b. Trial of live fields** | One form: a title that writes a slug, a switch that shows a date | It feels as quick as Filament on a 100 ms connection. If not, the design changes here |
| **1. Looking** | Sign-in, access, lists with search, sort and filters, pages, related lists | The demo's players and games can be looked at, on a phone too |
| **2. Doing** | Actions, confirmations, forms, saving, deleting | Ban a player, answer a ticket, write a news post |
| **3. The rest of forms** | Uploads, repeated rows, queued actions | A ROM release with a cover; boxart for 50 games |
| **4. Reports** | Numbers, charts, page filters, parts that load when seen | A page like Growth |
| **5. Rebit** | Models, 13 resources, 3 pages, in `rebit-crab` | Every Filament screen has its match, checked side by side on the same data |
| **6. Public** | Documentation, a release | Rebit has run on it for a while |

**You try it after steps 0b, 1 and 2.** What feels wrong is changed before the next step.

Step 5 does not switch anything over. Laravel's admin stays until you say otherwise.

## 8. Who does what

- **Me:** this plan, the protocol, the instructions for each step, and checking all of it. I read the code, run the tests, try the demo in a browser and attack the sign-in myself. An agent's own word is not proof.
- **Agents**, started with `hc`, each in a full terminal you can open and take over:

| Step | Agents |
| --- | --- |
| 0 | One, for both sides, so that the foundation is of one mind |
| 1–4 | Two: `deck-php` owns `src/` and `tests/`, `deck-ui` owns `ui/`. The protocol is between them, and only I change it |
| 5 | One in `rebit-crab`, once step 4 is accepted |

- One step at a time. The next starts when the last is checked and you have seen it.
- Agents commit to the new repository and nowhere else. No releases, no deployments, no changes to Rebit before step 5.
- When a step is done its agents are closed.
- Each gets: `design.md`, this plan, the step's list, the tests it must pass, and the rules of Crab's repositories (plain English, no PHP 8.5 syntax, mago, PHPUnit).

## 9. Tests

- **PHP:** each block and field; access and origin on every address; a person who may not; unknown sort and filter names; queries counted; two people at once.
- **Browser parts:** each block drawn from the same JSON the PHP tests write, so both sides are held to one truth.
- **Whole:** the demo clicked through in Chromium, on a desktop and a phone, run by hand and not in CI.
- **Rebit:** each Filament screen and its match on the same rows.

## 10. What could go wrong

| | What is done about it |
| --- | --- |
| Live fields feel slow | Step 0b tries them before anything rests on them |
| It grows into Filament | Nothing is added without a Rebit screen that needs it |
| PHP and React drift apart | The types are written from PHP, and both sides test the same JSON |
| Something of one person reaches another | Described things hold no request; a test for it from step 0 |
| Tide lacks something | It is added to Tide, not worked around |

## 11. To decide before step 0

1. **The name.** Deck, until you say another.
2. **Which agent.** `crabphp/AGENTS.md` says Bia. Another can be named.
3. **`rebit-crab` on Tide.** Step 5 needs models. The trial on `tide-games` has the first three; whether the APIs move to them too can wait until then.
