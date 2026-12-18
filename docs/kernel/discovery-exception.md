<!--
    Generated from src/Kernel/Exceptions/DiscoveryException.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# DiscoveryException

Thrown when a module's file-based discovery cannot proceed.

Catch this to handle a malformed discovery layout in any module that reads files, without catching unrelated failures. It is thrown in these cases:

- **A discovered file returned the wrong thing.** The usual cause is a missing `return`, because `require` yields `1` for a file that returns nothing. End the file with `return new ...;`.
- **Two files make one name.** `reports.php` and `reports/index.php` both make the admin page `reports`. Keep one.
- **An admin page sits where no menu can list it.** Its folder has no page of its own, or its parent is hidden or in the other admin menu. Add `index.php` in the folder, add `<folder>.php` beside it, or return a `parent()`.
- **A filename the destination cannot carry.** These names fail:
  - an admin page slug that a URL would have to encode
  - an ability name outside `[a-z0-9-]`
  - an icon name outside `[a-z0-9_-]`, or one that starts or ends with `-` or `_`
- **An SVG icon that WordPress would change.** WordPress strips part of it, so it registers and then draws incomplete.
- **Two layers have one file.** A layer replaces a file only when its `paths.override` lists it, and one listing a path wrongly throws too. An add-on outside plugin debug mode does not throw: its file is left out.
- **A folder named like a file.** A directory called `reports.php` is handed to discovery as a file. Only the plugin's debug mode checks for this.
- **An icon that draws nothing.** Its file produces no output, or it names an icon collection that nothing has registered.
- **WordPress refused the registration.** The `register_*` call returned `false`, `null` or a `WP_Error` and did not throw.

**The toolkit never renames a file for you.** Rename it yourself. `wp zt make` writes an acceptable name and says when it changed yours.

The class extends `ModuleException`, and therefore `\RuntimeException`. One `catch ( ModuleException $e )` around boot covers every way a module can fail to come up. To write a discovery module of your own, call `name_collision()` to build the same message the built-in modules use.

## Methods

### `name_collision( $label, $name, $first, $other )`

Returns the exception for two files that claim one name.

```php
public static function name_collision( string $label, string $name, string $first, string $other ): self
```

|  | Details |
|---|---|
| **Parameters** | `$label` — What the module discovers, e.g. `commands`<br>`$name` — The name both files resolved to<br>`$first` — The file that claimed it<br>`$other` — The file that collided with it |
| **Return** | `self` |
| **Throws** | — |

<br>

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
