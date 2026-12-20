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

/**
 * Discovers plugin WP-CLI commands and registers them with WP-CLI.
 *
 * A commands directory contains one PHP file per command, each returning a
 * {@see Command} instance. The module registers every file it finds under the
 * plugin slug. You write no `WP_CLI::add_command()` call.
 *
 * @example Arguments in the docblock
 * `wp zt make command greet` writes the file `resources/commands/greet.php`,
 * which you run as `wp plugin-slug greet Alice`. Its `handle()` docblock lists
 * the arguments WP-CLI enforces. Here `<name>` is required and `[--yes]` is
 * allowed:
 *
 * ```
 * ## OPTIONS
 *
 * <name>
 * : Who to greet.
 *
 * [--yes]
 * : Skip the confirmation.
 * ```
 *
 * ## Subdirectories
 *
 * Command files can sit in subdirectories. A file at
 * `resources/commands/cache/clear.php` registers as `plugin-slug cache clear`,
 * where `plugin-slug` is your plugin slug.
 *
 * ## Arguments
 *
 * The module builds the command's synopsis, WP-CLI's argument list, from the
 * `## OPTIONS` section of the `handle()` docblock:
 *
 * - Every line that is itself an argument counts: `<name>`, `[<name>...]`,
 *   `[--flag]` and `[--key=<key>]`.
 * - A `[--no-x]` flag is registered as `[--[no-]x]`. WP-CLI would otherwise read
 *   `--no-x` as `x` set to false and refuse it.
 * - An explicit `@synopsis` tag in the docblock wins over all of that.
 * - A command that lists no arguments accepts none. WP-CLI refuses a stray
 *   positional argument or flag before the command runs.
 *
 * ## Name collisions
 *
 * > [!IMPORTANT]
 * > **A name can be a command or a namespace, never both.** WP-CLI does not let
 * > a command have subcommands, so `resources/commands/cache.php` cannot sit
 * > beside a `resources/commands/cache/` directory. Make `cache` either a
 * > command or the namespace that holds `cache clear`.
 *
 * Plugin debug mode (the `{SLUG}_DEBUG` constant, see
 * {@see \Zestry\WPToolkit\Kernel\Plugin::is_plugin_debug()}) decides how a
 * collision shows:
 *
 * - **Debug on:** discovery checks before loading anything and throws
 *   `\InvalidArgumentException` naming both files.
 * - **Debug off:** WP-CLI's own "can't have subcommands" error stops the `wp`
 *   invocation, without naming the files.
 *
 * Some toolkit modules register commands too, such as `queue work` and
 * `migrations run`. Don't name a file the same:
 *
 * - A file cannot claim a name that a module already registered. That throws
 *   `DiscoveryException` at boot in every mode.
 * - In plugin debug mode, a file named for the start of a module's command
 *   throws `\InvalidArgumentException` naming both. An example is `queue.php`
 *   beside `queue work`.
 *
 * A discovered file that returns anything other than a {@see Command} throws
 * `DiscoveryException`.
 *
 * @setup-hook init
 */
class CLI extends Module implements Bootable {

	/**
	 * The plugin-relative directory of command files.
	 */
	const COMMANDS_ROOT = 'resources/commands';

	/**
	 * Each plugin's command names, by what claimed them.
	 *
	 * The claimant is a command file, or the class a module registered. The map is
	 * kept per plugin, not per CLI instance, because a module registers its commands
	 * without a CLI instance.
	 *
	 * @var \WeakMap<Plugin, array<string, string>>|null
	 */
	private static ?\WeakMap $claimed_names = null;

	/**
	 * Register a command instance under a WP-CLI name, namespaced to the plugin slug.
	 *
	 * For module authors. Registers a command a module built in PHP, with no file
	 * in `resources/commands/`. `Migrations` registers `migrations run` and
	 * `migrations list` this way.
	 *
	 * `$name` is relative to the plugin: pass the command's own name or
	 * namespace, never the slug. An instance of another type than {@see Command}
	 * registers as it is. It must expose a compatible `handle()` method that
	 * reaches no module.
	 *
	 * This method wraps {@see register_command_for()}. From another module, prefer
	 * the static form, which needs no CLI instance.
	 *
	 * @param string $name     The command name relative to the plugin slug, e.g. `'migrations run'`.
	 * @param object $instance The command instance; wired automatically if it is a {@see Command}.
	 * @return void
	 */
	public function register_command( string $name, object $instance ): void {
		self::register_command_for( $this->get_plugin(), $name, $instance );
	}

