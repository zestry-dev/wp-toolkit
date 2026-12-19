<?php

/**
 * DevTools command: `wp zt make route`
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
 * `wp zt make route <name>`: generates a REST route.
 */
final class MakeRoute extends MakeCommand {

	/**
	 * Generate a new REST route.
	 *
	 * The RestApi module discovers it. On `rest_api_init` it walks your
	 * `resources/routes/` directory at any depth and requires every file in it.
	 * Writing the file is the whole registration.
	 *
	 * The module hands the `Route` each file returns to `register_rest_route()`
	 * under `{plugin-slug}/{version}`. Subdirectories are organization only and
	 * are not part of the URL.
	 *
	 * `handle()` throws until you write it, so a request to the new route is an
	 * error you can see.
	 *
	 * Needs the `rest-api` module. If the plugin has none, the command offers to add it.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The local name, e.g. 'get-widget'. Becomes the filename (`{name}.php`)
	 * under `resources/routes/`.
	 *
	 *
	 * [--method=<method>]
	 * : The HTTP method: get, post, put, patch, or delete. Prompted for when
	 * not given.
	 *
	 * [--version=<version>]
	 * : The REST namespace version, e.g. 'v1'. Prompted for when not given.
	 *
	 * [--pattern=<pattern>]
	 * : The URL pattern, e.g. '/widgets/{id}'. Prompted for when not given.
	 *
	 * [--yes]
	 * : Overwrite an existing file without asking and take each prompt's
	 * default, for an unattended run.
	 *
	 * [--layer=<name>]
	 * : Write the route into a layer's folder instead, such as
	 * `extras/resources/routes/`. `wp zt make layer` sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate a REST route, prompting for method/version/pattern.
	 *     $ wp zt make route get-widget
	 *     HTTP method (get, post, put, patch, delete): (default: get)
	 *     Namespace version: (default: v1)
	 *     URL pattern: (default: /get-widget)
	 *     Success: Created resources/routes/get-widget.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	/**
	 * Prompt for a REST route's method, namespace version, and URL pattern.
	 *
	 * @param string $name       The local route name, used to default the pattern.
	 * @param array  $assoc_args WP-CLI's named arguments, checked before prompting.
	 * @return array{method: string, method_upper: string, version: string, pattern: string}
	 */
	protected function get_extra_values( string $name, array $assoc_args ): array {
		$valid_methods = array( 'get', 'post', 'put', 'patch', 'delete' );

		$method = $this->get_flag( $assoc_args, 'method', null )
			?? $this->ask( 'HTTP method (' . \implode( ', ', $valid_methods ) . '):', 'get' );
		$method = \strtolower( $method );

		if ( ! \in_array( $method, $valid_methods, true ) ) {
			$this->warning( 'Invalid method "' . $method . '", defaulting to "get".' );
			$method = 'get';
		}

		$version = $this->get_flag( $assoc_args, 'version', null )
			?? $this->ask_value( 'version', 'Namespace version:', 'v1' );

		$pattern = $this->get_flag( $assoc_args, 'pattern', null )
			?? $this->ask_value( 'pattern', 'URL pattern:', '/' . $name );

		return array(
			'method'       => $method,
			'method_upper' => \strtoupper( $method ),
			'version'      => $version,
			'pattern'      => $pattern,
		);
	}

	protected function get_stub(): string {
		return 'route.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/routes';
	}

	public static function get_type(): string {
		return 'route';
	}
}
