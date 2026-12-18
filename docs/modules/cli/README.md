<!--
    Generated from src/Modules/CLI/CLI.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# CLI

Discovers `resources/commands/` &nbsp;·&nbsp; Each file returns [`Command`](command.md) &nbsp;·&nbsp; Dependencies [`path`](../path/)

Discovers plugin WP-CLI commands and registers them with WP-CLI.

A commands directory contains one PHP file per command, each returning a `Command` instance. The module registers every file it finds under the plugin slug. You write no `WP_CLI::add_command()` call.

[Adding it](#adding-it) &nbsp;·&nbsp; [Arguments in the docblock](#arguments-in-the-docblock) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Writing a Command](#writing-a-command) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add cli
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the hook key says when.** `CLI` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'init' => array(
        CLI::class,
    ),
);
```

## Arguments in the docblock

`wp zt make command greet` writes the file `resources/commands/greet.php`, which you run as `wp plugin-slug greet Alice`. Its `handle()` docblock lists the arguments WP-CLI enforces. Here `<name>` is required and `[--yes]` is allowed:

```php
## OPTIONS

<name>
: Who to greet.

[--yes]
: Skip the confirmation.
```

## Subdirectories

Command files can sit in subdirectories. A file at `resources/commands/cache/clear.php` registers as `plugin-slug cache clear`, where `plugin-slug` is your plugin slug.

## Arguments

The module builds the command's synopsis, WP-CLI's argument list, from the `## OPTIONS` section of the `handle()` docblock:

- Every line that is itself an argument counts: `<name>`, `[<name>...]`, `[--flag]` and `[--key=<key>]`.
- A `[--no-x]` flag is registered as `[--[no-]x]`. WP-CLI would otherwise read `--no-x` as `x` set to false and refuse it.
- An explicit `@synopsis` tag in the docblock wins over all of that.
- A command that lists no arguments accepts none. WP-CLI refuses a stray positional argument or flag before the command runs.

## Name collisions

> [!IMPORTANT]
> **A name can be a command or a namespace, never both.** WP-CLI does not let a command have subcommands, so `resources/commands/cache.php` cannot sit beside a `resources/commands/cache/` directory. Make `cache` either a command or the namespace that holds `cache clear`.

Plugin debug mode (the `{SLUG}_DEBUG` constant, see `Plugin::is_plugin_debug()`) decides how a collision shows:

- **Debug on:** discovery checks before loading anything and throws `\InvalidArgumentException` naming both files.
- **Debug off:** WP-CLI's own "can't have subcommands" error stops the `wp` invocation, without naming the files.

Some toolkit modules register commands too, such as `queue work` and `migrations run`. Don't name a file the same:

- A file cannot claim a name that a module already registered. That throws `DiscoveryException` at boot in every mode.
- In plugin debug mode, a file named for the start of a module's command throws `\InvalidArgumentException` naming both. An example is `queue.php` beside `queue work`.

A discovered file that returns anything other than a `Command` throws `DiscoveryException`.

## Changing the defaults

`CLI` takes no configuration. The entry above is all it needs — reach it with `$this->with( CLI::class )` from any module or discovered file, or `$plugin->get( CLI::class )` from your entry file.

## Writing a Command

A file in `resources/commands/` returns a [`Command`](command.md) instance, which [`wp zt make command <name>`](../../commands/make-command.md) generates.

## Constants

### `COMMANDS_ROOT`

```php
const COMMANDS_ROOT = 'resources/commands';
```

The plugin-relative directory of command files.

## Methods

### `register_command( $name, $instance )`

Register a command instance under a WP-CLI name, namespaced to the plugin slug.

```php
public function register_command( string $name, object $instance ): void
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The command name relative to the plugin slug, e.g. `'migrations run'`<br>`$instance` — The command instance; wired automatically if it is a `Command` |
| **Return** | — |
| **Throws** | — |

For module authors. Registers a command a module built in PHP, with no file in `resources/commands/`. `Migrations` registers `migrations run` and `migrations list` this way.

`$name` is relative to the plugin: pass the command's own name or namespace, never the slug. An instance of another type than `Command` registers as it is. It must expose a compatible `handle()` method that reaches no module.

This method wraps `register_command_for()`. From another module, prefer the static form, which needs no CLI instance.

<br>

### `get_registered_commands()`

Every command this plugin registered, with what registered it.

```php
public function get_registered_commands(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Full command name => file or class |
| **Throws** | — |

A name is the full command, slug included, such as `acme sync`. What registered it is the command file, or the class of the module that registered it in PHP.

Commands register only under WP-CLI, so the list is empty anywhere else.

<br>

### `register_command_for( $plugin, $name, $instance )`

Wire and register a command instance without a CLI instance.

```php
public static function register_command_for( Plugin $plugin, string $name, object $instance ): void
```

|  | Details |
|---|---|
| **Parameters** | `$plugin` — The plugin the command belongs to; supplies wiring and the slug<br>`$name` — The command name relative to the plugin slug, e.g. `'migrations run'`<br>`$instance` — The command instance; wired automatically if it is a `Command` |
| **Return** | — |
| **Throws** | `DiscoveryException` — When a command file or another class already has the name |

For module authors. The method is `static` and takes the plugin first, so you never resolve the CLI module to reach it.

If you already hold a CLI instance, `register_command()` does the same without the first argument.

The method adds the plugin slug, and `$name` stays relative to the plugin. It throws a `DiscoveryException` when a command file has the name, or later reaches it, so a clash fails loudly. WP-CLI would otherwise keep the last one without a message.

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, applies only if `init` has not run yet |
| **Return** | — |
| **Throws** | — |

<br>

### `get_plugin()`

*Inherited from [`WithPlugin`](../../kernel/with-plugin.md).*

Get the plugin this class belongs to.

```php
final public function get_plugin(): Plugin
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The plugin instance |
| **Throws** | — |

<br>

### `with( $name )`

*Inherited from [`WithPlugin`](../../kernel/with-plugin.md).*

Reach another module.

```php
final public function with( string $name ): object
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The module class to reach |
| **Return** | The shared instance |
| **Throws** | `ModuleException` — If it is not declared, or has not booted yet |

## See also

- [`Command`](command.md) — what a file in `resources/commands/` returns
- [`path`](../path/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add cli`](../../commands/add.md) — the command that copies it
