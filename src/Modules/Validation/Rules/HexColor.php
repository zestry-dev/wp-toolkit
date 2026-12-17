<?php

/**
 * Validation API: HexColor rule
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
 * A color written `#rgb` or `#rrggbb`.
 *
 * ```
 * #[HexColor]
 * public string $accent = '#3858e9';
 * ```
 */
#[\Attribute( \Attribute::TARGET_PROPERTY )]
final class HexColor extends Rule {

	/**
	 * Publishes `format: hex-color`, which WordPress checks.
	 *
	 * @return array<string, mixed>
	 */
	public function get_schema(): array {
		return array( 'format' => 'hex-color' );
	}
}
