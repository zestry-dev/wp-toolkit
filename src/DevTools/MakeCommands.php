<?php

/**
 * DevTools API: MakeCommands class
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
use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Modules\CLI\CLI;

/**
 * Registers `wp zt make <type>` for every type the DevTools map lists.
 *
 * The toolkit's types are always there. Run from inside a plugin, the types its
 * own `.dev-tools.config.php` lists are there too.
 */
class MakeCommands extends Module implements Bootable {

	/**
	 * Register every `make` type, under WP-CLI only.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		if ( $this->get_plugin()->is_wp_cli() ) {
			$this->register_make_commands();
		}
	}

	/**
	 * Register every `make` type the map lists for the plugin in the current directory.
	 *
	 * A plugin map that cannot be read is reported as a warning, and the
	 * toolkit's types still register. Failing would stop every `wp` command.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function register_make_commands(): void {
		try {
			$plugin_root = $this->with( ConsumerPlugin::class )->get_plugin_root();
		} catch ( \RuntimeException $exception ) {
			// Outside a plugin: only the toolkit's types.
			unset( $exception );
			$plugin_root = null;
		}

		// This runs for every `wp` command started in the plugin's folder, so nothing here may stop one.
		try {
			$commands = $this->with( DevToolsMap::class )->get_make_commands( $plugin_root );
		} catch ( \Throwable $exception ) {
			\WP_CLI::warning( $exception->getMessage() . ' Only the toolkit\'s `make` types are available.' );
			$commands = $this->with( DevToolsMap::class )->get_make_commands( null );
		}

		foreach ( $commands as $type => $command ) {
			try {
				CLI::register_command_for( $this->get_plugin(), 'make ' . $type, new $command() );
			} catch ( \Throwable $exception ) {
				\WP_CLI::warning( \sprintf( '`make %1$s` is not available: %2$s', $type, $exception->getMessage() ) );
			}
		}
	}
}
