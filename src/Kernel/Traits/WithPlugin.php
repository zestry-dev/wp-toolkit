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
 * You rarely use the trait yourself. `Command`, `AjaxAction`, `AdminPage` and
 * every other base class of a discovered file already do.
 *
 * Use it for a plain class you create yourself. Declare `implements PluginAware`
 * as well, because `wire()` refuses an object that does not. Then pass the object
 * to `$plugin->wire( $object )`.
 *
 * ```
 * use Acme\Plugin\Core\Kernel\Contracts\PluginAware;
 * use Acme\Plugin\Core\Kernel\Traits\WithPlugin;
 * use Acme\Plugin\Core\Modules\Path;
 *
 * class ReportFormatter implements PluginAware {
 *     use WithPlugin;
 *
 *     public function get_template_path(): string {
 *         return $this->with( Path::class )->get_plugin_path( 'resources/views/report.php' );
 *     }
 * }
 * ```
 *
 * `with()` is the one way to reach a dependency. The call is the same in a
 * module, a command and a page.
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
	 * The plugin knows its slug, its entry file and its headers, as
	 * {@see \Zestry\WPToolkit\Kernel\Plugin} describes. To reach another module,
	 * use {@see with()}.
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
	 * `with()` never builds a module. List it in `bootstrap.php` first, or the call
	 * throws and names the class and the file to add it to.
	 *
	 * A module listed under a hook key is not available before that hook fires.
	 * The call throws until then.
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
