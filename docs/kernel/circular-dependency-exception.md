<!--
    Generated from src/Kernel/Exceptions/CircularDependencyException.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# CircularDependencyException

Thrown when two modules reach for each other while building.

Only `Plugin::make()` throws it. The plugin tracks the modules it is building and throws this exception when one is requested again.

- `get()` stores the shared instance before the module boots. A module that asks for it during that boot receives the instance still being built.
- `make()` stores nothing, so two modules that make each other would recurse until the stack runs out.

Use `get()` for the one shared instance. Use `make()` for a fresh copy.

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
