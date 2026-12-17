<!--
    Generated from src/Modules/CLI/Command.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Command

[Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

Base class for file-based WP-CLI commands.

It has helper methods for output (log, success, error, warning, debug) and prompts (confirm, ask). They wrap the `\WP_CLI` static calls.

A command file returns an instance of a Command subclass. `CLI` assigns the plugin before WP-CLI calls `handle()`, so `$this->with( Path::class )` reaches any declared module.

A file at `resources/commands/greet.php` registers as `wp {plugin-slug} greet <name>`. `CLI` describes how subdirectories become nested command namespaces. `wp zt make command <name>` generates a starting point.

Give `handle()` its own docblock. WP-CLI parses its `## OPTIONS` and `## EXAMPLES` sections for `wp {plugin-slug} greet --help`. The `## OPTIONS` section is also the command's synopsis, which decides what WP-CLI accepts:

- WP-CLI refuses a positional argument that the section does not list.
- WP-CLI refuses a `--flag` that the section does not list, `--yes` included.

List a flag that turns something off as `[--no-cache]` or `[--[no-]cache]`. Either way WP-CLI passes `--no-cache` to `handle()` as `'cache' => false`, never as a `no-cache` key. Read it as `$assoc_args['cache'] ?? true`.

## Generated starting point

[`wp zt make command <name>`](../../commands/make-command.md) writes this file:

```php
<?php
/**
 * example WP-CLI command.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\CLI\Command;

return new class() extends Command {

	// The command is this file's name: wp {plugin-slug} example. If you rename
	// the file, a deploy script or runbook that calls the old name fails.

	/**
	 * Example.
	 *
	 * Fill in the ## OPTIONS and ## EXAMPLES sections. WP-CLI prints them for
	 * `--help` and enforces the arguments listed under ## OPTIONS. The <name>
	 * below is required, and a command that lists none accepts none.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : An example positional argument.
	 *
	 * ## EXAMPLES
	 *
	 *     wp {plugin-slug} example Alice
	 *
	 * @param array $args       Positional arguments, such as [ $name ] for the example above.
	 * @param array $assoc_args Named arguments supplied as --option=value.
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		// Finish with $this->success( \__( 'Done.', 'acme-plugin' ) ), or
		// call $this->error() to exit non-zero.
		throw new \LogicException( 'example: handle() is not written yet.' );
	}
};
```

## You must implement

This one method is abstract: a subclass that does not declare it will not load.

### `handle( $args, $assoc_args )`

Execute the command with positional and associative arguments.

```php
abstract public function handle( array $args, array $assoc_args ): void
```

|  | Details |
|---|---|
| **Parameters** | `$args` — Positional command arguments<br>`$assoc_args` — Named command arguments |
| **Return** | — |
| **Throws** | — |

WP-CLI calls this method to run the command. For `plugin cache clear`, `$args` holds the unnamed values and `$assoc_args` holds the values given as `--option=value`.

## Methods you can use

### `get_args()`

The positional arguments this invocation was called with.

```php
final public function get_args(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

The values `handle()` receives. `get_assoc_args()` returns the named ones.

<br>

### `get_assoc_args()`

The named arguments this invocation was called with.

```php
final public function get_assoc_args(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

A helper can check a flag here. `confirm()` and `ask()` read `--yes` this way.

<br>

### `plain( $text )`

Text a terminal prints as it is.

```php
final public function plain( string $text ): string
```

|  | Details |
|---|---|
| **Parameters** | `$text` — The text to print |
| **Return** | The text without control characters |
| **Throws** | — |

Removes control characters and the carriage return. Line feeds and tabs stay.

- An escape sequence hidden in a stored title uses control characters to recolour, move or clear the terminal.
- A carriage return lets the rest of a line print over its start.

log(), success(), error(), error_box(), warning(), debug(), confirm() and ask() already pass every message through this method. Call it yourself for text printed another way, such as the values of a row passed to `WP_CLI\Utils\format_items()`. It matters when they come from the database, a file or a remote source.

```php
$rows[] = array( 'title' => $this->plain( $post->post_title ) );
```

<br>

### `log( $message )`

Log a message.

```php
final public function log( string $message ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — The message to log |
| **Return** | — |
| **Throws** | — |

<br>

### `success( $message )`

Display a success message.

```php
final public function success( string $message ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — The success message to display |
| **Return** | — |
| **Throws** | — |

<br>

### `error( $message, $exit_on_error )`

Display an error message.

```php
final public function error( string $message, bool $exit_on_error = true ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — The error message to display<br>`$exit_on_error` — Whether to exit execution (default true) |
| **Return** | — |
| **Throws** | — |

<br>

### `error_box( $message, $exit_code )`

Display an error box with multiple lines.

```php
final public function error_box( $message, bool|int $exit_code = true ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — The error message(s) to display<br>`$exit_code` — If true, exits with code 1; if an integer, exits with that code; if false, does not exit |
| **Return** | — |
| **Throws** | — |

Accepts one message or a collection. A string is split on `\n` into lines, and anything else becomes an array. WP-CLI's multi-line display shows it.

<br>

### `warning( $message )`

Display a warning message.

```php
final public function warning( string $message ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — The warning message to display |
| **Return** | — |
| **Throws** | — |

<br>

### `debug( $message, $group )`

Display a debug message.

```php
final public function debug( string $message, string|false $group = false ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — The debug message to display<br>`$group` — Optional group name for organizing debug output |
| **Return** | — |
| **Throws** | — |

The group is `{slug}:{group}`, or the slug alone when `$group` is omitted. WP-CLI matches the group exactly:

- `--debug={slug}:{group}` shows that group.
- `--debug={slug}` shows the calls without a group.

<br>

### `confirm( $message, $default_yes )`

Prompt the user for confirmation.

```php
final public function confirm( string $message, bool $default_yes = false ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$message` — The confirmation prompt message<br>`$default_yes` — Default to yes if no input provided (default false) |
| **Return** | True if user confirms, false otherwise |
| **Throws** | — |

Writes the prompt to STDOUT with a `[Y/n]` or `[y/N]` hint that follows `$default_yes`, then reads one line from STDIN. Any answer other than `y` or `n`, including empty input, returns `$default_yes`.

`--yes` on the invocation answers yes without reading STDIN. It is WP-CLI's convention for running a confirming command unattended (see `WP_CLI::confirm()`).

Core's version exits the process on any other answer. This method returns the answer, so the caller decides what a "no" means.

WP-CLI refuses a flag the command does not declare. So `--yes` reaches this method only when the `handle()` docblock lists `[--yes]` under `## OPTIONS`.

Without it, an unattended run such as a crontab line finds no terminal. It reads the end of input as "no", and the command carries on without the confirmed work.

<br>

### `ask( $message, $fallback )`

Prompt the user for input.

```php
final public function ask( string $message, string $fallback = '' ): string
```

|  | Details |
|---|---|
| **Parameters** | `$message` — The input prompt message<br>`$fallback` — Default value if user provides no input |
| **Return** | The user input or default value |
| **Throws** | — |

Writes the prompt to STDOUT and appends `$fallback` to the message when one is given. It then reads one line from STDIN. Empty or whitespace-only input returns `$fallback`, not an empty string.

`--yes` on the invocation returns `$fallback` without reading STDIN. As for `confirm()`, the `handle()` docblock must list `[--yes]` under `## OPTIONS`. WP-CLI has no free-text counterpart to `WP_CLI::confirm()`, so this method reads `--yes` as "ask nothing".

Under `--yes`, this method returns an empty fallback as it is. Your command must refuse the empty result, because asking again returns the same value.

<br>

### `halt( $return_code )`

Halt the command with a return code.

```php
final public function halt( int $return_code = 0 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$return_code` — The exit code (0 for success, non-zero for error) |
| **Return** | — |
| **Throws** | — |

<br>

### `run_command( $command, $assoc_args )`

Run another WP-CLI command.

```php
final public function run_command( string|array $command, array $assoc_args = array() ): void
```

|  | Details |
|---|---|
| **Parameters** | `$command` — The command line without the leading `wp`, or its words as a list<br>`$assoc_args` — With a list, the flags, by name without the `--` |
| **Return** | — |
| **Throws** | — |

Calls a command that WP-CLI already ships. `wp config set` knows where `wp-config.php` is and how to quote a value, so you do not reimplement it. The command runs in this process with no second bootstrap, and its output joins this run's output.

Pass a list when any part comes from data, such as a title or a path. Each item is then one argument. A string is split on spaces and quotes, so a value with a space in it becomes two arguments.

```php
$this->run_command( array( 'post', 'update', (string) $id ), array( 'post_title' => $title ) );
```

<br>

### `write_prompt( $text )`

Write a prompt to standard output.

```php
protected function write_prompt( string $text ): void
```

|  | Details |
|---|---|
| **Parameters** | `$text` — The prompt |
| **Return** | — |
| **Throws** | — |

A separate method, like `read_line()`, so tests can read prompts.

<br>

### `read_line()`

Read a single line from standard input.

```php
protected function read_line()
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The raw input line, or false on EOF |
| **Throws** | — |

A separate method, so tests can override it to exercise prompts. Production reads from STDIN.

Do not pass the result straight to `trim()`. The method returns `false` at end of input, as `fgets()` does. Under `declare( strict_types=1 )`, `trim()` throws a TypeError for a non-string argument.

Guard for `false` first, for example `$input === false ? '' : $input`.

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

<br>

### `is_enabled()`

*Inherited from [`WithEnablement`](../../kernel/with-enablement.md).*

Returns whether this file registers.

```php
public function is_enabled(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |
