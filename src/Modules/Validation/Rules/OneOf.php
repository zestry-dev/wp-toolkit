<?php

/**
 * Validation API: OneOf rule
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
 * The only values allowed.
 *
 * ```
 * #[OneOf( 'web', 'phone', 'in-person' )]
 * public string $channel = 'web';
 * ```
 *
 * To switch on the value in your code, type the property as an enum instead.
 * You then get the case back, not a string.
 */
#[\Attribute( \Attribute::TARGET_PROPERTY )]
final class OneOf extends Rule {

	/**
	 * The values allowed.
	 *
	 * @var array<int, mixed>
	 */
	private readonly array $values;

	/**
	 * Set the values.
	 *
	 * @param mixed ...$values The values allowed.
	 */
	public function __construct( mixed ...$values ) {
		$this->values = \array_values( $values );
	}

	/**
	 * The schema keywords the value must meet.
	 *
	 * @return array<string, mixed>
	 */
	public function get_schema(): array {
		return array( 'enum' => $this->values );
	}
}
