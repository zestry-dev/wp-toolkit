<!--
    Generated from src/Modules/Migrations/Baseline.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Baseline

[Constants](#constants) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use) &nbsp;·&nbsp; [Inherited from Migration](#inherited-from-migration)

A migration that creates your final schema in one step on a fresh install.

A baseline stands in for the migrations it lists on a site that has run none of them.

A fresh install of an old plugin runs every migration in a row. Each one diffs the same tables, which can time out an activation hook. None of the work is needed, because there is no old schema to migrate.

`wp zt migrations squash` generates one from the schema your migrations produced, so the baseline and the migrations cannot disagree. Run it from your plugin's directory. It rewrites `resources/migrations/baseline.php` and prints the migrations the file now stands in for.

## When it runs, and when it does not

**A baseline runs only on a site where no migration has ever run.**

- **Fresh install.** The baseline runs. Every migration `subsumes()` names is recorded as run without being executed, and anything else runs as normal.
- **Existing install.** The baseline is recorded as run without being executed, because its schema is already here. Pending migrations run one by one, as they did before it existed.

> [!IMPORTANT]
> **A baseline carries schema and nothing else.** A fresh install never runs the seeding a subsumed migration did, such as an option, a row or a term. Carry anything that is not schema into the baseline's `up()` by hand, using the list `wp zt migrations squash` prints.

## What it stands in for

- `subsumes()` lists the migrations, one identifier each. Nothing else decides.
- The file is `baseline.php`, with no timestamp.
- Each squash rewrites it in place, so a squash reads as a diff.

The explicit list makes the replacement exact:

- A migration added later with an earlier timestamp is not in the list, so it still runs.
- A subsumed migration that has since been deleted is skipped.

There is at most one baseline. Two on disk throw a `ManyBaselinesException`.

## Constants

### `FILENAME`

```php
const FILENAME = 'baseline';
```

The name `wp zt migrations squash` writes this under, without `.php`.

## You must implement

This one method is abstract: a subclass that does not declare it will not load.

### `subsumes()`

Every migration this baseline stands in for.

```php
abstract public function subsumes(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

Identifiers as `migrations list` prints them: a filename without `.php`. Each is recorded as run, without running, on a fresh install.

An empty list is allowed, but then the baseline saves nothing: every migration runs after it.

An identifier with no file on disk is skipped, not recorded. Deleting an old migration therefore leaves no phantom in the ledger.

## Methods you can use

### `get_plugin()`

*Inherited from [`WithPlugin`](../../kernel/with-plugin.md).*

Get the plugin this class belongs to.

```php
final public function get_plugin(): Plugin
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The plugin instance |
| **Throws** | — |

<br>

### `with( $name )`

*Inherited from [`WithPlugin`](../../kernel/with-plugin.md).*

Reach another module.

```php
final public function with( string $name ): object
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The module class to reach |
| **Return** | The shared instance |
| **Throws** | `ModuleException` — If it is not declared, or has not booted yet |

## Inherited from Migration

Everything else works as on [`Migration`](migration.md). The methods are:

- `up()`
- `db_delta( $queries )`
- `get_table( $name )`
- `get_charset_collate()`