	/**
	 * Every command this plugin registered, with what registered it.
	 *
	 * A name is the full command, slug included, such as `acme sync`. What
	 * registered it is the command file, or the class of the module that
	 * registered it in PHP.
	 *
	 * Commands register only under WP-CLI, so the list is empty anywhere else.
	 *
	 * @return array<string, string> Full command name => file or class.
	 */
	public function get_registered_commands(): array {
		return self::$claimed_names[ $this->get_plugin() ] ?? array();
	}

	/**
	 * Find the commands root and register every command file beneath it.
	 *
	 * The method reads the folder in every layer. Discovery finds your commands
	 * from whatever directory you invoke WP-CLI.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function register_commands(): void {
		// Every layer's commands, resolved from each layer's folder, so discovery does not depend on the CWD.
		// A folder no layer has means no commands yet.
		$files = $this->get_plugin()->get_layers()->find_files( self::COMMANDS_ROOT, array( 'php' ), 0 );

		$this->load_all( $files, $this->get_plugin()->get_slug() );
	}

	/**
	 * Discover and register WP-CLI commands from the configured directory.
	 *
	 * Runs only under WP-CLI, on `wp_loaded`. On a normal request it does nothing.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		if ( ! $this->get_plugin()->is_wp_cli() ) {
			return;
		}

		// Modules built after this one register their commands in PHP. Walking the files once WordPress
		// has loaded lets those names be claimed first, so an add-on's file gives way before WP-CLI sees it.
		if ( \did_action( 'wp_loaded' ) ) {
			$this->register_commands();
		} else {
			\add_action( 'wp_loaded', $this->register_commands( ... ) );
		}
	}

	/**
	 * Discover all command files and translate their directories into namespaces.
	 *
	 * The files come from every layer, and nested directories become nested
	 * command namespaces (see the class docblock for `cache/clear.php`).
	 * `dirname()` returns `'.'` for a file directly in the command root. That is not
	 * a namespace segment, so the method turns it into an empty prefix list.
	 *
	 * With plugin debug mode on, the method checks the word paths for collisions
	 * before it requires any file. See {@see assert_no_namespace_collisions()}.
	 *
	 * - A colliding layout fails naming both files.
	 * - Without debug mode you get WP-CLI's own "can't have subcommands" error.
	 *
	 * @param array<string, string> $files          Absolute command files, by path relative to the commands folder.
	 * @param string                $command_prefix First word of each registered command.
	 * @return void
	 * @throws DiscoveryException When two files resolve to one command name.
	 * @throws \InvalidArgumentException When a command name is also used as a subdirectory,
	 *                                    since WP-CLI cannot attach subcommands to a leaf command.
	 */
	private function load_all( array $files, string $command_prefix ): void {
		$commands = array();

		foreach ( $files as $file => $absolute ) {
			$file = (string) $file;

			// The path's segments: a directory is a namespace and the filename is the
			// command. The name is only lowercased, because WP-CLI dispatches on a
			// lowercase name. It is not respelled, so the file still says what it is.
			$relative = \dirname( $file );
			$prefixes = '.' === $relative ? array() : \explode( '/', $relative );
			$words    = array( $command_prefix, ...$prefixes, \strtolower( \pathinfo( $file, PATHINFO_FILENAME ) ) );
			$name     = \implode( ' ', $words );

			if ( isset( $commands[ $name ] ) ) {
				// Outside debug, an add-on's command is left out rather than stopping WP-CLI.
				$keep = $this->get_plugin()->get_layers()->settle_name_clash( $commands[ $name ]['absolute'], $absolute, $name );

				if ( null === $keep ) {
					throw DiscoveryException::name_collision( 'commands', \esc_html( $name ), \esc_html( $commands[ $name ]['file'] ), \esc_html( $file ) );
				}

				if ( $keep !== $absolute ) {
					continue;
				}
			}

			$commands[ $name ] = array(
				'file'     => $file,
				'absolute' => $absolute,
				'words'    => $words,
			);
		}

		$commands = $this->settle_namespace_clashes( $commands );

		// A mistake in the folder is the same on every call. WP-CLI refuses it
		// without this check too, but without naming both files.
		if ( $this->get_plugin()->is_plugin_debug() ) {
			$this->assert_no_namespace_collisions( $commands );
		}

		foreach ( $commands as $command ) {
			// Drop the leading plugin-slug word: the registration adds it again, as
			// it does for every other caller.
			$this->load_command(
				$command['absolute'],
				\array_slice( $command['words'], 1 )
			);
		}
	}

