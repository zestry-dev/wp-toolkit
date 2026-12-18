<?php

/**
 * DevTools API: AbilitiesDevTools class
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
use Zestry\WPToolkit\DevTools\Make\MakeAbility;

/**
 * The development tooling of the `abilities` module.
 */
class AbilitiesDevTools extends ModuleDevTools {

	/**
	 * Every ability, as its full name, with its label and effect.
	 *
	 * @param object $module The plugin's live `Abilities`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$rows = array();

		foreach ( $module->get_discovered_abilities() as $ability ) {
			$rows[] = $this->row(
				'ability',
				$module->get_name_of( $ability ),
				\sprintf( '"%s", %s', $ability->label(), $ability->effect()->value ),
				$this->get_file_of( $ability )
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
		return array( MakeAbility::class );
	}
}
