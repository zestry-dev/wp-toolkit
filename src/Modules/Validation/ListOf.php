<?php

/**
 * Validation API: ListOf attribute
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Validation;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * Says an `array` property is a list, and what each item is.
 *
 * PHP has no typed arrays, so this says what `list<Guest>` would:
 *
 * ```
 * #[ListOf( Guest::class )]
 * public array $guests = array();
 *
 * #[ListOf( 'string' ), Each( new Slug() )]
 * public array $tags = array();
 * ```
 *
 * An item is a class, an enum, a date, or one of `'string'`, `'int'`,
 * `'float'`, `'bool'`, `'object'` (keys of the caller's choosing) and `'mixed'`
 * (anything at all). Rules for each item go in {@see Each}; rules on the
 * property itself, such as {@see Rules\Count}, apply to the list.
 *
 * You always get a list back, indexed from 0, even when the caller sent gaps
 * or `?tags=a,b` in a query string.
 *
 * A `'mixed'` item is taken as sent: nothing casts it, and only its own
 * {@see Each} rules clean it. When a stated
 * schema says what it must be -- `items` from a route's `args()`, say --
 * WordPress checks it against that whole, and reports the first problem it
 * finds in its own words, such as `items[1][id] is not of type integer.`
 * For every problem reported at its own path, declare the shape as a
 * {@see Structure} instead. A `'mixed'` item with no stated schema accepts
 * anything. The same holds
 * for a `'mixed'` value in a {@see MapOf}.
 *
 * What the stated schema says about the list itself -- `minItems`,
 * `maxItems`, `uniqueItems` -- is checked once each item has passed.
 */
#[\Attribute( \Attribute::TARGET_PROPERTY )]
final class ListOf {

	/**
	 * Declare the list.
	 *
	 * @param string $type What each item is: a class name, or `'string'`, `'int'`, `'float'`, `'bool'`, `'object'`, `'mixed'`.
	 */
	public function __construct(
		public readonly string $type
	) {}
}
