<?php

/**
 * DevTools API: PostTypesDevTools class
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
use Zestry\WPToolkit\DevTools\Make\MakePostType;
use Zestry\WPToolkit\DevTools\Make\MakeTaxonomy;

/**
 * The development tooling of the `post-types` module.
 */
class PostTypesDevTools extends ModuleDevTools {

	/**
	 * Every post type and taxonomy, by the name it is registered under.
	 *
	 * @param object $module The plugin's live `PostTypes`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$rows = array();

		foreach ( $module->get_discovered_post_types() as $name => $post_type ) {
			$rows[] = $this->row( 'post type', (string) $name, '"' . $post_type->plural_name() . '"', $this->get_file_of( $post_type ) );
		}

		foreach ( $module->get_discovered_taxonomies() as $name => $taxonomy ) {
			$rows[] = $this->row(
				'taxonomy',
				(string) $name,
				\sprintf( '"%s", on %s', $taxonomy->plural_name(), \implode( ', ', $taxonomy->object_types() ) ),
				$this->get_file_of( $taxonomy )
			);
		}

		return $rows;
	}

	/**
	 * The `wp zt make` types that write this module's files.
	 *
	 * @return array<int, class-string<\Zestry\WPToolkit\DevTools\Abstracts\MakeCommand>>
	 */
	public function get_make_commands(): array {
		return array( MakePostType::class, MakeTaxonomy::class );
	}
}
