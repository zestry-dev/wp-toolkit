<?php

/**
 * DevTools API: IconsLibraryDevTools class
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
 * The development tooling of the `icons-library` module.
 */
class IconsLibraryDevTools extends ModuleDevTools {

	/**
	 * The plugin's icon collection, with how many icons it holds.
	 *
	 * One row, not one per icon: a library of hundreds would bury the rest.
	 *
	 * @param object $module The plugin's live `IconsLibrary`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$count = \count( $module->get_discovered_icons() );

		if ( 0 === $count ) {
			return array();
		}

		return array( $this->row( 'icons', $module->get_collection_slug(), \sprintf( '%d icon%s', $count, 1 === $count ? '' : 's' ) ) );
	}
}
