<?php

/**
 * Migrations API: `wp {slug} migrations run` command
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
 * WP-CLI command: run every pending migration.
 *
 * {@see Migrations::on_boot()} registers this command. It is not a file in your
 * `resources/commands/` directory.
 */
class RunMigrationsCommand extends Command {

	/**
	 * Run every pending migration.
	 *
	 * Each layer runs its own migrations, the plugin's own layer first.
	 *
	 * Nothing runs when a pending migration looks like a rename of one that has
	 * already run. The prefix is the same and the description differs. The
	 * command exits non-zero and names both.
	 *
	 * A migration's identity is its filename, so a renamed one reads as never
	 * run. Running it again is the damage itself.
	 *
	 * One suspicious migration stops the whole batch, including unrelated
	 * pending migrations. A batch is usually a release, and running half of it
	 * is worse than running none.
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Run every pending migration even when one looks like a rename. The rename
	 * runs as a new migration. The old identifier stays recorded, and
	 * `migrations list` keeps showing it as `orphaned`.
	 *
	 * ## EXAMPLES
	 *
	 *     # Run every pending migration.
	 *     $ wp acme-plugin migrations run
	 *     Success: Ran 2 pending migrations.
	 *
	 *     # A migration was renamed, so nothing runs.
	 *     $ wp acme-plugin migrations run
	 *     Error: 20260804152603-create-submissions-tables looks like a rename of
	 *     20260804152603-create-submissions-table, which has already run.
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		$before = $this->count_ran();
		$force  = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'force', false );

		try {
			$ran = $this->migrations()->run_pending( $force );
		} catch ( \Throwable $exception ) {
			$this->error( $exception->getMessage() );
			return;
		}

		if ( ! $ran ) {
			$this->error( 'Another run is in progress; it runs the pending migrations. Check with `migrations list` once it finishes.' );
			return;
		}

		$ran_count = $this->count_ran() - $before;

		if ( 0 === $ran_count ) {
			$this->success( 'Already up to date. Nothing to run.' );
			return;
		}

		$this->success(
			\sprintf(
				'Ran %d pending migration%s.',
				$ran_count,
				1 === $ran_count ? '' : 's'
			)
		);
	}

	/**
	 * Count the migrations recorded as run, in every layer.
	 *
	 * @return int
	 */
	private function count_ran(): int {
		$count = 0;

		foreach ( $this->migrations()->get_migration_layers() as $layer ) {
			$count += \count( $this->migrations()->get_ran_migrations( $layer ) );
		}

		return $count;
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
