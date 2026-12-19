<?php

/**
 * DevTools API: MigrationsDevTools class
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
use Zestry\WPToolkit\DevTools\Make\MakeMigration;

/**
 * The development tooling of the `migrations` module.
 */
class MigrationsDevTools extends ModuleDevTools {

	/**
	 * Every migration, as its identifier, ran or pending.
	 *
	 * @param object $module The plugin's live `Migrations`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$root  = (string) \constant( $module::class . '::MIGRATIONS_ROOT' );
		$paths = $module->get_plugin()->get_layers()->get_paths( $root );
		$rows  = array();

		// Each layer keeps its own migrations and its own record of what ran.
		foreach ( $module->get_migration_layers() as $layer ) {
			$ran = \array_flip( $module->get_ran_migrations( $layer ) );

			foreach ( $module->get_discovered_migrations( $layer ) as $id ) {
				$rows[] = $this->row(
					'migration',
					$id,
					isset( $ran[ $id ] ) ? 'ran' : 'pending',
					$paths[ $layer ] . '/' . $id . '.php'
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
		return array( MakeMigration::class );
	}
}
