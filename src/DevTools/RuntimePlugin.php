<?php

/**
 * DevTools: the consuming plugin's own running instance
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Plugin;

/**
 * Finds the `Plugin` the consuming plugin built for itself, if it built one.
 *
 * Every other devtool reader answers a question from files:
 *
 * - `ZestryConfig` reads `zestry.json`.
 * - `BootstrapFile` reads `bootstrap.php`.
 * - `Copier` reads what is on disk.
 *
 * Between them they describe what a plugin is *declared* to be. A file can say
 * nothing more.
 *
 * What no file says is what the plugin *became*. A slug can be passed to the
 * constructor and appear in no configuration. The bootstrap file a plugin reads
 * is the path it passed to `bootstrap()`.
 *
 * The plugin decides both at run time, on an instance. When a `wp zt` command
 * runs, WordPress has already loaded and built the plugin. This class
 * constructs nothing and only finds the instance.
 *
 * > [!IMPORTANT]
 * > **RuntimePlugin is the only devtool reader that can return nothing.** A plugin that
 * > has not run, is not active, or builds no `Plugin` is an ordinary state, not an error.
 * > Use the result as detail a command can add, never as detail it needs.
 *
 * The separation of the two Plugin instances still holds. This class does not build your
 * plugin, resolve its modules, or run its initializers.
 * WordPress did all of that before the command dispatched, and this class
 * reads the result.
 *
 * @example Adding what the files cannot say
 * ```
 * public RuntimePlugin $runtime;
 *
 * $slug = $this->with( RuntimePlugin::class )->get_slug( $plugin_root ) ?? basename( $plugin_root );
 * ```
 */
class RuntimePlugin extends Module {

	/**
	 * The global every copied `Plugin` publishes itself into.
	 *
	 * This is a plain global, because a static would exist once per copy. Each
	 * plugin owns a rewritten `Plugin` class. Two plugins on a site therefore
	 * have two unrelated classes and two unrelated statics.
	 *
	 * `Copier` rewrites namespaces and text-domain literals, and this name is
	 * neither. The name is the same in every copy of the kernel. Every plugin on a site
	 * publishes into the same array.
	 *
	 * @var string
	 */
	public const REGISTRY = 'zestry_runtime_plugins';

	/**
	 * What the devtool calls on a running plugin, and therefore what identifies one.
	 *
	 * @var string[]
	 */
	private const REQUIRED_METHODS = array( 'get_slug', 'get_bootstrap_file' );

	/**
	 * The running plugin rooted at a directory, or null when there is none.
	 *
	 * The registry is keyed by the plugin's directory, not by slug. The slug is
	 * one of the things being asked about.
	 *
	 * {@see ConsumerPlugin::get_plugin_root()} resolves the same key from the
	 * working directory. The lookup is exact and never returns "whichever ran
	 * last".
	 *
	 * **The method identifies the plugin by its methods, never by
	 * `instanceof`.** `Copier` rewrites the namespace of every file it copies.
	 * A plugin therefore publishes its own `Acme\Plugin\Core\Kernel\Plugin`.
	 *
	 * That class is unrelated to this package's class, as with {@see REGISTRY}.
	 * An `instanceof` check is false for every plugin this class reads. It
	 * fails silently: the key is present and correct, and the type test
	 * discards the instance.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return object|null The running plugin, or null when there is none.
	 */
	public function get( string $plugin_root ): ?object {
		$running = $GLOBALS[ self::REGISTRY ] ?? null;

		if ( ! \is_array( $running ) ) {
			return null;
		}

		$instance = $running[ \rtrim( $plugin_root, '/\\' ) ] ?? null;

		if ( ! \is_object( $instance ) ) {
			return null;
		}

		foreach ( self::REQUIRED_METHODS as $method ) {
			if ( ! \method_exists( $instance, $method ) ) {
				return null;
			}
		}

		return $instance;
	}

	/**
	 * The slug the plugin registers everything under.
	 *
	 * Ask for it on its own, because no file holds it. It is the second
	 * constructor argument in the entry file. It defaults to the directory name
	 * only when that argument is omitted.
	 *
	 * Every namespaced name a module registers carries the slug, for example
	 * `wp {slug} greet`, `?page={slug}_settings` and `{slug}_sync`. Reporting
	 * the directory name as the slug is wrong exactly when the two differ.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string|null The slug, or null when the plugin is not running.
	 */
	public function get_slug( string $plugin_root ): ?string {
		return $this->get( $plugin_root )?->get_slug();
	}

