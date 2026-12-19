<?php

/**
 * DevTools API: DevToolsMap class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;
use Zestry\WPToolkit\DevTools\Abstracts\ModuleDevTools;
use Zestry\WPToolkit\Kernel\Abstracts\Module;

/**
 * Finds the development tooling of each module a running plugin has built.
 *
 * The toolkit's own map is `src/DevTools/devtools.php`. A plugin adds to it, or
 * replaces an entry, in a `.dev-tools.config.php` at its root:
 *
 * ```
 * return array(
 *     'modules' => array(
 *         Reports::class => ReportsDevTools::class,
 *     ),
 * );
 * ```
 *
 * The file and the classes it names are for development only. List them in
 * `.distignore`, and load the classes through Composer's `autoload-dev`.
 */
class DevToolsMap extends Module {

	/**
	 * The plugin's own map, at its root.
	 */
	const CONFIG_FILE = '.dev-tools.config.php';

	/**
	 * Every module the running plugin has built and has tooling for.
	 *
	 * The result is in map order: the toolkit's modules first, then the plugin's
	 * own. A module the plugin never declared, or has not built yet on this
	 * request, is left out.
	 *
	 * @param string $plugin_root Absolute path to the plugin's root.
	 * @return array<string, array{tools: ModuleDevTools, module: object}> Keyed by the plugin's class name.
	 * @throws \RuntimeException When the plugin's map is not an array, or names a class that is not tooling.
	 */
	public function get_live_tools( string $plugin_root ): array {
		$running = $this->with( RuntimePlugin::class )->get( $plugin_root );

		if ( null === $running ) {
			return array();
		}

		$found = array();

		foreach ( $this->get_toolkit_map() as $class_name => $tools ) {
			$module = $this->with( RuntimePlugin::class )->get_module( $plugin_root, $class_name );

			if ( null !== $module ) {
				$found[ $module::class ] = array( $tools, $module );
			}
		}

		foreach ( $this->get_plugin_map( $plugin_root ) as $class_name => $tools ) {
			// A key naming this package's class means the plugin's copy of it.
			$module = Copier::get_relative_class( $class_name ) === $class_name
				? $this->get_built( $running, $class_name )
				: $this->with( RuntimePlugin::class )->get_module( $plugin_root, $class_name );

			if ( null === $module ) {
				continue;
			}

			$found[ $module::class ] = array( $tools, $module );
		}

		$live = array();

		foreach ( $found as $class_name => [ $tools, $module ] ) {
			$live[ $class_name ] = array(
				'tools'  => $this->get_plugin()->wire( new $tools() ),
				'module' => $module,
			);
		}

		return $live;
	}

	/**
	 * Every `wp zt make` type, keyed by the word after `make`.
	 *
	 * The toolkit's types come first, then the plugin's own. A plugin entry that
	 * replaces a toolkit module's tooling replaces that module's types too.
	 *
	 * @param string|null $plugin_root Absolute path to the plugin's root, or null outside a plugin.
	 * @return array<string, class-string<MakeCommand>>
	 * @throws \RuntimeException When a tooling class cannot list its types, a listed class is not a `MakeCommand`, or two types share a word.
	 */
	public function get_make_commands( ?string $plugin_root ): array {
		$tools = array();

		foreach ( $this->get_toolkit_map() as $class_name => $class_tools ) {
			$tools[ $this->get_plugin_class_name( $plugin_root, $class_name ) ] = $class_tools;
		}

		foreach ( null === $plugin_root ? array() : $this->get_plugin_map( $plugin_root ) as $class_name => $class_tools ) {
			$tools[ $this->get_plugin_class_name( $plugin_root, $class_name ) ] = $class_tools;
		}

		$types  = array();
		$owners = array();

		foreach ( $tools as $class_tools ) {
			try {
				$commands = ( new $class_tools() )->get_make_commands();
			} catch ( \Throwable $exception ) {
				throw new \RuntimeException(
					\sprintf( '%1$s cannot list its `make` types: %2$s', \esc_html( $class_tools ), \esc_html( $exception->getMessage() ) ),
					0,
					$exception // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the previous exception, not output.
				);
			}

			foreach ( $commands as $command ) {
				// Checking the class loads it, and a class that does not parse is an Error.
				try {
					$is_command = \is_string( $command ) && \is_subclass_of( $command, MakeCommand::class ) && ( new \ReflectionClass( $command ) )->isInstantiable();
					$type       = $is_command ? $command::get_type() : '';
				} catch ( \Throwable $exception ) {
					throw new \RuntimeException(
						\sprintf( '%1$s lists %2$s as a `make` type, which cannot be loaded: %3$s', \esc_html( $class_tools ), \esc_html( (string) $command ), \esc_html( $exception->getMessage() ) ),
						0,
						$exception // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the previous exception, not output.
					);
				}

				if ( ! $is_command ) {
					throw new \RuntimeException(
						\sprintf(
							'%1$s lists %2$s as a `make` type, which is not a class extending %3$s that can be built.',
							\esc_html( $class_tools ),
							\esc_html( \is_string( $command ) ? $command : \gettype( $command ) ),
							MakeCommand::class
						)
					);
				}

				if ( isset( $types[ $type ] ) ) {
					throw new \RuntimeException(
						\sprintf(
							'Two `make` types are named "%1$s": %2$s, listed by %3$s, and %4$s, listed by %5$s. Rename one.',
							\esc_html( $type ),
							\esc_html( $types[ $type ] ),
							\esc_html( $owners[ $type ] ),
							\esc_html( $command ),
							\esc_html( $class_tools )
						)
					);
				}

				$types[ $type ]  = $command;
				$owners[ $type ] = $class_tools;
			}
		}

		return $types;
	}

