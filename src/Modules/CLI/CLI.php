<?php

/**
 * CLI API: CLI module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\CLI;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Closure;
use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Kernel\Traits\WithFolderWalker;
use Zestry\WPToolkit\Modules\Path;

/**
 * Discovers plugin WP-CLI commands and registers them with WP-CLI.
 *
 * A commands directory contains PHP files, one per command, each returning a
 * {@see Command} instance. The module registers every one it finds under the
 * plugin slug, so adding a command means dropping a file in place rather than
 * writing another `WP_CLI::add_command()` call.
 *
 * Command files can be organized in subdirectories. A file at
 * `resources/commands/cache/clear.php`, for example, is registered as
 * `plugin-slug cache clear`, where `plugin-slug` is the plugin slug.
 *
 * > [!IMPORTANT]
 * > **A name can be a command or a namespace, never both.** WP-CLI does not
 * > allow a command to have subcommands, so `resources/commands/cache.php` cannot sit
 * > alongside a `resources/commands/cache/` directory. Pick one: either `cache` is a
 * > command, or it is the namespace holding `cache clear`. Discovery checks
 * > this before loading anything when plugin debug mode is on
 * > (`Plugin::is_plugin_debug()`) and throws `\InvalidArgumentException`
 * > naming both files if they collide. With debug mode off, WP-CLI's own
 * > "can't have subcommands" error stops the `wp` invocation instead, without
 * > naming the files.
 * >
 * > The same goes for a module's own commands. A file cannot claim a name a
 * > module already registered (`queue work`, `migrations run`): that throws
 * > `DiscoveryException` at boot in every mode. In plugin debug mode, a file
 * > whose name is the start of a module's command (`queue.php` beside the
 * > module's `queue work`) throws `\InvalidArgumentException` naming both.
 *
 * A discovered file that returns anything other than a {@see Command} throws
 * `DiscoveryException`.
 *
 * WP-CLI enforces a command's arguments, so the module builds the synopsis from
 * the `## OPTIONS` section of the `handle()` docblock: every line that is
 * itself an argument (`<name>`, `[<name>...]`, `[--flag]`, `[--key=<key>]`)
 * counts, and a `[--no-x]` flag is registered as `[--[no-]x]`, since WP-CLI
 * would otherwise read `--no-x` as `x` set to false and refuse it. An explicit
 * `@synopsis` tag in the docblock wins over all of that. A command that lists
 * no arguments accepts none: a stray positional or flag is refused before it
 * runs.
 *
 * @setup-hook init
 */
class CLI extends Module implements Bootable {

	use WithFolderWalker;

	/**
	 * The plugin-relative directory of command files.
	 */
	const COMMANDS_ROOT = 'resources/commands';

	/**
	 * Each plugin's command names, by what claimed them: a command file, or the
	 * class a module registered.
	 *
	 * Kept per plugin rather than per CLI instance, because a module registers
	 * its commands without one.
	 *
	 * @var \WeakMap<Plugin, array<string, string>>|null
	 */
	private static ?\WeakMap $claimed_names = null;

	/**
	 * Wire (if applicable) and register an already-built command instance
	 * under a WP-CLI command name, namespaced under the plugin slug.
	 *
	 * Use this when a module of your own builds its command instances in PHP
	 * instead of shipping a file in `resources/commands/`. The command is wired and
	 * namespaced exactly as a discovered one is, and needs no file at all.
	 * `Migrations` works this way: it registers `migrations run` and
	 * `migrations list` here, so `wp {slug} migrations run` exists the moment
	 * the module is added, with nothing to generate or maintain.
	 *
	 * `$name` is plugin-relative, matching {@see walk_and_load()}'s own
	 * behavior of prefixing every discovered command with the slug -- pass
	 * only the command's own name/namespace, never the slug itself.
	 *
	 * Only instances of {@see Command} are passed to
	 * {@see \Zestry\WPToolkit\Kernel\Plugin::wire()}, since the plugin it assigns is
	 * only meaningful to that base class; an instance of some other type is
	 * registered as-is, on the assumption that it exposes a compatible
	 * `handle()` method without needing to reach any module.
	 *
	 * This is a thin instance-side wrapper over {@see register_command_for()},
	 * which is `static` precisely so a module can register a command without
	 * holding -- and therefore without booting -- a CLI instance. Prefer the
	 * static form from another module; see `Migrations`.
	 *
	 * @param string $name     The command name relative to the plugin slug, e.g. `'migrations run'`.
	 * @param object $instance The command instance; wired automatically if it is a {@see Command}.
	 * @return void
	 */
	public function register_command( string $name, object $instance ): void {
		self::register_command_for( $this->get_plugin(), $name, $instance );
	}

