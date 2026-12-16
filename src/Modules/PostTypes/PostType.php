<?php

/**
 * Post Types API: PostType base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\PostTypes;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;
use Zestry\WPToolkit\Kernel\Traits\WithEnablement;

/**
 * Base class for a file-based custom post type registration.
 *
 * A post type file returns a subclass instance. The PostTypes module wires it,
 * so `with()` reaches every module. It then calls {@see get_args()} and passes
 * the result to WordPress core's `register_post_type()`.
 *
 * The post type's name comes from the file's name, not from this class.
 * `resources/post-types/book.php` registers as `book`. `wp zt make post-type
 * <name>` generates a starting point.
 *
 * Only `singular_name()` and `plural_name()` are required. {@see get_args()}
 * builds the commonly needed label set from them.
 *
 * - Without that set, WordPress core derives only `name`, `singular_name`,
 *   `menu_name`, `all_items` and `archives` from your names.
 * - Its other defaults read 'Add Post' and 'Search Posts', which is wrong for a
 *   custom post type.
 * - Labels outside the set keep WordPress's defaults unless `labels()` supplies
 *   them: `name_admin_bar`, `parent_item_colon`, `items_list` and the `item_*`
 *   status strings.
 *
 * WordPress caps a post type name at 20 characters, in the `wp_posts.post_type`
 * column and in `register_post_type()`. A plugin slug prefix leaves little room.
 *
 * The name is therefore not prefixed, like a taxonomy, a meta key and a block
 * name. Use a short, plain, globally unique name, as core and WooCommerce's
 * `product` do.
 *
 * @stub post-type.php.stub
 *
 * > [!IMPORTANT]
 * > **A post type name is not prefixed with your plugin slug.** The second
 * > plugin that registers `book` replaces the first one's arguments, labels and
 * > capabilities. Put your own prefix in the filename:
 * > `resources/post-types/acme-book.php`.
 *
 */
abstract class PostType implements PluginAware {

	use WithPlugin;
	use WithEnablement;

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * @return void
	 */
	final public function __construct() {}

	/**
	 * The singular display name, e.g. 'Book'.
	 *
	 * Used as written for the `singular_name` label and the labels that name one
	 * item (`Add New Book`, `Edit Book`, ...). The menu label uses
	 * {@see plural_name()}.
	 *
	 * @return string
	 */
	abstract public function singular_name(): string;

	/**
	 * The plural display name, e.g. 'Books'.
	 *
	 * @return string
	 */
	abstract public function plural_name(): string;

	/**
	 * Additional or overriding labels beyond {@see get_args()}'s defaults.
	 *
	 * The base label set covers the commonly needed keys. Override this to replace
	 * a label or add a missing key, such as `parent_item_colon` on a hierarchical
	 * post type.
	 *
	 * @return array<string, string>
	 */
	public function labels(): array {
		return array();
	}

	/**
	 * The features this post type supports in the editor.
	 *
	 * @return string[] Any of WordPress's post-type `supports` keys, e.g.
	 *                   'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields'.
	 */
	public function supports(): array {
		return array( 'title', 'editor' );
	}

	/**
	 * Whether the post type is intended for public display on the front end.
	 *
	 * This is a bundle: WordPress derives `publicly_queryable`, `show_ui`,
	 * `show_in_nav_menus` and `exclude_from_search` from it. `show_in_menu` follows
	 * `show_ui`, and `show_in_admin_bar` follows `show_in_menu`. Each has its own
	 * method below to break out of the bundle.
	 *
	 * @return bool
	 */
	public function is_public(): bool {
		return true;
	}

	/**
	 * Whether the post type gets a management UI in the admin.
	 *
	 * Null (the default) lets WordPress derive it from {@see is_public()}. Return a
	 * bool for a combination `public` alone cannot express. For example,
	 * `is_public()` false and this true keep a post type off the front end and
	 * editable in the admin.
	 *
	 * @return bool|null
	 */
	public function is_shown_in_ui(): ?bool {
		return null;
	}

	/**
	 * Where the post type appears in the admin menu.
	 *
	 * Requires {@see is_shown_in_ui()} to be on, and defaults to it.
	 *
	 * @return bool|string|null True for a top-level menu of its own, false for
	 *                           no menu entry, or the slug of an existing
	 *                           top-level menu (`'tools.php'`,
	 *                           `'edit.php?post_type=book'`) to nest it there as
	 *                           a submenu.
	 */
	public function is_shown_in_menu(): bool|string|null {
		return null;
	}

	/**
	 * Whether the post type is offered when building a nav menu.
	 *
	 * Null (the default) derives it from {@see is_public()}.
	 *
	 * @return bool|null
	 */
	public function is_shown_in_nav_menus(): ?bool {
		return null;
	}

