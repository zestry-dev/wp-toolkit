<!--
    Generated from src/Kernel/Traits/WithEnablement.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# WithEnablement

[Registering only when something else is present](#registering-only-when-something-else-is-present) &nbsp;·&nbsp; [Behind one of your own settings](#behind-one-of-your-own-settings) &nbsp;·&nbsp; [Methods](#methods)

Lets a discovered file decide whether it registers.

Every file in a discovery folder, such as an action, a route or a post type, is registered. Sometimes a file should register only under a condition:

- a post type behind a feature flag
- a route that needs a plugin that may not be installed
- a page that only makes sense on multisite

Override `is_enabled()` to decide.

## Registering only when something else is present

When the answer is false, no hook is bound and WordPress never hears of the file.

```php
return new class() extends PostType {

    public function is_enabled(): bool {
        return class_exists( 'WooCommerce' );
    }

    // ...
};
```

## Behind one of your own settings

`with()` works inside `is_enabled()`, so a stored setting can be the switch. The plugin's own [`Options`](../modules/options/README.md) autoload, so reading one costs no query.

```php
return new class() extends Schedule {

    public function is_enabled(): bool {
        return (bool) $this->with( Options::class )->get( 'expose_public_api' );
    }

    // ...
};
```

## Methods

### `is_enabled()`

Returns whether this file registers.

```php
public function is_enabled(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

The toolkit calls it once per request, after it wires the instance and before it registers anything. Return false to register nothing: no hook is bound and no WordPress registration is made.

**Keep it cheap.** It runs on every request.

- A constant, `class_exists()` or an autoloaded option is cheap.
- A database query or a remote request slows every request of the site.
