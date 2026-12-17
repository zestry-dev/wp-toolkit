<!--
    Generated from src/Modules/Validation/Keys.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Keys

Rules for every key of a `MapOf`.

Inside `Keys` and `Each`, write a rule with `new`, since an attribute cannot hold another attribute. `Slug` is your own rule, see `Rule`.

```php
#[MapOf( 'string' ), Keys( new Slug() )]
public array $remap = array();
```

Keys are always strings. Only a `pattern` is published to clients, and the toolkit checks every other key rule itself.

## Methods

### `__construct( $rules )`

Declare the rules.

```php
public function __construct( Rule ...$rules )
```
