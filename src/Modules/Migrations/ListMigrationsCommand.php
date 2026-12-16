<?php

/**
 * Migrations API: `wp {slug} migrations list` command
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Migrations;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Modules\CLI\Command;

/**
 * WP-CLI command: list every discovered migration and whether it has run.
 *
 * {@see Migrations::on_boot()} registers this command. It is not a file in your
 * `resources/commands/` directory.
 */
class ListMigrationsCommand extends Command {

	/**
	 * List every discovered migration and whether it has run.
	 *
	 * The status says whether `migrations run` will execute the migration:
	 *
	 * - `ran`: recorded as run, and its file is still there.
	 * - `pending`: on disk and never recorded. The next run executes it.
	 * - `orphaned`: recorded as run, and its file is gone. Nothing runs it.
	 *
	 * An orphan is a deleted or a renamed migration, and the command does not
	 * tell them apart. A rename produces two rows with the same timestamp
	 * prefix:
	 *
	 * - the new filename as `pending`;
	 * - the recorded name as `orphaned`.
	 *
	 * Renaming a migration makes it one the site has never run, so the next run
	 * runs it again.
	 *
	 * Orphans come after every on-disk migration, in the order they ran. The
	 * exit status is 0 either way. The command is a report, and an orphan is a
	 * normal state after a deliberate deletion.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		$ran = $this->migrations()->get_ran_migrations();

		$items = \array_map(
			static function ( string $identifier ) use ( $ran ): array {
				return array(
					'identifier' => $identifier,
					'status'     => \in_array( $identifier, $ran, true ) ? 'ran' : 'pending',
				);
			},
			$this->migrations()->get_discovered_migrations()
		);

		// Append the orphans. An orphan has no file to sort against, so the order
		// they ran in is the only order available.
		foreach ( $this->migrations()->get_orphaned_migrations() as $identifier ) {
			$items[] = array(
				'identifier' => $identifier,
				'status'     => 'orphaned',
			);
		}

		$format = \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );

		\WP_CLI\Utils\format_items( $format, $items, array( 'identifier', 'status' ) );
	}

	/**
	 * The module that registered this command.
	 *
	 * A method and not a property, because building a module boots it.
	 *
	 * @return Migrations
	 */
	private function migrations(): Migrations {
		return $this->with( Migrations::class );
	}
}
