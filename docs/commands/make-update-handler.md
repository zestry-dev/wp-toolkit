<!--
    Generated from src/DevTools/Make/MakeUpdateHandler.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make update-handler

Generate an update handler.

Writes a class extending `UpdateHandler` and declares it in `bootstrap.php`, so the plugin builds it. The class runs once after your plugin's code changes. A plugin usually has one, beside its activation handler.

WordPress has no hook for "this plugin was updated". The handler compares your `Version:` header with the version it recorded last time. That works for every way an update can arrive, including a file copied in over FTP.

## Options

- **`<name>`**  
  The class name, in PascalCase, e.g. `Update`.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

- **`[--layer=<name>]`**  
  Write the class into a layer's `lib/Modules/`, under the layer's namespace. The layer's `bootstrap.php` declares it. `wp zt make layer` sets the layer up.

## Examples

```bash
# Generate lib/Modules/Update.php and declare it.
$ wp zt make update-handler Update
Declared in bootstrap.php under `admin_init|cli_init`.
Success: Created lib/Modules/Update.php
```
