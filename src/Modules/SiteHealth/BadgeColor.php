<?php

/**
 * SiteHealth API: badge colour
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\SiteHealth;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * The color of the badge beside a check's label on the Status tab.
 *
 * WordPress styles six badge colors. This enum lists them, so a typo cannot
 * give an unstyled badge.
 */
enum BadgeColor: string {

	/**
	 * The default, and what WordPress uses for its own informational badges.
	 */
	case Blue = 'blue';

	/**
	 * Muted, for a badge that should not draw the eye.
	 */
	case Gray = 'gray';

	/**
	 * Good news, such as a passing check.
	 */
	case Green = 'green';

	/**
	 * A warning.
	 */
	case Orange = 'orange';

	/**
	 * A neutral accent.
	 */
	case Purple = 'purple';

	/**
	 * Something is wrong.
	 */
	case Red = 'red';
}
