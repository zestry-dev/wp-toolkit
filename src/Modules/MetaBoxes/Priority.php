<?php

/**
 * MetaBoxes API: ordering within a context
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\MetaBoxes;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * Where a box sits among the others sharing its context.
 *
 * WordPress walks these four priorities in order. A box registered under any
 * other priority is never reached: it registers without an error and is never
 * drawn. For that reason the priorities are a closed set and not a string.
 */
enum Priority: string {

	/**
	 * Above everything else in the context.
	 */
	case High = 'high';

	/**
	 * Above `Default`, below `High`. Core's own boxes use this.
	 */
	case Core = 'core';

	/**
	 * The WordPress default.
	 */
	case Default = 'default';

	/**
	 * Below everything else in the context.
	 */
	case Low = 'low';
}
