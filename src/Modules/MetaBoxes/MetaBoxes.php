<?php

/**
 * MetaBoxes API: MetaBoxes module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\MetaBoxes;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Traits\WithFolderWalker;
use Zestry\WPToolkit\Modules\Fields\Fields;
use Zestry\WPToolkit\Modules\Fields\MetaType;
use Zestry\WPToolkit\Modules\Path;

/**
 * Puts panels on the post and comment edit screens, and owns the save.
 *
 * A file in `resources/meta-boxes/` returns a {@see MetaBox}. Its filename is
 * the box's identifier, prefixed with your plugin slug:
 * `resources/meta-boxes/details.php` becomes `{plugin-slug}_details`.
 *
 * ## What this module does
 *
 * This module does not touch the markup. It owns the save, because `save_post`
 * fires far more often than a user pressing Update. Each of these guards is a
 * bug when you omit it:
 *
 * - **An autosave carries none of your fields.** Reading them anyway stores
 *   empty values over what was there.
 * - **A revision is saved as its own post.** Writing meta then attaches it to
 *   the revision and not the post.
 * - **Without a nonce, any page can submit that form on a user's behalf.**
 * - **Without a capability check, anyone who can reach the screen can write.**
 *
 * The module checks all four before your `save()` runs, and prints the nonce
 * field before your `render()` runs.
 *
 * ## The two screens that have boxes
 *
 * A box declares an {@see MetaBoxType}, `Post` or `Comment`. WordPress offers
 * boxes on those two screens only.
 *
 * Terms and users take custom fields through action hooks that print table
 * rows. Register their meta with {@see \Zestry\WPToolkit\Modules\Fields\Fields}
 * and render it on the term or profile form yourself.
 *
 * The comment screen has no autosaves and no revisions, so the nonce and the
 * capability guard a comment box.
 *
 * ## The block editor
 *
 * The block editor still shows classic boxes, and a post type without `editor`
 * support has nothing else. With the block editor, the modern equivalent is a
 * JavaScript sidebar panel on registered meta.
 *
 * A meta box is the option that needs no build step.
 *
 * @example A box
 * ```
 * // resources/meta-boxes/details.php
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
 *         // your markup
 *     }
 *
 *     public function save( object $post ): void {
 *         // reached only on a real save, by a user allowed to make it
 *     }
 * };
 * ```
 */
class MetaBoxes extends Module implements Bootable {

	use WithFolderWalker;

	/**
	 * Where boxes are discovered, relative to the plugin root.
	 */
	const BOXES_ROOT = 'resources/meta-boxes';

	/**
	 * Discovered boxes by screen type, then identifier.
	 *
	 * The nesting exists because an identifier is unique only within a screen.
	 * The post and comment edit screens are different pages. A box called
	 * `details` on each is two boxes.
	 *
	 * @var array<string, array<string, MetaBox>>|null
	 */
	private ?array $discovered = null;

	/**
	 * The saves in progress, keyed by screen type, object and box.
	 *
	 * A `save()` that calls `wp_update_post()` fires `save_post` again, which
	 * would enter the same box a second time.
	 *
	 * @var array<string, true>
	 */
	private array $saving = array();

	/**
	 * Every discovered box, by screen type and then by identifier.
	 *
	 * @return array<string, array<string, MetaBox>> Screen type => identifier => instance.
	 * @throws DiscoveryException When a file returns the wrong value.
	 */
	public function get_discovered_boxes(): array {
		if ( null !== $this->discovered ) {
			return $this->discovered;
		}

		$root_dir = $this->with( Path::class )->get_plugin_path( self::BOXES_ROOT );

		if ( ! \is_dir( $root_dir ) ) {
			// Absent: this plugin has none of these yet, which is not an error.
			$this->discovered = array();

			return $this->discovered;
		}

		$instances = array();

		foreach ( $this->walk_folder( $root_dir, array( 'php' ), 1 ) as $file ) {
			$box = $this->wire_box_file( $root_dir . '/' . $file );

			// Wired first, so is_enabled() can reach a module with `with()`.
			if ( ! $box->is_enabled() ) {
				continue;
			}

			$id   = $this->get_box_id( \basename( $file, '.php' ) );
			$type = $box->object_type()->value;

			// Scope by object type. A post box and a comment box may share a name,
			// and they are two boxes.
			if ( isset( $instances[ $type ][ $id ] ) ) {
				throw new DiscoveryException(
					\sprintf( 'Two %1$s meta boxes resolve to the identifier "%2$s". Rename one of them.', \esc_html( $type ), \esc_html( $id ) )
				);
			}

			$instances[ $type ][ $id ] = $box;
		}

		$this->discovered = $instances;

		return $this->discovered;
	}

