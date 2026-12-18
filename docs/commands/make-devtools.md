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

The toolkit's modules have theirs. This command writes one for a module of your own, at `dev-tools/{name}DevTools.php`. Each method returns an empty array until you write it.

The command also does three things, each only when it is missing:

- It maps the module to the class in `.dev-tools.config.php`.
- It adds `dev-tools/` to `autoload-dev` in `composer.json`. Run `composer dump-autoload` afterwards.
- It adds `/dev-tools` to `.distignore`, so no release zip carries it.

## Options

- **`<name>`**  
  The module's class name, as `wp zt make module` took it, e.g. `Reports`. The class is `Modules\Reports` in your namespace.

- **`[--class=<class>]`**  
  The module's full class name, for a module outside `lib/Modules/`. Name a toolkit module's copied class to replace its tooling.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

## Examples

```bash
# Tooling for lib/Modules/Reports.php.
$ wp zt make devtools Reports
Mapped Acme\Plugin\Modules\Reports in .dev-tools.config.php.
Added autoload-dev: Acme\Plugin\DevTools\ => dev-tools/
Added /dev-tools to .distignore.
Success: Created dev-tools/ReportsDevTools.php
```
