<?php

/**
 * Validation API: Sanitize rule
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Validation\Rules;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Modules\Validation\Rule;

/**
 * Clean a value with a function, once it has passed its schema.
 *
 * It runs before any rule's `check()`, which sees what it returns. On a route,
 * an ability or an AJAX action, it also runs before the permission check. Give
 * it a pure clean such as `sanitize_title`, with no lookup and no assumption
 * that a check has passed.
 *
 * ```
 * #[Sanitize( 'sanitize_title' )]
 * public string $slug;
 *
 * #[Sanitize( 'sanitize_textarea_field' )]
 * public string $note = '';
 * ```
 *
 * It refuses nothing. Several run in the order they are written.
 *
 * A schema keyword such as `Length` judges the value as it was sent. A caller
 * checks against the published schema before sending. A `check()` sees the
 * cleaned value.
 *
 * With `Length( min: 1 ), Sanitize( 'trim' )`, a name of three spaces passes
 * and then becomes empty. Add a check instead: {@see NotBlank} refuses the
 * empty name that three spaces trim to.
 *
 * ```php
 * #[NotBlank, Sanitize( 'trim' )]
 * public string $name;
 * ```
 *
 * @rationale
 * A rule's `check()` sees the cleaned value, so a lookup is about the value
 * `handle()` gets. The schema cannot follow.
 *
 * - WordPress checks an ability's input against its published schema before
 *   any rule runs.
 * - Callers check against that schema before sending.
 * - A second schema check on the cleaned value could pass or fail a value
 *   differently from the first.
 */
#[\Attribute( \Attribute::TARGET_PROPERTY | \Attribute::IS_REPEATABLE )]
final class Sanitize extends Rule {

	/**
	 * Set the function.
	 *
	 * @param callable $callback Called with the value; returns the cleaned value. A function name or `array( self::class, 'method' )`.
	 */
	public function __construct( mixed $callback ) {
		parent::__construct( sanitize: $callback );
	}
}
