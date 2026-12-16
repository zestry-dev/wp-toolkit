<!--
    Generated from src/Kernel/Contracts/PluginAware.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# PluginAware

Contract for objects the plugin can wire.

An object implementing this interface can be given the shared plugin. With the plugin, the object reaches every module through `with()`.

The `WithPlugin` trait implements it. A class using the trait only declares `implements PluginAware`.

`Module` already does both. Everything else that the plugin wires and does not build implements this interface:

- a CLI command
- an AJAX action
- an admin page
- anything else a discovered file returns

## Methods

### `set_plugin( $plugin )`

Assign the shared plugin instance.

```php
public function set_plugin( Plugin $plugin ): void
```

|  | Details |
|---|---|
| **Parameters** | `$plugin` — The plugin instance |
| **Return** | — |
| **Throws** | — |

<br>

### `get_plugin()`

Get the shared plugin instance.

```php
public function get_plugin(): Plugin
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The plugin instance |
| **Throws** | — |
