<!--
    Generated from resources/commands/migrations/squash.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt migrations squash

Write a baseline: one migration that creates the schema all the others build up to.

A fresh install runs every migration you have written, in order. Each one changes the tables a step further. Squash writes one migration that creates the final tables in one go.

This command dumps that schema and writes it as one [`Baseline`](../modules/migrations/baseline.md):

- A fresh install runs the baseline instead of the migrations it lists.
- The command lists every migration on disk when it writes the file.
- An existing install is untouched. It has a history, so it keeps migrating one step at a time.

> [!IMPORTANT]
> **A baseline carries schema and only schema.** The baseline records each subsumed migration as run, without running it. Non-schema work such as seeding an option then stops on fresh installs, so move it into the baseline's own `up()`.

Run the command from your plugin's directory, on a development site. The plugin must be active and every migration must have run. The command reads that site's database and writes `resources/migrations/baseline.php`.

Review and commit that file like any other source file.

There is one baseline, and squashing again rewrites it in place.

Forgetting to squash is safe, because a migration the baseline does not name still runs. A fresh install is only slower. `--check` is how a build notices.

## Options

- **`[--check]`**  
  Report whether the committed baseline still covers every migration, and exit non-zero when it does not. Reads files only and runs no query. A plugin with no baseline passes, because squashing is opt-in.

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
