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
 * It runs before any rule's `check()`, which sees what it returns, and on a
 * route, an ability or an AJAX action before the permission check too. So give
 * it a pure clean such as `sanitize_title`: nothing that looks a value up, or
 * that assumes a check has passed.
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
 * A schema keyword such as `Length` judges the value as it was sent, since a
 * caller checks against the published schema before sending; a `check()` sees
 * it cleaned. So with `Length( min: 1 ), Sanitize( 'trim' )`, a name of three
 * spaces passes and then becomes empty. Add a check instead: {@see NotBlank}
 * refuses the empty name that three spaces trim to.
 *
 * ```php
 * #[NotBlank, Sanitize( 'trim' )]
 * public string $name;
 * ```
 *
 * @rationale
 * Laravel, Symfony's forms, Zod and Pydantic all clean before checking, and a
 * rule's `check()` does too (Dec 2026, audit 4): a check looking up the value
 * as sent passed `Victim-Key` while `handle()` wrote `victim-key`. The schema
 * cannot follow: WordPress checks an ability's input against its published
 * schema before any of this runs, and the published schema is what a caller
 * checks before sending. Checking the cleaned value against the schema again
 * was ruled out, since one value could then pass or fail depending on which of
 * two checks you were looking at.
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
