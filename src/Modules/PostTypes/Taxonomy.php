<?php

/**
 * Post Types API: Taxonomy base class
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
 * Base class for a file-based custom taxonomy registration.
 *
 * A taxonomy file returns a subclass instance. The PostTypes module wires it,
 * calls {@see get_args()} and passes the result to WordPress core's
 * `register_taxonomy()`.
 *
 * Only `singular_name()`, `plural_name()` and `object_types()` are required.
 * Unlike a {@see PostType}, a taxonomy must also say what it attaches to.
 *
 * {@see get_args()} builds a full label set from the first two. Without that
 * label set, WordPress core falls back to the generic 'Tags' and 'Categories'
 * wording of the built-in taxonomies.
 *
 * The taxonomy's name comes from its filename, not from this class:
 * `resources/taxonomies/genre.php` registers as `genre`. Like a post type name,
 * it is not prefixed with your plugin slug. WordPress caps a taxonomy name at 32
 * characters, so use a short, plain, globally unique name.
 *
 * Taxonomies are registered after every post type (see {@see PostTypes}).
 * {@see object_types()} can therefore name any post type your plugin discovers,
 * in either directory, whatever the file order.
 *
 * A file at `resources/taxonomies/genre.php` attaches to a `book` post type discovered
 * from `resources/post-types/book.php`. `wp zt make taxonomy <name>` generates a
 * starting point.
 *
 * @stub taxonomy.php.stub
 *
 * > [!IMPORTANT]
 * > **A taxonomy name is not prefixed with your plugin slug.** The second
 * > plugin that registers `genre` replaces the first one's arguments and labels.
 * > Put your own prefix in the filename: `resources/taxonomies/acme-genre.php`.
 *
 */
abstract class Taxonomy implements PluginAware {

	use WithPlugin;
	use WithEnablement;

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * @return void
	 */
	final public function __construct() {}

	/**
	 * The singular display name, e.g. 'Genre'.
	 *
	 * @return string
	 */
	abstract public function singular_name(): string;

	/**
	 * The plural display name, e.g. 'Genres'.
	 *
	 * @return string
	 */
	abstract public function plural_name(): string;

	/**
	 * The post type name(s) this taxonomy attaches to.
	 *
	 * An entry may be a post type from your plugin's `resources/post-types/`
	 * directory (see {@see PostType}). It may also be any other registered post
	 * type, including WordPress's built-in `post`.
	 *
	 * @return string[]
	 */
	abstract public function object_types(): array;

	/**
	 * Additional or overriding labels beyond {@see get_args()}'s defaults.
	 *
	 * The base label set covers the commonly needed keys. Override this to replace
	 * a label or add a missing key, such as `parent_item` or `parent_item_colon`
	 * on a hierarchical taxonomy.
	 *
	 * @return array<string, string>
	 */
	public function labels(): array {
		return array();
	}

	/**
	 * Whether this taxonomy behaves like categories (true) or tags (false).
	 *
	 * - A hierarchical taxonomy supports parent and child terms. The admin edits it
	 *   with a checkbox tree, like WordPress's Category taxonomy.
	 * - A non-hierarchical taxonomy is flat. The admin edits it with a
	 *   comma-separated tag input, like WordPress's Tag taxonomy.
	 *
	 * @return bool
	 */
	public function is_hierarchical(): bool {
		return false;
	}

	/**
	 * Whether this taxonomy is exposed through the REST API and block editor.
	 *
	 * @return bool
	 */
	public function is_shown_in_rest(): bool {
		return true;
	}

	/**
	 * Whether this taxonomy is intended for public display on the front end.
	 *
	 * This is a bundle: WordPress derives `publicly_queryable`, `show_ui` and
	 * `show_in_nav_menus` from it, and `show_in_menu`, `show_tagcloud` and
	 * `show_in_quick_edit` from `show_ui`. Each of those has its own method
	 * below to break out of the bundle one argument at a time.
	 *
	 * @return bool
	 */
	public function is_public(): bool {
		return true;
	}

	/**
	 * Whether the taxonomy gets a management UI in the admin.
	 *
	 * Null (the default) lets WordPress derive it from {@see is_public()}. Return a
	 * bool for a combination `public` alone cannot express. For example,
	 * `is_public()` false and this true keep a taxonomy off the front end and
	 * editable in the admin.
	 *
	 * @return bool|null
	 */
	public function is_shown_in_ui(): ?bool {
		return null;
	}

	/**
	 * Whether the taxonomy gets a submenu entry under its post type's menu.
	 *
	 * Requires {@see is_shown_in_ui()} to be on, and defaults to it.
	 *
	 * @return bool|null
	 */
	public function is_shown_in_menu(): ?bool {
		return null;
	}

	/**
	 * Whether the taxonomy's terms are offered when building a nav menu.
	 *
	 * Null (the default) derives it from {@see is_public()}.
	 *
	 * @return bool|null
	 */
	public function is_shown_in_nav_menus(): ?bool {
		return null;
	}

	/**
	 * Whether front-end queries may request this taxonomy's term archives.
	 *
	 * Null (the default) derives it from {@see is_public()}.
	 *
	 * @return bool|null
	 */
	public function is_publicly_queryable(): ?bool {
		return null;
	}

	/**
	 * Whether the taxonomy is offered to the Tag Cloud widget.
	 *
	 * Null (the default) derives it from {@see is_shown_in_ui()}.
	 *
	 * @return bool|null
	 */
	public function is_shown_in_tagcloud(): ?bool {
		return null;
	}

	/**
	 * Whether the taxonomy is editable from the post list's `Quick Edit`.
	 *
	 * Null (the default) derives it from {@see is_shown_in_ui()}.
	 *
	 * @return bool|null
	 */
	public function is_shown_in_quick_edit(): ?bool {
		return null;
	}