	/**
	 * Resolve the commands root and register every command file beneath it.
	 *
	 * The configured directory is resolved through the Path module rather than
	 * used as a raw relative path, so discovery finds the plugin's commands
	 * regardless of the directory WP-CLI itself was invoked from.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function register_commands(): void {
		// Resolve relative to the plugin root so discovery does not depend on the CWD.
		$root_dir = $this->with( Path::class )->get_plugin_path( self::COMMANDS_ROOT );

		if ( ! \is_dir( $root_dir ) ) {
			// No directory, no commands: this plugin has none of these yet.
			return;
		}

		$command_prefix = $this->get_plugin()->get_slug();
		$this->walk_and_load( $root_dir, $command_prefix );
	}

	/**
	 * Discover and register WP-CLI commands from the configured directory.
	 *
	 * Only runs under WP-CLI; on a normal request this is a no-op, since nothing
	 * needs command registration outside of a CLI invocation.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		if ( ! $this->get_plugin()->is_wp_cli() ) {
			return;
		}

		$this->register_commands();
	}

	/**
	 * Discover all command files and translate their directories into namespaces.
	 *
	 * Walks `$root_dir` recursively so nested directories become nested
	 * command namespaces (see the class docblock for the `cache/clear.php` example).
	 * A file's directory is derived with `dirname()`, which returns `'.'` for a file
	 * sitting directly in the command root; that value is not itself a namespace
	 * segment, so it is special-cased to an empty prefix list rather than being
	 * exploded into one.
	 *
	 * With plugin debug mode on, every command's word path is checked for
	 * namespace/leaf collisions (see {@see assert_no_namespace_collisions()})
	 * before any file is required, so a colliding layout fails with both files
	 * named and every command file still left un-required. Without it WP-CLI's
	 * own bare "can't have subcommands" error is what you get.
	 *
	 * @param string $root_dir       Absolute command directory.
	 * @param string $command_prefix First word of each registered command.
	 * @return void
	 * @throws DiscoveryException When two files resolve to one command name.
	 * @throws \InvalidArgumentException When a command name is also used as a subdirectory,
	 *                                    since WP-CLI cannot attach subcommands to a leaf command.
	 */
	private function walk_and_load( string $root_dir, string $command_prefix ): void {
		$files = $this->walk_folder( $root_dir, array( 'php' ), 0 );

		$commands = array();

		$seen = array();

		foreach ( $files as $file ) {
			// The path's own segments: a directory is a namespace and the filename
			// is the command. Lowercased only, because WP-CLI dispatches on a
			// lowercase name -- not respelled, so the file still says what it is.
			$relative = \dirname( $file );
			$prefixes = '.' === $relative ? array() : \explode( '/', $relative );
			$words    = array( $command_prefix, ...$prefixes, \strtolower( \pathinfo( $file, PATHINFO_FILENAME ) ) );
			$name     = \implode( ' ', $words );

			if ( isset( $seen[ $name ] ) ) {
				throw DiscoveryException::name_collision( 'commands', \esc_html( $name ), \esc_html( $seen[ $name ] ), \esc_html( $file ) );
			}

			$seen[ $name ] = $file;
			$commands[]    = array(
				'file'  => $file,
				'words' => $words,
			);
		}

		// A mistake in the folder, the same on every call; WP-CLI still refuses
		// it without this, only without naming both files.
		if ( $this->get_plugin()->is_plugin_debug() ) {
			$this->assert_no_namespace_collisions( $commands );
		}

		foreach ( $commands as $command ) {
			// Drop the leading plugin-slug word: register_command() (which
			// load_command() delegates to) re-adds it itself, the same as
			// every other caller of that method.
			$this->load_command(
				$root_dir . '/' . $command['file'],
				\array_slice( $command['words'], 1 )
			);
		}
	}

