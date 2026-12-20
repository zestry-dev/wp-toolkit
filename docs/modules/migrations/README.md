<!--
    Generated from src/Modules/Migrations/Migrations.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Migrations

Discovers `resources/migrations/` &nbsp;·&nbsp; Each file returns [`Migration`](migration.md) &nbsp;·&nbsp; Dependencies [`path`](../path/), [`db`](../db/), [`options`](../options/), [`cli`](../cli/)

Discovers plugin database migrations and runs each one, at most once, in filename order.

> [!IMPORTANT]
> **Nothing in this module runs by itself.** Booting the module only registers the `wp {slug} migrations run` and `migrations list` commands. Call `run_pending()` from whatever fits your release process.

A migrations directory contains PHP files named `{timestamp}-{description}.php`, such as `20260115120000-create-books-table.php`. Each file returns a `Migration` instance. The module calls its `up()` once per site, in timestamp order.

Give every timestamp the same width, since names sort as plain strings. `wp zt make migration` writes `YYYYMMDDHHmmss` in UTC.

**Never rename a migration file after it has run.** The file name is the migration's identity, and a renamed file counts as one your site has never run.

[Adding it](#adding-it) &nbsp;·&nbsp; [Triggering a run](#triggering-a-run) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Writing a Migration](#writing-a-migration) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add migrations
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the hook key says when.** `Migrations` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'acme-plugin_loaded' => array(
        Migrations::class,
    ),
);
```

`acme-plugin_loaded` is your plugin's own action, fired on `plugins_loaded` once every module is built. It is `{slug}_loaded`, so a plugin slugged `acme-crm` spells it `acme-crm_loaded`. It is the earliest hook key that still has the whole plugin behind it.

## Triggering a run

Call `run_pending()` from wherever fits your release process, here on activation. Other triggers are `wp {slug} migrations run` as a deploy step, or a reviewed action on an admin screen.

[`wp zt make activation`](../../commands/make-activation.md) writes the class and declares it. Your entry file must call the plugin's `run()` as it loads: see [`ActivationHandler`](../activation-handler.md).

```php
class MyActivation extends ActivationHandler {
    public function activate( bool $network_wide ): void {
        $this->with( Migrations::class )->run_pending();
    }

