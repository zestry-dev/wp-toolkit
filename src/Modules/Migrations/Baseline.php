<?php

/**
 * Migrations API: Baseline base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Migrations;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * A migration that creates your final schema in one step on a fresh install.
 *
 * A baseline stands in for the migrations it lists on a site that has run none
 * of them.
 *
 * A fresh install of an old plugin runs every migration in a row. Each one diffs
 * the same tables, which can time out an activation hook. None of the work is
 * needed, because there is no old schema to migrate.
 *
 * `wp zt migrations squash` generates one from the schema your migrations
 * produced, so the baseline and the migrations cannot disagree. Run it from your
 * plugin's directory. It rewrites `resources/migrations/baseline.php` and prints
 * the migrations the file now stands in for.
 *
 * ## When it runs, and when it does not
 *
 * **A baseline runs only on a site where no migration has ever run.**
 *
 * - **Fresh install.** The baseline runs. Every migration {@see subsumes()}
 *   names is recorded as run without being executed, and anything else runs
 *   as normal.
 * - **Existing install.** The baseline is recorded as run without being
 *   executed, because its schema is already here. Pending migrations run one by
 *   one, as they did before it existed.
 *
 * > [!IMPORTANT]
 * > **A baseline carries schema and nothing else.** A fresh install never runs
 * > the seeding a subsumed migration did, such as an option, a row or a term.
 * > Carry anything that is not schema into the baseline's `up()` by hand, using
 * > the list `wp zt migrations squash` prints.
 *
 * ## What it stands in for
 *
 * - {@see subsumes()} lists the migrations, one identifier each. Nothing else
 *   decides.
 * - The file is `baseline.php`, with no timestamp.
 * - Each squash rewrites it in place, so a squash reads as a diff.
 *
 * The explicit list makes the replacement exact:
 *
 * - A migration added later with an earlier timestamp is not in the list, so it
 *   still runs.
 * - A subsumed migration that has since been deleted is skipped.
 *
 * There is at most one baseline. Two on disk throw a
 * {@see ManyBaselinesException}.
 *
 * @rationale The list is explicit because "every migration sorting before this file":
 *
 * - swallows a later migration with a backdated filename, without running it;
 * - leaves an orphan in the record after each squash.
 */
abstract class Baseline extends Migration {

	/**
	 * The name `wp zt migrations squash` writes this under, without `.php`.
	 *
	 * Only that command uses it, to decide where to write. Discovery finds a
	 * baseline by its class, so renaming the file changes only where the next
	 * squash writes.
	 */
	const FILENAME = 'baseline';

	/**
	 * Every migration this baseline stands in for.
	 *
	 * Identifiers as `migrations list` prints them: a filename without `.php`.
	 * Each is recorded as run, without running, on a fresh install.
	 *
	 * An empty list is allowed, but then the baseline saves nothing: every
	 * migration runs after it.
	 *
	 * An identifier with no file on disk is skipped, not recorded. Deleting an
	 * old migration therefore leaves no phantom in the ledger.
	 *
	 * @return string[]
	 */
	abstract public function subsumes(): array;
}