	/**
	 * Whether the post type appears in the admin bar's "+ New" menu.
	 *
	 * Null (the default) derives it from {@see is_shown_in_menu()}.
	 *
	 * @return bool|null
	 */
	public function is_shown_in_admin_bar(): ?bool {
		return null;
	}

	/**
	 * Whether front-end queries may request this post type.
	 *
	 * Null (the default) derives it from {@see is_public()}. Turn this off and
	 * leave {@see is_shown_in_ui()} on to make a post type admin-only while it
	 * keeps its editing screens.
	 *
	 * @return bool|null
	 */
	public function is_publicly_queryable(): ?bool {
		return null;
	}

	/**
	 * Whether the post type is kept out of front-end search results.
	 *
	 * Null (the default) derives it from the inverse of {@see is_public()}. A
	 * public post type is searchable, and a non-public one is not.
	 *
	 * @return bool|null
	 */
	public function is_excluded_from_search(): ?bool {
		return null;
	}

	/**
	 * Whether this post type has an archive page.
	 *
	 * @return bool|string True for the default archive slug (the post type
	 *                      name), a string for a custom archive slug, or false
	 *                      to disable the archive entirely.
	 */
	public function has_archive(): bool|string {
		return true;
	}

	/**
	 * Whether child pages can be created (a hierarchical post type, like Pages).
	 *
	 * @return bool
	 */
	public function is_hierarchical(): bool {
		return false;
	}

	/**
	 * Whether this post type is exposed through the REST API and block editor.
	 *
	 * @return bool
	 */
	public function is_shown_in_rest(): bool {
		return true;
	}

	/**
	 * The capability name that WordPress derives this post type's capabilities from.
	 *
	 * WordPress builds names such as `edit_{type}` and `delete_{type}s` from it.
	 * Return `'post'` to reuse the built-in Post capabilities, which leaves
	 * nothing extra to manage. Return a distinct name to give this post type a
	 * capability set of its own.
	 *
	 * > [!CAUTION]
	 * > **Grant a custom capability type to a role before anyone can use it.**
	 * > WordPress derives the capabilities but assigns them to no role. Until a
	 * > role holds them, nobody can manage the post type, an administrator
	 * > included.
	 *
	 * For a capability type `book`, grant these:
	 *
	 * - `edit_books`, `edit_others_books`, `edit_published_books` and
	 *   `edit_private_books`
	 * - `publish_books` and `read_private_books`
	 * - `delete_books`, `delete_others_books`, `delete_published_books` and
	 *   `delete_private_books`
	 *
	 * A role that writes only its own posts gets the ones without `others`.
	 * WordPress checks each post's author and status against them, as
	 * {@see has_mapped_capabilities()} describes.
	 *
	 * @return string
	 */
	public function capability_type(): string {
		return 'post';
	}

	/**
	 * Whether WordPress checks a post's author and status before a user acts on it.
	 *
	 * On by default. Editing someone else's book then needs `edit_others_books`,
	 * and editing a published one needs `edit_published_books`.
	 *
	 * WordPress leaves it off for a capability type of its own, so this method
	 * turns it on. The value becomes WordPress's `map_meta_cap` argument.
	 *
	 * > [!CAUTION]
	 * > **Turning this off lets any holder of `edit_book` edit every post of the
	 * > type.** Private posts are included. Turn it off only when your own
	 * > `map_meta_cap` filter checks the post's author and status.
	 *
	 * @return bool
	 */
	public function has_mapped_capabilities(): bool {
		return true;
	}

	/**
	 * The permalink structure, or false to disable pretty permalinks for this
	 * post type entirely.
	 *
	 * Becomes WordPress's own `rewrite` argument, so it takes the same keys:
	 * `slug`, `with_front`, `feeds`, `pages` and `ep_mask`.
	 *
	 * @return array<string, mixed>|false
	 */
	public function rewrite(): array|false {
		return array( 'slug' => $this->get_post_type() );
	}

	/**
	 * The dashicon or custom icon shown in the admin menu.
	 *
	 * @return string
	 */
	public function menu_icon(): string {
		return 'dashicons-admin-post';
	}

	/**
	 * The admin menu position, or null for the default ordering.
	 *
	 * @return int|null
	 */
	public function menu_position(): ?int {
		return null;
	}

	/**
	 * This post type's own name, as registered.
	 *
	 * Read from the PostTypes module's registry, which derives it from the
	 * file's name in the post types directory. The post type object stores no
	 * name.
	 *
	 * @return string
	 */
	final public function get_post_type(): string {
		return $this->post_types()->get_post_type_of( $this );
	}

