<?php

/**
 * CLI API: Command base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\CLI;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;
use Zestry\WPToolkit\Kernel\Traits\WithEnablement;

/**
 * Base class for file-based WP-CLI commands.
 *
 * It has helper methods for output (log, success, error, warning, debug) and
 * prompts (confirm, ask). They wrap the `\WP_CLI` static calls.
 *
 * A command file returns an instance of a Command subclass. {@see CLI} assigns
 * the plugin before WP-CLI calls `handle()`, so `$this->with( Path::class )`
 * reaches any declared module.
 *
 * A file at `resources/commands/greet.php` registers as
 * `wp {plugin-slug} greet <name>`. {@see CLI} describes how subdirectories
 * become nested command namespaces. `wp zt make command <name>` generates a
 * starting point.
 *
 * Give `handle()` its own docblock. WP-CLI parses its `## OPTIONS` and
 * `## EXAMPLES` sections for `wp {plugin-slug} greet --help`. The `## OPTIONS`
 * section is also the command's synopsis, which decides what WP-CLI accepts:
 *
 * - WP-CLI refuses a positional argument that the section does not list.
 * - WP-CLI refuses a `--flag` that the section does not list, `--yes` included.
 *
 * List a flag that turns something off as `[--no-cache]` or `[--[no-]cache]`.
 * Either way WP-CLI passes `--no-cache` to `handle()` as `'cache' => false`,
 * never as a `no-cache` key. Read it as `$assoc_args['cache'] ?? true`.
 *
 * @stub command.php.stub
 */
abstract class Command extends \WP_CLI_Command implements PluginAware {

	use WithPlugin;
	use WithEnablement;

	/**
	 * The positional arguments this invocation was called with.
	 *
	 * @var array<int, string>
	 */
	private array $args = array();

	/**
	 * The named arguments this invocation was called with.
	 *
	 * @var array<string, mixed>
	 */
	private array $assoc_args = array();

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * The constructor is `final`. The module builds a command with no arguments,
	 * then gives it the plugin. A subclass cannot add constructor parameters.
	 *
	 * @return void
	 */
	final public function __construct() {
		parent::__construct();
	}

	/**
	 * Execute the command with positional and associative arguments.
	 *
	 * WP-CLI calls this method to run the command. For `plugin cache clear`,
	 * `$args` holds the unnamed values and `$assoc_args` holds the values given as
	 * `--option=value`.
	 *
	 * @param array $args       Positional command arguments.
	 * @param array $assoc_args Named command arguments.
	 * @return void
	 */
	abstract public function handle( array $args, array $assoc_args ): void;

	/**
	 * Record the arguments this invocation was called with.
	 *
	 * The closure that {@see CLI} registers for the command calls this method
	 * immediately before `handle()`. A helper can then read the invocation without
	 * receiving the arguments. `handle()` still receives both.
	 *
	 * @param array<int, string>   $args       Positional command arguments.
	 * @param array<string, mixed> $assoc_args Named command arguments.
	 * @return void
	 * @internal
	 */
	final public function set_arguments( array $args, array $assoc_args ): void {
		$this->args       = $args;
		$this->assoc_args = $assoc_args;
	}

	/**
	 * The positional arguments this invocation was called with.
	 *
	 * The values `handle()` receives. {@see get_assoc_args()} returns the named ones.
	 *
	 * @return array<int, string>
	 */
	final public function get_args(): array {
		return $this->args;
	}

	/**
	 * The named arguments this invocation was called with.
	 *
	 * A helper can check a flag here. {@see confirm()} and {@see ask()} read `--yes`
	 * this way.
	 *
	 * @example Reading a flag away from handle()
	 *
	 * ```
	 * public function handle( array $args, array $assoc_args ): void {
	 *     $this->purge();
	 * }
	 *
	 * private function purge(): void {
	 *     if ( ! empty( $this->get_assoc_args()['dry-run'] ) ) {
	 *         $this->log( 'Would purge 12 entries.' );
	 *         return;
	 *     }
	 *
	 *     // ...
	 * }
	 * ```
	 *
	 * @return array<string, mixed>
	 */
	final public function get_assoc_args(): array {
		return $this->assoc_args;
	}

