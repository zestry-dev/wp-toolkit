<!--
    Generated from src/Kernel/Contracts/PluginAware.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# PluginAware

Contract for objects the plugin can wire.

An object implementing this interface can be given the shared plugin. The plugin builds a module from `bootstrap.php`. It only wires an object that something else made, which means handing it the plugin.

The interface only stores the plugin. `with()`, which reaches every module, comes from the `WithPlugin` trait. A class using the trait also declares `implements PluginAware`.

These base classes already do both, so you add nothing to a subclass of them:

- `Module`
- a CLI `Command`
- an `AjaxAction`
- an `AdminPage`
- anything else a discovered file returns

## Methods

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
