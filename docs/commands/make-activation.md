<!--
    Generated from resources/commands/make/activation.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make activation

Generate an activation handler.

Writes a class extending `ActivationHandler` and declares it in `bootstrap.php`, so the plugin builds it. The class runs when your plugin is activated and deactivated. A plugin usually has one.

WordPress fires the activation hook right after your plugin file loads. The plugin must build the class at load for `activate()` to bind in time. Listing it in `bootstrap.php` and calling `run()` from your entry file does that.

## Options

- **`<name>`**  
  The class name, in PascalCase, e.g. `Activation`.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

## Examples

```bash
# Generate lib/Modules/Activation.php and declare it.
$ wp zt make activation Activation
Declared in bootstrap.php under `acme-plugin_loaded`.
Success: Created lib/Modules/Activation.php
```
