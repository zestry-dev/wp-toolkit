<?php

/**
 * Core API: File-discovery exception class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel\Exceptions;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a module's file-based discovery cannot proceed.
 *
 * Catch this to handle a malformed discovery layout in any module that reads files,
 * without catching unrelated failures. It is thrown in these cases:
 *
 * - **A discovered file returned the wrong thing.** The usual cause is a missing
 *   `return`, because `require` yields `1` for a file that returns nothing.
 * - **Two files resolve to one registered name.** This needs a name built from
 *   more than the filename: `reports.php` and `reports/index.php` are two paths
 *   for one admin page.
 * - **An admin page is nested under a page that cannot hold it.** No menu lists
 *   the page, which happens in two cases:
 *   - its folder has no page of its own
 *   - its parent is hidden or in the other admin menu
 *
 *   Add `index.php` in the folder, add `<folder>.php` beside it, or return a
 *   `parent()`.
 * - **A filename the destination cannot carry.** These names fail:
 *   - an admin page slug that a URL would have to encode
 *   - an ability name outside `[a-z0-9-]`
 *   - an icon name outside the icon pattern
 * - **An SVG icon that WordPress would change without refusing.** It registers and
 *   then renders incomplete.
 * - **A folder named like a file.** A directory called `reports.php` is handed to
 *   discovery as a file. Only plugin debug mode checks for this.
 * - **An icon that draws nothing or points nowhere.** The template produces no
 *   output, or it asks for a collection that nothing has registered.
 * - **WordPress refused the registration.** The `register_*` call returned
 *   `false`, `null` or a `WP_Error` and did not throw.
 *
 * **The toolkit refuses a name and never repairs it.** A name spelled for you is
 * a name you cannot find again. Rename the file.
 *
 * `wp zt make` writes an acceptable name and says when it changed yours.
 *
 * The class extends {@see ModuleException}, and therefore `\RuntimeException`.
 * One `catch ( ModuleException $e )` around boot covers every way a module can fail
 * to come up. To write a discovery module of your own, call {@see name_collision()}
 * to build the same message the built-in modules use.
 *
 * @rationale
 * The class extends `\RuntimeException` and not `\InvalidArgumentException`.
 *
 * - The guards receive no argument: the offending value is what `require`
 *   returned.
 * - `\LogicException` covers errors that reading the code detects. Which files
 *   exist on disk is a runtime fact.
 * - A bad argument that is not discovery stays `\InvalidArgumentException`.
 *   Examples: an unsafe path, an unknown schedule name, a placeholder that binds
 *   to nothing.
 */
class DiscoveryException extends ModuleException {

	/**
	 * Returns the exception for a registration that WordPress refused.
	 *
	 * Most of WordPress's `register_*` functions return `false`, `null` or a
	 * `WP_Error` on failure and do not throw. An unchecked call leaves the feature
	 * absent with no message, and it looks like broken code.
	 *
	 * **Only where WordPress is silent.**
	 *
	 * - `register_post_type()`, `register_taxonomy()` and `register_block_type()`
	 *   refuse without any message, so a module checks them.
	 * - `register_meta()`, `register_rest_route()` and `wp_register_ability()` call
	 *   `_doing_it_wrong()` on every refusal. The module leaves those to WordPress,
	 *   because a fatal error instead of a notice would take the site down.
	 *
	 * @param string $kind   What was being registered, e.g. `post type`.
	 * @param string $name   The name, which is the file's name.
	 * @param string $reason WordPress's own message, when it gave one.
	 * @return self
	 *
	 * @internal
	 */
	public static function registration_refused( string $kind, string $name, string $reason = '' ): self {
		return new self(
			\sprintf(
				'WordPress refused to register the %1$s "%2$s" from %2$s.php.%3$s',
				$kind,
				$name,
				'' === $reason ? ' It gave no reason, which usually means the name is not one it accepts.' : ' ' . $reason
			)
		);
	}

	/**
	 * Returns the exception for two files that claim one name.
	 *
	 * @param string $label What the module discovers, e.g. `commands`.
	 * @param string $name  The name both files resolved to.
	 * @param string $first The file that claimed it.
	 * @param string $other The file that collided with it.
	 * @return self
	 */
	public static function name_collision( string $label, string $name, string $first, string $other ): self {
		return new self(
			\sprintf(
				'Two %1$s resolve to the name "%2$s": %3$s and %4$s. Only one file can have that name,'
					. ' so rename the other.',
				$label,
				$name,
				$first,
				$other
			)
		);
	}

	/**
	 * Returns the exception for an ability whose name WordPress does not accept.
	 *
	 * The abilities registry matches `^[a-z0-9-]+/[a-z0-9-]+$` and refuses anything
	 * else. Its `_doing_it_wrong()` notice arrives long after boot and names no
	 * file. `$abilities->run()` takes the local name, so the name on disk must be
	 * valid.
	 *
	 * @param string $file The discovered path, relative to the abilities root.
	 * @param string $name The full name it asked to register under.
	 * @return self
	 *
	 * @internal
	 */
	public static function unregistrable_ability_name( string $file, string $name ): self {
		return new self(
			\sprintf(
				'The ability "%1$s" would register as "%2$s", which WordPress refuses: an ability name'
					. ' takes only lowercase letters, digits and dashes on either side of the `/`.'
					. ' Rename the file.',
				$file,
				$name
			)
		);
	}

