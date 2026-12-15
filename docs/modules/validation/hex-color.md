<!--
    Generated from src/Modules/Validation/Rules/HexColor.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# HexColor

A color written `#rgb` or `#rrggbb`.

```php
#[HexColor]
public string $accent = '#3858e9';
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
| **Parameters** | `$schema` — Schema keywords the value must meet<br>`$check` — Called with the value. Returns `null` when it is fine, or the message. A function name or `array( self::class, 'method' )`<br>`$sanitize` — Called with the value once it passed its schema: before the permission check on a route, an ability or an AJAX action, and after `check()` in `parse()` and `validate()`. Returns the cleaned value |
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
