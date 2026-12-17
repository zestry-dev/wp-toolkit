<?php

/**
 * Validation API: Property attribute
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
 * Declares a property as part of its class's shape.
 *
 * `#[Property]` is only needed for a property with no other attribute. A rule,
 * {@see ListOf} or {@see MapOf} already declares one:
 *
 * ```
 * #[Property]
 * public int $order_id;
 *
 * #[Email]                     // declared by the rule
 * public string $email;
 * ```
 *
 * It takes no description. A route publishes one through `args()` and an
 * ability through `input_schema()`, where `__()` can translate it. See
 * [Translating](README.md#translating).
 *
 * @rationale
 * It took a description until 0.6.0. An attribute argument must be a constant
 * expression, so that text could never be translated.
 *
 * PHP ignores extra arguments to a constructor. Validation refuses any argument
 * and names the property, so an old description is never dropped without a word.
 */
#[\Attribute( \Attribute::TARGET_PROPERTY )]
final class Property {
}
