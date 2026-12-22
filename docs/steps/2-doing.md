# Steps 2 and 3: doing

Actions, saving, deleting, uploads, rows inside forms and queued actions. Read `design.md`, `plan.md`, the reports of steps 0 and 1. The measure of done is Rebit's admin: **read `../../rebitplay/rebit/app/Filament` (read only, never change it)**, every action and form in it must be possible to write in Deck, without tricks and in PHP alone.

`deck-php` owns `src/`, `tests/`, `demo/`, `tools/` here on `main`; `deck-ui` owns `ui/` and `resources/dist/` in `../deck-ui` on the branch `ui`. As before: `deck-php` writes the protocol and its examples first and pushes them; a change to it is agreed by `hc send` and written at the end of this file.

## Settled from step 1

1. **Tide**: `Description` tells a relation's keys (both columns, and the pivot's), and a public way to the underlying query for what `Reader` does. Work in `../tide` on a branch `keys`, tested and documented, merged to its `main` and pushed when its checks pass. No release. Deck then uses nothing internal of Tide.
2. **Links**: `link()`, `rowLink()` and `Done` all take the same: an address under the panel (`/r/players/7`), a whole one, or `Players::to($key)`, which is what the documentation shows.
3. **A related list leaves out the column of the row it stands on** unless its own `table()` names it.
4. **A misspelt `query()`, `title()` or `badge()`**, or one with a wrong signature, is found at the start: check public methods of a resource that Deck does not know and that are close to one it does.

## The protocol

```ts
interface Act { name: string; label: string; mark?: Mark; color?: "red" | "gray" | "amber"; quiet?: true;   // quiet: the mark alone, with the label for those who hear it
  link?: string; newTab?: true; confirm?: { title: string; text?: string; button: string }; form?: true; queued?: true }
// List gains: actions: Act[] (of rows), bulk: Act[], header: Act[].   Row gains: can: string[] (names, for this person and row), off?: string[] (shown, but not now), links?: Record<string, string>
// Screen gains: actions: Act[]
/** GET /api/act?resource=&action=&at=row|bulk|header|page&key=   -> { title, blocks, form } for an action with a form */
/** POST /api/act { resource, action, at, keys: string[], values? } -> Done */
interface Done { message?: string; to?: string; failed?: { key: string; message: string }[]; run?: string }
/** GET /api/runs/{id} -> { total, done, failed: {key, message}[], ended } */
/** GET /api/r/{resource}/{key}/edit -> Screen with form.  POST /api/r/{resource}, PATCH and DELETE /api/r/{resource}/{key} -> Done */
/** 422 of a form: { error: { status, message, fields: Record<path, string[]> } }, a path in a repeater being "releases.0.sha1" */
/** POST /api/files (resource, field, action?, file) -> { id, name, size, image?: address }.  An upload field holds a list of these ids, or "kept" ones of the row */
// FieldValue gains lists: of ids for an upload, of { key?: string, values: Record<string, FieldValue> } for a repeater
```

## deck-php

1. **Actions** as in the design: `Action`, `LinkAction`, `CreateAction`, `EditAction`, `ViewAction`, `DeleteAction`, and deleting many. On rows, many rows, a table's header, an infolist, inside a `Section`. `label mark color quiet confirm schema fill visible enabled run done queued newTab`. `run()` takes a closure or a class with `handle()`, given the row (or `array $rows` for many), `Data`, `Person`, services. Results: a message, `Done::saying()`, going elsewhere, an error under a field, an error for a row. The rows are read through the resource's `query()`, and `may()`, `visible()` and `enabled()` are asked for each when it runs. Running the same twice by a double click runs once.
2. **Saving.** `$can`, `may()`, the framework's rules through `rules()`, `required`, `unique` (leaving out the row itself), `max`, `min`, `email`, `url`, `regex`, `numeric`; `clean()`; `default()`; `saving(array $values, State $state)` for what nobody fills in; `saveWith(Class)`. Only the form's own fields are taken; one that is hidden or not this person's is never written. A field left alone is not written. One transaction with repeaters and files. Leaving `form()` out makes one from the model, for what `$can` allows.
3. **Inputs**: what step 0 has, and `MarkdownEditor`, `Radio`, `DatePicker`, `Upload`, `Repeater` (also of one simple field), `Select` with options from a relation, searched on the server when they are many, and of several values.
4. **Uploads.** To a Crab `Disk` with a folder, or `store()` with a class given the file and the row. Kinds told by the bytes, not the name; images by size too. A file waits in a folder of Deck's own for an hour, belongs to who sent it, and is cleaned. The old file goes after the new is kept, never before. Nothing is lost when a later step fails.
5. **Queued actions** by Crab's queue, one job a row, `deck_runs` for how far they are, seen only by who began them. Without a queue it is an error at the start.
6. **Events**: each change says who, what and which row, for an application that keeps a log.
7. **The demo** does all of it: ban and unban with a reason, answer, close and open tickets, write, edit and delete news with a cover and live fields, a catalogue of game releases with a repeater, a queued action over many games, a download link, making a player, and `support` who may answer tickets and not ban.

