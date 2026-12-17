<!--
    Generated from src/Modules/Validation/Property.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Property

Declares a property as part of its class's shape, and describes it.

`#[Property]` is only needed for a property with no other attribute, or to add a description. A rule, `ListOf` or `MapOf` already declares one:

```php
#[Property( 'The order to cancel.' )]
public int $order_id;

#[Property]
public Status $status;

#[Email]                     // declared by the rule
public string $email;
```

The description is published with the schema. A caller reads it to decide what to send, and cannot ask you. Write one wherever the name alone would leave it guessing.

A description cannot be translated here, because `__()` fails inside an attribute. See [Translating](README.md#translating).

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