	/**
	 * Build the full argument array passed to `register_post_type()`.
	 *
	 * Merges {@see get_default_labels()} with this post type's `labels()`
	 * overrides, then adds every other declared option. Override this method
	 * only for a `register_post_type()` argument that has no method above.
	 *
	 * @return array<string, mixed>
	 */
	public function get_args(): array {
		return array(
			'labels'              => \array_merge( $this->get_default_labels(), $this->labels() ),
			'public'              => $this->is_public(),
			// A null here is the same as omitting the key: WP_Post_Type::set_props()
			// derives each of these from `public` only when it is still null after
			// wp_parse_args(). Passing them unconditionally therefore costs nothing.
			'publicly_queryable'  => $this->is_publicly_queryable(),
			'exclude_from_search' => $this->is_excluded_from_search(),
			'show_ui'             => $this->is_shown_in_ui(),
			'show_in_menu'        => $this->is_shown_in_menu(),
			'show_in_nav_menus'   => $this->is_shown_in_nav_menus(),
			'show_in_admin_bar'   => $this->is_shown_in_admin_bar(),
			'has_archive'         => $this->has_archive(),
			'hierarchical'        => $this->is_hierarchical(),
			'show_in_rest'        => $this->is_shown_in_rest(),
			'supports'            => $this->supports(),
			'capability_type'     => $this->capability_type(),
			'map_meta_cap'        => $this->has_mapped_capabilities(),
			'rewrite'             => $this->rewrite(),
			'menu_icon'           => $this->menu_icon(),
			'menu_position'       => $this->menu_position(),
		);
	}

	/**
	 * The PostTypes module that manages this post type.
	 *
	 * @return PostTypes
	 */
	final protected function post_types(): PostTypes {
		return $this->with( PostTypes::class );
	}

	/**
	 * Build the default label set from `singular_name()` and `plural_name()`.
	 *
	 * Puts both names into the commonly needed label keys. The keys it leaves out
	 * keep WordPress's defaults. {@see get_args()} merges the `labels()` overrides
	 * on top.
	 *
	 * The two names are not translated here, because they are your own return
	 * values. Wrap them in `__()` to translate them. The surrounding phrases are
	 * translated, and `sprintf()` puts the name into them.
	 *
	 * @return array<string, string>
	 */
	private function get_default_labels(): array {
		$singular = $this->singular_name();
		$plural   = $this->plural_name();

		return array(
			'name'                  => $plural,
			'singular_name'         => $singular,
			'menu_name'             => $plural,
			'add_new'               => \__( 'Add New', 'zestry-toolkit' ),
			/* translators: %s: Singular post type name. */
			'add_new_item'          => \sprintf( \__( 'Add New %s', 'zestry-toolkit' ), $singular ),
			/* translators: %s: Singular post type name. */
			'edit_item'             => \sprintf( \__( 'Edit %s', 'zestry-toolkit' ), $singular ),
			/* translators: %s: Singular post type name. */
			'new_item'              => \sprintf( \__( 'New %s', 'zestry-toolkit' ), $singular ),
			/* translators: %s: Singular post type name. */
			'view_item'             => \sprintf( \__( 'View %s', 'zestry-toolkit' ), $singular ),
			/* translators: %s: Plural post type name. */
			'view_items'            => \sprintf( \__( 'View %s', 'zestry-toolkit' ), $plural ),
			/* translators: %s: Plural post type name. */
			'search_items'          => \sprintf( \__( 'Search %s', 'zestry-toolkit' ), $plural ),
			/* translators: %s: Plural post type name. */
			'not_found'             => \sprintf( \__( 'No %s found.', 'zestry-toolkit' ), $plural ),
			/* translators: %s: Plural post type name. */
			'not_found_in_trash'    => \sprintf( \__( 'No %s found in Trash.', 'zestry-toolkit' ), $plural ),
			/* translators: %s: Plural post type name. */
			'all_items'             => \sprintf( \__( 'All %s', 'zestry-toolkit' ), $plural ),
			/* translators: %s: Singular post type name. */
			'archives'              => \sprintf( \__( '%s Archives', 'zestry-toolkit' ), $singular ),
			/* translators: %s: Singular post type name. */
			'attributes'            => \sprintf( \__( '%s Attributes', 'zestry-toolkit' ), $singular ),
			/* translators: %s: Singular post type name. */
			'insert_into_item'      => \sprintf( \__( 'Insert into %s', 'zestry-toolkit' ), $singular ),
			/* translators: %s: Singular post type name. */
			'uploaded_to_this_item' => \sprintf( \__( 'Uploaded to this %s', 'zestry-toolkit' ), $singular ),
			'featured_image'        => \__( 'Featured Image', 'zestry-toolkit' ),
			'set_featured_image'    => \__( 'Set featured image', 'zestry-toolkit' ),
			'remove_featured_image' => \__( 'Remove featured image', 'zestry-toolkit' ),
			'use_featured_image'    => \__( 'Use as featured image', 'zestry-toolkit' ),
		);
	}
}
