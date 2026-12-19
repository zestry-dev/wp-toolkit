<!--
    Generated from src/DevTools/Make/MakeModule.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make module

Generate a new plain Module subclass.

Every other `make` type writes into a directory that a module already walks. Those cover what the toolkit has a convention for, such as a post type, a route or a cron event.

For any other hook, write a module of your own. Put each `add_filter()` or `add_action()` in its `on_boot()`:

```php
final class Editor extends Module implements Bootable {

    public function on_boot(): void {
        // Restrict which blocks a form post can hold.
        \add_filter( 'allowed_block_types_all', array( $this, 'filter_allowed' ), 10, 2 );
    }
}
```

When `on_boot()` runs depends on the module:

| The module | `on_boot()` runs |
| --- | --- |
| Has no `implements Bootable` | Never. Your code calls the module. |
| Is under `'acme-plugin_loaded'` in `bootstrap.php` | When the plugin has loaded. |
| Is under `'init'` in `bootstrap.php` | On `init`. |

The keys are [hook keys](../glossary.md#hook-key). Instead of listing the module under `init`, call `Module::on_wp_init()` from `on_boot()`. It works on either side of `init`.

Requires `wp zt init` to have run in this plugin. A plain module is not discovered by anything, so it has no conventional directory.

The command writes the module to your own `lib/Modules/` directory, which `wp zt update` never touches. Nothing discovers a plain module, so the command also appends the new class to your `bootstrap.php`. Being listed is the only thing that builds a module.

## Options

- **`<name>`**  
  The class name, e.g. 'RequestLog'. It becomes the filename (`{name}.php`) and the class name. Give it exactly as it should appear after `class`.

  Unlike most types, it is not a kebab-case name. The same holds for `abstract`, `activation`, `rule` and `update-handler`.

  Group related modules by qualifying the name: `Services/Mailer` writes `Modules/Services/Mailer.php` in the `Modules\Services` namespace.

- **`[--bootable]`**  
  Give the module an `on_boot()` that the plugin calls when its hook fires. The command declares the module in `bootstrap.php` against the plugin's own `{slug}_loaded` action.

  The module then boots after every other module the plugin has. Leave the flag off for a module that your code calls itself.

- **`[--with-devtools]`**  
  Also write the module's development tooling, the way `wp zt make devtools` does for the same name.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

- **`[--layer=<name>]`**  
  Write the module into a layer's `lib/Modules/`, under the layer's namespace. The layer's `bootstrap.php` declares it. `wp zt make layer` sets the layer up.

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

# With its tooling, for describe, doctor and make.
$ wp zt make module Reports --with-devtools
Declared in bootstrap.php, so the plugin builds it.
Success: Created dev-tools/Modules/ReportsDevTools.php
Success: Created lib/Modules/Reports.php
```
