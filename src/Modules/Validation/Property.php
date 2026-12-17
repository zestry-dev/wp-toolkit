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
 * Declares a property as part of its class's shape, and describes it.
 *
 * `#[Property]` is only needed for a property with no other attribute, or to
 * add a description. A rule, {@see ListOf} or {@see MapOf} already declares one:
 *
 * ```
 * #[Property( 'The order to cancel.' )]
 * public int $order_id;
 *
 * #[Property]
 * public Status $status;
 *
 * #[Email]                     // declared by the rule
 * public string $email;
 * ```
 *
 * The description is published with the schema. A caller reads it to decide
 * what to send, and cannot ask you. Write one wherever the name alone would
 * leave it guessing.
 *
 * A description cannot be translated here, because `__()` fails inside an
 * attribute. See [Translating](README.md#translating).
 */
#[\Attribute( \Attribute::TARGET_PROPERTY )]
final class Property {

	/**
	 * Declare the property.
	 *
	 * @param string $description What it is, in a sentence a stranger can act on.
	 */
	public function __construct(
		public readonly string $description = ''
	) {}
}
