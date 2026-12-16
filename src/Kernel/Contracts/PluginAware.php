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
 * An object implementing this interface can be given the shared plugin. With the
 * plugin, the object reaches every module through `with()`.
 *
 * The {@see \Zestry\WPToolkit\Kernel\Traits\WithPlugin} trait implements it.
 * A class using the trait only declares `implements PluginAware`.
 *
 * {@see \Zestry\WPToolkit\Kernel\Abstracts\Module} already does both. Everything
 * else that the plugin wires and does not build implements this interface:
 *
 * - a CLI command
 * - an AJAX action
 * - an admin page
 * - anything else a discovered file returns
 */
interface PluginAware {

	/**
	 * Assign the shared plugin instance.
	 *
	 * @param Plugin $plugin The plugin instance.
	 * @return void
	 */
	public function set_plugin( Plugin $plugin ): void;

	/**
	 * Get the shared plugin instance.
	 *
	 * @return Plugin The plugin instance.
	 */
	public function get_plugin(): Plugin;
}
