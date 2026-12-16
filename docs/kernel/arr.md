<!--
    Generated from src/Kernel/Helpers/Arr.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Arr

[Reading a nested value](#reading-a-nested-value) &nbsp;·&nbsp; [Shaping a list](#shaping-a-list) &nbsp;·&nbsp; [Methods](#methods)

The array operations you would otherwise write out at every use.

The methods read a nested array without four `isset()` calls. They also keep only the keys you accept and pluck one field from a list of rows. The names and the behavior follow Laravel's `Arr`.

The class is static, not a `Module`. Every method is a pure function of its arguments, so there is nothing to configure or inject.

## Reading a nested value

Each call is one line and replaces a chain of `isset()` calls. It returns the fallback, with no warning, when a step along the path is missing.

```php
use Acme\Plugin\Core\Kernel\Helpers\Arr;

$city = Arr::get( $order, 'billing.address.city', '' );
$rate = Arr::get( $settings, array( 'tax', 'rates', 0 ), 0.0 );

if ( Arr::has( $request, 'meta.consent' ) ) {
    // Present, even when its value is null -- which `get() !== null` cannot tell you.
}

Arr::set( $settings, 'mail.from.name', 'Acme' );
```

A dot in a string path always means one level down, in `get()`, `has()`, `set()` and `forget()` alike. A key that itself contains a dot is reached by passing the path as an array: `get( $data, array( 'acme.version' ) )`.

## Shaping a list

```php
$emails = Arr::pluck( $orders, 'billing.email' );
$by_id  = Arr::pluck( $orders, 'total', 'id' );      // keyed

$safe   = Arr::only( $_POST, array( 'name', 'email' ) );
$rest   = Arr::except( $attributes, array( 'className' ) );

// A value that may arrive as one thing or several, which WordPress does often.
foreach ( Arr::wrap( $post_types ) as $post_type ) { ... }
```

`pluck()` takes a dotted path where Laravel's takes a plain key. It reads a nested field in one call.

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

The method splits a string path on every dot. To read a key that has a dot in its name, pass the path as an array: `get( $data, array( 'acme.version' ) )`.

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

`null !== get( ... )` gives a different answer. A key that is present and holds `null` returns true here and false there. An unchecked box and an absent field differ, and only an absent field means the form never had that field.

The method splits a string path on every dot. Pass an array to name a key that has a dot in it.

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
- It replaces a step that exists and is not an array. The path you give is
the path you get.
- It splits a string path on every dot, so `set()` and `get()` agree on
`'a.b'`. Pass an array to write a key that has a dot in its name.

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

A path that does not resolve is not an error, and the array stays as it is. The method splits a string path on every dot. Pass an array to remove a key that has a dot in its name.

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

Use it before you write request input anywhere: it lists what you accept.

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

Both arguments take a path, so a nested value needs no loop. Pass `$key` to key the result by another value of the row.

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

Without a callback, it returns the first value, which `$data[0]` does not give for a keyed array.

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

"Numbered" means PHP's `array_is_list()`: the keys are `0, 1, 2…` in that order and nothing else. These arrays are associative here:

- an array with gaps or out-of-order keys
- **a map keyed by id**: PHP casts a numeric string key to an integer, so
`array( '1' => 'a', '7' => 'b' )` has integer keys. You read it by name

WordPress's `wp_is_numeric_array()` asks only whether any key is a string, so it calls that map numeric.

An empty array is a list, so it is not associative.

<br>

### `replace_recursive( $data, $replacements )`

Replaces values in a nested array and descends only into keyed maps.

```php
public static function replace_recursive( array $data, array $replacements ): array
```

|  | Details |
|---|---|
| **Parameters** | `$data` — The array to replace into<br>`$replacements` — The values to state over it |
| **Return** | `array` |
| **Throws** | — |

Use it to merge configuration. State the one value you change, at its depth, and everything beside it stays as it was.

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

PHP's `array_replace_recursive()` differs in one way: it also descends into **lists** and replaces them by position. `array( 'editor' )` over `array( 'editor', 'author' )` leaves both values, because nothing replaced index 1.

A value you meant to drop stays in the array, and nothing tells you. This method takes a list as a value, as written.

A "keyed map" is anything `is_assoc()` accepts. The method descends into a map keyed by id as it does into a map keyed by name.

An empty array is a list, so **stating an empty array empties that key**. `array( 'default' => array() )` leaves `default` as `array()` whatever was there, and does not merge into nothing.

Both sides must be maps for the method to descend. That keeps a real list safe from a replacement whose keys have gaps. `array_filter()` leaves gaps, and its result stated over `array( 'a', 'b' )` is still taken whole.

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

Many WordPress arguments take one value or several under the same name. `null` becomes an empty array, not an array holding `null`.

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
