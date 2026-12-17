<?php

/**
 * Core API: Module base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel\Abstracts;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;

/**
 * Base class for everything a plugin is made of.
 *
 * `Path` and `Options` are modules. Each extends this class, is listed in
 * `bootstrap.php` and is built by the plugin.
 *
 * **List a module in `bootstrap.php` to create it.** Nothing else builds a module,
 * and asking for a module that is not listed throws.
 *
 * **Implement {@see Bootable} to have `on_boot()` run when a hook fires.** List the
 * module under that hook key in `bootstrap.php`, not at the top level. A module
 * without it runs only when your code calls it.
 *
 * To reach another module from inside a module, call
 * {@see \Zestry\WPToolkit\Kernel\Traits\WithPlugin::with()}:
 *
 * ```
 * $path = $this->with( Path::class );
 * ```
 *
 * **A module has no constructor.** Get settings from the `bootstrap.php`
 * configuration callback and other modules from `with()`.
 *
 * A class with constructor arguments is a value object, not a module. Write a
 * plain class, add `use WithPlugin` if it needs the plugin, and pass it to
 * `$plugin->wire( $object )`.
 *
 * @example One that only works when called
 * No {@see Bootable}, so nothing happens until something calls it.
 *
 * ```
 * namespace Acme\Plugin\Modules;
 *
 * use Acme\Plugin\Core\Kernel\Abstracts\Module;
 * use Acme\Plugin\Core\Modules\Path;
 *
 * class Cache extends Module {
 *
 *     public function remember( string $key, callable $compute ): mixed {
 *         $file = $this->with( Path::class )->get_plugin_path( 'cache/' . $key );
 *
 *         // ...
 *     }
 * }
 * ```
 *
 * ```
 * // bootstrap.php
 * return array(
 *     Cache::class,
 * );
 * ```
 *
 * @example One that runs on a hook
 * `on_boot()` runs once, when the hook the module is listed under fires. At the top
 * level of the list, a `Bootable` module throws.
 *
 * ```
 * use Acme\Plugin\Core\Kernel\Abstracts\Module;
 * use Acme\Plugin\Core\Kernel\Contracts\Bootable;
 *
 * class Shortcode extends Module implements Bootable {
 *
 *     public function on_boot(): void {
 *         add_shortcode( 'acme_form', array( $this, 'render' ) );
 *     }
 * }
 * ```
 *
 * ```
 * // bootstrap.php
 * return array(
 *     'acme-plugin_loaded' => array(
 *         Shortcode::class,
 *     ),
 * );
 * ```
 *
 * @example One that takes configuration
 * A bare entry is a list item. An entry with configuration is `Class::class =>
 * callback`. The callback runs after the plugin builds the module and before
 * `on_boot()`.
 *
 * `CLI::class` needs no configuration, so it stays bare.
 *
 * ```
 * // bootstrap.php
 * return array(
 *     'init' => array(
 *         Cron::class => static function ( Cron $cron ): void {
 *             $cron->add_custom_interval( 'every_15_minutes', 900, 'Every 15 Minutes' );
 *         },
 *         CLI::class,
 *     ),
 * );
 * ```
 *
 * @example Doing something on `init`
 * WordPress registers a post type, a block or a taxonomy on `init`. The build
 * time of a module depends on the hook key it is listed under. The plugin fires
 * `{slug}_loaded` when its entry file calls `run()`, so `acme-plugin_loaded` is
 * the hook of a plugin slugged `acme-plugin`:
 *
 * - Under `acme-plugin_loaded`, the module is built as the plugin file loads,
 *   before `init`.
 * - Under `init`, the plugin builds it on `init`.
 *
 * {@see on_wp_init()} works under either hook key. It runs the callback on `init`,
 * or at once when `init` has fired. A plain `add_action( 'init', ... )` would
 * never run if the module is built after `init`.
 *
 * Calling `__()` before `init` triggers a WordPress notice. `on_wp_init()` avoids
 * it.
 *
 * ```
 * public function on_boot(): void {
 *     $this->on_wp_init( function ( self $module ): void {
 *         register_post_type( 'acme_report', array(
 *             'label' => __( 'Reports', 'acme-plugin' ),
 *         ) );
 *     } );
 * }
 * ```
 */
abstract class Module implements PluginAware {

	use WithPlugin;

	/**
	 * Builds the module with no arguments, and stops a subclass declaring a constructor.
	 *
	 * The repository constructs a module with no arguments and assigns the plugin
	 * afterwards. A subclass that declares a constructor is a fatal error. No
	 * subclass can take arguments or run setup before the plugin is assigned.
	 *
	 * Put setup in the callback of the `bootstrap.php` entry, or in a
	 * {@see Bootable} `on_boot()`.
	 *
	 * @return void
	 */
	// @codeCoverageIgnoreStart
	final public function __construct() {
	}
	// @codeCoverageIgnoreEnd

	/**
	 * Runs a callback on `init`, or immediately if `init` has already fired.
	 *
	 * Use it where you would write `add_action( 'init', ... )`. That callback never
	 * runs when the module is built after `init`.
	 *
	 * The callback receives the module, so a closure declared elsewhere needs no
	 * `use` to reach it:
	 *
	 * ```
	 * public function on_boot(): void {
	 *     $this->on_wp_init( function ( self $module ): void {
	 *         $module->register_widgets();
	 *     } );
	 * }
	 * ```
	 *
	 * `$priority` is the WordPress hook priority. Use a higher number to run after
	 * another plugin, or after the post type your taxonomy attaches to.
	 *
	 * **The priority applies only while `init` is still ahead.** A module built
	 * after `init` has fired runs its callback immediately, in registration order,
	 * whatever priority it asked for. Put ordering that must hold in both cases
	 * inside one callback.
	 *
	 * @param callable(static $module): void $callback What to run.
	 * @param int                            $priority WordPress hook priority, applies only if `init` has not run yet.
	 * @return void
	 */
	final public function on_wp_init( callable $callback, int $priority = 10 ): void {
		/*
		 * Wrap the callback, because `do_action( 'init' )` passes no arguments.
		 * WordPress turns that into one empty string for a callback that accepts one,
		 * so a callback expecting the module would receive `''`. The wrapper also
		 * makes both branches call the callback the same way.
		 */
		$run = function () use ( $callback ): void {
			$callback( $this );
		};

		if ( \did_action( 'init' ) ) {
			// Nothing to order against: the hook has been and gone, so running it
			// now is the only thing left that runs it at all.
			$run();

			return;
		}

		\add_action( 'init', $run, $priority );
	}
}