	/**
	 * Fail loud when one command's full name is also a namespace prefix of another.
	 *
	 * WP-CLI registers each command file as either a leaf `Subcommand` (which can
	 * never have children, per WP_CLI\Dispatcher\Subcommand::can_have_subcommands())
	 * or a `CompositeCommand` namespace (which can nest to any depth). A file at
	 * `resources/commands/test-1.php` alongside `resources/commands/test-1/test-2.php` asks WP-CLI to
	 * use the name `test-1` as both at once, which throws a bare
	 * "'wp {slug} test-1' can't have subcommands." exception with no indication of
	 * which two files are responsible. Detecting the collision here up front, across
	 * every discovered command rather than one at a time, produces a message that
	 * names both files while nothing has been `require`d yet.
	 *
	 * @param array<int, array{file: string, words: string[]}> $commands Discovered commands.
	 * @return void
	 * @throws \InvalidArgumentException When a command's word path is a strict prefix of another's.
	 */
	private function assert_no_namespace_collisions( array $commands ): void {
		foreach ( $commands as $command ) {
			foreach ( $commands as $other ) {
				if ( $command === $other ) {
					continue;
				}

				$words       = $command['words'];
				$other_words = $other['words'];

				if ( \count( $words ) >= \count( $other_words ) ) {
					continue;
				}

				if ( \array_slice( $other_words, 0, \count( $words ) ) === $words ) {
					throw new \InvalidArgumentException(
						\sprintf(
							'Command name collision: "%1$s" (%2$s) is also used as a subdirectory by "%3$s" (%4$s). '
								. 'A command file cannot share its name with a folder of commands beneath it.',
							\esc_html( \implode( ' ', $words ) ),
							\esc_html( $command['file'] ),
							\esc_html( \implode( ' ', $other_words ) ),
							\esc_html( $other['file'] )
						)
					);
				}
			}
		}
	}

	/**
	 * Require a command file, initialize supported command objects, and register it.
	 *
	 * A command file is expected to `return` an object rather than declare a class
	 * that this method instantiates itself, so a command file is free to build its
	 * instance however it needs to.
	 *
	 * A discovered file must return a {@see Command}, matching every sibling
	 * discovery module -- a near-miss (a class that forgot `extends Command`)
	 * would otherwise register unwired and fail later inside `handle()` as an
	 * uninitialized-typed-property fatal, far from the file that caused it.
	 * This is deliberately stricter than {@see register_command()}, which stays
	 * lenient because it is the documented PHP-side escape hatch for a module
	 * registering a command object it built itself.
	 *
	 * @param string   $class_path Full path to the command file.
	 * @param string[] $words      The command's full word path, already normalized, without the plugin slug.
	 * @return void
	 * @throws DiscoveryException When the file does not return a Command instance.
	 */
	private function load_command( string $class_path, array $words ): void {
		$instance = require $class_path;

		if ( ! $instance instanceof Command ) {
			throw new DiscoveryException(
				\sprintf(
					'The file "%s" must return an instance of %s. Got: %s',
					\esc_html( $class_path ),
					Command::class,
					\esc_html( \is_object( $instance ) ? $instance::class : \gettype( $instance ) )
				)
			);
		}

		// The name is not re-derived here. Discovery already computed every word
		// of it, and computing it twice is what let the two spellings disagree.
		self::add_named_command( $this->get_plugin(), \implode( ' ', $words ), $instance, $class_path );
	}

	/**
	 * Wire and register a command instance without needing a CLI instance.
	 *
	 * `static`, and taking the plugin as its first argument, so you never have
	 * to resolve the CLI module to reach it. That matters: resolving a module
	 * boots it, and booting CLI walks `resources/commands/` and registers
	 * everything under it -- work a module registering one command of its own
	 * has no reason to trigger.
	 *
	 * If you already hold a CLI instance, {@see register_command()} is the same
	 * thing without the first argument.
	 *
	 * The plugin slug is prepended here rather than by the caller, so every
	 * command name is namespaced identically whether it came from file
	 * discovery or from a module registering its own -- no caller can forget
	 * the prefix, and `$name` stays plugin-relative in both paths.
	 *
	 * A name a command file in `resources/commands/` already has is refused, and
	 * so is a command file reaching a name registered here first: WP-CLI would
	 * keep whichever came last, without a word.
	 *
	 * @param Plugin $plugin   The plugin the command belongs to; supplies wiring and the slug.
	 * @param string $name     The command name relative to the plugin slug, e.g. `'migrations run'`.
	 * @param object $instance The command instance; wired automatically if it is a {@see Command}.
	 * @return void
	 * @throws DiscoveryException When a command file or another class already has the name.
	 */
	public static function register_command_for( Plugin $plugin, string $name, object $instance ): void {
		self::add_named_command( $plugin, $name, $instance, $instance::class );
	}

