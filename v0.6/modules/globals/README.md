---
url: https://zestry-dev.github.io/wp-toolkit/v0.6/modules/globals/README.md
---
# Globals

An in-memory registry for values shared during one request.

Unlike WordPress options, this module never writes to the database. One module can store a value, and another can read it later in the same request. Use it when two classes that don't know each other need the same object for one request.

[Adding it](#adding-it)  ·  [Sharing a value across one request](#sharing-a-value-across-one-request)  ·  [Changing the defaults](#changing-the-defaults)  ·  [Methods](#methods)  ·  [See also](#see-also)

## Adding it

```bash
wp zt add globals
```

> \[!IMPORTANT]
> **A module is built because `bootstrap.php` lists it.** `Globals` is not `Bootable`, so it runs only when your code calls it and goes at the top level. `wp zt add` writes that for you. Left out, the first `with( Globals::class )` throws rather than building it, which [`wp zt doctor`](../../commands/doctor.md) catches before a request does.

```php
// bootstrap.php
return array(
    Globals::class,
);
```

## Sharing a value across one request

`has()` tells a stored `null` from an absent key. `get()` returns `null` for both.

```php
$globals = $this->with( Globals::class );

$globals->set( 'current_job', $job );

// Elsewhere in the same request:
if ( $globals->has( 'current_job' ) ) {
    $job = $globals->get( 'current_job' );
}

// get() takes a fallback for a key that was never set:
$mode = $globals->get( 'render_mode', 'default' );
```

## Changing the defaults

`Globals` takes no configuration. The entry above is all it needs — reach it with `$this->with( Globals::class )` from any module or discovered file, or `$plugin->get( Globals::class )` from your entry file.

## Methods

### `set( $key, $value )`

Store a value under a key.

```php
public function set( string $key, $value ): void
```

|  | Details |
|---|---|
| **Parameters** | `$key` — The registry key`$value` — The value to store |
| **Return** | — |
| **Throws** | — |

### `get( $key, $fallback )`

Read a stored value.

```php
public function get( string $key, $fallback = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$key` — The registry key`$fallback` — Returned when the key does not exist |
| **Return** | The stored value, or `$fallback` |
| **Throws** | — |

A value stored as null is returned as null. It is not confused with a key that was never set. The method checks existence with has() and not with a null comparison.

### `has( $key )`

Whether a value is stored under a key.

```php
public function has( string $key ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$key` — The registry key |
| **Return** | True if the key exists, false otherwise |
| **Throws** | — |

### `delete( $key )`

Remove a value.

```php
public function delete( string $key ): void
```

|  | Details |
|---|---|
| **Parameters** | `$key` — The key to remove |
| **Return** | — |
| **Throws** | — |

Removing something that was never there is not an error.

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run`$priority` — WordPress hook priority, applies only if `init` has not run yet |
| **Return** | — |
| **Throws** | — |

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

* [`Module`](../module.md) — what every module inherits
* [`wp zt add globals`](../../commands/add.md) — the command that copies it
