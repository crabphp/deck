# Step 1: looking

Signing in, tables with search, sort and filters, infolists, related lists, and a normal, clean look. Read `design.md`, `plan.md` and `0-report.md` first. After this step the owner tries it, so what is there must feel finished, though there is less of it.

Two agents work at once. **`deck-php`** owns `src/`, `tests/`, `demo/`, `tools/` in this folder, on `main`. **`deck-ui`** owns `ui/` and `resources/dist/` in the worktree `../deck-ui`, on the branch `ui`. The protocol below stands between them: neither changes it alone. If it cannot work, make the smallest change, write it under "Changes to the protocol" at the end of this file on `main`, and tell the other with `hc send deck-php "..."` or `hc send deck-ui "..."`.

## The protocol

Written into `src/Protocol/Protocol.php` first of all, by `deck-php`, with JSON examples in `tests/protocol/`, and pushed at once, so that `deck-ui` can merge `main` and draw them.

```ts
/** GET /api/r/{resource}?q=&sort=-created_at&filter[plan]=pro&after=...  and GET /api/part?resource=&key=&id=&(the same) */
interface List {
  title: string;
  search?: string;                 // the placeholder; absent when nothing can be searched
  columns: Column[];
  filters: Filter[];               // each with what it is set to now
  sort: string | null;             // "name", or "-name" for the largest first
  rows: Row[];
  next: string | null;             // cursor for `after`; null at the end
  total?: number;                  // only when the table asks for it
  empty?: string;                  // said when there are no rows
}
interface Column { name: string; label: string; is: "text" | "image" | "icon" | "code"; sortable?: true; end?: true; mono?: true; off?: true }   // off: hidden until asked for
interface Row { key: string; to?: string; cells: (Value | null)[] }
interface Filter { is: "select" | "toggle" | "yes-no"; name: string; label: string; options?: Option[]; value: string | null }

interface MenuItem { label: string; to: string; group?: string; badge?: string; mark?: string }
/** POST /api/session { name, password } answers Panel; DELETE /api/session answers 204. Every other address answers 401 to nobody. */
```

`related` and `table` blocks carry `id` and `title`, and are filled from `/api/part` when they come into view. Browser addresses: `/r/{resource}` with the list's own query, `/r/{resource}/{key}`, `/sign-in?to=`.

## deck-php

1. **Tables.** `table()` as in the design: columns of the same `Text`, `Image`, `Icon`, `Code` and `Computed`; `searchable` (also with a closure), `sortable`, `toggleable`; `SelectFilter`, `ToggleFilter`, `YesNoFilter`, with `query()`, `options()`, `default()`, and options from an enum or a relation; `defaultSort`, `perPage` (25), `rowLink`, `empty`, `counted`. The resource's `query()`. Without `table()`, one is made from the model, never with what is `#[Hidden]`.
2. **Reading.** One query for the rows, with `select()`, `with()` and `withCount()` for the shown columns and what the closures need, and one for each `Computed`. Relation paths. Sorting by a relation's column, a count or a `Computed` gets the page's keys from the query builder first. Pages by cursor, right when many rows share a value, with nulls, and in both directions. Works on SQLite and MySQL; run the tests of the queries on both (a throwaway MySQL in Docker, never one that is there already).
3. **`Computed`** given `$rows`, asked once a page, in tables and infolists. Rename in the design whatever you name.
4. **Infolists** without `infolist()` are made from the model. `Related::make('games', Games::class)` with `query()` and `table()`, and `Table::make()` with `rows()` from a closure, both answered by `/api/part`, whose `id` is looked up in what is described for this person and row.
5. **Resources.** `$title` (a property, or a method given the row), `$label`, `$group`, `$mark`, `badge()`, `canSee` through `Access`. A resource or page the person may not see is not in the menu, and its address answers 404.
6. **Signing in.** `deck_sessions` as in the plan, `deck:install` for its migration, `__Host-` cookie when the panel is on HTTPS, a new token at each sign-in, limits by address and by name, the same answer and the same time for an unknown name and a wrong password, ended by signing out and by `person()` answering null. The origin rule holds for signing in too.
7. **From my review of step 0.** Without an `Access`, a request that came through a proxy on this machine counts as local, because a default nginx sends `Host: 127.0.0.1`. Refuse when there is any `Forwarded`, `X-Forwarded-*`, `X-Real-IP` or `Via` header.
8. **The demo**: sign-in with `admin` / `password` and a second person `support` / `password` who may see players and tickets only; players, games, tickets and news with real tables; enough variety to try everything: empty values, long names, emoji, Japanese, banned players, 2,000 rows. A resource with nothing but `$model`.

