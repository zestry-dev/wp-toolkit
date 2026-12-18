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

use Zestry\WPToolkit\DevTools\Abstracts\ModuleDevTools;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Modules\Path;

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
			$module = $this->get_built( $running, $class_name );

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
	 * The plugin's own map, from its `.dev-tools.config.php`.
	 *
	 * @param string $plugin_root Absolute path to the plugin's root.
	 * @return array<string, class-string<ModuleDevTools>> Module class => tooling class.
	 * @throws \RuntimeException When the file returns no `modules` array, or names a class that is not tooling.
	 */
	public function get_plugin_map( string $plugin_root ): array {
		$file = \rtrim( $plugin_root, '/\\' ) . '/' . self::CONFIG_FILE;

		if ( ! \is_file( $file ) ) {
			return array();
		}

		$config = require $file;

		if ( ! \is_array( $config ) || ! \is_array( $config['modules'] ?? array() ) ) {
			throw new \RuntimeException(
				\sprintf( '%s must return an array, with the map under `modules`.', \esc_html( self::CONFIG_FILE ) )
			);
		}

		return $this->check_map( $config['modules'] ?? array(), self::CONFIG_FILE );
	}

	/**
	 * The toolkit's own map.
	 *
	 * @return array<string, class-string<ModuleDevTools>> Module class => tooling class.
	 */
	private function get_toolkit_map(): array {
		return $this->check_map( require $this->with( Path::class )->get_plugin_path( 'src/DevTools/devtools.php' ), 'src/DevTools/devtools.php' );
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
