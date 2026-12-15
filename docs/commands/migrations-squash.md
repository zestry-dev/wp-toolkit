<!--
    Generated from resources/commands/migrations/squash.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt migrations squash

Write a baseline: one migration that creates the schema all the others build up to.

A fresh install currently runs every migration you have ever written, in order, each one diffing tables through `dbDelta()` to reach a schema the last one could have created outright. This dumps that schema and writes it as a single [`Baseline`](../modules/migrations/baseline.md), which a fresh install runs *instead of* the migrations the baseline lists. The command lists every migration on disk when it writes the file. An existing install is untouched: it has a history, so it keeps migrating one step at a time.

Run it from inside your plugin's directory, on a development site where the plugin is active and every migration has run. It reads the database that site uses and writes `resources/migrations/baseline.php`, for you to review and commit like any other source file.

**This is an authoring command, so it is part of the devtools and never ships in your plugin.** A plugin that writes into its own directory is refused by wordpress.org, and nothing should regenerate a baseline on a live site anyway: `wp {slug} migrations run` has to work on a read-only production tree, and a dump there would be of the wrong site's schema.

There is one baseline, `resources/migrations/baseline.php`, and squashing again rewrites it in place, so this shows up in review as a diff rather than as one file appearing and another vanishing.

Forgetting to run it again is safe: a migration the baseline does not name still runs, so a stale baseline makes a fresh install slower than it could be and never wrong. `--check` is how a build notices.

> [!WARNING]
> **A baseline carries schema, and only schema.** Every migration it subsumes is recorded as run without running, so anything one of them did besides `dbDelta()` — seeding an option, inserting a row, registering a term — stops happening on fresh installs. The migrations being subsumed are listed when you run this, and again in the file it writes. Read them, and move anything non-schema into the baseline's own `up()`.

## Options

- **`[--check]`**  
  Report whether the committed baseline still covers every migration, and exit non-zero when it does not. Reads files only and runs no query. A plugin with no baseline at all passes, since squashing is something you opt into.

- **`[--yes]`**  
  Replace an existing baseline without asking, for an unattended run.

## Examples

```bash
# Squash, on a development site whose migrations have all run.
$ wp zt migrations squash
Dumped 3 tables. 12 migrations are now subsumed.
Success: Wrote resources/migrations/baseline.php

# Fail a build when the committed baseline has fallen behind.
$ wp zt migrations squash --check
Error: 5 migrations are newer than the baseline.
```