	/**
	 * Text a terminal prints as it is.
	 *
	 * Removes control characters and the carriage return. Line feeds and tabs stay.
	 *
	 * - An escape sequence hidden in a stored title uses control characters to
	 *   recolour, move or clear the terminal.
	 * - A carriage return lets the rest of a line print over its start.
	 *
	 * log(), success(), error(), error_box(), warning(), debug(), confirm() and
	 * ask() already pass every message through this method. Call it yourself for
	 * text printed another way, such as the values of a row passed to
	 * `WP_CLI\Utils\format_items()`. It matters when they come from the database,
	 * a file or a remote source.
	 *
	 * ```
	 * $rows[] = array( 'title' => $this->plain( $post->post_title ) );
	 * ```
	 *
	 * @param string $text The text to print.
	 * @return string The text without control characters.
	 */
	final public function plain( string $text ): string {
		return (string) \preg_replace( '/[\x00-\x08\x0b-\x1f\x7f]/', '', $text );
	}

	/**
	 * Log a message.
	 *
	 * @param string $message The message to log.
	 * @return void
	 */
	final public function log( string $message ): void {
		\WP_CLI::log( $this->plain( $message ) );
	}

	/**
	 * Display a success message.
	 *
	 * @param string $message The success message to display.
	 * @return void
	 */
	final public function success( string $message ): void {
		\WP_CLI::success( $this->plain( $message ) );
	}

	/**
	 * Display an error message.
	 *
	 * @param string $message       The error message to display.
	 * @param bool   $exit_on_error Whether to exit execution (default true).
	 * @return void
	 */
	final public function error( string $message, bool $exit_on_error = true ): void {
		\WP_CLI::error( $this->plain( $message ), $exit_on_error );
	}

	/**
	 * Display an error box with multiple lines.
	 *
	 * Accepts one message or a collection. A string is split on `\n` into lines,
	 * and anything else becomes an array. WP-CLI's multi-line display shows it.
	 *
	 * @param string|\WP_Error|\Exception|\Throwable|\WP_Error[]|\Exception[]|\Throwable[]|string[] $message The error message(s) to display.
	 * @param bool|int $exit_code If true, exits with code 1; if an integer, exits with that code; if false, does not exit.
	 * @return void
	 */
	final public function error_box( $message, bool|int $exit_code = true ): void {
		$message = \is_string( $message ) ? \explode( "\n", $message ) : $message;
		$message = \is_array( $message ) ? $message : array( $message );
		$plain   = function ( $line ) {
			return \is_string( $line ) ? $this->plain( $line ) : $line;
		};
		\WP_CLI::error_multi_line( \array_map( $plain, $message ) );

		$exit_code = $exit_code === true ? 1 : $exit_code;
		if ( \is_int( $exit_code ) ) {
			\WP_CLI::halt( $exit_code );
		}
	}

	/**
	 * Display a warning message.
	 *
	 * @param string $message The warning message to display.
	 * @return void
	 */
	final public function warning( string $message ): void {
		\WP_CLI::warning( $this->plain( $message ) );
	}

	/**
	 * Display a debug message.
	 *
	 * The group is `{slug}:{group}`, or the slug alone when `$group` is omitted.
	 * WP-CLI matches the group exactly:
	 *
	 * - `--debug={slug}:{group}` shows that group.
	 * - `--debug={slug}` shows the calls without a group.
	 *
	 * @param string       $message The debug message to display.
	 * @param string|false $group   Optional group name for organizing debug output.
	 * @return void
	 */
	final public function debug( string $message, string|false $group = false ): void {
		// Prefix groups so this plugin's group names cannot collide with another
		// plugin's.
		$group_prefix = $this->get_plugin()->get_slug();
		$group        = $group === false ? $group_prefix : $group_prefix . ':' . $group;

		\WP_CLI::debug( $this->plain( $message ), $group );
	}

	/**
	 * Prompt the user for confirmation.
	 *
	 * Writes the prompt to STDOUT with a `[Y/n]` or `[y/N]` hint that follows
	 * `$default_yes`, then reads one line from STDIN. Any answer other than `y`
	 * or `n`, including empty input, returns `$default_yes`.
	 *
	 * `--yes` on the invocation answers yes without reading STDIN. It is WP-CLI's
	 * convention for running a confirming command unattended (see
	 * {@see \WP_CLI::confirm()}).
	 *
	 * Core's version exits the process on any other answer. This method returns
	 * the answer, so the caller decides what a "no" means.
	 *
	 * WP-CLI refuses a flag the command does not declare. So `--yes` reaches this
	 * method only when the `handle()` docblock lists `[--yes]` under `## OPTIONS`.
	 *
	 * Without it, an unattended run such as a crontab line finds no terminal.
	 * It reads the end of input as "no", and the command carries on without the
	 * confirmed work.
	 *
	 * @param string $message     The confirmation prompt message.
	 * @param bool   $default_yes Default to yes if no input provided (default false).
	 * @return bool True if user confirms, false otherwise.
	 */
	final public function confirm( string $message, bool $default_yes = false ): bool {
		// --yes is an answer, not a default. It replaces the input, so the method
		// writes no prompt and reads nothing.
		if ( ! empty( $this->assoc_args['yes'] ) ) {
			return true;
		}

		// The uppercase choice communicates which answer is selected on empty input.
		$yn       = $default_yes ? 'Y/n' : 'y/N';
		$response = $default_yes ? true : false;

		$this->write_prompt( $this->plain( \sprintf( '%s [%s] ', $message, $yn ) ) );

		// See read_line() for why the false-at-EOF result is guarded here.
		$input  = $this->read_line();
		$answer = \strtolower( \trim( $input === false ? '' : $input ) );
		if ( $answer === 'y' ) {
			$response = true;
		} elseif ( $answer === 'n' ) {
			$response = false;
		}

		return $response;
	}

