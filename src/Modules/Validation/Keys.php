<?php

/**
 * Validation API: Keys attribute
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
 * Rules for every key of a {@see MapOf}.
 *
 * Inside `Keys` and `Each`, write a rule with `new`, since an attribute cannot
 * hold another attribute. `Slug` is your own rule, see {@see Rule}.
 *
 * ```
 * #[MapOf( 'string' ), Keys( new Slug() )]
 * public array $remap = array();
 * ```
 *
 * Keys are always strings. Only a `pattern` is published to clients, and the
 * toolkit checks every other key rule itself.
 */
#[\Attribute( \Attribute::TARGET_PROPERTY )]
final class Keys {

	/**
	 * The rules each key must meet.
	 *
	 * @var Rule[]
	 */
	public readonly array $rules;

	/**
	 * Declare the rules.
	 *
	 * @param Rule ...$rules The rules each key must meet.
	 */
	public function __construct( Rule ...$rules ) {
		$this->rules = $rules;
	}
}
