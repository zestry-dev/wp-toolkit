<!--
    Generated from src/DevTools/Make/MakeDevTools.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make devtools

Generate the development tooling of one of your modules.

The `wp zt` commands ask each module's tooling class about it:

- `wp zt describe registrations` lists what the module registered.
- `wp zt doctor` reports what is wrong with it on this site.
- `wp zt make` gains the types the module adds.

The toolkit's modules have theirs. This command writes one for a module of your own. Each method returns an empty array until you write it.

The tooling mirrors the module's class under `DevTools`, so two modules never share one file:

| Module | Tooling |
| --- | --- |
| `Acme\Plugin\Modules\Reports` | `dev-tools/Modules/ReportsDevTools.php` |
| `Acme\Plugin\Modules\Admin\Reports` | `dev-tools/Modules/Admin/ReportsDevTools.php` |
| `Acme\Plugin\Extras\Modules\Reports` | `dev-tools/Extras/Modules/ReportsDevTools.php` |

The command also does three things, each only when it is missing:

- It maps the module to the class in `.dev-tools.config.php`.
- It adds `dev-tools/` to `autoload-dev` in `composer.json`. Run `composer dump-autoload` afterwards.
- It adds `/dev-tools` and `/.dev-tools.config.php` to `.distignore`, so no release zip carries them. With no `.distignore`, it prints a reminder.

A module the map already gives another class keeps it, with a warning.

For a toolkit module's copy, the class extends the toolkit's own tooling, so its rows, checks and `make` types stay.

## Options

- **`<name>`**  
  The module. `Reports` and `Admin/Reports` mean a class under `Modules` in your namespace, as `wp zt make module` takes them.

  For a layer's module, give its class in full, such as `Acme\Plugin\Extras\Modules\Reports`. For a toolkit module, give its copied class in full to replace its tooling.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

## Examples

```bash
# Tooling for lib/Modules/Reports.php.
$ wp zt make devtools Reports
Mapped Acme\Plugin\Modules\Reports in .dev-tools.config.php.
Added autoload-dev: Acme\Plugin\DevTools\ => dev-tools/
Added /dev-tools and /.dev-tools.config.php to .distignore.
Success: Created dev-tools/Modules/ReportsDevTools.php

# Tooling for a layer's own Reports module.
$ wp zt make devtools 'Acme\Plugin\Extras\Modules\Reports'
Success: Created dev-tools/Extras/Modules/ReportsDevTools.php
```
