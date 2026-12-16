<!--
    Generated from src/Modules/Validation/Rule.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Rule

A limit on a value, written once and used on any property.

A rule narrows a value that already has a shape: how long a string may be, which values a number may take, whether a post exists. The shape itself comes from the property's type, never from a rule.

A rule has three parts, and each is optional:

- **`get_schema()`** — what JSON Schema can say: `pattern`, `maxLength`,
`enum`. It is published, so a caller reads the limit before sending anything, and WordPress checks it.
- **`check()`** — what a schema cannot say: that a post exists, that an
email is not yet registered. Return `null` when the value is fine, or the message saying what is wrong.
- **`sanitize()`** — clean the value. It never refuses anything:
refusing is the job of `check()`. The schema is not checked again on the cleaned value, so leave a valid value valid.

**`sanitize()` runs first, and `check()` sees what it cleaned** — the value `handle()` gets, so a lookup in `check()` is about the value then used. On a route, an ability or an AJAX action, the values are cleaned and bound before the caller is authorized, so the permission check can decide on them; each `check()` waits until the caller is allowed in. So a `sanitize()` must be a pure clean of any value its schema accepts: no lookup, no request, nothing that assumes a `check()` passed, and no throwing. A lookup belongs in `check()`. The schema is the exception: it is published for callers to check against before sending, so it judges what was sent. While the plugin is in debug mode, a `sanitize()` that queries the database or makes a request throws, naming the query or the address — which may come from a filter another plugin hooks into a WordPress sanitizer you call.

A `check()` or `sanitize()` typed for less than its schema accepts refuses the values it cannot take, as any bad value is refused, and reports itself in debug mode: the caller chose the value, so it must not end the request. A callback that cannot be called, or needs more than the value, is refused as the declaration is first read, whatever anyone sends.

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

**On a `Structure`, a rule checks the finished object.** Declare it with `\Attribute::TARGET_CLASS` and `check()` receives the object, built and with every property already passed — the place for a limit that spans several properties, such as an end date after a start date. A route, an ability or an AJAX action cannot carry one — it answers calls rather than being built from one, and throws on its first call. Give it a property of the Structure instead.

## What `get_schema()` may say

Only what WordPress enforces, so nothing is published that is never checked: `format`, `enum`, `pattern`, `minLength`, `maxLength`, `minimum`, `maximum`, `exclusiveMinimum`, `exclusiveMaximum`, `multipleOf`, `minItems`, `maxItems`, `uniqueItems`, `minProperties`, `maxProperties`, `anyOf`, `oneOf`, plus `title` and `description`. Anything else is refused with a message naming the rule.

`format` is checked for `email`, `date-time`, `uuid`, `ip`, `hex-color`, `text-field` and `textarea-field`. WordPress only cleans `uri`, so a rule stating it must also have a `check()` — `Url` is that rule.

Shape keywords — `type`, `items`, `properties`, `required`, `additionalProperties` — are refused: those come from the property's type, `ListOf` and `MapOf`.

Every rule on a property must pass. Two of them may not state the same keyword, though, since a schema holds one of each: `#[Slug, Length( max: 100 )]` is refused when `Slug` already states a `maxLength`. Keep one, or write the combined limit as one rule. For "either this or that", state `anyOf` in a single rule.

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
 * Narrows a property it is put on:
 *
 * ```php
 * #[Slug]
 * public string $value;
 * ```
 */
#[\Attribute( \Attribute::TARGET_PROPERTY )]
final class Slug extends Rule {

	// Whether the value is fine: what a schema cannot say, such as that a name
	// is free or a post exists. Return null when it is, or the message the
	// caller reads -- or a WP_Error a WordPress function gave you. It runs only
	// once the caller is allowed in, so it may query the database. It gets the
	// value sanitize() returned, the one handle() gets:
	//
	// if ( \username_exists( $value ) ) {
	//     return \__( 'That name is taken.', 'acme-plugin' );
	// }
	//
	// return null;
	public function check( mixed $value ): string|\WP_Error|null {
		throw new \LogicException( 'Slug::check() is not written yet.' );
	}

	// Optional. What JSON Schema can say, published so a caller can read the
	// limit before sending anything: `maxLength`, `pattern`, `enum`, `minimum`.
	// WordPress enforces it.
	//
	// public function get_schema(): array {
	//     return array( 'maxLength' => 60 );
	// }

	// Tidy the value your code receives -- trim it, lowercase it -- or return it
	// as it is. A pure clean, never a refusal: no lookups, and nothing that
	// assumes check() passed, since it runs first.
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
