<!--
    Generated from resources/commands/make/update-handler.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make update-handler

Generate an update handler.

Writes a class extending `UpdateHandler` and declares it in `bootstrap.php`, so the plugin builds it. The class runs once after your plugin's code changes. A plugin usually has one, beside its activation handler.

WordPress has no update hook, so the handler works another way:

- `activate_{plugin}` does not fire on an update, because the plugin stays active.
- `upgrader_process_complete` runs while the previous release is still in memory.
- `upgrader_process_complete` never fires for a file copied in over FTP.

The handler compares your `Version:` header with the version it recorded last time. That comparison catches every way an update can arrive.

## Options

- **`<name>`**  
  The class name, in PascalCase, e.g. `Update`.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

## Examples

```bash
# Generate lib/Modules/Update.php and declare it.
$ wp zt make update-handler Update
Declared in bootstrap.php under `admin_init|cli_init`.
Success: Created lib/Modules/Update.php
```
