<!--
    Generated from src/Modules/Validation/Property.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Property

Declares a property as part of its class's shape.

`#[Property]` is only needed for a property with no other attribute. A rule, `ListOf` or `MapOf` already declares one:

```php
#[Property]
public int $order_id;

#[Email]                     // declared by the rule
public string $email;
```

It takes no description. A route publishes one through `args()` and an ability through `input_schema()`, where `__()` can translate it. See [Translating](README.md#translating).
