<?php

/**
 * MetaBoxes API: screen context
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
 * Where on the edit screen a box appears.
 *
 * The edit screen renders exactly these three contexts. A box registered under
 * any other context registers without an error and is never drawn. For that
 * reason the contexts are a closed set and not a string.
 */
enum Context: string {

	/**
	 * The narrow column beside the editor.
	 */
	case Side = 'side';

	/**
	 * The main column, directly under the editor.
	 */
	case Normal = 'normal';

	/**
	 * The main column, below everything in `Normal`. The WordPress default.
	 */
	case Advanced = 'advanced';
}
