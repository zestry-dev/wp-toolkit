---
url: https://zestry-dev.github.io/wp-toolkit/v0.2/modules/globals/README.md
---
# Globals

Provides an in-memory registry for values shared during one request.

Unlike Options, values are never written to the database. This is useful for request-scoped coordination: one module stores something another needs later in the same request, without a global or a database round trip.

[Adding it](#adding-it)  ·  [Sharing a value across one request](#sharing-a-value-across-one-request)  ·  [Changing the defaults](#changing-the-defaults)  ·  [Methods](#methods)  ·  [See also](#see-also)

## Adding it

```bash
wp zt add globals
```

> \[!IMPORTANT]
> **A module is built because `bootstrap.php` lists it.** `Globals` does nothing until something asks, so it goes at the top level — which `wp zt add` writes for you. Left out, the first `with( Globals::class )` throws rather than building it, which [`wp zt doctor`](../../commands/doctor.md) catches before a request does.

```php
// bootstrap.php
return array(
    Globals::class,
);
```

## Sharing a value across one request

`has()` is the way to tell a stored `null` from an absent key — `get()` returns `null` for both.

```php
$globals = $plugin->get( Globals::class );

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

Set a global value.

```php
public function set( string $key, $value ): void
```

|  | Details |
|---|---|
| **Parameters** | `$key` — The registry key`$value` — The value to store |
| **Return** | — |
| **Throws** | — |

Setters here do not chain. Only `Plugin`'s builder methods are fluent.

### `get( $key, $fallback )`

Get a global value.

```php
public function get( string $key, $fallback = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$key` — The registry key`$fallback` — The default value if key does not exist |
| **Return** | The stored value or default |
| **Throws** | — |

Existence is checked with has() rather than a null comparison, so a value that was explicitly stored as null is returned as null and is not confused with a key that was never set.

### `has( $key )`

Check if a global value exists.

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

Run a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run`$priority` — WordPress hook priority, honoured only while `init` is still ahead |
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
