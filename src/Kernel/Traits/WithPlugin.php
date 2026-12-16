<?php

/**
 * Core API: WithPlugin trait
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel\Traits;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Exceptions\ModuleException;
use Zestry\WPToolkit\Kernel\Plugin;

/**
 * Gives a class the plugin, and `with()` to reach every module through it.
 *
 * Implements the PluginAware contract. {@see \Zestry\WPToolkit\Kernel\Abstracts\Module}
 * already uses it, so every module has it.
 *
 * A class the plugin did not build uses the trait itself and is passed to
 * `$plugin->wire( $object )`. Such classes are a `Command`, an `AjaxAction`, an
 * `AdminPage` or anything else a discovered file returns. The class must also
 * declare `implements PluginAware`, because `wire()` refuses an object that does
 * not.
 *
 * ```
 * class MyAction implements PluginAware {
 *     use WithPlugin;
 *
 *     public function handle(): void {
 *         $absolute = $this->with( Path::class )->get_plugin_path( 'some/file.php' );
 *     }
 * }
 * ```
 *
 * `with()` is the one way to reach a dependency. The call is the same in a
 * module, a command and a template helper.
 */
trait WithPlugin {

	/**
	 * Plugin instance.
	 *
	 * Uninitialized until set_plugin() runs. Call set_plugin() before get_plugin()
	 * or with(): PHP throws when code reads an uninitialized typed property.
	 *
	 * @var Plugin
	 */
	private Plugin $_plugin;

	/**
	 * Set the plugin instance.
	 *
	 * @param Plugin $plugin The plugin instance.
	 * @return void
	 *
	 * @internal
	 */
	final public function set_plugin( Plugin $plugin ): void {
		$this->_plugin = $plugin;
	}

	/**
	 * Get the plugin this class belongs to.
	 *
	 * The plugin knows its slug, its entry file and its headers. To reach another
	 * module, use {@see with()}.
	 *
	 * @return Plugin The plugin instance.
	 */
	final public function get_plugin(): Plugin {
		return $this->_plugin;
	}

	/**
	 * Reach another module.
	 *
	 * Returns the shared instance of a module. Two callers that ask for `Options`
	 * receive the same instance and share its state:
	 *
	 * ```
	 * $this->with( Options::class )->get( 'api_key' );
	 * ```
	 *
	 * **List the module in `bootstrap.php` first.** Asking for a module that is not
	 * listed throws, and nothing is built because something asked for it.
	 *
	 * The message names the class and the file to add it to. `bootstrap.php` is
	 * therefore the whole list of what the plugin is made of.
	 *
	 * A module listed under a hook heading also throws when asked for before that
	 * hook has fired. Building it early would bind it before the hook it is
	 * declared to follow.
	 *
	 * @template T of object
	 * @param class-string<T> $name The module class to reach.
	 * @return T The shared instance.
	 * @throws ModuleException If it is not declared, or has not booted yet.
	 */
	final public function with( string $name ): object {
		return $this->_plugin->get( $name );
	}
}
