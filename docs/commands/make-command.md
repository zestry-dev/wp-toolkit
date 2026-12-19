<!--
    Generated from src/DevTools/Make/MakeCliCommand.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make command

Generate a new WP-CLI command.

The CLI module discovers it. At boot it walks your `resources/commands/` directory at any depth and requires every file in it. Writing the file is the whole registration.

The module registers the `Command` each file returns under your plugin's slug. `resources/commands/greet.php` becomes `wp {slug} greet`, and nested directories become nested command namespaces.

`handle()` throws until you write it.

Needs the `cli` module. If the plugin has none, the command offers to add it.

## Options

- **`<name>`**  
  The local name, e.g. 'greet'. It becomes the filename (`{name}.php`) under `resources/commands/`. It may include `/` to nest the command under a command namespace, e.g. 'cache/clear'.

  A name is a leaf command or a command namespace, never both, because WP-CLI cannot attach subcommands to a command. So `resources/commands/cache.php` and `resources/commands/cache/` exclude each other, and the command refuses to write the second.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

- **`[--extends=<class>]`**  
  Base the file on a class from `wp zt make abstract`, such as `EntityField`. A bare name is looked for in your `Abstracts` namespace. The file stubs only the methods that class leaves abstract.

- **`[--layer=<name>]`**  
  Write the command into a layer's folder instead, such as `extras/resources/commands/`. `wp zt make layer` sets the layer up.

## Examples

```bash
# Generate a WP-CLI command at resources/commands/greet.php.
$ wp zt make command greet
Success: Created resources/commands/greet.php
```
