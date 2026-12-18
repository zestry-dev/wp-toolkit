<?php

/**
 * DevTools API: CLIDevTools class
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
use Zestry\WPToolkit\DevTools\Make\MakeCliCommand;

/**
 * The development tooling of the `cli` module.
 */
class CLIDevTools extends ModuleDevTools {

	/**
	 * Every command, with the class that registered it when no file did.
	 *
	 * @param object $module The plugin's live `CLI`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$rows = array();

		foreach ( $module->get_registered_commands() as $name => $source ) {
			$is_file = \is_file( (string) $source );

			$rows[] = $this->row(
				'command',
				'wp ' . $name,
				$is_file ? '' : 'from ' . $source,
				$is_file ? (string) $source : ''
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
		return array( MakeCliCommand::class );
	}
}
