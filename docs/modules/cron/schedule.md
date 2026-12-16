<!--
    Generated from src/Modules/Cron/Schedule.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Schedule

[Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

Base class for file-based WP-Cron scheduled events.

A schedule file returns a subclass instance. The Cron module wires it, so `with()` reaches every module. The module schedules the recurrence with WordPress and binds `run()` to the hook that WP-Cron's pseudo-cron dispatches.

A file at `resources/schedules/cleanup-logs.php` registers under the hook `{plugin-slug}_cleanup-logs` (see `Cron::get_schedule_slug()`). `wp zt make schedule <name>` generates a starting point.

`recurrence()` returns one of:

- a WordPress built-in: `'hourly'`, `'twicedaily'`, `'daily'` or `'weekly'`;
- a key from `Cron::get_custom_interval_slug()`, for an interval you
registered with `Cron::add_custom_interval()`.

The Cron module checks that the key resolves before it schedules anything. A typo or a missing `add_custom_interval()` call throws. The check runs in wp-admin, during a cron run and under WP-CLI, and not on an ordinary front-end request.

## Generated starting point

[`wp zt make schedule <name>`](../../commands/make-schedule.md) writes this file:

```php
<?php
/**
 * example scheduled event.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\Cron\Schedule;

return new class() extends Schedule {

	// The hook is this file's name: {plugin-slug}_example.
	//
	// If you rename the file, the plugin schedules a new event. The old event
	// stays in WordPress's cron array and fires on time with nothing listening.

	// How often this event repeats: a WordPress interval ('hourly', 'twicedaily',
	// 'daily', 'weekly'), or a key from Cron::get_custom_interval_slug() for an
	// interval you registered with Cron::add_custom_interval().
	public function recurrence(): string {
		return 'daily';
	}

	// The timestamp of the first occurrence only. Every later occurrence falls at
	// initial_run_at() + N * recurrence().
	//
	// Anchor it to a time of day, such as the next 6am, when that matters.
	//
	// The plugin reads it only when it creates an occurrence: the first time, or
	// when recurrence() changes. Changing this method alone does not move an
	// event a site has already scheduled.
	public function initial_run_at(): int {
		return \time();
	}

	// False (default): a lock skips this occurrence while the previous one is
	// still running. WP-Cron does not stop the same hook firing twice at once.
	//
	// Return true only if run() is safe to run concurrently with itself.
	public function allow_concurrent_runs(): bool {
		return false;
	}

	// The work to run. The Cron module catches and logs an exception thrown here.
	// The exception does not stop other due schedules in the same request, and
	// does not affect this schedule's next occurrence.
	public function run(): void {
	}
};
```

## You must implement

These 2 methods are abstract: a subclass that does not declare all of them will not load.

### `recurrence()`

The recurrence this event repeats on.

```php
abstract public function recurrence(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

Return one of:

- a WordPress built-in: `'hourly'`, `'twicedaily'`, `'daily'` or `'weekly'`;
- a key from `Cron::get_custom_interval_slug()`, for an interval
registered with `Cron::add_custom_interval()`.

<br>

### `run()`

Run the scheduled work.

```php
abstract public function run(): void
```

Called when WP-Cron's pseudo-cron dispatches this event's hook. The Cron module catches and logs an exception thrown here. A failed occurrence does not stop other due hooks in the same request, and does not affect the next occurrence.

## Methods you can use

### `initial_run_at()`

The timestamp of this event's first occurrence.

```php
public function initial_run_at(): int
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Unix timestamp of the first occurrence |
| **Throws** | — |

The default is as soon as possible (`time()`). Override it to anchor a recurring event to a time of day, such as the next 6am. Every later occurrence falls at `initial_run_at() + N * recurrence_seconds`, so anchoring the first one anchors all of them.

> [!NOTE]
> **The Cron module reads this method only when it creates an occurrence.** That happens at first registration, and again when a changed `recurrence()` replaces the occurrence. A later release that changes only this method does not move an event a site already has.

<br>

### `allow_concurrent_runs()`

Whether more than one occurrence of this event may run concurrently.

```php
public function allow_concurrent_runs(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

The default is false. The Cron module wraps `run()` in a lock:

- An occurrence still running when the next one is due is skipped.
- The lock is released when `run()` returns.
- A lock left by a request that died expires after the recurrence's interval,
an hour at most. The next occurrence then starts beside the dead one.

WP-Cron has no concurrency protection of its own. A slow task or a burst of simultaneous pseudo-cron requests can dispatch the same hook twice. Return true only for work that is safe to run concurrently with itself.

<br>

### `get_hook()`

The hook this event is scheduled under.

```php
final public function get_hook(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

Your filename with the plugin slug prefixed, because every plugin on the site shares WP-Cron's event list. `resources/schedules/cleanup.php` runs as `{plugin-slug}_cleanup`. `wp cron event list` shows this name, and `wp_next_scheduled()` and `wp_clear_scheduled_hook()` take it.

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

<br>

### `is_enabled()`

*Inherited from [`WithEnablement`](../../kernel/with-enablement.md).*

Returns whether this file registers.

```php
public function is_enabled(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |
