<!--
    Generated from src/DevTools/Make/MakeActivation.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make activation

Generate an activation handler.

Writes a class extending `ActivationHandler` and declares it in `bootstrap.php`, so the plugin builds it. The class runs when your plugin is activated and deactivated. A plugin usually has one.

The command lists it in `bootstrap.php`, so the plugin builds it as the entry file calls `run()`. WordPress fires the activation hook right after that file loads, so a handler built later would miss it.

## Options

- **`<name>`**  
  The class name, in PascalCase, e.g. `Activation`.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

- **`[--layer=<name>]`**  
  Write the class into a layer's `lib/Modules/`, under the layer's namespace. The layer's `bootstrap.php` declares it. `wp zt make layer` sets the layer up.

## Examples

```bash
# Generate lib/Modules/Activation.php and declare it.
$ wp zt make activation Activation
Declared in bootstrap.php under `acme-plugin_loaded`.
Success: Created lib/Modules/Activation.php
```
