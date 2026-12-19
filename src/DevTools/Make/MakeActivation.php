<?php

/**
 * DevTools command: `wp zt make activation`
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
use Zestry\WPToolkit\DevTools\RuntimePlugin;

/**
 * `wp zt make activation <name>`: generates the plugin's activation handler.
 */
final class MakeActivation extends MakeCommand {

	/**
	 * Generate an activation handler.
	 *
	 * Writes a class extending `ActivationHandler` and declares it in
	 * `bootstrap.php`, so the plugin builds it. The class runs when your plugin
	 * is activated and deactivated. A plugin usually has one.
	 *
	 * The command lists it in `bootstrap.php`, so the plugin builds it as the entry
	 * file calls `run()`. WordPress fires the activation hook right after that
	 * file loads, so a handler built later would miss it.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The class name, in PascalCase, e.g. `Activation`.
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
	 *     # Generate lib/Modules/Activation.php and declare it.
	 *     $ wp zt make activation Activation
	 *     Declared in bootstrap.php under `acme-plugin_loaded`.
	 *     Success: Created lib/Modules/Activation.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	/**
	 * Declare the handler, booting as the plugin loads.
	 *
	 * The one generated module whose timing is not a preference. WordPress fires
	 * `activate_{plugin}` right after the plugin file loads. The handler must
	 * have registered its callback by then.
	 *
	 * The plugin's own loaded action is the last moment that is early enough.
	 * `run()` fires it as its final act, inside the entry file. That is ahead of
	 * anything WordPress does with the plugin later, and `init` is too late.
	 *
	 * @param string                                                          $name        The class name given on the command line.
	 * @param string                                                          $plugin_root Absolute path to the consuming plugin's root.
	 * @param array{namespace: string, root: string, text_domain: string|null} $config      The project's zestry.json.
	 * @return void
	 */
	protected function after_write( string $name, string $plugin_root, array $config ): void {
		$this->declare_generated_module(
			$name,
			$plugin_root,
			$this->with( RuntimePlugin::class )->get_loaded_hook( $plugin_root )
		);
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
		return 'activation.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return \trim( $config['root'], '/\\' ) . '/Modules';
	}

	public static function get_type(): string {
		return 'activation';
	}
}