Prove with tests: every address as nobody, as `support` and as `admin`; a row outside `query()` named in an action; hidden, foreign and unknown fields sent; `visible()` gone false between showing and running; double sending; a file that lies about its kind, is too large, or is another person's; a failure in the middle leaving nothing half done, files too; two people at once.

## deck-ui

1. **Actions**: buttons and quiet marks on rows (a menu when there are more than fit), a bar when rows are chosen with how many and what can be done, headers. Confirmations and forms in a dialog that keeps the focus, closes with Escape, warns before what is written is lost. The button says that it works and cannot be pressed twice. Afterwards a message that is read out, and the list or page is fresh without a jump.
2. **Forms**: save and cancel always in reach, errors at their fields with the first brought into view and named above, a warning when leaving with something unsaved, `Ctrl`/`Cmd`+`Enter` saves. What was written survives an error, a lost connection and an ended session.
3. **Inputs**: Markdown with a few buttons and a preview made by the server (never HTML from the browser), uploads by choosing or dropping with progress, a preview and removing; repeaters with adding and removing rows; a select that searches.
4. **Queued actions**: how far, what failed and why, while one goes on working.
5. All of it by keyboard, by ear and at 390 px, light and dark. Look at every state yourself: empty, working, failed, refused, very long.

## Done when

As in step 1: merged, built, CI green, `docs/steps/2-report-php.md` and `2-report-ui.md`, everything started is stopped, `PHP DONE` or `UI DONE`. In the PHP report, a table of every action, form, filter and block of Rebit's Filament folder with how it is written in Deck, or what is missing for it (reports and charts are step 4 and only named).

## Changes to the protocol

Made by `deck-php`, and agreed with `deck-ui`. The types and what each means are in `src/Protocol/Protocol.php`.

1. **Where an action or a form is**, said alike everywhere: `resource`, `key`, `action`, `at`, and in a list inside a row's page `owner` (that row's key) and `part` (the list's id). `FormStart` has these, and `/api/live`, `/api/options` and `/api/files` are sent them back unchanged. `GET /api/act` takes them too.
2. **`POST /api/act`** takes `keys`, `values` and `once`: a text of the browser's own, new for each time something is meant to be done, so that a double click or a second try does it once.
3. **Saving** sends `{ values, changed, once }`. `changed` names what is not as the form opened; only that is written, so two people who change different fields of one row lose nothing.
4. **`GET /api/act`** also answers `text`, `button` and `color`, so what is asked and the form are one dialog. An `Act` has `form` too when what it asks depends on the row; its form then has no fields.
5. **`Act.off`** on a screen; in a list the row says it. A link in a list is in the row's `links`.
6. **`SectionBlock.actions`**: asked for with `at=page`. No two actions of a page have one name.
7. **Blocks**: `markdown`, `radio`, `date`, `upload`, `repeater`; `select` has `many` and `search`, `text-input` has `type` and `max`. In a repeater, errors are by `releases.0.sha1`; `required` and `options` by `releases.sha1`, as all rows are alike. Nothing inside a repeater is live or comes and goes.
8. **`GET /api/options`** for a select that searches. What is chosen already is in `state.options`.
9. **`FormStart.files`**: what the upload fields hold already, by id, in the shape `POST /api/files` answers.
10. **`POST /api/preview`** `{ text }` answers `{ html }`, every tag of it made by PHP.
11. **`failed`** has the row's `title`. `Run` has `title` and `failures`, how many failed in all.
12. **`Problem.fields`** are whole sentences: "Title is required."
13. **13 marks** more, for actions: edit, eye, plus, download, upload, search, refresh, link, reply, play, ban, lock, unlock.