	/**
	 * Every box belonging to one kind of screen, by identifier.
	 *
	 * @param MetaBoxType $type The screen type.
	 * @return array<string, MetaBox>
	 * @throws DiscoveryException When discovery fails.
	 */
	public function get_boxes_of( MetaBoxType $type ): array {
		return $this->get_discovered_boxes()[ $type->value ] ?? array();
	}

	/**
	 * The identifier a box file registers under.
	 *
	 * The plugin slug is the prefix. A box's id becomes an element id on a
	 * screen that every plugin can add panels to.
	 *
	 * @param string $name The box's local name, its filename without `.php`.
	 * @return string
	 */
	public function get_box_id( string $name ): string {
		return $this->get_plugin()->get_namespaced_name( $name );
	}

	/**
	 * The identifier of a box, from the file it was discovered in.
	 *
	 * @param MetaBox $box The instance to look up.
	 * @return string
	 * @throws \InvalidArgumentException When the instance was not discovered by
	 *      this module.
	 */
	public function get_id_of( MetaBox $box ): string {
		$id = \array_search( $box, $this->get_boxes_of( $box->object_type() ), true );

		if ( false === $id ) {
			throw new \InvalidArgumentException(
				\sprintf( 'The given %s instance was not discovered by this MetaBoxes module.', MetaBox::class )
			);
		}

		return $id;
	}

	/**
	 * Add every discovered box to the screens it names.
	 *
	 * @return void
	 * @throws DiscoveryException When discovery fails.
	 *
	 * @internal
	 */
	public function register_all(): void {
		foreach ( $this->get_discovered_boxes() as $boxes ) {
			foreach ( $boxes as $id => $box ) {
				$this->register_box( $id, $box );
			}
		}
	}

	/**
	 * Pass a post save to every box that should act on it.
	 *
	 * `save_post` fires for autosaves and revisions, and neither carries the
	 * form. A handler without these guards reads absent fields and stores empty
	 * values over what was there.
	 *
	 * @param int      $post_id The post being saved.
	 * @param \WP_Post $post    The post being saved.
	 * @return void
	 * @throws DiscoveryException When discovery fails.
	 *
	 * @internal
	 */
	public function save_all( int $post_id, \WP_Post $post ): void {
		// A comment save needs neither guard, because that screen has no
		// autosaves and no revisions.
		if ( \defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( false !== \wp_is_post_revision( $post_id ) ) {
			return;
		}

		$this->hand_to_boxes( MetaBoxType::Post, $post_id, $post, $post->post_type );
	}

	/**
	 * Pass a comment save to every box that should act on it.
	 *
	 * The comment screen has no autosave and no revisions, so the nonce and the
	 * capability are the whole check.
	 *
	 * @param int $comment_id The comment being saved.
	 * @return void
	 * @throws DiscoveryException When discovery fails.
	 *
	 * @internal
	 */
	public function save_comment( int $comment_id ): void {
		$comment = \get_comment( $comment_id );

		if ( ! $comment instanceof \WP_Comment ) {
			return;
		}

		$this->hand_to_boxes( MetaBoxType::Comment, $comment_id, $comment, 'comment' );
	}

	/**
	 * Register the hooks a box needs, for both screens that render one.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		\add_action( 'add_meta_boxes', array( $this, 'register_all' ) );
		\add_action( 'save_post', array( $this, 'save_all' ), 10, 2 );
		\add_action( 'edit_comment', array( $this, 'save_comment' ) );
	}

	/**
	 * Add one box to every screen it names.
	 *
	 * @param string  $id  The identifier it registers under.
	 * @param MetaBox $box The box.
	 * @return void
	 */
	private function register_box( string $id, MetaBox $box ): void {
		foreach ( $box->screens() as $screen ) {
			\add_meta_box(
				$id,
				$box->title(),
				function ( object $edited ) use ( $id, $box ): void {
					// The nonce is printed here and not left to the box, so no box
					// can be written without one.
					\wp_nonce_field( self::get_nonce_action( $id, self::get_object_id( $edited ) ), $id . '-nonce' );

					$box->render( $edited );
				},
				$screen,
				$box->context()->value,
				$box->priority()->value
			);
		}
	}

	/**
	 * Run every box of one type that the request submitted.
	 *
	 * @param MetaBoxType $type      The screen type being saved.
	 * @param int         $object_id The post or comment being saved.
	 * @param object      $edited    The object itself.
	 * @param string      $screen    The screen name to match against `screens()`.
	 * @return void
	 * @throws DiscoveryException When discovery fails.
	 */
	private function hand_to_boxes( MetaBoxType $type, int $object_id, object $edited, string $screen ): void {
		foreach ( $this->get_boxes_of( $type ) as $id => $box ) {
			if ( ! \in_array( $screen, $box->screens(), true ) ) {
				continue;
			}

			if ( ! $this->has_valid_nonce( $id, $object_id ) || ! $box->can_edit( $object_id, \get_current_user_id() ) ) {
				continue;
			}

			$running = $type->value . ':' . $object_id . ':' . $id;

			if ( isset( $this->saving[ $running ] ) ) {
				continue;
			}

			$this->saving[ $running ] = true;

			try {
				$this->store_declared_fields( $box, $object_id );

				$box->save( $edited );
			} finally {
				unset( $this->saving[ $running ] );
			}
		}
	}

	/**
	 * Write every field the box named, from the request.
	 *
	 * A key the form did not submit is skipped and not written empty. A
	 * checkbox is absent when unchecked, and so is every field of a box the
	 * user never opened.
	 *
	 * A field the user may not write is skipped too. The box's own `can_edit()`
	 * covers the object. A field can narrow that with its own `can_edit()`, and
	 * a box that lists the field does not bypass it.
	 *
	 * @param MetaBox $box       The box being saved.
	 * @param int     $object_id The post or comment being saved.
	 * @return void
	 */
	private function store_declared_fields( MetaBox $box, int $object_id ): void {
		// Build the module first, so every field's meta is registered with the
		// auth_callback that the capability check below consults.
		$fields = $this->fields();
		$type   = $this->get_meta_type( $box );

		foreach ( $box->fields() as $key ) {
			// The nonce was verified by the caller before this runs.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( ! isset( $_POST[ $key ] ) ) {
				continue;
			}

			// This is WordPress's own question before a REST write: may this user
			// edit the object, and then the field's can_edit() through its
			// auth_callback.
			if ( ! \current_user_can( 'edit_' . $type->value . '_meta', $object_id, $key ) ) {
				continue;
			}

			// Unslash the value and do not sanitize it. The field's own sanitize()
			// runs inside WordPress's write, and its validate() inside
			// Fields::set().
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$fields->set( $object_id, $key, \wp_unslash( $_POST[ $key ] ), $type );
		}
	}

