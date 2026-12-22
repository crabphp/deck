# Step 4: reports, and what Rebit still lacks

The last step before Rebit's admin is written in Deck. Read `design.md`, `plan.md` and the reports before this. The measure of done: **every page, widget and part in `../../rebitplay/rebit/app/Filament` (read only) can be written in Deck with nothing lost**, in PHP alone. Look closely at `Pages/`, `Widgets/` and `Widgets/Growth/`: 23 parts on one page, one filter for all, a refresh, links from one part to another, charts with a filter of their own, lists that come again each minute.

Two agents as before: `deck-php` here on `main`, `deck-ui` in `../deck-ui` on `ui`; `deck-php` writes the protocol and examples first; changes are agreed by `hc send` and written at the end of this file.

## The protocol

```ts
// Screen of a page gains: filters?: Filter[] (in the address, as a list's), actions?: Act[], text?: string
/** GET /api/part?page=&id=&filter[..]=   fills any of these on a page; ?resource=&key=&id= does so on a row's page */
interface Stats { title?: string; text?: string; stats: Stat[] }
interface Stat { label: string; value: string; text?: string; color?: Color; mark?: Mark; trend?: number[]; link?: string }
interface Chart { title: string; text?: string; is: "line" | "bar"; labels: string[]; series: { name: string; values: (number | null)[]; shown?: string[]; color?: Color }[];
  unit?: string; min?: number; max?: number; stacked?: true; filters?: Filter[]; empty?: string }     // shown: each value as it is written
// A part's block: { is, id, title?, wide?, anchor?, every?: seconds, height? }.  A List on a page is as anywhere.
```

## deck-php

1. **Pages**: `filters()`, `actions()`, `content()` with layouts, `Note`, values that need no row (`Text::make('x')->state(...)`), `Stats`, `Chart`, `Table::make()->rows()`, and a resource's own list (`Related` without a row, `->query()`), each answered on its own by `/api/part` and only for whom `visible()` allows. Closures are given the page's filters as `Data`, the person and services. Several parts that share one costly report ask for it once in a request, and an example shows how it is cached. `every(60)`, `wide()`, `anchor()`, links to an anchor. A page can be where one arrives.
2. **`Stats` and `Chart`** as in the protocol. A chart has a filter of its own when it says so. Values keep how they are written: money, percent, hours.
3. **What Rebit lacks**, from your last report, each with tests and in the documentation:
   - `Text::markdown()`, rendered by one writer that the editor's preview uses too. Tags are shown as text; links only of http, https, mailto and addresses of the panel. If `league/commonmark` is installed it is used, as Rebit's client shows GitHub's Markdown.
   - `Select` and `SelectFilter` of a relation: `optionLabel(fn (User $user) => ...)` and searching on the server among any number, in filters too.
   - `deck.zone`: the zone all dates are shown and written in, and `zone()` on one value or input. Rebit shows Asia/Ho_Chi_Minh and stores UTC.
   - A picture in place of a missing one: `Image::fallback(fn)`. A sentence under a section's title: `Section::text()`.
   - `Radio::inline()`.
   - A repeater saved by two people at once: only the rows this form was opened with can be removed, and one that is gone meanwhile is said. Nothing another person added is deleted.
   - Files that wait too long are cleared by a scheduled command, `deck:clean`, too.
4. **For big tables**: try the lists on MySQL with 100,000 players, 1,000,000 games and 3,000,000 saves in a throwaway container with 1 GB. Say which queries were slow, with `explain`, and mend what is Deck's: a list opened without search or filter must come in under 100 ms where the sort has an index. Remove the container afterwards.
5. **Moving from Filament**: `docs/from-filament.md`, what is written how, from your table and what this step adds. An agent will write Rebit's admin from it.
6. **The demo**: a home page and a report like Growth, on its own data, with 12 parts or more.

## deck-ui

1. **Charts of our own**, SVG, no library: lines and bars, several series, stacked, gaps where there is no value, an axis with round numbers and the unit, what is under the pointer or chosen by the arrow keys written out, a legend when there is more than one series that hides and shows them, a table of the numbers for those who cannot see it, right in light and dark and at 390 px, with 1 point and with 400. Colours that are told apart by the colour-blind.
2. **Numbers** with their small chart, colour and mark.
3. **Pages**: filters above in the address, parts in a grid that is right with any number of them, asked for as they come near, their shape shown before and no jump after; coming again by `every` without a flash and not while the tab is hidden; a part that fails says so alone; anchors that lead to a part though those above are not there yet.
4. **What Rebit lacks**: Markdown shown well, filters that search, `Radio` in a line, dates written the panel's way in fields too, and **cutting a picture** before it is sent (`Upload::cut()`: free, or a fixed shape; turning; by keyboard too), since Rebit's catalogue has it.
5. Every state looked at in light and dark, at 1440, 1024 and 390 px, as before.

## Done when

As before: merged, built, CI green, `docs/steps/4-report-php.md` and `4-report-ui.md`, everything started is stopped, `PHP DONE` or `UI DONE`. The PHP report ends with the table of Rebit's admin once more, in which nothing is missing, or says what is and why.

## Changes to the protocol

Made by `deck-php`, and agreed with `deck-ui`. The types and what each means are in `src/Protocol/Protocol.php`.

1. **Two sets of filters.** In the browser's address and in `GET /api/p/{page}` a page's filters are `filter[name]`, as a list's. In `GET /api/part` they are `on[name]`, and `filter[name]` stays the part's own, so that a page and a list on it may both have a "plan".
2. **`Filter.kept`**: one that always has a value and cannot be taken off. A page's or a chart's filter with a default is one, as what it is for would otherwise be asked with nothing.
3. **`Filter.search`** with `GET /api/options?resource=&filter=&q=`, or with `owner` and `part`, or `page` and `part`, for a list inside a page. `options` then has only what is chosen.
4. **`page` in place of `resource`** wherever it is said which form or action is meant. An action of a page, or of a section in it, has `at=page` and no key; one of a list on a page has `page` and `part`, and no `owner`.
5. **`Series.shown`** is always there, with the unit in it. **No second axis**: two charts beside each other on the same days say it better. **`Series.color`** only where it means something.
6. **Blocks that load later** have `wide`, `anchor`, `every` and `height`, on a row's page too.
7. **`Deck-Again: 1`** is sent with what is asked for again by `every`, and does not prolong the session.
8. **`Save.opened`**: what each changed repeater held when the form was opened. PHP finds out from it what was taken away and what was changed, so nothing is lost of what another did meanwhile. `FormStart.values` has it already: it is sent back as it came.
9. **`Value.html`** beside the plain text; **`Section.text`**, **`List.text`**, **`Screen.text`**; **`radio.inline`**; **`upload.cut`**, `true` or a `Ratio`.
10. **`on`** goes back with whatever is asked for a page: `on[name]` in an address, and an object in `ActNow`, `Change` and a form's place, as the server wrote it. A list on a page is found again only as the page's filters make it.
11. **Icons are Hugeicons' free set**, by the owner's decision, and `Mark` is a string: any of its names, `user-group`. **`Panel.icons`** has the drawings of all that this person's screens name, as path data: `{ line?, fill?, odd? }`, each one string for `d`; `line` is drawn, `fill` filled, and `odd` filled by the even-odd rule. All paths of the set begin with an absolute `M`, which the tool checks, so they are written after one another. What only a closure names comes in **`icons`** beside it, in a `List`, a `Screen` or `Stats`.
