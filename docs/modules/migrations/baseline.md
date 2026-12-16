<!--
    Generated from src/Modules/Migrations/Baseline.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Baseline

[Constants](#constants) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

A migration that stands in for the migrations it lists, on a site that has never run any of them.

A fresh install of an old plugin runs every migration in a row. Each one diffs the same tables, which can time out an activation hook. None of the work is needed, because there is no old schema to migrate.

A baseline creates the final schema in one step. `wp zt migrations squash` generates one from the schema your migrations produced, so the baseline and the migrations cannot disagree.

## When it runs, and when it does not

**A baseline runs only on a site where no migration has ever run.** A site with a history has run some of these migrations, and the rest are pending. Only running the pending ones one by one gets it to the same schema.

- **Fresh install.** The baseline runs. Every migration `subsumes()`
names is recorded as run without being executed, and anything else runs as normal.
- **Existing install.** The baseline is recorded as run *without* being
executed, because the schema it describes is already here. The migrations it would have subsumed run individually, as they did before it existed.

`Migrations::run_pending()` stays the one entry point either way.

> [!IMPORTANT]
> **A baseline carries schema and nothing else.** A fresh install never runs the seeding a subsumed migration did, such as an option, a row or a term. Carry anything that is not schema into the baseline's `up()` by hand, using the list `wp zt migrations squash` prints.

## What it stands in for

`subsumes()` lists the migrations, one identifier each, and nothing else decides. The file is `baseline.php`, with no timestamp. Each squash rewrites it in place, so a squash reads as a diff.

The explicit list makes the replacement exact:

- A migration added later with a backdated filename is not in the list, so it
still runs.
- A subsumed migration that has since been deleted is skipped.

There is at most one baseline. Two on disk throw a `ManyBaselinesException`.

## Constants

### `FILENAME`

```php
const FILENAME = 'baseline';
```

The name `wp zt migrations squash` writes this under, without `.php`.

## You must implement

These 2 methods are abstract: a subclass that does not declare all of them will not load.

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

The method is abstract, so an empty list is deliberate. A baseline that stands in for nothing runs and then lets every migration run too. That is the slow path it replaces.

An identifier with no file on disk is skipped, not recorded. Deleting an old migration therefore leaves no phantom in the ledger.

<br>

### `up()`

Run this migration's schema or data change.

```php
abstract public function up(): void
```

Called at most once, ever, per site. The Migrations module records this migration's identifier as run immediately after this returns without throwing, and never calls it again. Throwing leaves the migration unrecorded, so it is retried the next time migrations run.

## Methods you can use

### `db_delta( $queries )`

Run one or more `CREATE TABLE`/`ALTER TABLE` statements through WordPress core's own `dbDelta()`.

```php
final public function db_delta( array|string $queries ): array
```

|  | Details |
|---|---|
| **Parameters** | `$queries` — One or more `CREATE TABLE` statements |
| **Return** | DbDelta()'s own per-statement result strings |
| **Throws** | `RuntimeException` — When a table dbDelta() reported creating does not exist |

The method loads `wp-admin/includes/upgrade.php` on demand, since `dbDelta()` is not available on an ordinary front-end request.

`dbDelta()` has strict formatting requirements, and this method does not validate or relax them:

- two spaces between `PRIMARY KEY` and the column list;
- each `KEY`/`UNIQUE KEY` on its own line;
- others, as the WordPress Codex documents.

Name the table with `get_table()`, and do not compose the name yourself. The plugin slug is hyphenated by convention. A hyphen is illegal in an unquoted SQL identifier, which `dbDelta()` needs.

Afterwards the method checks that every table `dbDelta()` claimed to create exists, and throws when one does not. The check is needed because:

- `dbDelta()` reports the statements it decided to run, not the ones that
succeeded;
- a `CREATE TABLE` that MySQL rejected would report success and create
nothing;
- `up()` would return without throwing, so the migration would be recorded as
run and never retried.

<br>

### `get_table( $name )`

The full, plugin-namespaced name of a custom table.

```php
final public function get_table( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local table name, e.g. 'books' |
| **Return** | The `{$wpdb->prefix}{plugin_slug}_{name}` table name |
| **Throws** | `InvalidArgumentException` — When the name is empty, illegal, or too long for MySQL |

The method delegates to `DB::get_table()`, which everything outside a migration uses too. Routes, blocks and commands query a table created here, so all of them must agree on its name.

<br>

### `get_charset_collate()`

The `DEFAULT CHARACTER SET ... COLLATE ...` clause for the current site.

```php
final public function get_charset_collate(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

`dbDelta()` expects each `CREATE TABLE` statement to end with this. A new table then matches the site's configured charset and collation, and does not default to the server's.

<br>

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
