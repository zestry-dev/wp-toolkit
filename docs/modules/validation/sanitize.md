<!--
    Generated from src/Modules/Validation/Rules/Sanitize.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Sanitize

Clean a value with a function, once it has passed its schema.

It runs before any rule's `check()`, which sees what it returns, and on a route, an ability or an AJAX action before the permission check too. So give it a pure clean such as `sanitize_title`: nothing that looks a value up, or that assumes a check has passed.

```php
#[Sanitize( 'sanitize_title' )]
public string $slug;

#[Sanitize( 'sanitize_textarea_field' )]
public string $note = '';
```

It refuses nothing. Several run in the order they are written.

A schema keyword such as `Length` judges the value as it was sent, since a caller checks against the published schema before sending; a `check()` sees it cleaned. So with `Length( min: 1 ), Sanitize( 'trim' )`, a name of three spaces passes and then becomes empty. Add a check instead: `NotBlank` refuses the empty name that three spaces trim to.

```php
#[NotBlank, Sanitize( 'trim' )]
public string $name;
```

## Methods

### `__construct( $callback )`

Set the function.

```php
public function __construct( mixed $callback )
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — Called with the value; returns the cleaned value. A function name or `array( self::class, 'method' )` |
| **Return** | — |
| **Throws** | — |

<br>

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
