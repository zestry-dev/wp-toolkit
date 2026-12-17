<!--
    Generated from resources/commands/make/module.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make module

Generate a new plain Module subclass.

Every other `make` type writes into a directory that a module already walks. Those directories cover the hooks the toolkit has a convention for: a post type, a route, a cron event.

For any other hook, write a module of your own. Put each `add_filter()` or `add_action()` in its `on_boot()`, which the plugin calls when its hook fires:

```php
final class Editor extends Module implements Bootable {

    public function on_boot(): void {
        // Restrict which blocks a form post can hold.
        \add_filter( 'allowed_block_types_all', array( $this, 'filter_allowed' ), 10, 2 );
    }
}
```

`implements Bootable` makes the plugin call `on_boot()`. A module without it runs only when your code calls it. It is listed in `bootstrap.php` like any other module.

To run work on `init`, either of these does it:

- List the module under the `init` hook key in `bootstrap.php`. Then `on_boot()` itself runs on `init`.
- Call `Module::on_wp_init()` from `on_boot()`. It works on either side of `init`.

Requires `wp zt init` to have run in this plugin. A plain module is not discovered by anything, so it has no conventional directory.

The command writes the module to your own `{zestry.json root}/Modules/` directory. That directory sits beside the copied `Core/` tree, and `wp zt update` never touches it.

Nothing discovers a plain module, so the command also appends the new class to your `bootstrap.php`, like `activation` and `update-handler`. Being listed is the only thing that builds a module.

The command does not declare a generated file that does not parse yet. It says so. Declare the module with one edit once the file parses.

## Options

- **`<name>`**  
  The class name, e.g. 'RequestLog'. It becomes the filename (`{name}.php`) and the class name. Give it exactly as it should appear after `class`.

  Unlike most types, it is NOT a kebab-case local name. The same holds for `abstract`, `activation`, `rule` and `update-handler`.

  Group related modules by qualifying the name: `Services/Mailer` writes `Modules/Services/Mailer.php` declaring `{namespace}\Modules\Services`. The destination is fixed, because PSR-4 ties a namespace to one directory and the name decides both.

- **`[--bootable]`**  
  Give the module an `on_boot()` that the plugin calls when its hook fires. The command declares the module in `bootstrap.php` against the plugin's own `{slug}_loaded` action.

  The module then boots after every other module the plugin has. Leave the flag off for a module that your code calls itself.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

## Examples

```bash
# Generate a new module at lib/Modules/RequestLog.php (given a
# project initialized with root "lib").
$ wp zt make module RequestLog
Declared in bootstrap.php, so the plugin builds it.
Success: Created lib/Modules/RequestLog.php

# Grouped: the directory and the namespace come from the same name.
$ wp zt make module Services/Mailer
Declared in bootstrap.php, so the plugin builds it.
Success: Created lib/Modules/Services/Mailer.php

# One whose on_boot() runs after every other module.
$ wp zt make module Shortcodes --bootable
Declared in bootstrap.php under `acme-plugin_loaded`.
Success: Created lib/Modules/Shortcodes.php
```
