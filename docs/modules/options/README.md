<!--
    Generated from src/Modules/Options.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Options

Persists plugin configuration in the WordPress options table.

The whole plugin shares one `wp_options` row, so a setting costs no extra row and no extra query. The row is read when you first touch the group. A request that never asks for a setting never queries for one.

On multisite each site has its own row. A change made while switched to another site stays unsaved until you switch back to that site and call `save()`.

**Nothing is written until you call `save()`.** `set()` and `delete()` change the copy in memory. `save()` is the only method that reaches the database.

Call it once, when the work is finished and correct. Good points are after a form has validated and at the end of a migration step. A request that dies halfway then leaves the stored settings as they were.

A key is a dotted path, so a group holds structure rather than a flat list: `set( 'mail.from.name', 'Acme' )` writes `['mail']['from']['name']`. A dot always means one level down in `set()`, `get()`, `has()` and `delete()`. A top-level key with a dot in its name cannot be reached through a group.

[Adding it](#adding-it) &nbsp;·&nbsp; [Reading and writing settings](#reading-and-writing-settings) &nbsp;·&nbsp; [Isolating settings in a group](#isolating-settings-in-a-group) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add options
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it.** `Options` is not `Bootable`, so it runs only when your code calls it and goes at the top level. `wp zt add` writes that for you. Left out, the first `with( Options::class )` throws rather than building it, which [`wp zt doctor`](../../commands/doctor.md) catches before a request does.

```php
// bootstrap.php
return array(
    Options::class,
);
```

## Reading and writing settings

`save()` writes; without it nothing leaves memory.

```php
$options = $plugin->get( Options::class );

$options->set( 'api_key', $key );
$options->set( 'mail.from.name', 'Acme' );
$options->save();

$key     = $options->get( 'api_key' );
$name    = $options->get( 'mail.from.name' );
$timeout = $options->get( 'timeout', 15 );  // with fallback

if ( $options->has( 'api_key' ) ) { ... }
```

## Isolating settings in a group

`group( 'api' )` returns a separate instance backed by its own option row, for settings worth isolating from the plugin's main blob. Each group is saved on its own.

```php
$api = $options->group( 'api' );
$api->set( 'endpoint', 'https://example.test' );
$api->save();
```

## Changing the defaults

**The plugin's own settings autoload; a group does not.**

A plugin reads the default row on ordinary requests. It loads with WordPress's other autoloaded options and costs no query. A group exists because fewer requests read it, so it is not autoloaded and is read on demand.

Name a group that *is* read on most requests through `add_autoloaded_groups()`. `save()` reads that list when it writes. A module and your own `bootstrap.php` entry can each add groups without knowing about the other.

```php
// bootstrap.php
return array(
    Options::class => static function ( Options $options ): void {
        $options->add_autoloaded_groups( array( 'my_frequently_read_group' ) );
    },
);
```

Both answers are written as WordPress's `auto-on` or `auto-off`, not `on` or `off`:

- The module chooses on your behalf, from where the settings live. You did
not state a decision about this row.
- Core may reconsider the `auto-` values under its own autoloaded-size
limits.

## Constants

### `DEFAULT_GROUP_NAME`

```php
const DEFAULT_GROUP_NAME = '_options_';
```

Group name the default (ungrouped) instance uses.

## Methods

### `set( $key, $value )`

Set a configuration value.

```php
public function set( string $key, $value ): void
```

|  | Details |
|---|---|
| **Parameters** | `$key` — The configuration key, or a dotted path<br>`$value` — The value to store |
| **Return** | — |
| **Throws** | — |

Changes the copy in memory and marks the group dirty. Nothing reaches the database until `save()`.

`$key` is a dotted path: `set( 'mail.from.name', 'Acme' )` writes `['mail']['from']['name']`.

<br>

### `get( $key, $fallback )`

Get a configuration value.

```php
public function get( string $key, $fallback = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$key` — The configuration key, or a dotted path<br>`$fallback` — Returned when the path does not resolve |
| **Return** | The stored value, or `$fallback` |
| **Throws** | — |

Reads the group's row on the first call and keeps it for the rest of the request.

<br>

### `has( $key )`

Check whether a key is present.

```php
public function has( string $key ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$key` — The configuration key, or a dotted path |
| **Return** | True when the path resolves, whatever the value is |
| **Throws** | — |

Unlike `null !== get( ... )`, it returns true for a key stored as `null`. A setting deliberately set to nothing is then not taken for one that was never set.

<br>

### `delete( $key )`

Remove a key.

```php
public function delete( string $key ): void
```

|  | Details |
|---|---|
| **Parameters** | `$key` — The configuration key, or a dotted path |
| **Return** | — |
| **Throws** | — |

Deleting a key that is not there is not an error, and queues no write. Like `set()`, it reaches the database only through `save()`.

A key literally named `a.b`, written outside Options, cannot be deleted here, because a dotted path is always split.

<br>

### `reload()`

Read this group's row again from the database.

```php
public function reload(): void
```

Everything else reads the row once per request, so a change another request saved meanwhile is not seen. Call this where that matters: after taking a lock with `$plugin->with_lock()`, before reading what the previous holder wrote. Changes not yet saved are dropped.

<br>

### `set_group_name( $group_name )`

Set the group namespace before the group is first read.

```php
public function set_group_name( string $group_name ): void
```

|  | Details |
|---|---|
| **Parameters** | `$group_name` — The namespace identifier |
| **Return** | — |
| **Throws** | — |

`group()` calls it before anything reads a value. A call after the first read does not re-read. The values in memory still belong to the previous name, and `save()` would write them under the new name.

<br>

### `add_autoloaded_groups( $group_names )`

Declare group names that autoload, for the whole plugin.

```php
public function add_autoloaded_groups( array $group_names ): void
```

|  | Details |
|---|---|
| **Parameters** | `$group_names` — Group names that should autoload |
| **Return** | — |
| **Throws** | — |

It declares groups only. The default (ungrouped) row always autoloads, because a plugin reads it on ordinary requests. A `group()` is the exception, so it does not autoload unless it is named here.

Each call adds to the registry and does not replace it, so several callers can declare groups independently. Register a name before the save it should apply to. The order relative to `group()` does not matter.

## Whether a group is worth autoloading

Autoloading costs memory on *every* request and saves a query on the requests that read the group. The question is what share of requests read it:

- **Read on most requests** (a setting the front end reads on every page):
autoload it.
- **Read on a few** (a setting only a form submission or an admin screen
reads): do not autoload it. A query on the rare request is cheaper.
- **Large either way**: do not autoload it. WordPress unserializes the
autoloaded bundle whole, so a big group slows every request.

When unsure, leave a group out: not autoloading costs one query, when the group is first read.

<br>

### `group( $group_name )`

Return a separate Options instance for one options group.

```php
public function group( string $group_name ): self
```

|  | Details |
|---|---|
| **Parameters** | `$group_name` — The namespace identifier |
| **Return** | A separate Options instance backed by the group's own option row |
| **Throws** | — |

Each group keeps its own configuration, in its own option row.

<br>

### `save()`

Write this group's pending changes to the database.

```php
public function save(): void
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | — |
| **Throws** | `RuntimeException` — When the write fails for a value that is actually changing |

This is the only method that writes to the database.

Each group saves on its own. Saving the default instance does not save a `group()` reached from it.

On multisite it writes the row of the site that is current. A change made while switched to another site stays in memory until you switch back to that site and save.

Only this request's own changes are written:

- The row is read again from the database.
- Each `set()` and `delete()` of this request is applied to it, in order.
- A key another request saved meanwhile is kept.
- If two requests change the same key, the last save wins.

Two saves in the same instant can still race. Put a value that must never be lost under `$plugin->with_lock()`.

It does nothing when nothing changed, so you can call it on every path out of a handler.

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, honoured only while `init` is still ahead |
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

- [`Module`](../module.md) — what every module inherits
- [`wp zt add options`](../../commands/add.md) — the command that copies it
