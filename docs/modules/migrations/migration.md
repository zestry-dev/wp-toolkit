<!--
    Generated from src/Modules/Migrations/Migration.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Migration

[Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

Base class for a file-based, one-time database migration.

A migration file returns a subclass instance. The Migrations module:

- wires it, so `with()` reaches every module;
- calls `up()` once for a given site;
- never runs a migration again after it succeeds.

`Migrations` explains how the identifier comes from the filename.

A migration only goes forward, with no `down()`:

- A WordPress plugin has no staging pipeline to roll back through, unlike a Rails or Laravel app.
- A schema change ships forward in a later migration or is left alone.
- Write a new migration to undo a mistake. Do not reverse an old one in place.

A file at `resources/migrations/20260115120000-create-books-table.php` runs once, in filename order. `wp zt make migration <name>` generates a starting point, timestamp prefix included.

A migration that needs something `dbDelta()` cannot express uses `$wpdb` directly. Examples are a data backfill, an index `dbDelta()` cannot parse and a one-off `UPDATE`. Reach `$wpdb` with `$this->with( DB::class )` like any other module, or through `$GLOBALS['wpdb']` as WordPress code does.

## Generated starting point

[`wp zt make migration <name>`](../../commands/make-migration.md) writes this file:

```php
<?php
/**
 * Example.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\Migrations\Migration;

return new class() extends Migration {

	// This file's name, description included, is the migration's identity. If you
	// rename it, your sites have never run the migration under the new name.
	// The next run runs it again. That is harmless for a dbDelta and not for a
	// backfill.
	//
	// `wp {plugin-slug} migrations run` refuses when it spots a rename. It spots
	// it only after the rename has already happened on some site.

	// Runs at most once per site, and is never called again.
	//
	// - The migration is recorded as run as soon as this method returns.
	// - If it throws, nothing is recorded and it runs again next time.
	// - Side effects before the throw are not rolled back.
	// - There is no down(). Write a new migration to undo a mistake.
	//
	// $this->db_delta( "CREATE TABLE {$this->get_table( 'books' )} (
	//     id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	//     title VARCHAR(255) NOT NULL,
	//     PRIMARY KEY  (id)
	// ) {$this->get_charset_collate()};" );
	//
	// $this->get_table( 'books' ) returns the plugin's table name,
	// {$wpdb->prefix}{plugin_slug}_books, with the slug made safe for SQL.
	// Always use it. A slug may contain a hyphen, and an unquoted SQL name may
	// not. MySQL refuses such a table, and db_delta() throws.
	//
	// db_delta() keeps its own format rules: two spaces before PRIMARY KEY, and
	// each KEY on its own line. It checks that a table it reported creating
	// exists. If not, it throws, so the migration is not recorded and runs again.
	//
	// For what db_delta() cannot express, use $wpdb directly. Examples are a
	// data backfill, an index it cannot parse, or a one-off UPDATE.
	public function up(): void {
	}
};
```

## You must implement

This one method is abstract: a subclass that does not declare it will not load.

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
