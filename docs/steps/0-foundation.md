# Step 0: the foundation, and a trial of live fields

What everything later rests on. Small and right is better than much.

## Build

1. **Tide's description of a model.** In `../tide`, on a new local branch `describe`, committed and NOT pushed: a small public, documented, tested way to read a model's columns (name, column, type, nullable, enum class, JSON, hidden), its key, its relations (name, kind, related model) and its counts. `ModelMap` stays internal. Add it to Tide's README and changelog in Tide's own style. Nothing else in Tide changes.
2. **The package.** `composer.json` like `../tide`'s, with path repositories for `../framework` and `../tide`; mago, PHPUnit, and a CI workflow like `../arc`'s that runs PHP and `ui` checks and no browser. `DeckPlugin` with its settings (`deck.path`, `deck.name`), following how `../clockwerk` registers settings and routes.
3. **`Call`.** Calls a closure or a class with `handle()` with: named values it is given, objects by type (the row, `Person`, `Data`, `State`), and services of the container by type. The signature is read once and kept. What cannot be given is an error naming the parameter and the resource when the server starts.
4. **Blocks and values.** Layout (`Section`, `Columns`, `Aside`, `Note`); what shows a value (`Text`, `Image`, `Icon`, `Code`), used by tables and infolists alike, writing it by the type Tide's description gives; and the inputs the trial needs (`TextInput`, `Textarea`, `Select`, `Toggle`, `DateTimePicker`). Inputs and what shows a value are separate families: neither has a method that does nothing where it stands. Immutable: each method returns a changed copy. An option takes a value or a closure. A component can be extended by an application in PHP alone; a test does it. `Table`, `Related`, `Stats` and `Chart` get their place in the protocol and a type, and no more.
5. **The protocol.** One PHP description of every block and value; `deck:check` writes `ui/src/protocol.ts` from it, and fails with `--verify` when the file differs. Tests write JSON examples to `tests/protocol/`, and the interface's tests draw those same files.
6. **The interface.** React 19, TypeScript, Vite, no other library at run time. Look from `../design` (its `design.md` says how; copy its css and fonts in the build, do not link outside the package). The frame: menu, title, content; light and dark; usable at 390 px. It draws every block of 4. Built into `resources/dist`, committed, and served by the plugin with long caching for hashed files and a content policy that lets only Deck's own scripts run.
7. **The demo.** `demo/`, a Crab application on SQLite: players, games, tickets and news, with a command that fills it with made-up rows (2,000 players, 10,000 games). It has a page that shows each block, and the form of the trial. No sign-in yet: it answers only on 127.0.0.1, and the plugin refuses to start without an `Access` unless the application's debug is on.
8. **The trial of live fields.** One news form, not saved: `title` writes `slug` until the slug is changed by hand; a switch `is_published` shows and requires `published_at`; choosing a `kind` changes the options of another field. All of it declared in PHP as in the design's "Forms". It must be right when typing fast, when answers come late or out of order, and when one fails.

## Show that

- Two requests of two people at once in one worker, with a wait in the middle of each, never see each other's row, person or values.
- An unknown field name, block id or live field is refused.
- Live fields with 0, 100 and 300 ms added to each answer: time from the last key to the slug on the screen, median and slowest of 30, and no letter lost or moved in the field being typed in.
- What Deck adds to a request without the database, median and slowest of 1,000. The size of the built app, compressed.

## Report

Write `docs/steps/0-report.md`: what is there, how to run the demo in two commands, the measurements, every place where you left the design or the plan and why, what you did not finish or could not check, and what you would change in the design now that you have built on it. Then stop. Step 1 is not yours to start.
