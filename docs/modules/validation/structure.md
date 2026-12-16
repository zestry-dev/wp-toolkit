<!--
    Generated from src/Modules/Validation/Structure.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Structure

A value with properties of its own, built from an array by `Validation`. A booking, an address or a guest is an example.

```php
final class Booking extends Structure {

    #[Property( 'Guest email.' ), Email]
    public string $email;

    #[Property( 'Anything we should know.' )]
    public ?string $note = null;
}
```

Type a property as one, and a route, an ability or an AJAX action builds it from what was sent. `$validation->parse( Booking::class, $data )` builds one anywhere else. Either way every property of the instance has been checked.

**That is the only way to get one.** The constructor is private, so `new Booking()` is an error, and a subclass cannot declare a constructor.

- A check goes in a rule on the class.
- A cleanup goes in a rule's `sanitize()`.
- A value worked out from others goes in a method.
