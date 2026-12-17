<!--
    Generated from src/Modules/Validation/ListOf.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# ListOf

Says an `array` property is a list, and what each item is.

PHP has no typed arrays, so this says what `list<Guest>` would. `Guest` is your own `Structure` and `Slug` your own `Rule`:

```php
#[ListOf( Guest::class )]
public array $guests = array();

#[ListOf( 'string' ), Each( new Slug() )]
public array $tags = array();
```

An item is a class, an enum, a date, or one of:

- `'string'`, `'int'`, `'float'`, `'bool'`;
- `'object'`, with keys of the caller's choosing;
- `'mixed'`, any value.

Rules for each item go in `Each`. Rules on the property itself, such as `Count`, apply to the list.

You always get a list back, indexed from 0. That holds when the caller sent gaps, or `?tags=a,b` in a query string.

A `'mixed'` item is taken as sent. Nothing casts it, and only its own `Each` rules clean it. A stated schema can say what the item must be, such as `items` from a route's `args()`.

- WordPress checks the item against that whole schema.
- It reports only the first problem, in its own words, such as `items[1][id] is not of type integer.`
- To report every problem at its own path, declare a `Structure`.

A `'mixed'` item with no stated schema accepts any value. The same holds for a `'mixed'` value in a `MapOf`.

A stated schema can also limit the list itself, with `minItems`, `maxItems` and `uniqueItems`. These are checked once each item has passed.

## Methods

### `__construct( $type )`

Declare the list.

```php
public function __construct( public readonly string $type )
```

|  | Details |
|---|---|
| **Parameters** | `$type` — What each item is: a class name, or `'string'`, `'int'`, `'float'`, `'bool'`, `'object'`, `'mixed'` |
| **Return** | — |
| **Throws** | — |
