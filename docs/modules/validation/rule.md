<!--
    Generated from src/Modules/Validation/Rule.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Rule

A limit on a value, written once and used on any property.

A rule narrows a value that already has a shape. It limits how long a string is or which values a number takes. It can also check that a post exists.

The shape comes from the property's type, never from a rule.

A rule has three parts, and each is optional:

- **`get_schema()`** returns what JSON Schema can say, such as `pattern`, `maxLength` and `enum`. The schema is published, so a caller reads the limit before sending anything. WordPress checks it.
- **`check()`** covers what a schema cannot say, such as a post that exists. Return `null` when the value is fine, or the message saying what is wrong.
- **`sanitize()`** cleans the value. It never refuses a value, because refusing is the job of `check()`. The schema is not checked again on the cleaned value, so leave a valid value valid.

**`sanitize()` runs first, and `check()` sees the cleaned value.** That is the value `handle()` gets, so a lookup in `check()` is about the value that is then used.

On a route, an ability or an AJAX action, the order around authorization is:

- The values are cleaned and bound before the caller is authorized, so the permission check can decide on them.
- Each `check()` waits until the caller is allowed in.

A `sanitize()` must therefore be a pure clean of any value its schema accepts:

- no lookup and no request;
- nothing that assumes a `check()` passed;
- no throwing.

A lookup belongs in `check()`. The schema is the exception. It is published for callers to check against before sending, so it judges what was sent.

In debug mode, a `sanitize()` that queries the database or makes a request throws, naming the query or the address. The query or request may come from a filter that another plugin hooks into a WordPress sanitizer you call.

A `check()` or `sanitize()` can be typed for less than its schema accepts. Validation then refuses a value the callback cannot take, as it refuses any bad value. In debug mode it also triggers a `_doing_it_wrong()` notice.

The caller chose the value, so it must not end the request.

A callback is refused as the declaration is first read when:

- it cannot be called;
- it needs more than the value.

Write your own by extending this class and overriding the parts you need. `wp zt make rule Slug` writes one into `lib/Rules/`:

```php
#[\Attribute( \Attribute::TARGET_PROPERTY )]
final class Slug extends Rule {

    public function get_schema(): array {
        return array( 'pattern' => '^[a-z][a-z0-9]*(-[a-z0-9]+)*$', 'maxLength' => 64 );
    }

    public function sanitize( mixed $value ): mixed {
        return strtolower( $value );
    }
}
```

Or state one inline, for a limit only one property has:

```php
#[Rule( check: array( self::class, 'is_open_workshop' ), sanitize: 'sanitize_title' )]
public string $workshop;

public static function is_open_workshop( string $value ): ?string {
    return get_page_by_path( $value, OBJECT, 'acme_workshop' ) ? null : __( 'There is no open workshop by that name.', 'acme' );
}
```

Once an inline rule appears on a second property, move it into a class.

**On a `Structure`, a rule checks the finished object.** Declare it with `\Attribute::TARGET_CLASS`, and `check()` receives the object, built and with every property already passed. That suits a limit that spans several properties, such as an end date after a start date.

A route, an ability or an AJAX action cannot carry one. It answers calls and is not built from one, so it throws on its first call. Give the rule to a property of the Structure instead.

## What `get_schema()` may say

Only what WordPress enforces, so nothing is published unchecked. These keywords are allowed:

- `format`, `enum`, `pattern`, `minLength`, `maxLength`;
- `minimum`, `maximum`, `exclusiveMinimum`, `exclusiveMaximum`, `multipleOf`;
- `minItems`, `maxItems`, `uniqueItems`, `minProperties`, `maxProperties`;
- `anyOf`, `oneOf`, `title`, `description`.

Anything else is refused with a message naming the rule.

`format` is checked for `email`, `date-time`, `uuid`, `ip`, `hex-color`, `text-field` and `textarea-field`. WordPress only cleans `uri`, so a rule that states it must also have a `check()`. `Url` is such a rule.

Shape keywords are refused: `type`, `items`, `properties`, `required` and `additionalProperties`. They come from the property's type, `ListOf` and `MapOf`.

Every rule on a property must pass. Two rules may not state the same keyword, because a schema holds one of each.

- `#[Slug, Length( max: 100 )]` is refused when `Slug` already states a `maxLength`.
- Keep one, or write the combined limit as one rule.
- For "either this or that", state `anyOf` in a single rule.

## Generated starting point

[`wp zt make rule <name>`](../../commands/make-rule.md) writes this file:

```php
<?php

/**
 * Slug rule.
 */

declare( strict_types=1 );

namespace Acme\Plugin\Rules;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\Validation\Rule;

/**
 * Narrows the property it is put on:
 *
 * ```php
 * #[Slug]
 * public string $value;
 * ```
 */
#[\Attribute( \Attribute::TARGET_PROPERTY )]
final class Slug extends Rule {

	// Checks the value, for what a schema cannot say, such as that a name is free
	// or a post exists.
	//
	// - Return null when the value is fine.
	// - Otherwise return the message the caller reads, or a WP_Error that a
	//   WordPress function gave you.
	// - It runs after the caller is allowed in, so it may query the database.
	// - It receives the value that sanitize() returned, which handle() also gets.
	//
	// For example:
	//
	// if ( \username_exists( $value ) ) {
	//     return \__( 'That name is taken.', 'acme-plugin' );
	// }
	//
	// return null;
	public function check( mixed $value ): string|\WP_Error|null {
		throw new \LogicException( 'Slug::check() is not written yet.' );
	}

	// Optional. The limit as JSON Schema, such as `maxLength`, `pattern`, `enum`
	// or `minimum`. It is published, so a caller can read the limit before
	// sending, and WordPress enforces it.
	//
	// public function get_schema(): array {
	//     return array( 'maxLength' => 60 );
	// }

	// Cleans the value your code receives, for example by trimming or lowercasing
	// it. Return the value unchanged when there is nothing to clean.
	//
	// This method never refuses a value and never does a lookup. It runs before
	// check(), so do not assume check() passed.
	public function sanitize( mixed $value ): mixed {
		return $value;
	}
}
```

## Methods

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

`$value` is what `handle()` gets:

- It has passed the schema.
- An `int`, `float` or `bool` has been cast.
- Every rule's `sanitize()` has cleaned it.
- For an object, a list or a map, it is what was built from it.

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

It runs before `check()`, which sees what it returns. On a route, an ability or an AJAX action, it also runs before the permission check.

Keep it a pure clean of any value the schema accepts: no lookup, and no assumption that a check passed.
