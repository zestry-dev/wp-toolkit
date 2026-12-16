<?php

/**
 * MetaBoxes API: the screen a box belongs to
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
 * What kind of screen a box appears on.
 *
 * WordPress renders meta boxes on two screens only: the post edit screen and
 * the comment edit screen. Terms and users have no meta boxes. They take custom
 * fields through action hooks that print table rows.
 *
 * Saving differs between the two, so a box declares its type. The toolkit does
 * not infer it.
 *
 * - A post save arrives on `save_post`, and may be an autosave or a revision.
 * - A comment save arrives on `edit_comment`, and is never an autosave or a
 *   revision.
 */
enum MetaBoxType: string {

	/**
	 * The post edit screen. Screens are post type names.
	 */
	case Post = 'post';

	/**
	 * The comment edit screen. Its only screen is `comment`.
	 */
	case Comment = 'comment';
}
