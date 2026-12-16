<?php

/**
 * Migrations API: too-many-baselines exception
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
 * More than one {@see Baseline} is waiting to run.
 *
 * Each baseline lists the migrations it stands in for. Two pending baselines
 * are two answers to what the schema should be, and nothing can pick.
 *
 * {@see Migrations::run_pending()} throws this instead of running either.
 * Nothing has run when you see it, so the site is as it was.
 *
 * The usual cause is a squash whose predecessor was left behind:
 *
 * - `wp zt migrations squash` offers to remove the old baseline, and declining
 *   leaves both.
 * - Delete the older one. The newer one subsumes everything the older one did,
 *   and more.
 */
class ManyBaselinesException extends ModuleException {

	/**
	 * Build the exception, naming the baselines and the fix.
	 *
	 * @param string[] $identifiers The baseline identifiers found.
	 * @return self
	 */
	public static function for_identifiers( array $identifiers ): self {
		return new self(
			\sprintf(
				'Found %d baseline migrations, and only one can apply: %s.'
					. ' Keep the newest, which subsumes everything the others did, and delete the rest.',
				\count( $identifiers ),
				\implode( ', ', $identifiers )
			)
		);
	}
}