	/**
	 * A command's own docblock, handed to WP-CLI explicitly.
	 *
	 * WP-CLI reads help off the callable it is given, by reflection. What it is
	 * given here is the closure above, which carries no docblock of its own, so
	 * without this `wp help {slug} {command}` has nothing to print but a name
	 * and a bare synopsis, however carefully the command is documented.
	 *
	 * The docblock is therefore read from `handle()`, where it is written, and
	 * passed as the arguments WP-CLI would otherwise derive. The synopsis is
	 * composed from the OPTIONS section rather than declared twice: an explicit
	 * `@synopsis` tag wins where a command wants one, and a command writing its
	 * argument list a second time is a command whose two lists can disagree.
	 *
	 * @param object $instance The command.
	 * @return array<string, mixed> `shortdesc`, `longdesc` and `synopsis`.
	 */
	private static function describe_command( object $instance ): array {
		$comment = ( new \ReflectionMethod( $instance, 'handle' ) )->getDocComment();

		if ( false === $comment ) {
			return array();
		}

		$doc      = new \WP_CLI\DocParser( $comment );
		$synopsis = $doc->get_synopsis();

		if ( '' === $synopsis ) {
			/*
			 * Every line of the OPTIONS section that is an argument rather than
			 * its description: `<name>`, `[<name>]`, `[--flag]`, `[--key=<key>]`,
			 * `[--[no-]flag]`, and `[--<field>=<value>]`, which is WP-CLI's own
			 * spelling for a command that accepts arguments it cannot list.
			 *
			 * A letter or a `<` after the dashes, which is what tells an
			 * argument from the `---` that fences a list of accepted values.
			 * Getting that wrong is not cosmetic: a synopsis WP-CLI can parse is
			 * also a synopsis it *enforces*, so a stray token refuses the
			 * command with "Parameter errors" before it runs -- and so does a
			 * token it misses. A repeating `<name>...` must reach it with its
			 * dots, or the second value is "Too many positional arguments".
			 */
			$tokens = array();

			\preg_match_all(
				'/^(\[?<[^>]+>(?:\.\.\.)?\]?|\[--\[no-\][a-z][a-z0-9-]*\]|\[?--[a-z<][^\s\]]*\]?)$/m',
				$doc->get_longdesc(),
				$tokens
			);

			/*
			 * WP-CLI reads `--no-x` as `x` set to false before it checks the
			 * synopsis, so a flag declared as `[--no-x]` is one nobody can pass:
			 * it is refused as an unknown `--x`. `[--[no-]x]` is WP-CLI's own
			 * spelling for a flag that may be negated.
			 */
			$synopsis = \implode(
				' ',
				\preg_replace( '/^\[--no-([a-z][a-z0-9-]*)\]$/', '[--[no-]$1]', $tokens[1] )
			);
		}

		if ( '' === $synopsis ) {
			/*
			 * A command with no arguments to list would be registered with no
			 * synopsis, and WP-CLI accepts any arguments for a command without
			 * one: a stray `extra` ran it. An empty string counts as none, but a
			 * single space is a synopsis WP-CLI parses to nothing and enforces,
			 * so a stray positional ("Too many positional arguments") or an
			 * unknown `--flag` refuses the command before it runs. It matters
			 * most for a command that changes something.
			 */
			$synopsis = ' ';
		}

		return \array_filter(
			array(
				'shortdesc' => $doc->get_shortdesc(),
				'longdesc'  => $doc->get_longdesc(),
				'synopsis'  => $synopsis,
			)
		);
	}

