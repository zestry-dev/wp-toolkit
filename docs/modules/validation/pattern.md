<!--
    Generated from src/Modules/Validation/Rules/Pattern.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Pattern

A regular expression a string must match.

```php
#[Pattern( '^[A-Z]{2}$' )]
public string $country;
```

Written without delimiters, the way JSON Schema writes one, since it is published as it is. It matches anywhere in the string unless you anchor it with `^` and `$`: `Pattern( '[a-z]+' )` accepts `ABCa`, since `a` is in there. Nothing anchors it for you, because a caller reads the same pattern and has to reach the same answer.

## Methods

### `__construct( $pattern )`

Set the expression.

```php
public function __construct( private readonly string $pattern )
```

|  | Details |
|---|---|
| **Parameters** | `$pattern` — The expression, without delimiters |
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
