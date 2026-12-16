<!--
    Generated from src/Modules/CLI/Command.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Command

[Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

Base class for file-based WP-CLI commands.

Provides helper methods for common output and interaction patterns (log/success/error/warning/debug messages, plus interactive confirm/ask prompts) so individual commands do not each re-wrap the underlying `\WP_CLI` static calls.

A command file returns an instance of a Command subclass. When that file is discovered by `CLI`, the plugin is assigned before WP-CLI invokes `handle()` — so `$this->with( Path::class )` reaches any declared module, without the command touching global state.

A file at `resources/commands/greet.php` registers as `wp {plugin-slug} greet <name>` (see `CLI` for how subdirectories become nested command namespaces). `wp zt make command <name>` generates a starting point.

Give `handle()` its own docblock: WP-CLI parses the `## OPTIONS` and `## EXAMPLES` sections for `wp {plugin-slug} greet --help`, so it is not just a comment. The same `## OPTIONS` is the command's synopsis, which decides what WP-CLI accepts: a positional or a `--flag` you do not list there is refused, `--yes` included.

A flag that turns something off is listed as `[--no-cache]` or `[--[no-]cache]`. Either way WP-CLI hands `--no-cache` to `handle()` as `'cache' => false`, never as a `no-cache` key, so read it as `$assoc_args['cache'] ?? true`.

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

	// The command is this file's name -- wp {plugin-slug} example. Renaming
	// the file renames the command, so a deploy script or a runbook calling the
	// old one fails.

	/**
	 * Example.
	 *
	 * Keep this docblock's ## OPTIONS/## EXAMPLES sections filled in --
	 * WP-CLI prints them for this command's own `--help`, and enforces the
	 * arguments listed under ## OPTIONS: <name> below is required, and a
	 * command that lists none accepts none. So this is not just a comment:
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
	 * @param array $args       Positional arguments -- e.g. [ $name ] for the example above.
	 * @param array $assoc_args Named arguments supplied as --option=value.
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		// Finish with $this->success( \__( 'Done.', 'acme-plugin' ) ), or
		// $this->error() to exit non-zero.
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

This is the entry point WP-CLI invokes to run the command; a subclass implements it with the command's actual behavior. For a command registered as `plugin cache clear`, `$args` contains unnamed values and `$assoc_args` contains values supplied as `--option=value`.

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

The same values `handle()` is given, reachable from a helper that was never passed them. `get_assoc_args()` is the named half.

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

Reading them here rather than from `handle()`'s own parameter is what lets a helper check a flag without the arguments being passed down to it. `confirm()` and `ask()` read `--yes` this way.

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

Drops control characters, which is what an escape sequence hidden in a stored title would use to recolour, move or clear the terminal, and the carriage return, which would let the rest of a line print over its start. Line feeds and tabs stay. log(), success(), error(), error_box(), warning(), debug(), confirm() and ask() already pass every message through it, so call it yourself only for text printed another way — a row handed to `WP_CLI\Utils\format_items()`, when its values come from the database, a file or a remote source.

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

Accepts a single message or a collection of them; a plain string is split on `\n` into separate lines, and anything else is normalized to an array before being handed to WP-CLI's multi-line error display.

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

The plugin slug is always prepended to `$group` (or used alone when `$group` is omitted), so this plugin's debug output can be isolated with WP-CLI's `--debug=<group>` flag independently of other plugins' output.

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

Writes the prompt to STDOUT with a `[Y/n]`/`[y/N]` hint reflecting `$default_yes`, then reads one line from STDIN. Any answer other than an explicit `y` or `n` (including empty input) falls back to `$default_yes`.

`--yes` on the invocation answers the prompt affirmatively without reading STDIN — WP-CLI's own convention for running a confirming command unattended (`WP_CLI::confirm()`). Note the difference from core's version, which exits the process on any other answer: this returns the answer, so the caller decides what a "no" means.

WP-CLI rejects a flag the command does not declare, so `--yes` reaches here only when `handle()`'s docblock lists `[--yes]` under `## OPTIONS`. Without it an unattended run, a crontab line say, finds no terminal, reads the end of input as "no" and carries on without the confirmed work.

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

Writes the prompt to STDOUT, appending `$fallback` to the displayed message when one is given, then reads one line from STDIN. Empty or whitespace-only input returns `$fallback` rather than an empty string.

`--yes` on the invocation takes `$fallback` without reading STDIN, provided `handle()`'s docblock lists `[--yes]` under `## OPTIONS`, as for `confirm()`. WP-CLI has no free-text counterpart to `WP_CLI::confirm()`, so this reads `--yes` as "do not ask me anything" — the flag a caller running unattended already passes. A prompt whose fallback is an empty string has no answer to assume, so it is the caller's job to reject that rather than re-ask, which under `--yes` would never return a different value.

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

For reaching a command WP-CLI already ships rather than reimplementing what it does — `wp config set` knows where `wp-config.php` is, where in it a constant belongs, and how to quote one, none of which is worth writing twice.

Runs in this process rather than launching a second WordPress, so it costs no bootstrap and its output lands in this run's.

Pass a list when any part comes from data — a title, a path, a value someone typed. Each item is then one argument, whatever it holds; a string is split on spaces and quotes, so a value with a space in it becomes two arguments.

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

Isolated, like `read_line()`, so prompts can be read in tests.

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

Isolated so interactive prompts can be exercised in tests by overriding this seam; production reads from STDIN.

Callers must not pass the result straight to `trim()`: this method returns `false` at end of input (matching `fgets()`'s own contract), and under `declare( strict_types=1 )` `trim()` rejects a non-string argument rather than coercing it. Every caller is expected to guard for `false` first, for example `$input === false ? '' : $input`, before trimming.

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

Whether this should be registered at all.

```php
public function is_enabled(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |
