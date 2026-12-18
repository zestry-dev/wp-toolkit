<?php

/**
 * DevTools API: AdminPagesDevTools class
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
use Zestry\WPToolkit\DevTools\Make\MakePage;

/**
 * The development tooling of the `admin-pages` module.
 */
class AdminPagesDevTools extends ModuleDevTools {

	/**
	 * Every page, as its slug, with its title and capability.
	 *
	 * @param object $module The plugin's live `AdminPages`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$rows = array();

		foreach ( $module->get_discovered_pages() as $slug => $page ) {
			$parent = $page->parent();
			$detail = \sprintf( '"%s", %s', $page->title(), $page->capability() );

			if ( $parent instanceof \BackedEnum ) {
				$detail .= ', under ' . $parent->value;
			} elseif ( \is_string( $parent ) && '' !== $parent ) {
				$detail .= ', under ' . $parent;
			}

			if ( $page->is_hidden() ) {
				$detail .= ', hidden';
			}

			$rows[] = $this->row( 'page', (string) $slug, $detail, $this->get_file_of( $page ) );
		}

		return $rows;
	}

	/**
	 * The `wp zt make` types that write this module's files.
	 *
	 * @return array<int, class-string<\Zestry\WPToolkit\DevTools\Abstracts\MakeCommand>>
	 */
	public function get_make_commands(): array {
		return array( MakePage::class );
	}
}