	/**
	 * The meta table a box's declared fields live in.
	 *
	 * @param MetaBox $box The box.
	 * @return MetaType
	 */
	private function get_meta_type( MetaBox $box ): MetaType {
		return MetaBoxType::Comment === $box->object_type()
			? MetaType::Comment
			: MetaType::Post;
	}

	/**
	 * Whether the request carries this box's nonce.
	 *
	 * A box absent from the submitted form has no nonce. A missing nonce skips
	 * the box and does not fail the request. A screen that shows three boxes
	 * and saves one is ordinary.
	 *
	 * The nonce names the post or comment the form was drawn for. A second
	 * object saved in the same request, such as by a translation plugin, does
	 * not receive the form's values.
	 *
	 * @param string $id        The box's identifier.
	 * @param int    $object_id The post or comment being saved.
	 * @return bool
	 */
	private function has_valid_nonce( string $id, int $object_id ): bool {
		// This is the nonce check, so the missing-nonce sniff does not apply. The
		// next line sanitizes the value before it is used.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$nonce = \sanitize_key( \wp_unslash( (string) ( $_POST[ $id . '-nonce' ] ?? '' ) ) );

		return '' !== $nonce && false !== \wp_verify_nonce( $nonce, self::get_nonce_action( $id, $object_id ) );
	}

	/**
	 * Require a box file and wire the instance it returns.
	 *
	 * @param string $file Absolute path to the box file.
	 * @return MetaBox
	 * @throws DiscoveryException When the file does not return a MetaBox instance.
	 */
	private function wire_box_file( string $file ): MetaBox {
		/** @var MetaBox $instance */
		$instance = require $file;

		if ( ! $instance instanceof MetaBox ) {
			throw new DiscoveryException(
				\sprintf(
					'The file "%s" must return an instance of %s. Got: %s',
					\esc_html( $file ),
					MetaBox::class,
					\esc_html( \is_object( $instance ) ? $instance::class : \gettype( $instance ) )
				)
			);
		}

		$this->get_plugin()->wire( $instance );

		return $instance;
	}

	/**
	 * The fields module, requested where it is needed.
	 *
	 * This is a method and not a property. Building a module boots it, and a
	 * property declaration would hide that behind a type name.
	 *
	 * Meta is written through the module, so a box's value passes the guards a
	 * field registers.
	 *
	 * @return Fields
	 */
	private function fields(): Fields {
		return $this->with( Fields::class );
	}

	/**
	 * The nonce action of one box on one post or comment.
	 *
	 * @param string $id        The box's identifier.
	 * @param int    $object_id The post or comment.
	 * @return string
	 */
	private static function get_nonce_action( string $id, int $object_id ): string {
		return $id . '-' . $object_id;
	}

	/**
	 * The id of the post or comment a box is drawn for.
	 *
	 * @param object $edited A `WP_Post` or a `WP_Comment`.
	 * @return int
	 */
	private static function get_object_id( object $edited ): int {
		return (int) ( $edited instanceof \WP_Comment ? $edited->comment_ID : ( $edited->ID ?? 0 ) );
	}
}
