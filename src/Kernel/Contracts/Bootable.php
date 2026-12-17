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
 * List the module under a hook key in `bootstrap.php`. When that hook fires, the
 * plugin builds the module and calls `on_boot()`.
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
 *     'init'    => array( Shortcode::class ),   // on init, at priority 10
 *     'init:20' => array( Banner::class ),      // on init, at priority 20
 * );
 * ```
 *
 * Listed with no hook key, a `Bootable` module throws, because nothing would call
 * `on_boot()`. When the hook has already fired, `Plugin::run()` builds the module
 * at once. A module without this interface runs only when your code calls it.
 */
interface Bootable {

	/**
	 * Runs once, when the hook the module is listed under fires.
	 *
	 * > [!IMPORTANT]
	 * > **Under the plugin's loaded hook, `on_boot()` can run before `pluggable.php`
	 * > and `init`.** The loaded hook is `{plugin-slug}_loaded`, which your entry
	 * > file fires when it calls `run()`. Then there is no current user, and
	 * > `current_user_can()`, `wp_mail()` and the nonce functions are undefined.
	 *
	 * Add your hooks in `on_boot()` and do the work inside them.
	 *
	 * Before `init`, `__()` cannot load your text domain. Under `init`, it works.
	 *
	 * @return void
	 */
	public function on_boot(): void;
}
