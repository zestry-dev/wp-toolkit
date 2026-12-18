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
		$ran    = \array_flip( $module->get_ran_migrations() );
		$root   = (string) \constant( $module::class . '::MIGRATIONS_ROOT' );
		$layers = $module->get_plugin()->get_layers();
		$rows   = array();

		foreach ( $module->get_discovered_migrations() as $id ) {
			$rows[] = $this->row(
				'migration',
				$id,
				isset( $ran[ $id ] ) ? 'ran' : 'pending',
				(string) $layers->locate( $root . '/' . $id . '.php' )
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
		return array( MakeMigration::class );
	}
}
