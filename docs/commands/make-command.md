<!--
    Generated from resources/commands/make/command.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make command

Generate a new WP-CLI command.

The CLI module discovers it. At boot it walks your `resources/commands/` directory at any depth and requires every file in it. Writing the file is the whole registration.

The module registers the `Command` each file returns under your plugin's slug. `resources/commands/greet.php` becomes `wp {slug} greet`, and nested directories become nested command namespaces.

Running the new command throws a `LogicException` ("handle() is not written yet") until you write its `handle()`. A command you forgot cannot pass for one that did something.

Needs the `cli` module, so run `wp zt add cli` first if you have not already.

## Options

- **`<name>`**  
  The local name, e.g. 'greet'. It becomes the filename (`{name}.php`) under `resources/commands/`. It may include `/` to nest the command under a command namespace, e.g. 'cache/clear'.

  A name is a leaf command or a command namespace, never both, because WP-CLI cannot attach subcommands to a command. So `resources/commands/cache.php` and `resources/commands/cache/` exclude each other, and the command refuses to write the second.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

- **`[--extends=<class>]`**  
  Extend one of your own abstracts instead of the toolkit base. A bare name is looked for under your Abstracts\ namespace. The generated file stubs the methods that class leaves abstract, and nothing it has already settled.

## Examples

```bash
# Generate a WP-CLI command at resources/commands/greet.php.
$ wp zt make command greet
Success: Created resources/commands/greet.php
```
