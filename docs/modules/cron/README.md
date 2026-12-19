<!--
    Generated from src/Modules/Cron/Cron.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Cron

Discovers `resources/schedules/` &nbsp;·&nbsp; Each file returns [`Schedule`](schedule.md) &nbsp;·&nbsp; Dependencies [`path`](../path/)

Discovers plugin WP-Cron schedules and keeps them registered.

A schedules directory contains PHP files, one per recurring event. Each file returns a `Schedule` instance. A file named `cleanup-logs.php` registers under the hook `{plugin-slug}_cleanup-logs`, for example `acme-plugin_cleanup-logs` (`get_schedule_slug()`).

WP-Cron runs each event in a new request. So the module binds that hook to the schedule's `run()` on every request.

The module also schedules each event itself, in wp-admin, during a cron run and under WP-CLI. It does nothing when the event is already scheduled, so it never stacks duplicates. The `{slug}_cron_check_schedules` filter changes which requests check, as in `acme-plugin_cron_check_schedules`.

> [!IMPORTANT]
> **WP-Cron has no background process, so an event can fire late or never.** An event fires only when a page load notices it is due. For time-sensitive work, set `define( 'DISABLE_WP_CRON', true );` in `wp-config.php` and run `wp cron event run --due-now` from a real crontab.

`wp cron event list` shows what this module scheduled, under the hook names `get_schedule_slug()` returns. This module adds no commands of its own.

Changing `recurrence()` re-schedules the event.

[Adding it](#adding-it) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Writing a Schedule](#writing-a-schedule) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add cron
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the hook key says when.** `Cron` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'init' => array(
        Cron::class,
    ),
);
```

## Changing the defaults

Declare a custom interval schedules can then ask for by name. Give the entry a function: it receives the module before anything is registered.

```php
// bootstrap.php
return array(
    'init' => array(
        Cron::class => static function ( Cron $cron ): void {
            $cron->add_custom_interval( 'every_15_minutes', 15 * MINUTE_IN_SECONDS, 'Every 15 Minutes' );
        },
    ),
);
```

## Writing a Schedule

A file in `resources/schedules/` returns a [`Schedule`](schedule.md) instance, which [`wp zt make schedule <name>`](../../commands/make-schedule.md) generates.

## Constants

### `SCHEDULES_ROOT`

```php
const SCHEDULES_ROOT = 'resources/schedules';
```

The plugin-relative directory of schedule files.

## Methods

### `add_custom_interval( $name, $seconds, $display )`

Register a custom WP-Cron interval.

```php
public function add_custom_interval( string $name, int $seconds, string $display ): void
```

|  | Details |
|---|---|
| **Parameters** | `$name` — Local interval name, e.g. 'every_15_minutes'<br>`$seconds` — Seconds between occurrences<br>`$display` — Human-readable label shown in wp-admin |
| **Return** | — |
| **Throws** | — |

WordPress has the intervals `'hourly'`, `'twicedaily'`, `'daily'` and `'weekly'`, and no `'monthly'`. A schedule's `recurrence()` is accepted only if it is one of those four or a name added with this method. An interval added to the `cron_schedules` filter by hand is refused.

Call this from the module's configurator in `bootstrap.php`:

- The module checks schedules as it boots. A schedule that names an unregistered interval throws.
- Nothing catches that throw, so it breaks every admin, cron and `wp` request until the interval is registered.
- Refer to the interval from `recurrence()` with `get_custom_interval_slug()`, so the name cannot drift from what was registered.

<br>

### `get_custom_interval_slug( $name )`

Build the globally namespaced custom interval slug.

```php
public function get_custom_interval_slug( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local interval name |
| **Return** | The namespaced interval slug |
| **Throws** | — |

<br>

### `get_schedule_slug( $name )`

Build the globally namespaced WordPress cron hook.

```php
public function get_schedule_slug( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local schedule name |
| **Return** | The namespaced hook name |
| **Throws** | — |

<br>

### `schedule( $name )`

Schedule a discovered event with WP-Cron if it is not already scheduled.

```php
public function schedule( string $name ): void
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local schedule name (its filename without `.php`) |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When no schedule file matches $name, or its recurrence is not registered<br>`DiscoveryException` — When the file returns something other than a Schedule instance |

The method:

- loads the schedule as discovery does;
- applies the same already-scheduled and recurrence-drift check as `register_schedules()`;
- skips a schedule switched off by its `is_enabled()`, as discovery does, because nothing would listen when its event fired.

It re-arms a cleared schedule without waiting for the next discovery pass.

<br>

### `run_now( $name )`

Run a schedule's work now, without WP-Cron.

```php
public function run_now( string $name ): void
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local schedule name (its filename without `.php`) |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When no schedule file matches $name<br>`DiscoveryException` — When the file returns something other than a Schedule instance |

The method loads and wires the schedule as discovery does and calls its `run()` in the current request. The concurrency lock and error handling of a real cron dispatch still apply. A schedule switched off by its `is_enabled()` does not run.

<br>

### `unschedule_all()`

Clear every discovered schedule's WP-Cron events.

```php
public function unschedule_all(): void
```

Cron does not implement `ActivationHandler`, so nothing clears events automatically. Call this from `deactivate()` in your own [`ActivationHandler`](../activation-handler.md) subclass.

The method clears:

- the event of every schedule file, switched off or not, because a switched-off schedule keeps the event it had;
- every event this module scheduled whose file is gone.

<br>

### `get_orphaned_events()`

Return every event this plugin scheduled that no schedule file registers.

```php
public function get_orphaned_events(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Hook name => the timestamp it next fires, earliest first |
| **Throws** | `DiscoveryException` — When a file returns something other than a Schedule instance |

A schedule's hook comes from its filename. Renaming `resources/schedules/sync.php` schedules a new event `{slug}_sync` and abandons the old one. Booting and `unschedule_all()` both skip the old event, and WordPress keeps firing it with nothing listening.

This method reports. `unschedule_orphaned()` clears.

What counts as an orphan:

- Only events this module scheduled, because it records each one.
- Never another plugin's event, even when its hook starts with this plugin's slug. A plugin slugged `acme-reports` builds `acme-reports_sync`, which starts with `acme`.
- An event scheduled before the module kept that record is recorded the next time its file is checked.
- An event whose file was already gone by then is not recorded. Delete it once with `wp cron event delete`.
- A hook due several times is reported once, at its first occurrence.

<br>

### `unschedule_orphaned()`

Clear every event `get_orphaned_events()` reports, and return the hooks.

```php
public function unschedule_orphaned(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The hooks cleared, in the order they would next have fired |
| **Throws** | `DiscoveryException` — When a file returns something other than a Schedule instance |

The module never calls this method, because an event whose file is gone may return in a later release. Call it once you have looked at the list, for example from a deploy step or a reviewed admin action.

<br>

### `get_slug_of( $schedule )`

This schedule's hook name, from the file it was discovered in.

```php
public function get_slug_of( Schedule $schedule ): string
```

|  | Details |
|---|---|
| **Parameters** | `$schedule` — The instance to look up |
| **Return** | The `{plugin-slug}_{name}` hook it is scheduled under |
| **Throws** | `InvalidArgumentException` — When the instance was not discovered by this module |

<br>

### `get_discovered_schedules()`

Every schedule file, wired, keyed by its local name.

```php
public function get_discovered_schedules(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Wired instances keyed by local schedule name |
| **Throws** | `DiscoveryException` — When a file returns the wrong value |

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

- [`Schedule`](schedule.md) — what a file in `resources/schedules/` returns
- [`path`](../path/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add cron`](../../commands/add.md) — the command that copies it
