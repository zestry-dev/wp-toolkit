<!--
    Generated from src/Modules/Validation/Rules/Distinct.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Distinct

No item of a list may appear twice.

```php
#[ListOf( 'int' ), Distinct]
public array $post_ids = array();
```

It compares the items with one another, never with anything stored. "Not already registered" needs a lookup, which is a rule of your own with a `check()`:

```php
#[Rule( check: array( self::class, 'is_free' ) )]
public string $email;

public static function is_free( string $value ): ?string {
    return email_exists( $value ) ? __( 'That email is already registered.', 'acme' ) : null;
}
```

## Methods

### `get_schema()`

The schema keywords the value must meet.

```php
public function get_schema(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

<br>

### `__construct( $schema, $check, $sanitize )`

State a rule inline.

```php
public function __construct( array $schema = array(), mixed $check = null, mixed $sanitize = null )
```

|  | Details |
|---|---|
| **Parameters** | `$schema` — Schema keywords the value must meet<br>`$check` — Called with the value. Returns `null` when it is fine, or the message. A function name or `array( self::class, 'method' )`<br>`$sanitize` — Called with the value once it passed its schema, before `check()` and, on a route, an ability or an AJAX action, before the permission check. Returns the cleaned value |
| **Return** | — |
| **Throws** | — |

A rule class of your own does not need to call this: every part defaults to doing nothing.

<br>

### `check( $value )`

Whether the value is fine.

```php
public function check( mixed $value ): string|\WP_Error|null
```

|  | Details |
|---|---|
| **Parameters** | `$value` — The value to check |
| **Return** | Null when the value is fine, or what is wrong |
| **Throws** | — |

`$value` is what `handle()` gets: it has passed the schema, an `int`, `float` or `bool` has been cast, and every rule's `sanitize()` has cleaned it. For an object, a list or a map, it is what was built from it.

Return the message, or a `WP_Error` a WordPress function already gave you: its message is what the caller reads.

<br>

### `sanitize( $value )`

Clean a value that passed its schema.

```php
public function sanitize( mixed $value ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$value` — The value to clean |
| **Return** | The cleaned value |
| **Throws** | — |

It runs before `check()`, which sees what it returns, and on a route, an ability or an AJAX action before the permission check too. Keep it a pure clean that takes any value the schema accepts: no lookup, and nothing that assumes a check passed.
