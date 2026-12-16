<!--
    Generated from src/Modules/Validation/Property.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Property

Declares a property as part of its class's shape, and describes it.

A property carrying any rule, `ListOf` or `MapOf` is already declared. Use this only where nothing else declares the property, or to describe one:

```php
#[Property( 'The order to cancel.' )]
public int $order_id;

#[Property]
public Status $status;

#[Email]                     // declared by the rule
public string $email;
```

The description is published with the schema. A caller reads it to decide what to send, and cannot ask you. Write one wherever the name alone would leave it guessing.

A description cannot be translated here. An attribute takes only constant expressions, so `__()` inside one fails when the file is compiled. State a translated one in `args()` on a route or `input_schema()` on an ability.

## Methods

### `__construct( $description )`

Declare the property.

```php
public function __construct( public readonly string $description = '' )
```

|  | Details |
|---|---|
| **Parameters** | `$description` — What it is, in a sentence a stranger can act on |
| **Return** | — |
| **Throws** | — |
