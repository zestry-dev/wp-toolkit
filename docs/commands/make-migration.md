<!--
    Generated from src/DevTools/Make/MakeMigration.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make migration

Generate a new database migration.

The Migrations module discovers it. Unlike most discovered files, a migration does not run itself.

The module reads your `resources/migrations/` directory in filename order. It runs each `Migration` at most once per site, when something asks it to:

- `wp {slug} migrations run`;
- a `run_pending()` call from your own deploy hook.

Needs the `migrations` module. If the plugin has none, the command offers to add it.

## Options

- **`<name>`**  
  The local description, e.g. 'create-books-table'. The command writes `resources/migrations/{timestamp}-{name}.php`. The timestamp prefix makes migrations run in the order they were created.

  Never rename a migration that may already have run somewhere. The whole filename is its identity, so a renamed migration reads as never having run. `migrations run` refuses when it spots a rename, but only after the rename.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

- **`[--extends=<class>]`**  
  Base the file on a class from `wp zt make abstract`, such as `EntityField`. A bare name is looked for in your `Abstracts` namespace. The file stubs only the methods that class leaves abstract.

- **`[--layer=<name>]`**  
  Write the migration into a layer's `resources/migrations/`. A layer's migrations run and are recorded apart from the plugin's. `wp zt make layer` sets the layer up.

## Examples

```bash
$ wp zt make migration create-books-table
Success: Created resources/migrations/20260115120000-create-books-table.php
```
