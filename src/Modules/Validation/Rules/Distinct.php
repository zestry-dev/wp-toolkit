<?php

/**
 * Validation API: Distinct rule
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
 * No item of a list may appear twice.
 *
 * ```
 * #[ListOf( 'int' ), Distinct]
 * public array $post_ids = array();
 * ```
 *
 * It compares the items with one another, never with anything stored. A lookup
 * such as "not already registered" is a rule of your own with a `check()`:
 *
 * ```
 * #[Rule( check: array( self::class, 'is_free' ) )]
 * public string $email;
 *
 * public static function is_free( string $value ): ?string {
 *     return email_exists( $value ) ? __( 'That email is already registered.', 'acme' ) : null;
 * }
 * ```
 *
 * @rationale
 * The rule is named `Distinct`, not `Unique`. `Unique` reads as "nobody else
 * has this value", which is a database check a plugin writes itself.
 */
#[\Attribute( \Attribute::TARGET_PROPERTY )]
final class Distinct extends Rule {

	/**
	 * The schema keywords the value must meet.
	 *
	 * @return array<string, mixed>
	 */
	public function get_schema(): array {
		return array( 'uniqueItems' => true );
	}
}
