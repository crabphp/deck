# Changelog

## 0.1.1 — 2026-12-24

- **`deck.stays`** keeps who is signed in when the browser is closed, for as long as `deck.session` says. It is off unless set: the cookie then ends with the browser, as before.

## 0.1.0 — 2026-12-23

The first release. It runs on `crabphp/framework` 0.7.9 and `crabphp/tide` 0.3.4 or newer.

- **Resources** over Tide models: a table, a form and an infolist, each with fields of its own; search, filters, sorts and pages; relations; pages and reports of your own.
- **Actions** on rows, on many at once and on the page, with forms, and in the queue with `queued()`. One that may be done twice is tried again with `queued(tries: 3)`.
- **Access** is a class of yours: who signs in, what each may do, and with `rows()` which rows each sees, which is part of every query and count.
- **Two people at once:** who saves a field that another changed meanwhile is shown both and decides. What one person began is never sent as the next who signs in.
- **Files** are noted before they are stored, so that a server that is killed leaves none that no row names.
- Pictures in Markdown are shown only from the sites that `deck.images` names.
