<!--
    Generated from src/Modules/Validation/Rules/Url.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Url

An absolute `http` or `https` address.

```php
#[Url]
public string $website;
```

**`example.com` passes.** WordPress cleans the address first, and cleaning adds `http://` to an address with no scheme, so you get `http://example.com`. The address is not fetched, so a well-formed address that does not answer still passes.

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

### `check( $value )`

Whether the value is an absolute http or https address.

```php
public function check( mixed $value ): ?string
```

|  | Details |
|---|---|
| **Parameters** | `$value` — The value to check |
| **Return** | Null when the value is fine, or the message saying what is wrong |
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

It runs before `check()`, which sees what it returns. On a route, an ability or an AJAX action, it also runs before the permission check.

Keep it a pure clean of any value the schema accepts: no lookup, and no assumption that a check passed.
