<?php

/**
 * Queue API: missing-table exception
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Queue;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Exceptions\ModuleException;

/**
 * The queue table does not exist yet.
 *
 * `wp zt add queue` writes a migration into your `resources/migrations/`
 * directory, and that migration creates the table. Migrations never run
 * themselves, so until you run yours there is no table to put a job in.
 *
 * The queue throws this exception instead of creating the table. A table is a
 * schema change, and a request that only queues an email must not make one. Run
 * your migrations from wherever you normally run them:
 *
 * ```
 * wp acme-plugin migrations run
 * ```
 *
 * Catch it where a queued job is optional. An example is a dispatch from a
 * contact form on a site that has updated and not yet migrated.
 */
class MissingQueueTableException extends ModuleException {

	/**
	 * Builds the exception, naming the missing table and the command to run.
	 *
	 * @param string $table The full table name that was expected.
	 * @param string $slug  The plugin's slug, which its commands are namespaced under.
	 * @return self
	 */
	public static function for_table( string $table, string $slug ): self {
		return new self(
			\sprintf(
				'The queue table "%1$s" does not exist. `wp zt add queue` writes the migration that creates it;'
					. ' run your migrations to apply it: `wp %2$s migrations run`.',
				$table,
				$slug
			)
		);
	}
}
