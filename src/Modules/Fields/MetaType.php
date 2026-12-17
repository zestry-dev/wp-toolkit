<?php

/**
 * Fields API: the object a field attaches to
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Fields;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * What kind of thing a field is stored against.
 *
 * WordPress keeps a separate meta table per type. Its own meta functions take
 * the type as their first argument, as in `get_metadata( 'post', ... )`.
 *
 * A field declares one of these cases and not a string. A typo in a string
 * registers meta against a table that does not exist, and WordPress gives no
 * error.
 */
enum MetaType: string {

	/**
	 * Post meta. This is the common case and the default.
	 *
	 * Subtypes are post type names.
	 */
	case Post = 'post';

	/**
	 * Term meta. Subtypes are taxonomy names.
	 */
	case Term = 'term';

	/**
	 * User meta, which has no subtypes.
	 */
	case User = 'user';

	/**
	 * Comment meta, which has no subtypes.
	 *
	 * Comment types are not subtypes. `get_object_subtype()` returns `comment`
	 * for every comment, whatever its `comment_type`, so a field naming a
	 * comment type attaches to nothing.
	 */
	case Comment = 'comment';

	/**
	 * Whether meta of this type has subtypes.
	 *
	 * True for posts and terms, whose subtypes are post type and taxonomy
	 * names. False for users and comments.
	 *
	 * `get_object_subtype()` returns the literal `user` or `comment` for every
	 * user or comment, never a role or a `comment_type`. A field that names a
	 * subtype there registers meta that nothing matches. Leave
	 * {@see Field::subtypes()} empty.
	 *
	 * @return bool
	 */
	public function has_subtypes(): bool {
		return self::Post === $this || self::Term === $this;
	}
}
