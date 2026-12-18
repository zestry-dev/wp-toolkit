<?php

/**
 * DevTools API: RestApiDevTools class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Tools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\DevTools\Abstracts\ModuleDevTools;

/**
 * The development tooling of the `rest-api` module.
 */
class RestApiDevTools extends ModuleDevTools {

	/**
	 * Every route, as its method and full path.
	 *
	 * @param object $module The plugin's live `RestApi`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$rows = array();

		foreach ( $module->get_discovered_routes() as $file => $route ) {
			$rows[] = $this->row(
				'route',
				\strtoupper( $route->method ) . ' /' . $module->get_rest_namespace( $route->version ) . $route->pattern,
				'',
				(string) $file
			);
		}

		return $rows;
	}
}
