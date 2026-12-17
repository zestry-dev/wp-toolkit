---
url: https://zestry-dev.github.io/wp-toolkit/v0.6/modules/validation/length.md
---
# Length

How many characters a string may have.

```php
#[Length( min: 1, max: 80 )]
public string $title;
```

Characters, not bytes: `é` is one.

## Methods

### `__construct( $min, $max )`

Set the limits. Leave one out for no limit on that side.

```php
public function __construct( private readonly ?int $min = null, private readonly ?int $max = null )
```

|  | Details |
|---|---|
| **Parameters** | `$min` — The fewest characters allowed`$max` — The most characters allowed |
| **Return** | — |
| **Throws** | — |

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

`$value` is what `handle()` gets:

* It has passed the schema.
* An `int`, `float` or `bool` has been cast.
* Every rule's `sanitize()` has cleaned it.
* For an object, a list or a map, it is what was built from it.

Return the message, or a `WP_Error` a WordPress function already gave you: its message is what the caller reads.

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