    public function deactivate( bool $network_wide ): void {
    }
}
```

## Running migrations

A hook cannot close the gap between new code and its migration. WordPress swaps the code in first, so a request landing mid-migration runs new code against the old schema.

The best option is to run `wp {slug} migrations run` as a deploy step, with the site in maintenance mode. Running on activation, as above, is fine for a small plugin.

A PHP timeout can cut `run_pending()` off partway through a batch. Call `maybe_resume_interrupted_run()` from a periodic hook of your own, such as `admin_init` or a schedule, to resume it.

The module registers two commands:

- `wp {slug} migrations run` runs every pending migration. It takes `--force`.
- `wp {slug} migrations list` prints each identifier with the status `ran`, `pending` or `orphaned`. It takes `--format=<table|csv|json|yaml|count>`, default `table`.

## Renames and orphans

The module records the file name without `.php` in the database, so a later run skips it. A rename leaves an orphan: a recorded name with no file.

- `migrations list` shows the orphan as `orphaned`, next to the new file's `pending` row with the same timestamp prefix.
- `run_pending()` refuses the whole batch when it sees that pair.

If you renamed the file, rename it back. If you deleted it, there is nothing to do.

## Layers

Each layer keeps its migrations apart from every other layer's:

- its own `resources/migrations/` folder;
- its own record of what ran, so one identifier may exist in two layers;
- its own run order and its own baseline.

`run_pending()` runs the plugin's own layer first, then each layer in the order the layers apply. The timestamps order migrations inside one layer only. So a layer's migration that changes one of the plugin's tables runs after every pending migration of the plugin.

The record is kept under the layer's name. Renaming a layer runs all its migrations again, so keep a layer's name once it has shipped.

A layer added to a site that already has the plugin has no record yet. The next `run_pending()` runs its baseline there. Nothing calls it by itself, and a plugin update fires no activation hook, so run it from an `UpdateHandler`.

A layer cannot replace or remove another layer's migration:

- A `paths` entry inside the migrations folder throws when a migrations method runs. An add-on's entry has no effect outside plugin debug mode.
- A wider folder entry, such as `resources`, leaves migrations alone.

The methods that read one layer's migrations take its name, the plugin's own by default. `get_migration_layers()` lists the names.

## Squashing old migrations

[`wp zt migrations squash`](../../commands/migrations-squash.md) is a toolkit dev command, not shipped with your plugin. It merges old migrations into a [`Baseline`](baseline.md) from the schema they produced.

## Changing the defaults

`Migrations` takes no configuration. Reach it with `$this->with( Migrations::class )` from any module or discovered file, or with `$plugin->get( Migrations::class )` from your entry file.

## Writing a Migration

A file in `resources/migrations/` returns a [`Migration`](migration.md) instance, which [`wp zt make migration <name>`](../../commands/make-migration.md) generates.

You can also extend this specialised base in place of `Migration`:

- [`Baseline`](baseline.md) — a migration that creates your final schema in one step on a fresh install

## Constants

### `OPTIONS_GROUP_NAME`

```php
const OPTIONS_GROUP_NAME = '_migrations_';
```

The Options group the list of migrations that have run is stored under.

### `MIGRATIONS_ROOT`

```php
const MIGRATIONS_ROOT = 'resources/migrations';
```

The plugin-relative directory of migration files.

## Methods

### `get_ran_migrations( $layer )`

Return the identifiers recorded as run, in the order they ran.

```php
public function get_ran_migrations( string $layer = Layers::BASE ): array
```

|  | Details |
|---|---|
| **Parameters** | `$layer` — The layer's name, the plugin's own by default |
| **Return** | `array` |
| **Throws** | — |

An identifier is the filename without `.php`, such as `20260115120000-create-books-table`.

<br>

### `get_migration_layers()`

Return the name of every layer, in the order their migrations run.

```php
public function get_migration_layers(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

The plugin's own layer comes first. A layer with no migrations folder is listed too.

<br>

### `get_discovered_migrations( $layer )`

Return every migration identifier in one layer's migrations folder, in filename order.

```php
public function get_discovered_migrations( string $layer = Layers::BASE ): array
```

|  | Details |
|---|---|
| **Parameters** | `$layer` — The layer's name, the plugin's own by default |
| **Return** | `array` |
| **Throws** | `DiscoveryException` — When a layer lists a path inside the migrations folder |

The list includes migrations that have already run. It requires no migration file, so listing cannot run one.

<br>

### `get_pending_migrations( $layer )`

Return every discovered migration that has not run on this site.

```php
public function get_pending_migrations( string $layer = Layers::BASE ): array
```

|  | Details |
|---|---|
| **Parameters** | `$layer` — The layer's name, the plugin's own by default |
| **Return** | Pending identifiers, in run order |
| **Throws** | `DiscoveryException` — When a layer lists a path inside the migrations folder |

The result is what the next `run_pending()` would run, in run order. It is empty when the database is level with the code. The method compares filenames against the recorded list and requires no migration file.

An [`UpdateHandler`](../update-handler.md) compares plugin versions, which says whether the code changed and not whether the schema is behind. This method says whether the schema is behind. The two differ when a migration is added without a version bump.

<br>

### `get_orphaned_migrations( $layer )`

Return every identifier recorded as run for which no file exists.

```php
public function get_orphaned_migrations( string $layer = Layers::BASE ): array
```

|  | Details |
|---|---|
| **Parameters** | `$layer` — The layer's name, the plugin's own by default |
| **Return** | `array` |
| **Throws** | `DiscoveryException` — When a layer lists a path inside the migrations folder |

An orphan's file was renamed or deleted, and this method cannot tell which:

- A rename is dangerous, because the migration is about to run a second time under its new name.
- A deletion is usually deliberate.

The identifiers come in the order they ran.

<br>

### `get_baseline( $layer )`

Return the baseline on disk, if the plugin has one.

```php
public function get_baseline( string $layer = Layers::BASE ): ?string
```

|  | Details |
|---|---|
| **Parameters** | `$layer` — The layer's name, the plugin's own by default |
| **Return** | The baseline's identifier, or null when there is none |
| **Throws** | `DiscoveryException` — When a file returns the wrong value<br>`ManyBaselinesException` — When the layer has more than one baseline |

Unlike `get_discovered_migrations()`, this requires every migration file. A baseline is found by its class, not its name.

The method reads no database, so it works in a build with no MySQL.

<br>

### `get_migrations_after_baseline( $layer )`

Return every migration the baseline does not stand in for.

```php
public function get_migrations_after_baseline( string $layer = Layers::BASE ): array
```

|  | Details |
|---|---|
| **Parameters** | `$layer` — The layer's name, the plugin's own by default |
| **Return** | Identifiers the baseline does not cover, in run order |
| **Throws** | `DiscoveryException` — When a file returns the wrong value<br>`ManyBaselinesException` — When the layer has more than one baseline |

A fresh install runs these one by one after the baseline: everything on disk that `Baseline::subsumes()` does not name.

- An empty return means the squash is current.
- A long return means a new squash is worthwhile.
- With no baseline, the method returns every migration.

It reads no database, so a build can check it.

<br>

### `get_probable_renames( $layer )`

Return the pending migrations that look like a rename of one that has run.

```php
public function get_probable_renames( string $layer = Layers::BASE ): array
```

|  | Details |
|---|---|
| **Parameters** | `$layer` — The layer's name, the plugin's own by default |
| **Return** | Each pending identifier, mapped to the orphan it probably renames |
| **Throws** | `DiscoveryException` — When a layer lists a path inside the migrations folder |

A pending migration is a probable rename when an orphan has the same timestamp prefix and a different rest. `get_orphaned_migrations()` lists the orphans. A rename usually keeps the prefix and edits the description.

The match is a heuristic, because two migrations authored in the same second would match. So `run_pending()` refuses and does not repair, and `$force` goes ahead anyway. An identifier with no leading digits has no timestamp and never matches.

<br>

### `run_pending( $force )`

Run every pending migration of every layer, in filename order, once each.

```php
public function run_pending( bool $force = false ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$force` — Run even when a pending migration looks like a rename of one that already ran |
| **Return** | False when another run was in progress, so nothing ran here |
| **Throws** | `DiscoveryException` — When a file returns the wrong value<br>`RenamedMigrationException` — When a pending migration looks like a rename and $force is false<br>`RuntimeException` — When one migration ran past the threshold and another run took over |

Nothing calls this method automatically. Call it from an `ActivationHandler::activate()`, a reviewed admin action, a deploy script, `wp {slug} migrations run`, or a hook of your own.

> [!IMPORTANT]
> **A failing migration stops the batch, and its exception propagates.** Later migrations likely build on the failed one, so continuing would compound the damage silently.

Special cases:

- Each layer runs its own batch, the plugin's own layer first. A layer's baseline is judged by that layer's record alone.
- An add-on whose migration throws, or that has a probable rename, is left out with an admin notice. In plugin debug mode it throws. The next call to `run_pending()` tries it again, and `maybe_resume_interrupted_run()` does not.
- A probable rename (`get_probable_renames()`) in any layer stops the batch before anything runs. Running a renamed migration a second time is the damage itself. Pass `$force` to go ahead: the rename then runs as a new migration, and the old identifier stays recorded.
- A `Baseline` changes the run only on a site where nothing has ever run. The baseline runs first, and every migration it `Baseline::subsumes()` names is recorded without being executed. On a site with a history, the baseline is recorded without being executed, and everything else runs one by one.
- Two runs never overlap. A call made while another request is running migrations runs nothing and returns false.
- A run whose request was killed holds its place after its last migration finished. It holds it for five minutes, or what `set_stale_run_threshold()` set. The next call after that takes over.

<br>

### `maybe_resume_interrupted_run()`

Run `run_pending()` again if a previous run never reached its end.

```php
public function maybe_resume_interrupted_run(): void
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | — |
| **Throws** | `DiscoveryException` — When a file returns the wrong value |

`run_pending()` records a `running_since` timestamp before it starts and clears it when every pending migration has run. A migration that throws leaves it set, so a later call resumes the run. PHP killed mid-run, by `max_execution_time` or an out-of-memory kill, leaves it set too, because no `try`/`finally` catches those.

The module never calls this method, as it never calls `run_pending()`. For automatic recovery, call it from a periodic hook of your own, such as `admin_init` or a cron schedule. Without that, an interrupted run stays incomplete until your own trigger calls `run_pending()` again.

A `running_since` younger than `set_stale_run_threshold()` (five minutes by default) is left alone:

- A failing migration is retried every few minutes, not on every request.
- A run still going on another request is never resumed beside it.

<br>

### `set_stale_run_threshold( $seconds )`

Set the seconds one migration may take before its run is treated as abandoned.

```php
public function set_stale_run_threshold( int $seconds ): void
```

|  | Details |
|---|---|
| **Parameters** | `$seconds` — Seconds; five minutes unless you change it. Never below one |
| **Return** | — |
| **Throws** | — |

Call it from the module's configurator in `bootstrap.php`. Raise it above your longest migration: one still running when another run takes over runs twice at once.

```php
Migrations::class => static fn ( Migrations $m ) => $m->set_stale_run_threshold( 20 * MINUTE_IN_SECONDS ),
```

<br>

### `get_stale_run_threshold()`

Return the seconds one migration may take before its run is treated as abandoned.

```php
protected function get_stale_run_threshold(): int
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Seconds; five minutes unless `set_stale_run_threshold()` changed it |
| **Throws** | — |

The run's lock is renewed after each migration, so this bounds a single migration and not the batch. Past it, another `run_pending()` call takes over, and `maybe_resume_interrupted_run()` resumes a run that left its `running_since` behind.

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, applies only if `init` has not run yet |
| **Return** | — |
| **Throws** | — |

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

## See also

- [`Migration`](migration.md) — what a file in `resources/migrations/` returns
- [`path`](../path/) — copied in alongside this one
- [`db`](../db/) — copied in alongside this one
- [`options`](../options/) — copied in alongside this one
- [`cli`](../cli/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add migrations`](../../commands/add.md) — the command that copies it
