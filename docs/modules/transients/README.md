<!--
    Generated from src/Modules/Transients.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Transients

Reads and writes transients, under keys namespaced to your plugin.

WordPress decides where a transient is stored. An external object cache holds it when the site has one, and the options table when it does not. You get the same API either way.

Pass keys unprefixed. Every plugin's transients share one namespace, so `Transients` stores `'rates'` as `{plugin-slug}_rates`, which cannot collide with another plugin's `rates`.

Values come back exactly as you stored them, `false` and `null` included. You can store "we asked and there was nothing", and `has()` tells that apart from never having asked.

> [!CAUTION]
> **Treat every transient value as optional.** An object cache can evict a transient before its expiry, and a deploy can clear the cache. Store anything you cannot recompute in [`Options`](../options/README.md).

A value that only has to survive the current request is cheaper in [`Globals`](../globals/README.md).

[Adding it](#adding-it) &nbsp;·&nbsp; [Storing something expensive to work out](#storing-something-expensive-to-work-out) &nbsp;·&nbsp; [Reading and writing directly](#reading-and-writing-directly) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add transients
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it.** `Transients` is not `Bootable`, so it runs only when your code calls it and goes at the top level. `wp zt add` writes that for you. Left out, the first `with( Transients::class )` throws rather than building it, which [`wp zt doctor`](../../commands/doctor.md) catches before a request does.

```php
// bootstrap.php
return array(
    Transients::class,
);
```

## Storing something expensive to work out

`remember()` returns the stored value on a hit. On a miss it runs the callback, stores the result and returns it.

```php
public function get_summary(): array {
    return $this->with( Transients::class )->remember(
        'summary',
        fn () => $this->build_summary(),
        HOUR_IN_SECONDS
    );
}
```

## Reading and writing directly

```php
$this->with( Transients::class )->set( 'rates', $rates, 15 * MINUTE_IN_SECONDS );

$rates = $this->with( Transients::class )->get( 'rates', array() );

$this->with( Transients::class )->delete( 'rates' );
```

## Changing the defaults

`Transients` takes no configuration. The entry above is all it needs — reach it with `$this->with( Transients::class )` from any module or discovered file, or `$plugin->get( Transients::class )` from your entry file.

## Constants

### `MAX_KEY_LENGTH`

```php
const MAX_KEY_LENGTH = 172;
```

The longest a key may be once prefixed. Keep keys short.

## Methods

### `get( $key, $fallback )`

Read a stored value.

```php
public function get( string $key, mixed $fallback = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$key` — Your own key, unprefixed<br>`$fallback` — Returned when nothing is stored. Defaults to null |
| **Return** | The stored value, or `$fallback` |
| **Throws** | `InvalidArgumentException` — When the key is empty or too long |

<br>

### `set( $key, $value, $ttl )`

Store a value.

```php
public function set( string $key, mixed $value, int $ttl ): void
```

|  | Details |
|---|---|
| **Parameters** | `$key` — Your own key, unprefixed<br>`$value` — Anything serializable<br>`$ttl` — Seconds to keep it. 0 means no expiry. WordPress then autoloads it on every request, so use it only for small values with a fixed key |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When the key is empty or too long |

Any serializable value, `false` and `null` included.

<br>

### `has( $key )`

Whether a value is stored under this key.

```php
public function has( string $key ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$key` — Your own key, unprefixed |
| **Return** | True when something is stored, whatever its value |
| **Throws** | `InvalidArgumentException` — When the key is empty or too long |

Unlike `null !== get()`, it tells a stored `null` from a missing key.

<br>

### `delete( $key )`

Delete a stored value.

```php
public function delete( string $key ): void
```

|  | Details |
|---|---|
| **Parameters** | `$key` — Your own key, unprefixed |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When the key is empty or too long |

Deleting a key that was never stored is not an error.

There is no "delete all": keep your own list of keys, or use a short `$ttl`.

<br>

### `remember( $key, $callback, $ttl )`

Read a value, or work it out, store it and return it.

```php
public function remember( string $key, callable $callback, int $ttl ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$key` — Your own key, unprefixed<br>`$callback` — Works the value out. Called with no arguments<br>`$ttl` — Seconds to keep it. 0 means no expiry and autoloading, as for `set()` |
| **Return** | The stored value, or what the callback returned |
| **Throws** | `InvalidArgumentException` — When the key is empty or too long |

The callback runs only on a miss. Whatever it returns is stored, `null` and `false` included, so "there was nothing" is remembered too.

To skip storing on failure, throw from the callback. The exception reaches your caller and nothing is stored. A returned `WP_Error` is a value like any other and is kept for the whole `$ttl`.

<br>

### `is_stored( $stored )`

Whether what came back from WordPress is one of ours.

```php
protected function is_stored( mixed $stored ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$stored` — Whatever `get_transient()` returned |
| **Return** | True when it is a stored value rather than a miss |
| **Throws** | — |

<br>

### `get_prefixed_key( $key )`

Your key with the plugin's prefix, checked for length.

```php
protected function get_prefixed_key( string $key ): string
```

|  | Details |
|---|---|
| **Parameters** | `$key` — Your own key, unprefixed |
| **Return** | The prefixed key WordPress will store under |
| **Throws** | `InvalidArgumentException` — When the key is empty or too long |

It throws for a key that is too long, because the database truncates an over-long transient key. Two different keys could then become one and return each other's values.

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

- [`Module`](../module.md) — what every module inherits
- [`wp zt add transients`](../../commands/add.md) — the command that copies it
