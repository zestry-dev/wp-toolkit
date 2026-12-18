<?php

/**
 * Core API: Module exception base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel\Exceptions;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a module is listed wrongly, cannot be found, or fails to start.
 *
 * Catch this to handle any error while declaring, building or booting a module,
 * without catching unrelated runtime exceptions.
 *
 * `Plugin` throws it directly in these cases:
 *
 * - `bootstrap.php` cannot be read. These cases fail:
 *   - it returns something other than an array
 *   - an entry names no class
 *   - a class entry's value is not a callback
 * - Code asks for a module that `bootstrap.php` never declares.
 * - Code asks for a module before the hook it is listed under has fired.
 * - A `Bootable` module is listed with no hook key above it, so nothing would
 *   call its `on_boot()`. See {@see \Zestry\WPToolkit\Kernel\Contracts\Bootable}.
 *
 * Building a module throws the subclasses {@see ModuleNotFoundException} and
 * {@see CircularDependencyException}. File-discovery modules throw
 * {@see DiscoveryException}.
 */
class ModuleException extends \RuntimeException {

	/**
	 * Returns the exception for a class entry whose value is not a configurator.
	 *
	 * A class name keys one thing: the callback that configures it. Timing is
	 * set by the hook key the entry sits under, never inside the entry. An
	 * entry's value can therefore only be a configurator.
	 *
	 * @param string $module The module class the entry names.
	 * @param string $given  What the entry's value is instead, as a type name.
	 * @return self
	 *
	 * @internal
	 */
	public static function bootstrap_entry_shape( string $module, string $given ): self {
		return new self(
			\sprintf(
				'The `bootstrap.php` entry for %1$s is %2$s, but a class entry\'s value must be the callback that'
					. ' configures it: `%1$s::class => static function ( $module ) { ... }`. To set when a module'
					. ' boots, list its entry under a hook key, with or without a configurator: `\'init\' => array( %1$s::class )`.',
				$module,
				$given
			)
		);
	}

	/**
	 * Returns the exception for a module that no entry declares.
	 *
	 * `bootstrap.php` lists everything the plugin is made of. That list stays
	 * complete only while nothing is built without being listed. The plugin
	 * therefore refuses an undeclared class and does not construct it.
	 *
	 * @param string      $module The module class asked for.
	 * @param string|null $file   The bootstrap file the plugin reads, when it has one.
	 * @return self
	 *
	 * @internal
	 */
	public static function not_declared( string $module, ?string $file = null ): self {
		return new self(
			\sprintf(
				'%s is not declared, so nothing built it. Add it to %s, which lists everything'
					. ' this plugin builds.',
				$module,
				null === $file ? '`bootstrap.php`' : $file
			)
		);
	}

	/**
	 * Returns the exception for a module asked for before its hook fires.
	 *
	 * A module listed under a hook key cannot do its work before that hook.
	 * Building it early would bind it before what it waits for. Two examples:
	 *
	 * - It registers into a WordPress registry that does not exist yet.
	 * - It has to follow other plugins onto the same hook.
	 *
	 * The plugin refuses the request and does not build the module early. A module
	 * built at the wrong moment shows no error. It registers into an empty
	 * registry, and its feature is absent.
	 *
	 * @param string $module The module class asked for.
	 * @param string $hook   The hook it boots on. Several hooks arrive joined by "` or `".
	 * @return self
	 *
	 * @internal
	 */
	public static function not_booted_yet( string $module, string $hook ): self {
		return new self(
			\sprintf(
				'%1$s boots on `%2$s`, which has not reached that point yet. Ask for it from `%2$s` or later, or list'
					. ' it under an earlier hook key.',
				$module,
				$hook
			)
		);
	}

	/**
	 * Returns the exception for a module asked for before the plugin starts.
	 *
	 * `run()` builds the modules on `plugins_loaded`. Code that runs earlier, such
	 * as another plugin's file as it loads, finds no module yet.
	 *
	 * @param string $module      The module class asked for.
	 * @param string $loaded_hook The plugin's loaded action, which fires once every module is built.
	 * @return self
	 */
	public static function not_started_yet( string $module, string $loaded_hook ): self {
		return new self(
			\sprintf(
				'%1$s was asked for before the plugin started, which happens on `plugins_loaded`. Ask for it from'
					. ' `%2$s` or later.',
				$module,
				$loaded_hook
			)
		);
	}

	/**
	 * Returns the exception for a layer whose config or `bootstrap.php` cannot apply.
	 *
	 * A layer inside the plugin's folder throws it, because a release carries the
	 * mistake. A layer from another plugin is skipped instead, and throws it only in
	 * plugin debug mode.
	 *
	 * @param string $layer  The layer's name.
	 * @param string $reason What is wrong, as one or more sentences.
	 * @return self
	 */
	public static function layer_refused( string $layer, string $reason ): self {
		return new self( \sprintf( 'The layer "%1$s" was not applied. %2$s', $layer, $reason ) );
	}

	/**
	 * Returns the exception for a layer's module override that does not extend what it replaces.
	 *
	 * Code that asks for the replaced class relies on its methods. Only a subclass can
	 * stand in for it.
	 *
	 * @param string $override The class a layer redirects to.
	 * @param string $current  The class it replaces.
	 * @return self
	 */
	public static function override_not_subclass( string $override, string $current ): self {
		return new self(
			\sprintf(
				'%1$s replaces %2$s, but does not extend it. Make %1$s extend %2$s.',
				$override,
				$current
			)
		);
	}

	/**
	 * Returns the exception for a Bootable module whose entry gives no boot hook.
	 *
	 * The message names the two hook keys that cover almost every module. The
	 * plugin's own loaded action suits a module that needs only the rest of the
	 * plugin. `init` suits a module that WordPress does not accept earlier.
	 *
	 * @param string      $module      The module class declared without timing.
	 * @param string      $loaded_hook The plugin's own loaded action.
	 * @param string|null $file        The bootstrap file, when there is one.
	 * @return self
	 *
	 * @internal
	 */
	public static function boot_timing_undeclared( string $module, string $loaded_hook, ?string $file = null ): self {
		return new self(
			\sprintf(
				'%1$s is Bootable, so list it under the hook that should run its on_boot(), not at the top level of %2$s.'
					. ' Use `\'%3$s\' => array( %1$s::class )` to boot it once the whole plugin is up,'
					. ' or `\'init\' => array( %1$s::class )` to wait for WordPress.',
				$module,
				null === $file ? 'the entry declaring it' : $file,
				$loaded_hook
			)
		);
	}
}
