# Working on Deck

Read `docs/design.md`, `docs/plan.md` and the step you are on in `docs/steps/`.

- Whoever makes an admin with Deck writes PHP only. If something needs JavaScript of theirs, stop and say so.
- A Crab worker answers many requests at once with the same objects. A resource, a page or a block never holds a request, a person or a row in a property or a static.
- The server decides. What the browser sends (names of fields, filters, sorts, actions, keys) is checked against what is described for this person, every time. Unknown names are refused and never reach SQL.
- Nothing is added that the design does not have or the step does not ask for. A question about the design goes into your report; do not settle it silently.
- The protocol in `docs/plan.md` section 4 is between the PHP and the interface. Do not change it without saying so in your report.
- PHP 8.4 syntax only, nothing newer. Final classes, immutable where they can be. Comments and documentation in plain English, saying why and not what.
- `composer format:check`, `composer lint`, `composer test`, and in `ui/` `npm run check` and `npm run build`, must pass before a commit. Never quiet a check to make it pass.
- Bind servers to 127.0.0.1. Stop every server and browser you start. One Chromium at a time: `flock /tmp/rt-scratch/chrome.lock`.
- Commit in small parts with plain messages and no co-author lines, and push to `main` of this repository. Do not touch other repositories unless the step says so. No releases, no deployments.