	/**
	 * The slug, or the same default `Plugin` would apply if it were running.
	 *
	 * Use this when a caller must name something either way, such as an npm scope or a
	 * webpack output name. A plugin that has not written its entry file yet cannot be asked.
	 * The directory name is what it will answer once it can.
	 *
	 * The text domain is not the slug. It names a translation catalogue and may
	 * differ from the slug. A name built from it would not match what `Assets`
	 * registers at runtime.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string The slug, or the directory name.
	 */
	public function get_slug_or_default( string $plugin_root ): string {
		return $this->get_slug( $plugin_root ) ?? \basename( \rtrim( $plugin_root, '/\\' ) );
	}

	/**
	 * The action a plugin fires at the end of its own `run()`.
	 *
	 * Almost every generated or copied module is declared under this heading.
	 * The commands that write `bootstrap.php` need it before the plugin they
	 * write for is necessarily running. The method asks the running plugin when
	 * there is one.
	 *
	 * Otherwise it composes the name the way {@see
	 * \Zestry\WPToolkit\Kernel\Plugin::get_loaded_hook()} does. One rule
	 * applies, so a command cannot write a heading the plugin will not fire.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string The action name.
	 */
	public function get_loaded_hook( string $plugin_root ): string {
		$running = $this->get( $plugin_root );

		if ( null !== $running && \method_exists( $running, 'get_loaded_hook' ) ) {
			return (string) $running->get_loaded_hook();
		}

		return Plugin::get_loaded_hook_of( $this->get_slug_or_default( $plugin_root ) );
	}

	/**
	 * The running plugin's own instance of a toolkit module, or null when it has none.
	 *
	 * A devtool command uses this to do a module's work from outside the
	 * plugin. It reads what the plugin's own instance knows, such as its table
	 * prefix, its migrations and its paths.
	 *
	 * The module is the plugin's copy, under the namespace `zestry.json` names,
	 * when there is one. Otherwise it is this package's own class, which a
	 * plugin requiring the package through Composer declares.
	 *
	 * The method calls `get()`, so it returns the shared instance the plugin already
	 * built. It returns null when:
	 *
	 * - The plugin is not running, or its instance has no `get()` method.
	 * - No candidate class exists: neither the plugin's copy nor this package's class is loaded.
	 * - The plugin never declared the module.
	 * - The plugin has not reached the hook the module is declared under.
	 * - `get()` returns something that is not an object.
	 *
	 * Call only the module's public methods on the result. Its class is the plugin's copy,
	 * so `instanceof` against this package's class is false.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $class_name  This package's name for the module, e.g. `Migrations::class`.
	 * @return object|null The plugin's instance, or null.
	 */
	public function get_module( string $plugin_root, string $class_name ): ?object {
		$running = $this->get( $plugin_root );

		if ( null === $running || ! \method_exists( $running, 'get' ) ) {
			return null;
		}

		foreach ( $this->get_module_class_names( $plugin_root, $class_name ) as $candidate ) {
			if ( ! \class_exists( $candidate ) ) {
				continue;
			}

			try {
				$module = $running->get( $candidate );
			} catch ( \RuntimeException $exception ) {
				// Not declared, or not built yet. The other name may be the one
				// this plugin uses.
				continue;
			}

			if ( \is_object( $module ) ) {
				return $module;
			}
		}

		return null;
	}

	/**
	 * The names a plugin's module can go by: its copy's first, then this package's.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $class_name  This package's name for the module.
	 * @return string[]
	 */
	private function get_module_class_names( string $plugin_root, string $class_name ): array {
		$names = array();

		try {
			$config  = $this->with( ZestryConfig::class )->read( $plugin_root );
			$names[] = Copier::get_target_namespace( $config['namespace'] ) . '\\' . Copier::get_relative_class( $class_name );
		} catch ( \RuntimeException $exception ) {
			// No zestry.json: the plugin requires the package rather than copying it.
			unset( $exception );
		}

		$names[] = $class_name;

		return \array_values( \array_unique( $names ) );
	}
}