	/**
	 * Drops an add-on's command whose name is the start of another's, outside debug.
	 *
	 * WP-CLI throws for every `wp` command when a leaf gains a subcommand. An
	 * add-on's `cache.php` beside the plugin's `cache/` folder would do that, so
	 * the add-on's command is left out. A clash among the plugin's own files is left
	 * for {@see assert_no_namespace_collisions()}.
	 *
	 * @param array<string, array{file: string, absolute: string, words: string[]}> $commands Each command, by full name.
	 * @return array<string, array{file: string, absolute: string, words: string[]}>
	 */
	private function settle_namespace_clashes( array $commands ): array {
		foreach ( $commands as $name => $command ) {
			// Each shorter name this one starts with, the plugin slug's word kept.
			for ( $length = \count( $command['words'] ) - 1; $length >= 2; $length-- ) {
				$prefix = \implode( ' ', \array_slice( $command['words'], 0, $length ) );

				if ( ! isset( $commands[ $prefix ], $commands[ $name ] ) ) {
					continue;
				}

				$keep = $this->get_plugin()->get_layers()->settle_name_clash( $commands[ $prefix ]['absolute'], $command['absolute'], $prefix );

				if ( null !== $keep ) {
					unset( $commands[ $keep === $command['absolute'] ? $prefix : $name ] );
				}
			}
		}

		return $commands;
	}

	/**
	 * Throw when one command's full name is also a namespace prefix of another.
	 *
	 * WP-CLI registers each command file as a leaf `Subcommand` or as a
	 * `CompositeCommand` namespace.
	 *
	 * - A leaf can never have children, see
	 *   `WP_CLI\Dispatcher\Subcommand::can_have_subcommands()`.
	 * - A namespace can nest to any depth.
	 *
	 * A file at `resources/commands/test-1.php` beside
	 * `resources/commands/test-1/test-2.php` uses the name `test-1` as both. WP-CLI
	 * then throws "'wp {slug} test-1' can't have subcommands." without naming the
	 * files. This method checks every discovered command before anything is
	 * `require`d, and throws a message that names both files.
	 *
	 * @param array<int, array{file: string, absolute: string, words: string[]}> $commands Discovered commands.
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
	 * Require a command file, wire the command and register it.
	 *
	 * A discovered file must return a {@see Command}, as in every discovery module. A
	 * class without `extends Command` would register unwired and fail later inside
	 * `handle()`, far from its file. {@see register_command()} is less strict: it
	 * accepts any object, for a module that builds its own command.
	 *
	 * @param string   $class_path Full path to the command file.
	 * @param string[] $words      The command's full word path, already normalized, without the plugin slug.
	 * @return void
	 * @throws DiscoveryException When the file does not return a Command instance.
	 */
	private function load_command( string $class_path, array $words ): void {
		$instance = require $class_path;

		if ( ! $instance instanceof Command ) {
			// An add-on's broken file is left out, outside plugin debug mode.
			if ( $this->get_plugin()->get_layers()->give_way( $class_path ) ) {
				return;
			}

			throw new DiscoveryException(
				\sprintf(
					'The file "%s" must return an instance of %s. Got: %s',
					\esc_html( $class_path ),
					Command::class,
					\esc_html( \is_object( $instance ) ? $instance::class : \gettype( $instance ) )
				)
			);
		}

		// Do not derive the name again. Discovery already computed every word, and
		// computing it twice let the two spellings disagree.
		self::add_named_command( $this->get_plugin(), \implode( ' ', $words ), $instance, $class_path );
	}

	/**
	 * Wire and register a command instance without a CLI instance.
	 *
	 * For module authors. The method is `static` and takes the plugin first, so
	 * you never resolve the CLI module to reach it.
	 *
	 * If you already hold a CLI instance, {@see register_command()} does the same
	 * without the first argument.
	 *
	 * The method adds the plugin slug, and `$name` stays relative to the plugin.
	 * It throws a `DiscoveryException` when a command file has the name, or later
	 * reaches it, so a clash fails loudly. WP-CLI would otherwise keep the last
	 * one without a message.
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
	 * A command's own docblock, passed to WP-CLI explicitly.
	 *
	 * WP-CLI reads help from the callable it receives. That callable is the
	 * closure in {@see add_named_command()}, which has no docblock. Without this
	 * method, `wp help {slug} {command}` would print only a name and a bare
	 * synopsis.
	 *
	 * The method reads the docblock from `handle()`. It composes the synopsis from
	 * the OPTIONS section, so you list the arguments once. An explicit `@synopsis`
	 * tag wins.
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
			 * Take every OPTIONS line that is an argument: `<name>`, `[--flag]`,
			 * `[--key=<key>]`, `[--[no-]flag]` and `[--<field>=<value>]`. A letter or `<`
			 * after the dashes tells an argument from the `---` that fences accepted
			 * values. WP-CLI enforces the synopsis, so a stray token, a missed
			 * token or a `<name>...` without its dots refuses the command.
			 */
			$tokens = array();

