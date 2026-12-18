<?php

/**
 * DevTools API: FieldsDevTools class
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
use Zestry\WPToolkit\DevTools\Make\MakeField;

/**
 * The development tooling of the `fields` module.
 */
class FieldsDevTools extends ModuleDevTools {

	/**
	 * Every field, as its meta key, with where it applies.
	 *
	 * @param object $module The plugin's live `Fields`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$rows = array();

		foreach ( $module->get_all_fields() as $field ) {
			if ( ! $field->is_enabled() ) {
				continue;
			}

			$subtypes = $field->subtypes();

			$rows[] = $this->row(
				'field',
				$field->key(),
				\sprintf(
					'%s meta%s, %s',
					$field->object_type()->value,
					array() === $subtypes ? '' : ' on ' . \implode( ', ', $subtypes ),
					$field->type()
				),
				$this->get_file_of( $field )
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
		return array( MakeField::class );
	}
}
