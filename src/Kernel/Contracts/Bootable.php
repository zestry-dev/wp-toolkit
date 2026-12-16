<?php

/**
 * Core API: Bootable contract
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel\Contracts;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * Runs a module's `on_boot()` when a hook fires.
 *
 * List the module under a hook in `bootstrap.php`. When that hook fires, the
 * plugin builds the module and calls `on_boot()`.
 *
 * `'init' => array( Shortcode::class )` runs it on `init`; `'init:20'` sets the
 * priority. Listed at the top level, it throws, since no hook would run it.
 *
 * When the hook has already fired, `run()` builds the module at once.
 *
 * A module without this interface runs only when your code calls it.
 *
 * ```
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
 *     'init' => array(
 *         Shortcode::class,
 *     ),
 * );
 * ```
 */
interface Bootable {

	/**
	 * Runs once, when the hook the module is listed under fires.
	 *
	 * > [!IMPORTANT]
	 * > **Under the plugin's loaded hook, `on_boot()` can run before `pluggable.php`
	 * > and `init`.** That happens when your entry file calls `run()` as it loads.
	 * > Then there is no current user, and `current_user_can()`, `wp_mail()` and the
	 * > nonce functions are undefined.
	 *
	 * Bind hooks there and do the work in them. On the request that activates the
	 * plugin, WordPress loads the file after `init`.
	 *
	 * Under the loaded hook, `__()` also finds no text domain. Under `init`, both
	 * are ready. A query in `on_boot()` runs on every request that builds the
	 * module.
	 *
	 * @return void
	 */
	public function on_boot(): void;
}
