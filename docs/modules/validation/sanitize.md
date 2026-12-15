<!--
    Generated from src/Modules/Validation/Rules/Sanitize.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Sanitize

Clean a value with a function, once it has passed its schema.

On a route, an ability or an AJAX action it runs before the permission check and before any rule's `check()`; for `Validation::parse()` and `validate()` it runs after `check()`. So give it a pure clean such as `sanitize_title`: nothing that looks a value up, or that assumes a check has passed.

```php
#[Sanitize( 'sanitize_title' )]
public string $slug;

#[Sanitize( 'sanitize_textarea_field' )]
public string $note = '';
```

It refuses nothing. Several run in the order they are written.

Every check on a property sees the value as it was sent, wherever cleaning runs (a rule on a class sees the instance after its properties were cleaned), so a sanitizer has to leave a valid value valid: with `Length( min: 1 ), Sanitize( 'trim' )`, a name of three spaces passes and then becomes empty. Say what you mean about what was sent instead: `NotBlank` refuses a value that is only spaces.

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

For a value on a property, `$value` is the text as it was sent, once it has passed the schema; an `int`, `float` or `bool` has already been cast. For an object, a list or a map, it is what was built from it.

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

On a route, an ability or an AJAX action it runs before the permission check and before `check()`; for `Validation::parse()` and `validate()` it runs after `check()`. Either way, keep it a pure clean that takes any value the schema accepts: no lookup, and nothing that assumes the check passed.
