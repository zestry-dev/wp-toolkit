<!--
    Generated from src/Modules/Validation/Validation.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Validation

Describe data with a class, then check it, clean it and build it.

A class with typed, declared properties is the whole description. It gives the schema a caller reads, the checks a value passes and the object you get back.

Nothing to register. A value with properties extends `Structure`:

```php
// Inside a module, `$validation` comes from `with()`.
$validation = $this->with( Validation::class );

final class Guest extends Structure {

    #[Property( 'The guest\'s name.' )]
    public string $name;

    #[Email]
    public string $email;
}

final class Booking extends Structure {

    #[Property( 'The workshop to book.' )]
    public int $workshop_id;

    #[ListOf( Guest::class ), Count( max: 8 )]
    public array $guests = array();

    #[Property]
    public ?\DateTimeImmutable $arrives = null;
}

$booking = $validation->parse( Booking::class, $data );

if ( is_wp_error( $booking ) ) {
    return $booking; // every problem, keyed by where it is: guests[2].email
}

$booking->guests[0]->name;
```

A route, an ability and an AJAX action use the same declarations on their own properties. They check what arrives before your code runs, so most of the time you declare and never call this. An ability is a WordPress Abilities API operation, see [Abilities](../abilities/README.md).

## Declaring a property

A property joins the shape through `Property`, `ListOf`, `MapOf` or a rule such as `Email`. Its PHP type says what it holds:

| Type | Accepts | You get |
| --- | --- | --- |
| `string`, `int`, `float`, `bool` | that type, or a string that reads as it, such as `"5"` for an `int` | the type |
| an enum | a case's backing value, or a pure enum's case name | the case |
| `\DateTimeImmutable`, `\DateTimeInterface` | a date-time string | the date |
| a `Structure` | an object matching its declarations | an instance |
| `array` with `ListOf` | a list, or a comma-separated string | a list |
| `array` with `MapOf` | an object with keys of the caller's choosing | an array keyed by them |
| `object`, `\stdClass` | any object | a `\stdClass` |
| `UploadedFile` | an upload, on a REST route or an AJAX action | the file |

**No default makes a property required.** A default makes it optional, and the published schema shows the default. Write `?Type $x = null` for "optional, with no value".

**A Structure's constructor is private.** A request or `parse()` builds one, and every property has been checked. A test builds one with `parse()` too.

## In what order

A `Rule` is an attribute with up to three parts. They are a JSON Schema, a `check()` that refuses a value and a `sanitize()` that cleans it. Each value goes through these steps:

1. Its type and the schema of its rules are checked against what was sent.
2. It is cast.
3. Each rule's `sanitize()` runs.
4. Each rule's `check()` runs, in the order written.
5. An enum, a date or an object is built from it.

A `check()` therefore sees the value `handle()` gets. A `check()` typed `int` gets 5 where a query string sent `"5"`.

A class, a list or a map is checked from the inside out. Every property, item and entry is checked first, then the rules on the whole. If an item fails, the rules on its list, such as `Count`, are skipped.

On a route, an ability or an AJAX action, the request runs in this order:

1. The schema is checked. A wrong shape is a 400, before `permission_check()`.
2. Each `sanitize()` runs and the values are bound.
3. `permission_check()` runs.
4. Each `check()` runs, so a caller who is not allowed never learns what exists.
5. `handle()` runs.

Every problem is reported, one per place, keyed by a path such as `guests[2].email` or `styles['main.css']`. A refusal is a `WP_Error`:

- Its data holds the problems under `errors`, keyed by path.
- Its data holds the names of the top-level properties involved under `params`.
- Its code is `rest_invalid_param` from a route or an AJAX action, `ability_invalid_input` from an ability, `validation_failed` from `parse()`.

## Translating

An attribute takes only constant expressions, so `__()` cannot go in one. Pass a partial schema instead. It goes in `$overrides` here, `args()` on a route and `input_schema()` on an ability:

```php
array(
    'properties' => array(
        'email' => array( 'description' => __( 'Where the receipt goes.', 'acme' ) ),
    ),
)
```

Naming one description leaves the type, the rules and the required-ness alone. A list, such as `required` or an `enum`, is replaced whole.

