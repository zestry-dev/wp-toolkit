<!--
    Generated from src/Kernel/Traits/WithEnablement.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# WithEnablement

[Registering only when something else is present](#registering-only-when-something-else-is-present) &nbsp;·&nbsp; [Behind one of your own settings](#behind-one-of-your-own-settings) &nbsp;·&nbsp; [Methods](#methods)

Lets a discovered file decide whether it registers.

The toolkit registers every file it discovers, such as an action, a route or a post type.

A file on disk is registered, so you cannot ship a file without switching it on. These cases show the gap:

- a post type behind a feature flag
- a route that needs a plugin that may not be installed
- a page that only makes sense on multisite

Override `is_enabled()` to decide. Delete the override to register the file again.

## Registering only when something else is present

The toolkit checks once per request, before it registers anything. When the answer is false, no hook is bound and WordPress never hears of the file.

```php
return new class() extends PostType {

    public function is_enabled(): bool {
        return class_exists( 'WooCommerce' );
    }

    // ...
};
```

## Behind one of your own settings

The instance is wired before the toolkit asks it, so it can reach the whole plugin here. That makes a stored setting usable as the switch. The plugin's own options autoload, so reading one costs no query.

```php
return new class() extends RestRoute {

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

**Keep it cheap.** A post type, a field or a schedule registers on every page view. It calls this method on every page view.

- A constant, `class_exists()` or an autoloaded option is cheap.
- A database query or a remote request runs on every request of the site.

The default is true, so a file that does not override it registers.
