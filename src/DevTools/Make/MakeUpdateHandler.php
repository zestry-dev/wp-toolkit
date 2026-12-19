<?php

/**
 * DevTools command: `wp zt make update-handler`
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Make;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;

/**
 * `wp zt make update-handler <name>`: generates the plugin's update handler.
 */
final class MakeUpdateHandler extends MakeCommand {

	/**
	 * Generate an update handler.
	 *
	 * Writes a class extending `UpdateHandler` and declares it in
	 * `bootstrap.php`, so the plugin builds it. The class runs once after your
	 * plugin's code changes. A plugin usually has one, beside its activation
	 * handler.
	 *
	 * WordPress has no hook for "this plugin was updated". The handler compares
	 * your `Version:` header with the version it recorded last time. That works
	 * for every way an update can arrive, including a file copied in over FTP.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The class name, in PascalCase, e.g. `Update`.
	 *
	 *
	 * [--yes]
	 * : Overwrite an existing file without asking, for an unattended run.
	 *
	 * [--layer=<name>]
	 * : Write the class into a layer's `lib/Modules/`, under the layer's
	 * namespace. The layer's `bootstrap.php` declares it. `wp zt make layer`
	 * sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate lib/Modules/Update.php and declare it.
	 *     $ wp zt make update-handler Update
	 *     Declared in bootstrap.php under `admin_init|cli_init`.
	 *     Success: Created lib/Modules/Update.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	/**
	 * Declare the handler under `admin_init|cli_init`.
	 *
	 * The hook key is the timing. `UpdateHandler` has no hook setting of its own.
	 * The plugin builds it when the first of the two hooks fires, and building it
	 * runs the version check.
	 *
	 * The line written here decides when the check runs. It sits in your own
	 * file, where you can change it.
	 *
	 * - `admin_init` is late enough that `init` has finished. It is narrow enough
	 *   that no front-end visitor carries the work.
	 * - Every updater-driven update redirects into wp-admin, so the next request
	 *   reaches `admin_init`.
	 * - WP-CLI never fires `admin_init`. `cli_init` runs the check there, and lets a
	 *   command reach the handler with `get()`.
	 *
	 * @param string                                                          $name        The class name given on the command line.
	 * @param string                                                          $plugin_root Absolute path to the consuming plugin's root.
	 * @param array{namespace: string, root: string, text_domain: string|null} $config      The project's zestry.json.
	 * @return void
	 */
	protected function after_write( string $name, string $plugin_root, array $config ): void {
		$this->declare_generated_module( $name, $plugin_root, 'admin_init|cli_init' );
	}

	/**
	 * Supply the class name placeholder in place of the usual kebab-case name.
	 *
	 * @param string $name       The class name given on the command line.
	 * @param array  $assoc_args WP-CLI's named arguments.
	 * @return array{class_name: string, class_namespace: string}
	 */
	protected function get_extra_values( string $name, array $assoc_args ): array {
		$segments = $this->get_name_segments( $name );

		return array(
			'class_name'      => (string) \array_pop( $segments ),
			'class_namespace' => $this->get_generated_namespace( $segments ),
		);
	}

	protected function get_stub(): string {
		return 'update-handler.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return \trim( $config['root'], '/\\' ) . '/Modules';
	}

	public static function get_type(): string {
		return 'update-handler';
	}
}
