<!--
    Generated from src/Kernel/Helpers/Arr.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Arr

[Reading a nested value](#reading-a-nested-value) &nbsp;·&nbsp; [Shaping a list](#shaping-a-list) &nbsp;·&nbsp; [Methods](#methods)

The array operations you would otherwise write out at every use.

The methods read a nested array without four `isset()` calls. They also keep only the keys you accept and pluck one field from a list of rows. The names come from Laravel's `Arr`.

All methods are static, so there is nothing to set up. Call `Arr::get()` directly.

## Reading a nested value

Each call is one line and replaces a chain of `isset()` calls. It returns the fallback, with no warning, when a step along the path is missing.

```php
use Acme\Plugin\Core\Kernel\Helpers\Arr;

$city = Arr::get( $order, 'billing.address.city', '' );
$rate = Arr::get( $settings, array( 'tax', 'rates', 0 ), 0.0 );

if ( Arr::has( $request, 'meta.consent' ) ) {
    // True even when the value is null. `get()` returns null for a null value and for a missing key.
}

Arr::set( $settings, 'mail.from.name', 'Acme' );
```

In `get()`, `has()`, `set()`, `forget()` and `pluck()`, a dot in a string path means one level down. To reach a key that contains a dot, pass the path as an array: `get( $data, array( 'acme.version' ) )`.

## Shaping a list

```php
$emails = Arr::pluck( $orders, 'billing.email' );
$by_id  = Arr::pluck( $orders, 'total', 'id' );      // keyed

$safe   = Arr::only( $_POST, array( 'name', 'email' ) );
$rest   = Arr::except( $attributes, array( 'className' ) );

// A value that may arrive as one thing or several, which WordPress does often.
foreach ( Arr::wrap( $post_types ) as $post_type ) { ... }
```

## Methods

### `get( $data, $path, $fallback )`

Returns a value from a nested array, found by path.

```php
public static function get( array $data, string|array $path, mixed $fallback = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$data` — The array to read from<br>`$path` — A dotted path, or its segments<br>`$fallback` — Returned when the path does not resolve |
| **Return** | The value found, or `$fallback` |
| **Throws** | — |

A missing step returns `$fallback`. A dot in a string path means one level down. The class description covers a key that has a dot in its name.

<br>

### `has( $data, $path )`

Returns whether a path resolves, whatever value is at the end of it.

```php
public static function has( array $data, string|array $path ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$data` — The array to look in<br>`$path` — A dotted path, or its segments |
| **Return** | `bool` |
| **Throws** | — |

`null !== get( ... )` gives a different answer for a key that is present and holds `null`: true here, false there. Use `has()` to tell a missing field from an empty one.

<br>

### `set( $data, $path, $value )`

Writes a value into a nested array by path and creates what is missing.

```php
public static function set( array &$data, string|array $path, mixed $value ): void
```

|  | Details |
|---|---|
| **Parameters** | `$data` — The array to write into, by reference<br>`$path` — A dotted path, or its segments<br>`$value` — What to store at the end of it |
| **Return** | — |
| **Throws** | — |

The method takes the array by reference and returns nothing.

- It creates a step that does not exist.
- It replaces a step that is not an array. `set( $a, 'x.y', 1 )` on `array( 'x' => 'text' )` turns `x` into an array.

<br>

### `forget( $data, $path )`

Removes a value from a nested array by path.

```php
public static function forget( array &$data, string|array $path ): void
```

|  | Details |
|---|---|
| **Parameters** | `$data` — The array to remove from, by reference<br>`$path` — A dotted path, or its segments |
| **Return** | — |
| **Throws** | — |

A path that does not resolve is not an error, and the array stays as it is.

<br>

### `only( $data, $keys )`

Returns the array with only the named keys.

```php
public static function only( array $data, array $keys ): array
```

|  | Details |
|---|---|
| **Parameters** | `$data` — The array to filter<br>`$keys` — The keys to keep |
| **Return** | `array` |
| **Throws** | — |

Use it to keep only the fields you expect from `$_POST`.

<br>

### `except( $data, $keys )`

Returns the array without the named keys.

```php
public static function except( array $data, array $keys ): array
```

|  | Details |
|---|---|
| **Parameters** | `$data` — The array to filter<br>`$keys` — The keys to remove |
| **Return** | `array` |
| **Throws** | — |

<br>

### `pluck( $rows, $value, $key )`

Returns one value from every row.

```php
public static function pluck( array $rows, string|array $value, string|array|null $key = null ): array
```

|  | Details |
|---|---|
| **Parameters** | `$rows` — The rows to read<br>`$value` — Path to the value wanted<br>`$key` — Path to key the result by, if any |
| **Return** | `array` |
| **Throws** | — |

Both arguments take a dotted path, so a nested value needs no loop. Pass `$key` to key the result by another value of the row.

```php
Arr::pluck( $orders, 'billing.email' );
Arr::pluck( $orders, 'total', 'id' );
```

<br>

### `first( $data, $matches, $fallback )`

Returns the first value that passes the test, or `$fallback` when none does.

```php
public static function first( array $data, ?callable $matches = null, mixed $fallback = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$data` — The array to search<br>`$matches` — The test, or null for the first of anything<br>`$fallback` — Returned when nothing matches |
| **Return** | `mixed` |
| **Throws** | — |

Without a callback, it returns the first value. `$data[0]` fails when the keys are names.

<br>

### `last( $data, $matches, $fallback )`

Returns the last value, or the last one that passes a test.

```php
public static function last( array $data, ?callable $matches = null, mixed $fallback = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$data` — The array to read<br>`$matches` — Optional test; the last value passing it wins<br>`$fallback` — Returned when nothing matches |
| **Return** | `mixed` |
| **Throws** | — |

It mirrors `first()`.

<br>

### `is_assoc( $data )`

Returns whether the array is keyed by name and not numbered.

```php
public static function is_assoc( array $data ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$data` — The array to test |
| **Return** | `bool` |
| **Throws** | — |

It tells you how to walk an array: you loop a numbered list and read a keyed array by name.

It is true unless the keys are `0, 1, 2…` in that order. An array with gaps counts as keyed, and so does `array( '1' => 'a', '7' => 'b' )`. An empty array is a list, so it is not associative.

<br>

### `replace_recursive( $data, $replacements )`

Replaces values in a nested array and descends only into keyed maps.

```php
public static function replace_recursive( array $data, array $replacements ): array
```

|  | Details |
|---|---|
| **Parameters** | `$data` — The array to replace into<br>`$replacements` — The values to put on top |
| **Return** | `array` |
| **Throws** | — |

Use it to merge configuration. Pass only the values you want to change, and everything beside them stays as it was.

```php
$settings = Arr::replace_recursive(
    array(
        'mail'  => array( 'from' => array( 'name' => 'Acme', 'email' => 'no-reply@acme.test' ) ),
        'roles' => array( 'editor', 'author' ),
    ),
    array(
        'mail'  => array( 'from' => array( 'name' => 'Acme Support' ) ),
        'roles' => array( 'editor' ),
    )
);

// The `email` beside the renamed `name` survives, and `roles` is exactly
// array( 'editor' ).
```

A "keyed map" is anything `is_assoc()` accepts. How the method treats a value depends on its shape:

- A map over a map merges key by key.
- A list replaces the whole list. PHP's `array_replace_recursive()` would replace by position, so `array( 'editor' )` over `array( 'editor', 'author' )` would still hold `author`. Here `author` is gone.
- An empty array empties that key.

Both sides must be maps for the method to descend. An `array_filter()` result has gaps in its keys, and it still replaces a list whole.

<br>

### `wrap( $value )`

Wraps a value in an array unless it already is one.

```php
public static function wrap( mixed $value ): array
```

|  | Details |
|---|---|
| **Parameters** | `$value` — Anything |
| **Return** | `array` |
| **Throws** | — |

`null` becomes an empty array, not an array holding `null`.

<br>

### `flatten( $data, $depth )`

Flattens nested arrays into one level.

```php
public static function flatten( array $data, int $depth = PHP_INT_MAX ): array
```

|  | Details |
|---|---|
| **Parameters** | `$data` — The array to flatten<br>`$depth` — How many levels to descend; default all of them |
| **Return** | `array` |
| **Throws** | — |

`flatten( array( 1, array( 2, array( 3 ) ) ) )` returns `array( 1, 2, 3 )`. Pass `$depth` to flatten fewer levels.