	/**
	 * Returns the exception for a folder named like a file that discovery loads.
	 *
	 * Discovery treats a name that ends in the extension it wants as a file, without
	 * asking the filesystem. PHP's error for loading a folder does not say that it is
	 * a folder. The check runs only in plugin debug mode (`{SLUG}_DEBUG`).
	 *
	 * @param string $path The folder's absolute path.
	 * @return self
	 *
	 * @internal
	 */
	public static function folder_named_like_a_file( string $path ): self {
		return new self(
			\sprintf(
				'"%s" is a folder, but its name ends like a file this plugin loads, so it would be loaded as one. Rename the folder.',
				$path
			)
		);
	}

	/**
	 * Returns the exception for a page whose slug cannot appear in a URL.
	 *
	 * WordPress puts an admin page's slug after `?page=`. A character that a URL has to
	 * encode does not survive. `settings&more.php` asks for
	 * `?page={slug}_settings&more`, where the `&` ends the query argument, and the
	 * page answers with a permissions error.
	 *
	 * @param string $file The discovered path, relative to the pages root.
	 * @param string $slug The slug it asked to register under.
	 * @return self
	 *
	 * @internal
	 */
	public static function unsafe_page_slug( string $file, string $slug ): self {
		return new self(
			\sprintf(
				'The admin page "%1$s" would register as "%2$s", which cannot appear in a URL as'
					. ' `?page=%2$s`. Rename the file using only letters, digits, `-`, `_`, `.` or `~`.',
				$file,
				$slug
			)
		);
	}

	/**
	 * Returns the exception for an icon whose name WordPress does not accept.
	 *
	 * Both icon registries match `^[a-z0-9]([a-z0-9_-]*[a-z0-9])?$`, and WordPress
	 * refuses anything else with a `_doing_it_wrong()` notice on `init` that names no
	 * file. Unlike an ability name, an icon name may contain underscores.
	 *
	 * @param string $file The discovered path, relative to the icons root.
	 * @param string $name The full name it asked to register under.
	 * @return self
	 *
	 * @internal
	 */
	public static function unregistrable_icon_name( string $file, string $name ): self {
		return new self(
			\sprintf(
				'The icon "%1$s" would register as "%2$s", which WordPress refuses: an icon name takes'
					. ' lowercase letters, digits, dashes and underscores, and must start and end with a'
					. ' letter or digit. Rename the file.',
				$file,
				$name
			)
		);
	}

	/**
	 * Returns the exception for an icon template that rendered nothing.
	 *
	 * An icon component echoes its SVG and returns its label. A template with no
	 * output draws nothing. The usual cause is a `return` above the markup.
	 *
	 * @param string $file The discovered path, relative to the icons root.
	 * @return self
	 *
	 * @internal
	 */
	public static function empty_icon_template( string $file ): self {
		return new self(
			\sprintf(
				'The icon "%s" rendered nothing. An icon template echoes its SVG and returns its label, so'
					. ' check the `return` sits below the markup rather than above it.',
				$file
			)
		);
	}

	/**
	 * Returns the exception for an icon filed under an unregistered collection.
	 *
	 * WordPress groups the editor's picker by collection, so an icon in a missing
	 * collection has no group. The check uses WordPress's registry, so `core` and a
	 * collection that another plugin registered both pass.
	 *
	 * @param string $file       The discovered path, relative to the icons root.
	 * @param string $collection The collection it asked for.
	 * @return self
	 *
	 * @internal
	 */
	public static function unknown_icon_collection( string $file, string $collection ): self {
		return new self(
			\sprintf(
				'The icon "%1$s" belongs to the collection "%2$s", which nothing has registered. Declare it'
					. ' with `add_collections()` from the module\'s initializer, or correct the name.',
				$file,
				$collection
			)
		);
	}

	/**
	 * Returns the exception for an icon that WordPress would sanitize down.
	 *
	 * WordPress runs every icon through `wp_kses()`. The list allows `<svg>`,
	 * `<path>` and `<polygon>` and a few attributes on each. WordPress removes
	 * anything else and keeps the rest.
	 *
	 * The icon registers but renders wrongly, often invisibly: an outline icon
	 * loses `stroke` and keeps `fill="none"`.
	 *
	 * The exception is thrown while `{SLUG}_DEBUG` is on (`wp zt debug on`). Redraw
	 * the icon with filled paths. Most vector editors offer this as "outline stroke"
	 * or "expand".
	 *
	 * @param string   $file The discovered path, relative to the icons root.
	 * @param string[] $lost The element and attribute names that would not survive.
	 * @return self
	 *
	 * @internal
	 */
	public static function stripped_icon_markup( string $file, array $lost ): self {
		return new self(
			\sprintf(
				'WordPress would remove %1$s from the icon "%2$s", so it would render incomplete.'
					. ' Redraw it with filled paths: only the svg, path and polygon elements survive, plus'
					. ' rect and circle from WordPress 7.2, with a few attributes each.',
				\implode( ', ', $lost ),
				$file
			)
		);
	}
}
