# Deck

An admin panel for the [Crab framework](https://github.com/crabphp/framework): resources, actions, forms and reports, written in PHP alone. The interface is a React application that ships built, so whoever installs Deck needs no Node.

Being built. How it feels to write is in [docs/design.md](docs/design.md), and how it is built in [docs/plan.md](docs/plan.md).

## Try the demo

With this repository beside `framework` and `tide`, and after `composer install`:

```sh
php demo/cua demo:fill    # makes the tables and fills them
php demo/cua start        # http://127.0.0.1:8099/admin
```

It has no sign-in, so it answers this machine alone. `DEMO_DELAY=100` adds 100 ms to each answer.

## Working on it

`composer format:check`, `composer lint`, `composer protocol:check` and `composer test`; in `ui/`, `npm ci`, `npm run check` and `npm run build`. The build in `resources/dist` is committed. `composer protocol` writes the interface's types from the PHP, and `npm run design` copies the shared look from `../design`.