[Adding it](#adding-it) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Related classes](#related-classes) &nbsp;·&nbsp; [Methods](#methods)

## Adding it

```bash
wp zt add validation
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it.** `Validation` is not `Bootable`, so it runs only when your code calls it and goes at the top level. `wp zt add` writes that for you. Left out, the first `with( Validation::class )` throws rather than building it, which [`wp zt doctor`](../../commands/doctor.md) catches before a request does.

```php
// bootstrap.php
return array(
    Validation::class,
);
```

## Changing the defaults

`Validation` takes no configuration. The entry above is all it needs — reach it with `$this->with( Validation::class )` from any module or discovered file, or `$plugin->get( Validation::class )` from your entry file.

## Related classes

Related classes:

- [`Count`](count.md) — attribute, how many items a list, or entries a map, may have. `Guest` is your own `Structure`
- [`Distinct`](distinct.md) — attribute, no item of a list may appear twice
- [`Each`](each.md) — attribute, rules for every item of a `ListOf`, or every value of a `MapOf`
- [`Email`](email.md) — attribute, an email address, cleaned with `sanitize_email()`
- [`HexColor`](hex-color.md) — attribute, a color written `#rgb` or `#rrggbb`
- [`Ip`](ip.md) — attribute, an IPv4 or IPv6 address
- [`Keys`](keys.md) — attribute, rules for every key of a `MapOf`
- [`Length`](length.md) — attribute, how many characters a string may have
- [`ListOf`](list-of.md) — attribute, says an `array` property is a list, and what each item is
- [`MapOf`](map-of.md) — attribute, marks an `array` property as a map with the caller's keys and typed values
- [`NotBlank`](not-blank.md) — attribute, a string with at least one character that is not a space
- [`OneOf`](one-of.md) — attribute, the only values allowed
- [`Pattern`](pattern.md) — attribute, a regular expression a string must match
- [`Property`](property.md) — attribute, declares a property as part of its class's shape, and describes it
- [`Range`](range.md) — attribute, the values a number may take
- [`Rule`](rule.md) — attribute, a limit on a value, written once and used on any property
- [`Sanitize`](sanitize.md) — attribute, clean a value with a function, once it has passed its schema
- [`Structure`](structure.md) — abstract class, a value with properties of its own, built from an array by `Validation`. A booking, an address or a guest is an example
- [`Url`](url.md) — attribute, an absolute `http` or `https` address
- [`Uuid`](uuid.md) — attribute, a UUID, in its usual hyphenated form

## Methods

### `get_properties( $target )`

The properties a class declares, keyed by name.

```php
public function get_properties( object|string $target ): array
```

|  | Details |
|---|---|
| **Parameters** | `$target` — The object, or its class name |
| **Return** | `array` |
| **Throws** | `InvalidArgumentException` — When a declaration cannot be described |

Public and protected only: reflection cannot reliably reach a private property declared on an ancestor.

<br>

### `get_schema( $target, $overrides )`

The JSON Schema describing everything a class accepts.

```php
public function get_schema( object|string $target, array $overrides = array() ): array
```

|  | Details |
|---|---|
| **Parameters** | `$target` — The object, or its class name<br>`$overrides` — A partial schema stated over the derived one |
| **Return** | A schema, or an empty array when nothing is declared |
| **Throws** | `InvalidArgumentException` — When a declaration cannot be described |

`$overrides` is a partial schema stated over the derived one. It carries what an attribute cannot, such as a translated description or an `enum` worked out at runtime.

- Anything you state wins.
- Everything you leave out keeps what the declarations gave it.
- A file is left out, because no schema can describe one.

<br>

### `validate( $class_name, $data, $overrides )`

Check data against a class, and name every problem.

```php
public function validate( string $class_name, mixed $data, array $overrides = array() ): array
```

|  | Details |
|---|---|
| **Parameters** | `$class_name` — The class describing the data<br>`$data` — The data, as it arrived<br>`$overrides` — A partial schema stated over the derived one |
| **Return** | Each problem's message, keyed by its path. Empty when the data passed |
| **Throws** | `InvalidArgumentException` — When a declaration cannot be described |

<br>

### `parse( $class_name, $data, $overrides )`

Check data against a class, and build an instance of it.

```php
public function parse( string $class_name, mixed $data, array $overrides = array() ): object
```

|  | Details |
|---|---|
| **Parameters** | `$class_name` — The class describing the data<br>`$data` — The data, as it arrived<br>`$overrides` — A partial schema stated over the derived one |
| **Return** | The instance, checked and cleaned, or the refusal |
| **Throws** | `InvalidArgumentException` — When a declaration cannot be described |

```php
$booking = $validation->parse( Booking::class, json_decode( $body, true ) );

if ( is_wp_error( $booking ) ) {
    wp_send_json_error( $booking->get_error_data()['errors'], 400 );
}
```

The refusal's message reads every problem as one sentence. Its code is `validation_failed`. Its data carries the problems under `errors`, keyed by path, and the top-level names involved under `params`.

<br>

### `to_array( $value )`

Reduce an object to the data that would build it again.

```php
public function to_array( mixed $value ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$value` — The object, or any value |
| **Return** | `mixed` |
| **Throws** | `InvalidArgumentException` — When a declaration cannot be described |

- An enum becomes its value.
- A date becomes an RFC 3339 string.
- An object of a declared class becomes an array of its declared properties.

The result is what a caller would send, and what JSON can carry.

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, applies only if `init` has not run yet |
| **Return** | — |
| **Throws** | — |

<br>

### `get_plugin()`

*Inherited from [`WithPlugin`](../../kernel/with-plugin.md).*

Get the plugin this class belongs to.

```php
final public function get_plugin(): Plugin
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The plugin instance |
| **Throws** | — |

<br>

### `with( $name )`

*Inherited from [`WithPlugin`](../../kernel/with-plugin.md).*

Reach another module.

```php
final public function with( string $name ): object
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The module class to reach |
| **Return** | The shared instance |
| **Throws** | `ModuleException` — If it is not declared, or has not booted yet |

## See also

- [`Module`](../module.md) — what every module inherits
- [`wp zt add validation`](../../commands/add.md) — the command that copies it
