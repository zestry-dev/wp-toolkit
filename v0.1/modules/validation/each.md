---
url: https://zestry-dev.github.io/wp-toolkit/v0.1/modules/validation/each.md
---
# Each

Rules for every item of a `ListOf`, or every value of a `MapOf`.

```php
#[ListOf( 'int' ), Count( min: 1 ), Each( new Range( 100, 900, step: 100 ) )]
public array $weights;
```

`Count` applies to the list; `Range` to each number in it. A problem is reported at the item, `$.weights[2]`.

## Methods

### `__construct( $rules )`

Declare the rules.

```php
public function __construct( Rule ...$rules )
```