			\preg_match_all(
				'/^(\[?<[^>]+>(?:\.\.\.)?\]?|\[--\[no-\][a-z][a-z0-9-]*\]|\[?--[a-z<][^\s\]]*\]?)$/m',
				$doc->get_longdesc(),
				$tokens
			);

			/*
			 * WP-CLI reads `--no-x` as `x` set to false before it checks the synopsis.
			 * A flag declared as `[--no-x]` is then refused as an unknown `--x`.
			 * `[--[no-]x]` is WP-CLI's spelling for a flag that may be negated.
			 */
			$synopsis = \implode(
				' ',
				\preg_replace( '/^\[--no-([a-z][a-z0-9-]*)\]$/', '[--[no-]$1]', $tokens[1] )
			);
		}

		if ( '' === $synopsis ) {
			/*
			 * WP-CLI accepts any arguments for a command with an empty synopsis. A single
			 * space parses to no arguments and is enforced, so a stray positional
			 * argument or unknown `--flag` refuses the command before it runs.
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
	 * Claim the command's name for its source, then wire and register the command.
	 *
	 * @param Plugin $plugin   The plugin the command belongs to.
	 * @param string $name     The command name relative to the plugin slug.
	 * @param object $instance The command instance.
	 * @param string $source   The command file, or the class registering it.
	 * @return void
	 * @throws DiscoveryException When something else already has the name.
	 */
	private static function add_named_command( Plugin $plugin, string $name, object $instance, string $source ): void {
		if ( ! self::claim_name( $plugin, $plugin->get_namespaced_name( $name, ' ' ), $source ) ) {
			return;
		}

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
		 * Register a closure, not the bare `handle` callable, so the arguments reach
		 * the instance before it runs. Prompt helpers such as confirm() read `--yes`
		 * from them. The closure is bound to the command, so `getClosureThis()` still
		 * returns the instance.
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
	 * Record a command name, and throw if something else already has it.
	 *
	 * The same file or class that claims a name again is not a collision. A module
	 * that is built a second time registers its commands again.
	 *
	 * In plugin debug mode the method also throws for a name that starts another,
	 * such as `queue` beside `queue work`. WP-CLI refuses that as well, because a
	 * command cannot have subcommands. It names neither side.
	 *
	 * An add-on's command that meets the plugin's this way is left out, outside
	 * plugin debug mode.
	 *
	 * @param Plugin $plugin The plugin the command belongs to.
	 * @param string $name   The full command name, slug included.
	 * @param string $source The command file, or the class registering it.
	 * @return bool False when the source is left out: an add-on's file, outside plugin debug mode.
	 * @throws DiscoveryException When something else already has the name.
	 * @throws \InvalidArgumentException When one name is the start of another, in plugin debug mode.
	 */
	private static function claim_name( Plugin $plugin, string $name, string $source ): bool {
		self::$claimed_names ??= new \WeakMap();

		$names = self::$claimed_names[ $plugin ] ?? array();

		if ( isset( $names[ $name ] ) && $names[ $name ] !== $source ) {
			// Outside debug, an add-on's command is left out, as it is for another file.
			$keep = $plugin->get_layers()->settle_name_clash( self::get_source_file( $names[ $name ] ), self::get_source_file( $source ), $name );

			if ( null === $keep ) {
				throw DiscoveryException::name_collision( 'commands', \esc_html( $name ), \esc_html( $names[ $name ] ), \esc_html( $source ) );
			}

			if ( $keep !== self::get_source_file( $source ) ) {
				return false;
			}
		}

		foreach ( $names as $other => $other_source ) {
			if ( $other_source === $source || $other === $name ) {
				continue;
			}

			$is_start = \str_starts_with( $other . ' ', $name . ' ' ) || \str_starts_with( $name . ' ', $other . ' ' );

			if ( ! $is_start ) {
				continue;
			}

			// An add-on's command gives way here too, since WP-CLI would refuse the pair for every command.
			$keep = $plugin->get_layers()->settle_name_clash( self::get_source_file( $other_source ), self::get_source_file( $source ), $name );

			if ( null !== $keep && $keep !== self::get_source_file( $source ) ) {
				return false;
			}

			if ( null === $keep && $plugin->is_plugin_debug() ) {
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

		$names[ $name ]                 = $source;
		self::$claimed_names[ $plugin ] = $names;

		return true;
	}

	/**
	 * Returns the file a command comes from.
	 *
	 * That is the command file, or the file of the class that registers it.
	 *
	 * @param string $source A command file, or a class name.
	 * @return string
	 */
	private static function get_source_file( string $source ): string {
		if ( \class_exists( $source, false ) ) {
			return (string) ( new \ReflectionClass( $source ) )->getFileName();
		}

		return $source;
	}
}