	/**
	 * Wire and register a command, after claiming its name for what it came from.
	 *
	 * @param Plugin $plugin   The plugin the command belongs to.
	 * @param string $name     The command name relative to the plugin slug.
	 * @param object $instance The command instance.
	 * @param string $source   The command file, or the class registering it.
	 * @return void
	 * @throws DiscoveryException When something else already has the name.
	 */
	private static function add_named_command( Plugin $plugin, string $name, object $instance, string $source ): void {
		self::claim_name( $plugin, $plugin->get_namespaced_name( $name, ' ' ), $source );

		if ( ! \is_subclass_of( $instance, Command::class ) ) {
			\WP_CLI::add_command( $plugin->get_namespaced_name( $name, ' ' ), array( $instance, 'handle' ) );

			return;
		}

		// Wire the command so it behaves like a module: the plugin is assigned,
		// so `with()` works before WP-CLI invokes handle().
		$plugin->wire( $instance );

		// Wired first, so is_enabled() can reach a module with `with()`. A command
		// switched off is never added, so `wp help` does not list it either.
		if ( ! $instance->is_enabled() ) {
			return;
		}

		/*
		 * Registered as a closure rather than the bare `handle` callable so the
		 * invocation's arguments reach the instance before it runs: prompt
		 * helpers such as confirm() read `--yes` off them, and a helper several
		 * calls deep would otherwise need every caller in between to thread the
		 * arguments through purely to pass them on.
		 *
		 * Bound to the command so the instance stays reachable from the
		 * registered callable -- `( new ReflectionFunction( $callable ) )
		 * ->getClosureThis()` -- which a bare `use` capture would hide.
		 */
		$callable = Closure::bind(
			function ( array $args, array $assoc_args ): void {
				$this->set_arguments( $args, $assoc_args );
				$this->handle( $args, $assoc_args );
			},
			$instance,
			$instance
		);

		\WP_CLI::add_command(
			$plugin->get_namespaced_name( $name, ' ' ),
			$callable,
			self::describe_command( $instance )
		);
	}

	/**
	 * Record a command name, refusing one something else already has.
	 *
	 * The same file or class claiming a name again is not a collision: a module
	 * built a second time registers its commands again.
	 *
	 * In plugin debug mode it also refuses a name that is the start of another,
	 * such as `queue` beside `queue work`: WP-CLI refuses that too, as a command
	 * that cannot have subcommands, but without naming either side.
	 *
	 * @param Plugin $plugin The plugin the command belongs to.
	 * @param string $name   The full command name, slug included.
	 * @param string $source The command file, or the class registering it.
	 * @return void
	 * @throws DiscoveryException When something else already has the name.
	 * @throws \InvalidArgumentException When one name is the start of another, in plugin debug mode.
	 */
	private static function claim_name( Plugin $plugin, string $name, string $source ): void {
		self::$claimed_names ??= new \WeakMap();

		$names = self::$claimed_names[ $plugin ] ?? array();

		if ( isset( $names[ $name ] ) && $names[ $name ] !== $source ) {
			throw DiscoveryException::name_collision( 'commands', \esc_html( $name ), \esc_html( $names[ $name ] ), \esc_html( $source ) );
		}

		if ( $plugin->is_plugin_debug() ) {
			foreach ( $names as $other => $other_source ) {
				if ( $other_source === $source ) {
					continue;
				}

				$is_start = \str_starts_with( $other . ' ', $name . ' ' ) || \str_starts_with( $name . ' ', $other . ' ' );

				if ( $is_start && $other !== $name ) {
					[ $leaf, $leaf_source, $longer, $longer_source ] = \strlen( $name ) < \strlen( $other )
						? array( $name, $source, $other, $other_source )
						: array( $other, $other_source, $name, $source );

					throw new \InvalidArgumentException(
						\sprintf(
							'Command name collision: "%1$s" (%2$s) is also the start of "%3$s" (%4$s). A command cannot have subcommands, so one name cannot be both.',
							\esc_html( $leaf ),
							\esc_html( $leaf_source ),
							\esc_html( $longer ),
							\esc_html( $longer_source )
						)
					);
				}
			}
		}

		$names[ $name ]                 = $source;
		self::$claimed_names[ $plugin ] = $names;
	}
}