	/**
	 * Prompt the user for input.
	 *
	 * Writes the prompt to STDOUT and appends `$fallback` to the message when one
	 * is given. It then reads one line from STDIN. Empty or whitespace-only input
	 * returns `$fallback`, not an empty string.
	 *
	 * `--yes` on the invocation returns `$fallback` without reading STDIN. As for
	 * {@see confirm()}, the `handle()` docblock must list `[--yes]` under
	 * `## OPTIONS`. WP-CLI has no free-text counterpart to
	 * {@see \WP_CLI::confirm()}, so this method reads `--yes` as "ask nothing".
	 *
	 * Under `--yes`, this method returns an empty fallback as it is. Your command
	 * must refuse the empty result, because asking again returns the same value.
	 *
	 * @param string $message  The input prompt message.
	 * @param string $fallback Default value if user provides no input.
	 * @return string The user input or default value.
	 */
	final public function ask( string $message, string $fallback = '' ): string {
		if ( ! empty( $this->assoc_args['yes'] ) ) {
			return $fallback;
		}

		// Show the fallback in the prompt, so interactive use documents itself.
		$message = '' !== $fallback ? \sprintf( '%s (default: %s)', $message, $fallback ) : $message;

		$this->write_prompt( $this->plain( \sprintf( '%s ', $message ) ) );

		// See read_line() for why the false-at-EOF result is guarded here.
		$input  = $this->read_line();
		$answer = \trim( $input === false ? '' : $input );
		if ( '' === $answer ) {
			return $fallback;
		}

		return $answer;
	}

	/**
	 * Halt the command with a return code.
	 *
	 * @param int $return_code The exit code (0 for success, non-zero for error).
	 * @return void
	 */
	final public function halt( int $return_code = 0 ): void {
		\WP_CLI::halt( $return_code );
	}

	/**
	 * Run another WP-CLI command.
	 *
	 * Calls a command that WP-CLI already ships. `wp config set` knows where
	 * `wp-config.php` is and how to quote a value, so you do not reimplement it.
	 * The command runs in this process with no second bootstrap, and its output
	 * joins this run's output.
	 *
	 * Pass a list when any part comes from data, such as a title or a path. Each
	 * item is then one argument. A string is split on spaces and quotes, so a
	 * value with a space in it becomes two arguments.
	 *
	 * ```
	 * $this->run_command( array( 'post', 'update', (string) $id ), array( 'post_title' => $title ) );
	 * ```
	 *
	 * @param string|string[]      $command    The command line without the leading `wp`, or its words as a list.
	 * @param array<string, mixed> $assoc_args With a list, the flags, by name without the `--`.
	 * @return void
	 */
	final public function run_command( string|array $command, array $assoc_args = array() ): void {
		if ( \is_array( $command ) ) {
			\WP_CLI::run_command( \array_values( \array_map( 'strval', $command ) ), $assoc_args );

			return;
		}

		\WP_CLI::runcommand( $command, array( 'launch' => false ) );
	}

	/**
	 * Write a prompt to standard output.
	 *
	 * A separate method, like {@see read_line()}, so tests can read prompts.
	 *
	 * @param string $text The prompt.
	 * @return void
	 */
	protected function write_prompt( string $text ): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		\fwrite( STDOUT, $text ); // @codeCoverageIgnore
	}

	/**
	 * Read a single line from standard input.
	 *
	 * A separate method, so tests can override it to exercise prompts. Production
	 * reads from STDIN.
	 *
	 * Do not pass the result straight to `trim()`. The method returns `false` at
	 * end of input, as `fgets()` does. Under `declare( strict_types=1 )`, `trim()`
	 * throws a TypeError for a non-string argument.
	 *
	 * Guard for `false` first, for example `$input === false ? '' : $input`.
	 *
	 * @return string|false The raw input line, or false on EOF.
	 */
	protected function read_line() {
		return \fgets( STDIN ); // @codeCoverageIgnore
	}
}