Prove with tests: the number of queries of each demo list; no row twice or missing over all pages for every sortable column in both directions; unknown sort, filter, option, cursor and part refused, none reaching SQL; `support` gets nothing of games by any address, part or related list; two people at once.

## deck-ui

1. **The look, first.** The shared design is for a terminal, and this is not one: replace it. What people know from a good admin panel, calm and easy to scan. Do not copy another product's assets or code.
   - The system's sans-serif font, 14 px; a code font only for code, hashes and ids. No fonts to download. No `#`, `>`, `[ ]` or capitals as decoration.
   - A sidebar of 240 px with groups, marks and numbers; content on a very light grey, in white cards with a thin line and a radius of about 10 px; dark theme with the same order of depth.
   - One accent (amber, as Crab has), used for what can be acted on. Badges are tinted pills. Real switches, selects and inputs with a clear focus ring. Text contrast of at least 4.5 to 1.
   - Labels small and grey above values; numbers to the right in tables, and tabular. Dates never break over two lines.
   - Marks are drawn as inline SVG, one stroke width, made for Deck.
   - Loading shows the shape of what comes, without moving the page. Errors say what happened and offer to try again.
2. **Tables**: search (250 ms, the last answer wins, the old rows stay until the new are there), sort by a click on the head, filters in a bar with what is set shown as removable chips, columns to show and hide (kept in the browser), "Load more" or next and previous, whichever stays right with cursors and the back button; a row is a link that can be opened in a new tab; an empty state. All of it in the address, so a list can be sent and the back button works. On a phone rows become cards or scroll within themselves, never the page.
3. **Infolists, related lists and tables inside them**, which load when they come into view.
4. **Signing in**: a page of its own, a person's menu with signing out and the theme; when a session has ended, back to where one was after signing in again.
5. **By keyboard and by ear**: everything reached and named, focus seen and kept, a table's sort said to a screen reader. `/` goes to the search.

Look at every screen yourself, at 1440, 1024 and 390 px, light and dark, and improve it until you would show it to a customer. Use `deck-php`'s demo once it has the lists; until then the JSON examples.

## Done when

`deck-ui` has merged `main` into `ui`, all checks pass, and `ui` is merged into `main` with the built interface. CI is green. Each writes its own part, `docs/steps/1-report-php.md` and `docs/steps/1-report-ui.md`: what is there, measurements against the plan's limits, what was left or changed and why, what was not checked. Stop every server and browser you started. Then end the turn with `PHP DONE` or `UI DONE`. Step 2 is not yours to start.

## Changes to the protocol

Made by `deck-php`, and agreed with `deck-ui`. The types and what each means are in `src/Protocol/Protocol.php`.

1. **Filters in the address.** Without `filter[x]` its default applies; with an empty one, `filter[x]=`, nothing does, so that a default can be taken off. A toggle that is on is `1`; a yes-or-no is `yes` or `no`. `Filter.value` in the answer is what applies now, the default included, and null when nothing does.
2. **Sort.** Without `sort` the default applies, and `List.sort` says what applies either way; null when the order is by no column of the list.
3. **Marks.** `Mark` has 12 more, for the menu and for `Icon` alike: home, users, gamepad, ticket, news, chart, trophy, disk, box, flag, chat, trash. They are those that the demo and Rebit's resources need; more wait for a screen. `MenuItem.mark` is a `Mark`.
4. **A wrong password** answers 422, and too many tries 429 with how long to wait, both in words to show as they are. Any 401 elsewhere means nobody is signed in.
5. **`Column.toggleable`**, since `off` alone does not say which columns may be hidden. **`Column.help`**, as `help()` works in a table too.
6. **A placeholder in a table** comes as a value in gray; a cell is null when there is nothing to say at all.
7. **`Row.to`** is an address under the panel's, or a whole one (`https://...`) when `rowLink()` leaves the panel.
8. **`title`** of what loads later is always there.
9. `/api/part` takes `resource`, `key` and `id`, with `q`, `sort`, `filter` and `after`. A table on a `Page` has no address yet; it comes with the reports of step 4.
10. **`Person.id`**, asked for by `deck-ui`: what was open when a session ended is shown again after signing in, to the same person only, and two may have one name.
