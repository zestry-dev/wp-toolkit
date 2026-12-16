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

/**
 * Finds the `Plugin` the consuming plugin built for itself, if it built one.
 *
 * Every other devtool reader answers a question from files: `ZestryConfig` from
 * `zestry.json`, `BootstrapFile` from `bootstrap.php`, `Copier` from what is on
 * disk. Between them they describe what a plugin is *declared* to be, which is
 * all a file can say.
 *
 * What no file says is what the plugin *became*. A slug can be passed to the
 * constructor and appear in no configuration at all, and the bootstrap file a
 * plugin reads is whatever path it handed `bootstrap()`. Both are decided at run
 * time, on an instance -- and by the time a `wp zt` command runs, WordPress
 * has already loaded the plugin and built it. There is nothing to construct
 * here, only something to find.
 *
 * > [!IMPORTANT]
 * > **This is the only devtool reader that can return nothing.** A plugin that
 * > has not run, is not active, or builds no `Plugin` at all is an ordinary
 * > state rather than an error, and every caller has to have an answer without
 * > one. Treat it as detail a command can add, never as detail it needs.
 *
 * The two-Plugin-instance separation still holds. This does not build the
 * consumer's plugin, resolve any of its modules, or run any initializer of
 * theirs -- WordPress did all of that before the command dispatched, and this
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
	 * A plain global, because a static would be per-copy: each plugin owns a
	 * rewritten `Plugin` class of its own, so two plugins on a site have two
	 * unrelated classes and two unrelated statics. The name is not rewritten
	 * when the kernel is copied -- `Copier` rewrites namespaces and text-domain
	 * literals, and this is neither -- so every plugin on a site publishes into
	 * the same array.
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
	 * Keyed by the plugin's own directory rather than by slug, since the slug is
	 * one of the things being asked about -- and because that is what
	 * {@see ConsumerPlugin::get_plugin_root()} resolves from the working
	 * directory, so the lookup is exact rather than "whichever ran last".
	 *
	 * **Identified by what it can do, never by `instanceof`.** `Copier` rewrites
	 * the namespace of every file it copies, so a consuming plugin publishes its
	 * own `Acme\Plugin\Core\Kernel\Plugin` -- a class unrelated to this one, for
	 * the same reason {@see REGISTRY} is a plain global rather than a static. A
	 * nominal check here is false for every plugin this class exists to read, and
	 * it fails silently: the key is present and correct, and the type test
	 * discards it.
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
	 * The slug that plugin actually registers everything under.
	 *
	 * Worth asking for on its own because nothing on disk holds it: it is the
	 * entry file's second constructor argument, and defaults to the directory
	 * name only when that argument is omitted. Every namespaced name a module
	 * registers carries it -- `wp {slug} greet`, `?page={slug}-settings`,
	 * `{slug}-sync` -- so reporting the directory name as though it were the
	 * slug is wrong exactly when it matters.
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
	 * For a caller that has to name something either way -- an npm scope, a
	 * webpack output name -- rather than report what it found. A plugin that has
	 * not written its entry file yet cannot be asked, and the directory name is
	 * what it will answer once it can.
	 *
	 * Not the text domain, which names a translation catalogue and is free to
	 * differ from the slug. Anything built from it would not match what `Assets`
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
	 * The heading almost every generated or copied module is declared under, so
	 * the commands that write `bootstrap.php` need it before the plugin they are
	 * writing for is necessarily running. Asked of the running plugin when there
	 * is one, and composed the same way {@see \Zestry\WPToolkit\Kernel\Plugin::get_loaded_hook()}
	 * composes it otherwise -- one rule, so a command cannot write a heading the
	 * plugin will not fire.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string The action name.
	 */
	public function get_loaded_hook( string $plugin_root ): string {
		$running = $this->get( $plugin_root );

		if ( null !== $running && \method_exists( $running, 'get_loaded_hook' ) ) {
			return (string) $running->get_loaded_hook();
		}

		return \str_replace( '-', '_', $this->get_slug_or_default( $plugin_root ) ) . '_loaded';
	}

	/**
	 * The running plugin's own instance of a toolkit module, or null when it has none.
	 *
	 * For a devtool command that does a module's work from outside the plugin,
	 * reading what the plugin's own instance knows: its table prefix, its
	 * migrations, its paths. The module is the plugin's copy, under the namespace
	 * `zestry.json` names, when there is one; otherwise this package's own class,
	 * which is what a plugin requiring the package through Composer declares.
	 *
	 * Asked for with `get()`, so it is the shared instance the plugin already
	 * built. Null when the plugin is not running, never declared the module, or
	 * has not yet reached the hook it is declared under. Use only the module's
	 * public methods on what this returns: its class is the plugin's copy, so
	 * `instanceof` against this package's class is false.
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
