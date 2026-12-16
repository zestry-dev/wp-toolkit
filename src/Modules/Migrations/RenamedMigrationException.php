<?php

/**
 * Migrations API: renamed-migration exception
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Migrations;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Exceptions\ModuleException;

/**
 * A pending migration looks like a rename of one that has already run.
 *
 * A migration's identity is its filename. Renaming any part of the file makes
 * it a migration the site has never run.
 *
 * The next run runs it again. That is harmless for a `dbDelta()` and harmful for
 * a data backfill.
 *
 * {@see Migrations::run_pending()} throws this instead of running anything. It
 * throws when a pending migration shares a timestamp prefix with an identifier
 * that ran and has no file.
 *
 * The whole batch stops, including unrelated pending migrations. A batch is
 * usually a release, and running half of it is worse than running none.
 *
 * > [!NOTE]
 * > **The rename check is a heuristic, and it can be wrong.** Two distinct
 * > migrations authored in the same second look like a rename. The run refuses
 * > and does not repair, and `--force` goes ahead: the operator is told, not
 * > blocked.
 *
 * Catch it to tell a rename apart from a migration that failed. Nothing has run
 * when it is thrown, so the schema is as it was.
 *
 * ```
 * try {
 *     $this->with( Migrations::class )->run_pending();
 * } catch ( RenamedMigrationException $exception ) {
 *     // Nothing ran. Show the operator which files to put back.
 *     $this->notice( $exception->getMessage() );
 * }
 * ```
 */
class RenamedMigrationException extends ModuleException {
}
