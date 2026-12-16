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
 * The colour of the category badge beside a check's label.
 *
 * WordPress renders it as a class name, `<span class="badge {color}">`, and
 * styles exactly these six. Any other string gives an unstyled badge, and
 * nothing warns you. This enum limits the choice to the six.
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

	case Green = 'green';

	case Orange = 'orange';

	case Purple = 'purple';

	case Red = 'red';
}