	/**
	 * The plugin's own map, from its `.dev-tools.config.php`.
	 *
	 * @param string $plugin_root Absolute path to the plugin's root.
	 * @return array<string, class-string<ModuleDevTools>> Module class => tooling class.
	 * @throws \RuntimeException When the file cannot be read, returns no `modules` array, or names a class that is not tooling or does not load.
	 */
	public function get_plugin_map( string $plugin_root ): array {
		$file = \rtrim( $plugin_root, '/\\' ) . '/' . self::CONFIG_FILE;

		if ( ! \is_file( $file ) ) {
			return array();
		}

		// A parse error here would end every `wp` command run in the plugin.
		try {
			$config = require $file;
		} catch ( \Throwable $exception ) {
			throw new \RuntimeException(
				\sprintf( '%1$s cannot be read: %2$s', \esc_html( self::CONFIG_FILE ), \esc_html( $exception->getMessage() ) ),
				0,
				$exception // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the previous exception, not output.
			);
		}

		if ( ! \is_array( $config ) || ! \is_array( $config['modules'] ?? array() ) ) {
			throw new \RuntimeException(
				\sprintf( '%s must return an array, with the map under `modules`.', \esc_html( self::CONFIG_FILE ) )
			);
		}

		// Checking each entry loads its class, and a class that does not parse is an Error.
		try {
			return $this->check_map( $config['modules'] ?? array(), self::CONFIG_FILE );
		} catch ( \Error $exception ) {
			throw new \RuntimeException(
				\sprintf( 'A class %1$s maps cannot be loaded: %2$s', \esc_html( self::CONFIG_FILE ), \esc_html( $exception->getMessage() ) ),
				0,
				$exception // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the previous exception, not output.
			);
		}
	}

	/**
	 * Whether a tooling class is one of the toolkit's own.
	 *
	 * `wp zt update` brings those in step with the module copies. A plugin's own
	 * tooling is the plugin's to fix.
	 *
	 * @param object $tools A tooling instance.
	 * @return bool
	 */
	public function is_toolkit_tools( object $tools ): bool {
		return \in_array( $tools::class, $this->get_toolkit_map(), true );
	}

	/**
	 * The toolkit's own map.
	 *
	 * @return array<string, class-string<ModuleDevTools>> Module class => tooling class.
	 */
	private function get_toolkit_map(): array {
		// Beside this class, whichever plugin built it: the map belongs to the package.
		return $this->check_map( require __DIR__ . '/devtools.php', 'src/DevTools/devtools.php' );
	}

	/**
	 * The name a plugin gives a toolkit class: its copy's, when it has a `zestry.json`.
	 *
	 * A class outside this package is the plugin's own and keeps its name.
	 *
	 * @param string|null $plugin_root Absolute path to the plugin's root, or null.
	 * @param string      $class_name  This package's name for the class.
	 * @return string
	 */
	private function get_plugin_class_name( ?string $plugin_root, string $class_name ): string {
		$is_own = Copier::get_relative_class( $class_name ) === $class_name;

		if ( $is_own || null === $plugin_root || ! $this->with( ZestryConfig::class )->exists( $plugin_root ) ) {
			return $class_name;
		}

		$namespace = $this->with( ZestryConfig::class )->read( $plugin_root )['namespace'];

		return Copier::get_target_namespace( $namespace ) . '\\' . Copier::get_relative_class( $class_name );
	}

	/**
	 * Check that every value of a map is a tooling class.
	 *
	 * @param array<mixed, mixed> $map    The map as written.
	 * @param string              $source Where it is written, for the message.
	 * @return array<string, class-string<ModuleDevTools>>
	 * @throws \RuntimeException When a value is not a tooling class.
	 */
	private function check_map( array $map, string $source ): array {
		foreach ( $map as $module => $tools ) {
			if ( ! \is_string( $module ) || ! \is_string( $tools ) || ! \is_subclass_of( $tools, ModuleDevTools::class ) ) {
				throw new \RuntimeException(
					\sprintf(
						'%1$s maps %2$s to %3$s, which is not a class extending %4$s. Check the class name, and that Composer can load it.',
						\esc_html( $source ),
						\esc_html( \is_string( $module ) ? $module : \gettype( $module ) ),
						\esc_html( \is_string( $tools ) ? $tools : \gettype( $tools ) ),
						ModuleDevTools::class
					)
				);
			}
		}

		return $map;
	}

	/**
	 * The plugin's built instance of a class, or null.
	 *
	 * @param object $running    The running plugin.
	 * @param string $class_name The module class, as the plugin names it.
	 * @return object|null
	 */
	private function get_built( object $running, string $class_name ): ?object {
		if ( ! \class_exists( $class_name ) || ! \method_exists( $running, 'get' ) ) {
			return null;
		}

		try {
			$module = $running->get( $class_name );
		} catch ( \RuntimeException $exception ) {
			// Not declared, or not built yet on this request.
			unset( $exception );
			return null;
		}

		return \is_object( $module ) ? $module : null;
	}
}
