<?php

/**
 * Core API: PluginAware contract
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel\Contracts;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Plugin;

/**
 * Contract for objects the plugin can wire.
 *
 * An object implementing this interface can be given the shared plugin. The
 * plugin builds a module from `bootstrap.php`. It only wires an object that
 * something else made, which means handing it the plugin.
 *
 * The interface only stores the plugin. `with()`, which reaches every module,
 * comes from the {@see \Zestry\WPToolkit\Kernel\Traits\WithPlugin} trait. A class
 * using the trait also declares `implements PluginAware`.
 *
 * These base classes already do both, so you add nothing to a subclass of them:
 *
 * - {@see \Zestry\WPToolkit\Kernel\Abstracts\Module}
 * - a CLI `Command`
 * - an `AjaxAction`
 * - an `AdminPage`
 * - anything else a discovered file returns
 */
interface PluginAware {

	/**
	 * Assign the shared plugin instance.
	 *
	 * @param Plugin $plugin The plugin instance.
	 * @return void
	 *
	 * @internal
	 */
	public function set_plugin( Plugin $plugin ): void;

	/**
	 * Get the shared plugin instance.
	 *
	 * @return Plugin The plugin instance.
	 */
	public function get_plugin(): Plugin;
}
