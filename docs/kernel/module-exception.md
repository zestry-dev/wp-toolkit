<!--
    Generated from src/Kernel/Exceptions/ModuleException.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# ModuleException

Thrown when a module is listed wrongly, cannot be found, or fails to start.

Catch this to handle any error while declaring, building or booting a module, without catching unrelated runtime exceptions.

`Plugin` throws it directly in these cases:

- `bootstrap.php` cannot be read. These cases fail:
  - it returns something other than an array
  - an entry names no class
  - a class entry's value is not a callback
- Code asks for a module that `bootstrap.php` never declares.
- Code asks for a module before the hook it is listed under has fired.
- A `Bootable` module is listed with no hook key above it, so nothing would call its `on_boot()`. See `Bootable`.

Building a module throws the subclasses `ModuleNotFoundException` and `CircularDependencyException`. File-discovery modules throw `DiscoveryException`.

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

<br>

### `layer_refused( $layer, $reason )`

Returns the exception for a layer whose config or `bootstrap.php` cannot apply.

```php
public static function layer_refused( string $layer, string $reason ): self
```

|  | Details |
|---|---|
| **Parameters** | `$layer` — The layer's name<br>`$reason` — What is wrong, as one or more sentences |
| **Return** | `self` |
| **Throws** | — |

A layer inside the plugin's folder throws it, because a release carries the mistake. A layer from another plugin is skipped instead, and throws it only in plugin debug mode.

<br>

### `override_not_subclass( $override, $current )`

Returns the exception for a layer's module override that does not extend what it replaces.

```php
public static function override_not_subclass( string $override, string $current ): self
```

|  | Details |
|---|---|
| **Parameters** | `$override` — The class a layer redirects to<br>`$current` — The class it replaces |
| **Return** | `self` |
| **Throws** | — |

Code that asks for the replaced class relies on its methods. Only a subclass can stand in for it.
