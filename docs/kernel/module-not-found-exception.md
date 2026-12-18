<!--
    Generated from src/Kernel/Exceptions/ModuleNotFoundException.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# ModuleNotFoundException

Thrown when a requested module class cannot be built.

The class does not exist, or it is not a `Module`, so no instance can be created.

The plugin checks this first, before it looks up the declaration.

## Methods

### `not_started_yet( $module, $loaded_hook )`

Returns the exception for a module asked for before the plugin starts.

```php
public static function not_started_yet( string $module, string $loaded_hook ): self
```

|  | Details |
|---|---|
| **Parameters** | `$module` — The module class asked for<br>`$loaded_hook` — The plugin's loaded action, which fires once every module is built |
| **Return** | `self` |
| **Throws** | — |

`run()` builds the modules on `plugins_loaded`. Code that runs earlier, such as another plugin's file as it loads, finds no module yet.
