<?php

/**
 * DevTools command: `wp zt make command`
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Make;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;

/**
 * `wp zt make command <name>`: generates a WP-CLI command.
 */
final class MakeCliCommand extends MakeCommand {

	/**
	 * Generate a new WP-CLI command.
	 *
	 * The CLI module discovers it. At boot it walks your `resources/commands/`
	 * directory at any depth and requires every file in it. Writing the file is
	 * the whole registration.
	 *
	 * The module registers the `Command` each file returns under your plugin's
	 * slug. `resources/commands/greet.php` becomes `wp {slug} greet`, and nested
	 * directories become nested command namespaces.
	 *
	 * `handle()` throws until you write it.
	 *
	 * Needs the `cli` module. If the plugin has none, the command offers to add it.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The local name, e.g. 'greet'. It becomes the filename (`{name}.php`)
	 * under `resources/commands/`. It may include `/` to nest the command
	 * under a command namespace, e.g. 'cache/clear'.
	 *
	 * A name is a leaf command or a command namespace, never both, because
	 * WP-CLI cannot attach subcommands to a command. So
	 * `resources/commands/cache.php` and `resources/commands/cache/` exclude
	 * each other, and the command refuses to write the second.
	 *
	 *
	 * [--yes]
	 * : Overwrite an existing file without asking, for an unattended run.
	 *
	 * [--extends=<class>]
	 * : Base the file on a class from `wp zt make abstract`, such as
	 * `EntityField`. A bare name is looked for in your `Abstracts` namespace. The
	 * file stubs only the methods that class leaves abstract.
	 *
	 * [--layer=<name>]
	 * : Write the command into a layer's folder instead, such as
	 * `extras/resources/commands/`. `wp zt make layer` sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate a WP-CLI command at resources/commands/greet.php.
	 *     $ wp zt make command greet
	 *     Success: Created resources/commands/greet.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	public function get_base_class(): ?string {
		return 'Modules\CLI\Command';
	}

	protected function get_stub(): string {
		return 'command.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/commands';
	}

	/**
	 * Add CLI's own leaf/namespace naming rule on top of the generic filesystem checks.
	 *
	 * A name is either a subdirectory (a command namespace) or a leaf command
	 * file, never both. WP-CLI's Subcommand can never have subcommands attached.
	 * The collision guard in {@see \Zestry\WPToolkit\Modules\CLI\CLI} enforces
	 * the same rule at discovery time.
	 *
	 * This collision is not a filesystem conflict. `resources/commands/test-1.php`
	 * and `resources/commands/test-1/` coexist on disk. The command therefore
	 * checks for it explicitly, because `is_dir()` and `is_file()` do not find it.
	 *
	 * @param string $plugin_root   Absolute path to the consuming plugin's root.
	 * @param string $relative_path The plugin-relative destination path, for error messages.
	 * @param string $destination   Absolute path the new file would be written to.
	 * @return void
	 * @throws \InvalidArgumentException When the destination conflicts with an existing command or command namespace.
	 */
	protected function detect_collision( string $plugin_root, string $relative_path, string $destination ): void {
		parent::detect_collision( $plugin_root, $relative_path, $destination );

		// A leaf command file already claims one of the destination's namespace
		// segments: "test-1/test-2.php" while "test-1.php" is a command. The loop
		// stops at the plugin root, since nothing above it is in the command tree.
		$root      = \rtrim( $plugin_root, '/\\' );
		$directory = \dirname( $destination );
		while ( \str_starts_with( $directory, $root ) && $directory !== $root ) {
			$leaf_sibling = $directory . '.php';
			if ( \is_file( $leaf_sibling ) ) {
				throw new \InvalidArgumentException(
					'Cannot create "' . \esc_html( $relative_path ) . '": "' . \esc_html( $leaf_sibling ) . '" is already registered as a command '
						. 'and cannot also be used as a command namespace.'
				);
			}

			$directory = \dirname( $directory );
		}

		// The destination itself is already a namespace: "test-1.php" while
		// "test-1/" holds command files.
		$namespace_sibling = \substr( $destination, 0, -\strlen( '.php' ) );
		if ( \is_dir( $namespace_sibling ) ) {
			throw new \InvalidArgumentException(
				'Cannot create "' . \esc_html( $relative_path ) . '": "' . \esc_html( $namespace_sibling ) . '" already exists as a command '
					. 'namespace and cannot also be used as a command name.'
			);
		}
	}

	public static function get_type(): string {
		return 'command';
	}
}