	/**
	 * The permalink structure, or false to disable pretty permalinks for this
	 * taxonomy.
	 *
	 * Becomes WordPress's own `rewrite` argument, so it takes the same keys:
	 * `slug`, `with_front`, `hierarchical` and `ep_mask`.
	 *
	 * @return array<string, mixed>|false
	 */
	public function rewrite(): array|false {
		return array( 'slug' => $this->get_taxonomy() );
	}

	/**
	 * This taxonomy's own name, as registered.
	 *
	 * Read from the PostTypes module's registry, which derives it from the
	 * file's name in the taxonomies directory. The taxonomy object stores no
	 * name.
	 *
	 * @return string
	 */
	final public function get_taxonomy(): string {
		return $this->post_types()->get_taxonomy_of( $this );
	}

	/**
	 * Build the full argument array passed to `register_taxonomy()`.
	 *
	 * Merges {@see get_default_labels()} with this taxonomy's own `labels()`
	 * overrides, then adds every other declared option. Override this method
	 * only for a `register_taxonomy()` argument that has no method above.
	 *
	 * @return array<string, mixed>
	 */
	public function get_args(): array {
		return array(
			'labels'             => \array_merge( $this->get_default_labels(), $this->labels() ),
			'hierarchical'       => $this->is_hierarchical(),
			'public'             => $this->is_public(),
			// A null here is the same as omitting the key: WP_Taxonomy::set_props()
			// derives each of these from `public` only when it is still null after
			// wp_parse_args(). Passing them unconditionally therefore costs nothing.
			'publicly_queryable' => $this->is_publicly_queryable(),
			'show_ui'            => $this->is_shown_in_ui(),
			'show_in_menu'       => $this->is_shown_in_menu(),
			'show_in_nav_menus'  => $this->is_shown_in_nav_menus(),
			'show_tagcloud'      => $this->is_shown_in_tagcloud(),
			'show_in_quick_edit' => $this->is_shown_in_quick_edit(),
			'show_in_rest'       => $this->is_shown_in_rest(),
			'rewrite'            => $this->rewrite(),
		);
	}

	/**
	 * The PostTypes module that manages this taxonomy.
	 *
	 * @return PostTypes
	 */
	final protected function post_types(): PostTypes {
		return $this->with( PostTypes::class );
	}

	/**
	 * Build the full default label set from singular_name()/plural_name().
	 *
	 * Every format string is wrapped in `__()`, so `wp i18n make-pot` picks this
	 * file up. `$singular` and `$plural` stay untranslated, because they are your
	 * own return values.
	 *
	 * The keys `parent_item` and `parent_item_colon` apply only to a hierarchical
	 * taxonomy, so this method leaves them for `labels()` to add.
	 *
	 * @return array<string, string>
	 */
	private function get_default_labels(): array {
		$singular = $this->singular_name();
		$plural   = $this->plural_name();

		return array(
			'name'                       => $plural,
			'singular_name'              => $singular,
			'menu_name'                  => $plural,
			/* translators: %s: Plural taxonomy name. */
			'search_items'               => \sprintf( \__( 'Search %s', 'zestry-toolkit' ), $plural ),
			/* translators: %s: Plural taxonomy name. */
			'all_items'                  => \sprintf( \__( 'All %s', 'zestry-toolkit' ), $plural ),
			/* translators: %s: Singular taxonomy name. */
			'edit_item'                  => \sprintf( \__( 'Edit %s', 'zestry-toolkit' ), $singular ),
			/* translators: %s: Singular taxonomy name. */
			'view_item'                  => \sprintf( \__( 'View %s', 'zestry-toolkit' ), $singular ),
			/* translators: %s: Singular taxonomy name. */
			'update_item'                => \sprintf( \__( 'Update %s', 'zestry-toolkit' ), $singular ),
			/* translators: %s: Singular taxonomy name. */
			'add_new_item'               => \sprintf( \__( 'Add New %s', 'zestry-toolkit' ), $singular ),
			/* translators: %s: Singular taxonomy name. */
			'new_item_name'              => \sprintf( \__( 'New %s Name', 'zestry-toolkit' ), $singular ),
			/* translators: %s: Plural taxonomy name. */
			'not_found'                  => \sprintf( \__( 'No %s found.', 'zestry-toolkit' ), $plural ),
			/* translators: %s: Plural taxonomy name. */
			'no_terms'                   => \sprintf( \__( 'No %s', 'zestry-toolkit' ), $plural ),
			/* translators: %s: Plural taxonomy name. */
			'items_list_navigation'      => \sprintf( \__( '%s list navigation', 'zestry-toolkit' ), $plural ),
			/* translators: %s: Plural taxonomy name. */
			'items_list'                 => \sprintf( \__( '%s list', 'zestry-toolkit' ), $plural ),
			/* translators: %s: Plural taxonomy name. */
			'back_to_items'              => \sprintf( \__( '&larr; Go to %s', 'zestry-toolkit' ), $plural ),
			/* translators: %s: Plural taxonomy name. */
			'separate_items_with_commas' => \sprintf( \__( 'Separate %s with commas', 'zestry-toolkit' ), $plural ),
			/* translators: %s: Plural taxonomy name. */
			'add_or_remove_items'        => \sprintf( \__( 'Add or remove %s', 'zestry-toolkit' ), $plural ),
			/* translators: %s: Plural taxonomy name. */
			'choose_from_most_used'      => \sprintf( \__( 'Choose from the most used %s', 'zestry-toolkit' ), $plural ),
		);
	}
}
