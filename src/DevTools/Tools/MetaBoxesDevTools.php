<?php

/**
 * DevTools API: MetaBoxesDevTools class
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
use Zestry\WPToolkit\DevTools\Make\MakeMetaBox;

/**
 * The development tooling of the `meta-boxes` module.
 */
class MetaBoxesDevTools extends ModuleDevTools {

	/**
	 * Every box, as its identifier, with its title and screens.
	 *
	 * @param object $module The plugin's live `MetaBoxes`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$rows = array();

		foreach ( $module->get_discovered_boxes() as $type => $boxes ) {
			foreach ( $boxes as $id => $box ) {
				$screens = $box->screens();

				$rows[] = $this->row(
					'meta box',
					(string) $id,
					\sprintf( '"%s", %s%s', $box->title(), $type, array() === $screens ? '' : ' on ' . \implode( ', ', $screens ) ),
					$this->get_file_of( $box )
				);
			}
		}

		return $rows;
	}

	/**
	 * The `wp zt make` types that write this module's files.
	 *
	 * @return array<int, class-string<\Zestry\WPToolkit\DevTools\Abstracts\MakeCommand>>
	 */
	public function get_make_commands(): array {
		return array( MakeMetaBox::class );
	}
}
