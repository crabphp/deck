# Steps 2 and 3: report of the interface

2026-12-22. Everything in deck-ui's part is built and was used against the real demo.

## What is there

- **Actions.** On a row they are marks or buttons, up to four, with the rest in a menu; on a phone always a menu. The column of actions stays in sight while a wide table is scrolled. At a head, on a page and in a section they are buttons.
- **Choosing rows.** With the shift key a whole range. Rows stay chosen from page to page, and the bar says how many and how many are not on this page. After a partial failure the failed ones stay chosen.
- **Dialogs.** Escape, the cross or a press beside it closes one, after asking when something written would be lost. For what is red the focus starts at "Cancel". A dialog from a row names the row when the question does not.
- **Afterwards** a message is read out, and the list, the page and the numbers of the menu are asked for anew in place.
- **Forms.** Saving and cancelling stay at the bottom of the window. Errors are named above and stand at their fields, also in a repeater's rows, and move with them. `Ctrl`/`Cmd`+`Enter` saves. Leaving by a link, the back button, signing out or closing the tab asks first.
- **Inputs.** Markdown with eight buttons, three of them with a shortcut, and undoing; its preview is PHP's. Files by choosing or dropping, with progress, and the old one can be had back until saving. Repeaters. A select that searches, and one of several values.
- **Queued actions** show how far they are in a corner, on every screen and after loading the page again.

## Measurements

| | Found | Limit |
| --- | --- | --- |
| Script and styles, gzip | 106 KB | 150 KB |
| A press on "Ban" to its dialog, asked from PHP | median 94 ms, slowest 101 | |
| A press on "Reopen" to its message | median 101 ms, slowest 120 | |
| Sideways scrolling of the page, 320 to 1440 px, six screens | none | none |

20 times each, demo on this machine, headless Chromium. The times include what the test tool itself takes for a press.

## How it was checked

- 82 interface tests, on the JSON of the PHP tests.
- By hand in Chromium, as `admin` and `support`: ban and unban, reply and close, a post with live fields and a cover, a catalogue entry with releases, a game made and deleted, boxart for 25 games.
- What goes wrong: a row changed in another tab, a text file called `.png`, a file too large, two equal releases, a double press, a lost connection, a session that ended with a form or a dialog open, saving while the slug or a file was still on its way.
- axe on twelve screens, light at 1280 px and dark at 390 px: nothing found. On the list a searching select opens it reports one thing, that it can be scrolled and holds nothing to focus; the arrow keys move in it.
- Firefox: lists, menus, dialogs, a cover, a preview, a queued action, deleting in a list inside a page.

## Found by using it, and mended

1. A session that ended with a dialog open left a page on which nobody could sign in.
2. A file that failed was left out of the save without a word. Saving now stops and says so.
3. Words meant only for the ear made the page of a wide list 32 px too wide.
4. A question asked from a row did not say which row.

## Decided on the way

1. **Sent again after a lost connection**, twice, with the same `once`. If all of that fails, the form stays and the same can be sent again.
2. **After saving, the form is no step to go back to.**
3. An action that is refused because things have changed offers only "OK", and what is behind it is brought up to date.
4. A section that has one field of the same name shows the name once.
5. What is longer than allowed is counted and not cut off, so nothing pasted loses its end.

## Not checked, or not good yet

- Safari, a real phone, a real screen reader, a slow real network.
- What is written is lost when the browser itself closes or crashes: it is not kept on the machine.
- A date is shown as the browser's language writes it, 12/22/2026, while the lists say 22 Dec 2026.
- Rows of a repeater cannot be put in another order; no screen of Rebit asks for it.
- One file for each field, as the protocol has it.

## For the design

1. A select of a relation shows one column, so people of one name cannot be told apart.
