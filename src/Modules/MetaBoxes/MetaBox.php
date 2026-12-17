<?php

/**
 * MetaBoxes API: MetaBox base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\MetaBoxes;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;
use Zestry\WPToolkit\Kernel\Traits\WithEnablement;

/**
 * One panel on the post or comment edit screen.
 *
 * A file in `resources/meta-boxes/` returns one of these. You write the markup
 * and decide what to store. The module handles the nonce and the checks that
 * decide whether a `save_post` is a save worth acting on.
 *
 * @stub meta-box.php.stub
 *
 * @example A box
 * `render()` writes the form. The module prints the nonce field. Escape what you
 * print.
 *
 * ```
 * use Acme\Plugin\Core\Modules\Fields\Fields;
 * use Acme\Plugin\Core\Modules\MetaBoxes\MetaBox;
 * use WP_Post;
 *
 * return new class extends MetaBox {
 *
 *     public function title(): string {
 *         return __( 'Book details', 'acme-plugin' );
 *     }
 *
 *     public function screens(): array {
 *         return array( 'book' );
 *     }
 *
 *     public function render( object $post ): void {
 *         $fields = $this->with( Fields::class );
 *
 *         printf(
 *             '<label for="acme_rating">%s</label>
 *              <input type="number" id="acme_rating" name="acme_rating" value="%s" min="1" max="5">',
 *             esc_html__( 'Rating', 'acme-plugin' ),
 *             esc_attr( (string) $fields->get( $post->ID, 'acme_rating', '' ) )
 *         );
 *     }
 *
 *     public function fields(): array {
 *         return array( 'acme_rating' );
 *     }
 *
 *     public function save( object $post ): void {
 *         // The field above is already stored. Nothing else to do here.
 *     }
 * };
 * ```
 */
abstract class MetaBox implements PluginAware {

	use WithPlugin;
	use WithEnablement;

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * @return void
	 */
	final public function __construct() {}

	/**
	 * The heading shown on the panel.
	 *
	 * @return string A short, translated title.
	 */
	abstract public function title(): string;

	/**
	 * The screens this box appears on.
	 *
	 * Return post type names for a post box. Override this for a custom post
	 * type, because the default is the built-in `post`.
	 *
	 * A comment box needs nothing here. WordPress renders one comment edit
	 * screen and cannot target a comment type. `comment` is the default and the
	 * only value that draws a box.
	 *
	 * @return string[]
	 */
	public function screens(): array {
		return array( $this->object_type()->value );
	}

	/**
	 * Which kind of screen this box belongs to.
	 *
	 * @return MetaBoxType
	 */
	public function object_type(): MetaBoxType {
		return MetaBoxType::Post;
	}

	/**
	 * Write the panel's markup.
	 *
	 * You escape everything you print: `esc_attr()` for a value in an attribute
	 * and `esc_html()` for a value in text. The module prints the nonce field
	 * before this method runs.
	 *
	 * A post box may name the parameter `$post`, as the example does. It is a
	 * `WP_Comment` on the comment screen.
	 *
	 * @param \WP_Post|\WP_Comment $edited The object being edited.
	 * @return void
	 */
	abstract public function render( object $edited ): void;

	/**
	 * Store what the form submitted.
	 *
	 * **This runs only for a real save by a permitted user.** For a post,
	 * `save_post` also fires for autosaves and revisions. An autosave carries
	 * none of your fields.
	 *
	 * A handler without a check would read them as empty and erase what is
	 * stored. A comment has neither case and arrives on `edit_comment`.
	 *
	 * Before this method runs, the module checks the nonce and
	 * {@see can_edit()}. For a post it also skips autosaves and revisions.
	 *
	 * `$edited` is the `WP_Post` or `WP_Comment` being saved, matching
	 * {@see object_type()}.
	 *
	 * This method runs after every key named by {@see fields()} has been
	 * stored. It handles what that list cannot store. Leave it empty when the
	 * list covers everything.
	 *
	 * `$_POST` holds raw values that nothing has unslashed. Writing through
	 * {@see \Zestry\WPToolkit\Modules\Fields\Fields::set()} applies the field's
	 * `validate()`. WordPress applies its `sanitize()` on any write, including
	 * a bare `update_post_meta()`.
	 *
	 * @param \WP_Post|\WP_Comment $edited The object being saved.
	 * @return void
	 */
	abstract public function save( object $edited ): void;

	/**
	 * The meta keys this box's form submits.
	 *
	 * Name the keys and the module reads them. It unslashes each submitted
	 * value and writes it through
	 * {@see \Zestry\WPToolkit\Modules\Fields\Fields::set()}, so the field's
	 * `validate()` and `sanitize()` both apply.
	 *
	 * - A key the form did not submit is left alone and not written empty.
	 * - A field the current user may not write is skipped without a message.
	 *   The field's own `can_edit()` applies, so listing a field here does not
	 *   bypass it.
	 *
	 * ```
	 * public function fields(): array {
	 *     return array( 'acme_rating', 'acme_blurb' );
	 * }
	 * ```
	 *
	 * This covers a form whose inputs are named after the fields they edit.
	 * {@see save()} runs afterwards for anything else. A value assembled from
	 * several inputs, a taxonomy term and non-meta data are examples.
	 *
	 * @return string[] Meta keys declared by your `resources/fields/` files.
	 */
	public function fields(): array {
		return array();
	}

	/**
	 * Which column of the edit screen the panel sits in.
	 *
	 * @return Context
	 */
	public function context(): Context {
		return Context::Advanced;
	}

	/**
	 * Where the panel sits among the others in its column.
	 *
	 * @return Priority
	 */
	public function priority(): Priority {
		return Priority::Default;
	}

	/**
	 * Whether a user may save this box on a given object.
	 *
	 * This is checked before {@see save()}, on top of the nonce. The default
	 * asks whether the user can edit the object, which the screen required to
	 * show them the box.
	 *
	 * - To narrow it, call the default and add your condition:
	 *   `parent::can_edit( $object_id, $user_id ) && ...`. Ask about `$user_id`
	 *   with `user_can()`.
	 * - Each field listed in {@see fields()} is checked again on its own. The
	 *   module skips it when the user may not write it.
	 *
	 * @param int $object_id The post or comment being saved.
	 * @param int $user_id   The user saving it.
	 * @return bool
	 */
	public function can_edit( int $object_id, int $user_id ): bool {
		return \user_can( $user_id, 'edit_' . $this->object_type()->value, $object_id );
	}

	/**
	 * The identifier this box is registered under.
	 *
	 * It is your filename with the plugin slug prefixed. A box's id is an
	 * element id on a screen that every plugin can add to.
	 * `resources/meta-boxes/details.php` gives `{plugin-slug}_details`.
	 *
	 * @return string
	 */
	final public function get_id(): string {
		return $this->meta_boxes()->get_id_of( $this );
	}

	/**
	 * The module that discovered this box.
	 *
	 * @return MetaBoxes
	 */
	final protected function meta_boxes(): MetaBoxes {
		return $this->with( MetaBoxes::class );
	}
}
