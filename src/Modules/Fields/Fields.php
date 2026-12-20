<?php

/**
 * Fields API: Fields module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Fields;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;

/**
 * Registers meta from files, with types, sanitizers and permissions.
 *
 * A file in `resources/fields/` returns a {@see Field}. It is post meta by
 * default, or term, user or comment meta when it says so. It names the subtypes
 * it attaches to.
 *
 * A subtype is a post type for post meta and a taxonomy for term meta.
 *
 * Fields register and protect meta. They render nothing.
 *
 * The block editor edits a registered field through REST. For a classic editor
 * screen, add the `meta-boxes` module.
 *
 * **Folders mean nothing.** The walk goes to any depth, and only the filename
 * counts. `resources/fields/acme_rating.php` and
 * `resources/fields/post/book/acme_rating.php` are the same field.
 *
 * Put files in folders to keep them tidy, as `wp zt make field` does.
 *
 * - The filename is the meta key.
 * - {@see Field::subtypes()} says what the field attaches to.
 * - Two files with one name in different folders are two registrations of one
 *   key. That is how a key holds an integer on `book` and a string on `movie`.
 *
 * **A field holds one value per object.** To find posts by one of several
 * values, use a taxonomy (see
 * {@see \Zestry\WPToolkit\Modules\PostTypes\Taxonomy}), not an array in a
 * field.
 *
 * @example A field
 * ```
 * // resources/fields/acme_rating.php -- the filename is the meta key
 * return new class extends Field {
 *
 *     public function subtypes(): array {
 *         return array( 'book' );
 *     }
 *
 *     public function type(): string {
 *         return 'integer';
 *     }
 * };
 * ```
 *
 * ## Reading and writing
 *
 * Read a field with `$this->with( Fields::class )->get( $post_id, 'acme_rating' )`.
 * {@see get()}, {@see has()}, {@see set()} and {@see delete()} work on **the
 * fields this plugin registers** and refuse anything else:
 *
 * - a key that no file declares,
 * - a key whose file switched itself off,
 * - a key declared for a subtype other than the object's (another post type,
 *   for post meta).
 *
 * A mistyped key passed to `get_post_meta()` returns `''`, which looks like a
 * field nobody has filled in. The refusal prevents that.
 *
 * A field naming `book` is not found for a movie, where the key may belong to
 * another plugin. These methods therefore take the object and not the key alone.
 *
 * To list what a plugin declares, including switched-off fields, use
 * {@see get_all_fields()} or {@see get_fields_of()}.
 *
 * Use these methods only for registered fields. For other meta, use
 * `get_post_meta()`. WordPress's classic keys have better functions:
 * `get_post_thumbnail_id()` for `_thumbnail_id` and `get_page_template_slug()`
 * for `_wp_page_template`.
 *
 * A `MetaBox` saves its fields through this module, so the field's `validate()`
 * and `sanitize()` apply.
 *
 *
 * @setup-hook init
 */
class Fields extends Module implements Bootable {

	/**
	 * Where fields are discovered, relative to the plugin root.
	 */
	const FIELDS_ROOT = 'resources/fields';

	/**
	 * Discovered fields, keyed by path below the fields root without `.php`.
	 *
	 * The key is the file and not the meta key. {@see get_key_of()} reads a
	 * field's default key from this map.
	 *
	 * @var array<string, Field>|null
	 */
	private ?array $discovered = null;

	/**
	 * Each discovered field's file, absolute, by its path in the fields folder.
	 *
	 * @var array<string, string>
	 */
	private array $field_files = array();

	/**
	 * Every meta key a discovered field declares, by object type.
	 *
	 * @var array<string, array<string, true>>|null
	 */
	private ?array $governed_keys = null;

	/**
	 * Registrations WordPress refused, by object type, subtype and meta key.
	 *
	 * A refused registration binds no sanitizer and no permission check. The
	 * module keeps the key protected and refuses to write it.
	 *
	 * @var array<string, array<string, array<string, true>>>
	 */
	private array $refused = array();

	/**
	 * Every discovered field, by object type, then subtype, then meta key.
	 *
	 * WordPress keys its own registry by the same three levels. A meta key is
	 * unique only within one subtype of one object type. `rating` on `book` and
	 * `rating` on `movie` are two registrations with a type and a schema each.
	 *
	 * A field that names no subtypes sits under the `''` key. WordPress spells
	 * "every subtype" that way, and it is the only shape user meta has. A field
	 * that names several subtypes appears under each of them.
	 *
	 * To read one subtype, use {@see get_fields_of()}. It resolves a subtype
	 * against the `''` bucket.
	 *
	 * The list holds every declared field, including a field whose
	 * `is_enabled()` returns false. Only {@see register_fields()} acts on
	 * `is_enabled()`. The value accessors refuse a key of a switched-off field.
	 *
	 * @return array<string, array<string, array<string, Field>>> Object type =>
	 *      subtype => meta key => instance.
	 * @throws DiscoveryException When a file returns the wrong value, or two
	 *      files claim one key on one subtype.
	 */
	public function get_discovered_fields(): array {
		$fields = array();

		foreach ( $this->get_fields_by_file() as $file => $field ) {
			try {
				$this->assert_subtypes_are_possible( $file, $field, $field->subtypes() );
			} catch ( DiscoveryException $exception ) {
				if ( ! $this->get_plugin()->get_layers()->give_way( $this->field_files[ $file ] ) ) {
					throw $exception;
				}

				unset( $this->discovered[ $file ], $this->field_files[ $file ] );
			}
		}

		$this->settle_overlapping_claims( $this->get_claims(), true );

		foreach ( $this->get_fields_by_file() as $field ) {
			$subtypes = $field->subtypes();

			foreach ( array() === $subtypes ? array( '' ) : $subtypes as $subtype ) {
				$fields[ $field->object_type()->value ][ $subtype ][ $field->key() ] = $field;
			}
		}

		return $fields;
	}

	/**
	 * The meta key of a field, taken from the file it was discovered in.
	 *
	 * This is the reverse lookup of
	 * {@see \Zestry\WPToolkit\Modules\PostTypes\PostTypes::get_post_type_of()}.
	 * A field named by its filename never repeats the name inside the file.
	 *
	 * Only the filename counts, never the folders above it, because a meta key
	 * is a database column.
	 *
	 * @param Field $field The instance to look up.
	 * @return string
	 * @throws \InvalidArgumentException When the instance was not discovered by
	 *      this module.
	 */
	public function get_key_of( Field $field ): string {
		$path = \array_search( $field, $this->get_fields_by_file(), true );

		if ( false === $path ) {
			throw new \InvalidArgumentException(
				\sprintf( 'The given %s instance was not discovered by this Fields module.', Field::class )
			);
		}

		return \basename( $path );
	}

	/**
	 * Read a field's value from an object.
	 *
	 * Unlike `get_post_meta()`, this always reads a single value, because a
	 * field holds one. The bare function returns an array when you forget
	 * `$single`. This method also throws for a key that no field declares,
	 * where the bare function returns `''` for a typo.
	 *
	 * The object comes first, as in `get_post_meta()`.
	 *
	 * @param int      $object_id The object to read from.
	 * @param string   $key       A meta key one of your fields declares.
	 * @param mixed    $fallback  Returned when the object has no value stored.
	 *      Null, the default, returns the field's own `default_value()`.
	 * @param MetaType $type      Which meta table the key lives in. Post meta
	 *      by default.
	 * @return mixed The stored value, or `$fallback`, or the field's default.
	 * @throws \InvalidArgumentException When no field declares that key for
	 *      this object's subtype.
	 */
	public function get( int $object_id, string $key, mixed $fallback = null, MetaType $type = MetaType::Post ): mixed {
		$field = $this->get_field( $key, $type, \get_object_subtype( $type->value, $object_id ) );

		if ( ! \metadata_exists( $type->value, $object_id, $key ) ) {
			return $fallback ?? $field->default_value();
		}

		return \get_metadata( $type->value, $object_id, $key, true );
	}

	/**
	 * Whether an object has a value stored for a field.
	 *
	 * This differs from `null !== get()`, which cannot tell a stored null from
	 * a field that was never set.
	 *
	 * @param int      $object_id The object to check.
	 * @param string   $key       A meta key one of your fields declares.
	 * @param MetaType $type      Which meta table the key lives in. Post meta
	 *      by default.
	 * @return bool
	 * @throws \InvalidArgumentException When no field declares that key for
	 *      this object's subtype.
	 */
	public function has( int $object_id, string $key, MetaType $type = MetaType::Post ): bool {
		$this->get_field( $key, $type, \get_object_subtype( $type->value, $object_id ) );

		return \metadata_exists( $type->value, $object_id, $key );
	}

	/**
	 * Write a field's value to an object.
	 *
	 * The field's `sanitize()` shapes the value, and its `validate()` may then
	 * refuse it. WordPress applies that order for meta from inside the write,
	 * not in this method, so `update_post_meta()` behaves the same.
	 *
	 * **Returns a `WP_Error` when the field refuses the value.** `Options`,
	 * `Globals` and `Transients` take anything, and a field is held to its own
	 * schema.
	 *
	 * - Check the return with `is_wp_error()` when the value came from a
	 *   request.
	 * - The message names the key and what was wrong, so a form can show it.
	 * - A plain `false` means nothing was written, and not because of a
	 *   refusal. Usually the value is already stored.
	 *
	 * **This checks no permission.** Check the current user before calling it,
	 * as WordPress does before a REST write.
	 *
	 * @param int      $object_id The object to write to.
	 * @param string   $key       A meta key one of your fields declares.
	 * @param mixed    $value     The value to store.
	 * @param MetaType $type      Which meta table the key lives in. Post meta
	 *      by default.
	 * @return bool|\WP_Error True once written, a `WP_Error` when the field
	 *      refused the value, false when nothing was written for another
	 *      reason.
	 * @throws \InvalidArgumentException When no field declares that key for
	 *      this object's subtype.
	 */
	public function set( int $object_id, string $key, mixed $value, MetaType $type = MetaType::Post ): bool|\WP_Error {
		$field = $this->get_field( $key, $type, \get_object_subtype( $type->value, $object_id ) );

		// The write validates through this module's filter, which covers update_post_meta() too.
		// WordPress unslashes what it is given, so the value goes in slashed.
		// Otherwise `C:\temp` would be stored as `C:temp`.
		if ( false !== \update_metadata( $type->value, $object_id, \wp_slash( $key ), \wp_slash( $value ) ) ) {
			return true;
		}

		/*
		 * The write was refused or not written, and it cannot say which. WordPress
		 * casts the filter's return to a bool, so the field's reason is lost when
		 * update_metadata() returns. Asking the field again recovers it, on the
		 * failure path only.
		 */
		$refusal = $field->validate( $field->sanitize( $value ) );

		return \is_wp_error( $refusal ) ? $refusal : false;
	}

	/**
	 * Remove a field's value from an object.
	 *
	 * Removing a value that was never stored is not an error.
	 *
	 * @param int      $object_id The object to remove it from.
	 * @param string   $key       A meta key one of your fields declares.
	 * @param MetaType $type      Which meta table the key lives in. Post meta
	 *      by default.
	 * @return void
	 * @throws \InvalidArgumentException When no field declares that key for
	 *      this object's subtype.
	 */
	public function delete( int $object_id, string $key, MetaType $type = MetaType::Post ): void {
		$this->get_field( $key, $type, \get_object_subtype( $type->value, $object_id ) );

		\delete_metadata( $type->value, $object_id, \wp_slash( $key ) );
	}

	/**
	 * Every declared field, as a plain list.
	 *
	 * This is a list and not a map. A meta key does not identify one field,
	 * because two fields can share a key on different subtypes. Use
	 * {@see get_fields_of()} for a map.
	 *
	 * The list includes switched-off fields. Call an instance's `is_enabled()`
	 * to tell them apart.
	 *
	 * @return array<int, Field> Every instance once, even a field attached to
	 *      several subtypes.
	 * @throws DiscoveryException When discovery fails.
	 */
	public function get_all_fields(): array {
		$fields = array();

		foreach ( $this->get_fields_by_file() as $field ) {
			$fields[] = $field;
		}

		return $fields;
	}

	/**
	 * Every field attached to one subtype, by meta key.
	 *
	 * On a shared key, the field of the subtype wins over the field attached to
	 * every subtype. A `book` field named `rating` wins over a field with that
	 * key attached to all post types.
	 *
	 * WordPress picks a `sanitize_callback` and an `auth_callback` in the same
	 * order. Its own `get_registered_meta_keys()` has no fallback and reads one
	 * subtype's bucket exactly.
	 *
	 * The subtype is a post type name for post meta and a taxonomy name for
	 * term meta. Users and comments have one subtype each, and
	 * `get_object_subtype()` names it for an object you hold. The list includes
	 * switched-off fields, like {@see get_all_fields()}.
	 *
	 * @param MetaType $type    The object type.
	 * @param string   $subtype The subtype within it. `''` asks for the fields
	 *      attached to every subtype and nothing else.
	 * @return array<string, Field>
	 * @throws DiscoveryException When discovery fails.
	 */
	public function get_fields_of( MetaType $type, string $subtype = '' ): array {
		$declared = $this->get_discovered_fields()[ $type->value ] ?? array();

		return ( $declared[ $subtype ] ?? array() ) + ( $declared[''] ?? array() );
	}

	/**
	 * The field that declares a key, within one subtype of an object type.
	 *
	 * **A meta key is owned per subtype, not per plugin.** `rating` on `book`
	 * and `rating` on `movie` can be two fields, so a key alone is ambiguous.
	 *
	 * The accessors therefore ask `get_object_subtype()` about the object they
	 * receive. An empty `$subtype` asks only about the fields attached to every
	 * subtype.
	 *
	 * A field that switched itself off is refused with its own message. Its
	 * meta was never registered. A read would return `''`, and a write would
	 * store a value nothing knows the shape of.
	 *
	 * To get everything declared, use {@see get_fields_of()}.
	 *
	 * @param string   $key     The meta key.
	 * @param MetaType $type    The object type it belongs to. Post meta by default.
	 * @param string   $subtype The subtype it is attached to.
	 * @return Field
	 * @throws \InvalidArgumentException When no field of that subtype declares
	 *      that key, the field that does is switched off, or WordPress refused
	 *      to register it.
	 */
	public function get_field( string $key, MetaType $type = MetaType::Post, string $subtype = '' ): Field {
		$fields = $this->get_fields_of( $type, $subtype );

		if ( ! isset( $fields[ $key ] ) ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'No %1$s field declares the meta key "%2$s" for %3$s (declared there: %4$s). Check the field\'s subtypes(), or use get_metadata() for meta of WordPress or another plugin.',
					\esc_html( $type->value ),
					\esc_html( $key ),
					'' === $subtype ? 'every subtype' : '"' . \esc_html( $subtype ) . '"',
					array() === $fields ? 'none' : \esc_html( \implode( ', ', \array_keys( $fields ) ) )
				)
			);
		}

		if ( ! $fields[ $key ]->is_enabled() ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'The %1$s field "%2$s" is switched off, so its meta is not registered. Check is_enabled() in the file that declares it.',
					\esc_html( $type->value ),
					\esc_html( $key )
				)
			);
		}

		if ( isset( $this->refused[ $type->value ][ $subtype ][ $key ] ) || isset( $this->refused[ $type->value ][''][ $key ] ) ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'WordPress refused to register the %1$s field "%2$s", so it is not written to. Look for the register_meta notice in the log.',
					\esc_html( $type->value ),
					\esc_html( $key )
				)
			);
		}

		return $fields[ $key ];
	}

	/**
	 * Register every enabled field with WordPress, once for each subtype it
	 * names.
	 *
	 * @return void
	 * @throws DiscoveryException When discovery fails.
	 *
	 * @internal
	 */
	public function register_fields(): void {
		// This runs before the first register_meta(), which reads
		// is_protected_meta() to pick a field's default auth callback. A filter
		// added afterwards would change the Custom Fields panel and leave the
		// authorization already decided.
		$this->filter_protected_meta();

		foreach ( $this->get_all_fields() as $field ) {
			// A switched-off field is listed by discovery and stops here, so nothing
			// about it reaches REST or the block editor.
			if ( ! $field->is_enabled() ) {
				continue;
			}

			$type     = $field->object_type()->value;
			$key      = $field->key();
			$subtypes = $field->subtypes();

			try {
				$this->assert_array_has_items( $field );
			} catch ( DiscoveryException $exception ) {
				// An add-on's field WordPress cannot describe is left out, outside plugin debug mode.
				if ( $this->get_plugin()->get_layers()->give_way( (string) ( new \ReflectionObject( $field ) )->getFileName() ) ) {
					continue;
				}

				throw $exception;
			}

			// No subtype means every subtype. WordPress reads an empty
			// `object_subtype` that way, and it is the only shape user meta has.
			foreach ( array() === $subtypes ? array( '' ) : $subtypes as $subtype ) {
				// Throwing would turn a notice into a fatal error on every `init`.
				// A refusal binds no auth or sanitize callback, so the key is
				// recorded and held protected below.
				if ( ! \register_meta( $type, $key, $field->get_args() + array( 'object_subtype' => $subtype ) ) ) {
					$this->refused[ $type ][ $subtype ][ $key ] = true;

					$this->report_refused_registration( $type, $subtype, $key, $field );
				}
			}
		}

		$this->protect_refused_keys();
	}

	/**
	 * Register the fields on `init`.
	 *
	 * Post types are registered on `init`, and it is the earliest point where
	 * REST reads meta registration.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		$this->register_fields();
		$this->guard_every_write();
	}

	/**
	 * Refuse a write whose value the field rejects.
	 *
	 * Returns `$check` unchanged for anything this plugin does not own. A meta
	 * key is unique only within its object type and subtype. All three must
	 * match before a field's rule applies.
	 *
	 * `acme_note` on a post and on a term are different keys.
	 *
	 * Governing someone else's write is worse than governing none.
	 *
	 * The lookup resolves the subtype. A field naming `book` is not found for a
	 * movie, where the key may belong to another plugin.
	 *
	 * @param MetaType  $type       The object type whose filter fired.
	 * @param null|bool $check      What an earlier filter decided, if anything.
	 * @param int       $object_id  The object being written to.
	 * @param string    $meta_key   The key being written.
	 * @param mixed     $meta_value The value being written.
	 * @return null|bool False to block the write, otherwise `$check` unchanged.
	 */
	private function block_invalid_write( MetaType $type, $check, int $object_id, string $meta_key, $meta_value ) {
		if ( null !== $check ) {
			// An earlier filter already decided, so do not overrule it.
			return $check;
		}

		// This filter fires for every write, and most are someone else's key, such
		// as core's `_edit_lock`. Those leave before anything is looked up.
		if ( ! $this->is_governed_key( $type, $meta_key ) ) {
			return $check;
		}

		$subtype = \get_object_subtype( $type->value, $object_id );
		$field   = $this->get_fields_of( $type, $subtype )[ $meta_key ] ?? null;

		// A field that switched itself off registered no meta, so a write to its
		// key belongs to someone else.
		if ( null === $field || ! $field->is_enabled() ) {
			return $check;
		}

		// Compare with true and do not test truthiness. A refusal with a reason is
		// a WP_Error object, which is truthy, so a looser test would let every
		// explained refusal through.
		return true === $field->validate( $meta_value ) ? $check : false;
	}

	/**
	 * Apply {@see block_invalid_write()} to an edit made by meta id.
	 *
	 * The row says which object and key are edited. The value is sanitized
	 * here, as `update_metadata()` does before its own filter.
	 *
	 * @param MetaType     $type       The object type whose filter fired.
	 * @param null|bool    $check      What an earlier filter decided, if anything.
	 * @param int          $meta_id    The row being edited.
	 * @param mixed        $meta_value The value being written.
	 * @param string|false $meta_key   The new key, or false to keep the row's.
	 * @return null|bool False to block the write, otherwise `$check` unchanged.
	 */
	private function block_invalid_write_by_mid( MetaType $type, $check, int $meta_id, $meta_value, $meta_key ) {
		if ( null !== $check ) {
			return $check;
		}

		$row = \get_metadata_by_mid( $type->value, $meta_id );

		if ( ! \is_object( $row ) ) {
			return $check;
		}

		$column    = \sanitize_key( $type->value . '_id' );
		$object_id = (int) ( $row->{$column} ?? 0 );
		$key       = \is_string( $meta_key ) ? $meta_key : (string) $row->meta_key;

		if ( ! $this->is_governed_key( $type, $key ) ) {
			return $check;
		}

		$subtype = \get_object_subtype( $type->value, $object_id );

		return $this->block_invalid_write( $type, $check, $object_id, $key, \sanitize_meta( $key, $meta_value, $type->value, $subtype ) );
	}

	/**
	 * Whether any discovered field, on any subtype, declares this key.
	 *
	 * The answer is built once from the discovered files and kept. A field's
	 * key and object type are fixed. Its `subtypes()` may name post types
	 * registered after the first write, so the full index is not kept.
	 *
	 * A key that passes still goes through the subtype lookup. This method only
	 * answers "certainly not ours".
	 *
	 * @param MetaType $type     The object type whose filter fired.
	 * @param string   $meta_key The key being written.
	 * @return bool
	 * @throws DiscoveryException When discovery fails.
	 */
	private function is_governed_key( MetaType $type, string $meta_key ): bool {
		if ( null === $this->governed_keys ) {
			$this->governed_keys = array();

			foreach ( $this->get_fields_by_file() as $field ) {
				$this->governed_keys[ $field->object_type()->value ][ $field->key() ] = true;
			}
		}

		return isset( $this->governed_keys[ $type->value ][ $meta_key ] );
	}

	/**
	 * Every discovered field, keyed by the file it came from.
	 *
	 * The key is the path below the root without its extension, not the bare
	 * filename. Directories are organization only, so `books/rating.php` and
	 * `films/rating.php` are two files with one meta key. That is legal when
	 * they attach to different subtypes.
	 *
	 * @return array<string, Field>
	 * @throws DiscoveryException When a file returns the wrong value.
	 */
	private function get_fields_by_file(): array {
		if ( null !== $this->discovered ) {
			return $this->discovered;
		}

		$instances = array();

		// The walk goes to any depth, and a directory means nothing. A meta key is
		// a database column that appears in REST responses, so nesting a file
		// cannot change it. The filename is only the default key, because
		// `Field::key()` can override it.
		foreach ( $this->get_plugin()->get_layers()->find_files( self::FIELDS_ROOT, array( 'php' ) ) as $file => $found ) {
			// Wire the field here, so is_enabled() can reach a module with `with()`.
			// Every file is kept, switched on or off. register_fields() decides what
			// is registered.
			try {
				$instance = $this->wire_field_file( $found );
			} catch ( DiscoveryException $exception ) {
				// An add-on's broken file is left out, outside plugin debug mode.
				if ( $this->get_plugin()->get_layers()->give_way( $found ) ) {
					continue;
				}

				throw $exception;
			}

			$instances[ \substr( $file, 0, -\strlen( '.php' ) ) ]         = $instance;
			$this->field_files[ \substr( $file, 0, -\strlen( '.php' ) ) ] = $found;
		}

		$this->discovered = $instances;

		// An add-on's field that the plugin also claims is dropped here, so every reader,
		// register_fields() included, sees the one list. The plugin's own clash throws in get_discovered_fields().
		foreach ( \array_keys( $this->settle_overlapping_claims( $this->get_claims(), false ) ) as $file ) {
			unset( $this->discovered[ $file ], $this->field_files[ $file ] );
		}

		return $this->discovered;
	}

	/**
	 * Every file claiming each meta key, by object type, key and subtype.
	 *
	 * No subtype means every subtype. WordPress reads an empty `object_subtype`
	 * that way, and it is the only shape user meta has.
	 *
	 * @return array<string, array<string, array<string, string[]>>> Object type =>
	 *      meta key => subtype => the files claiming it.
	 */
	private function get_claims(): array {
		$claims = array();

		foreach ( $this->discovered ?? array() as $file => $field ) {
			$subtypes = $field->subtypes();

			foreach ( array() === $subtypes ? array( '' ) : $subtypes as $subtype ) {
				$claims[ $field->object_type()->value ][ $field->key() ][ $subtype ][] = $file;
			}
		}

		return $claims;
	}

	/**
	 * Require a field file and wire the instance it returns.
	 *
	 * @param string $file Absolute path to the field file.
	 * @return Field
	 * @throws DiscoveryException When the file does not return a Field instance.
	 */
	private function wire_field_file( string $file ): Field {
		/** @var Field $instance */
		$instance = require $file;

		if ( ! $instance instanceof Field ) {
			throw new DiscoveryException(
				\sprintf(
					'The file "%s" must return an instance of %s. Got: %s',
					\esc_html( $file ),
					Field::class,
					\is_object( $instance ) ? \esc_html( $instance::class ) : \esc_html( \gettype( $instance ) )
				)
			);
		}

		$this->get_plugin()->wire( $instance );

		return $instance;
	}

	/**
	 * Answer `is_protected_meta()` for the fields that decide for themselves.
	 *
	 * WordPress decides protection from a leading underscore. Renaming
	 * `_secret` to `secret` therefore changes its default auth callback from
	 * `__return_false` to `__return_true`. {@see Field::is_protected()} lets a
	 * field state the answer, and this method applies it.
	 *
	 * The filter fires for every meta key on the site:
	 *
	 * - A key this plugin did not register passes through unchanged.
	 * - A key whose field returns null, the default, passes through unchanged.
	 *   The name decides.
	 * - The filter stays registered, because the capability map, block bindings
	 *   and the Custom Fields panel ask `is_protected_meta()` after
	 *   registration.
	 *
	 * **A subtype cannot narrow this answer.** WordPress passes the filter an
	 * object type and a key and nothing else. Two fields sharing a key on two
	 * post types have one answer between them.
	 *
	 * This method throws when they disagree, because either choice would leave
	 * one field's declaration without effect.
	 *
	 * @return void
	 * @throws DiscoveryException When discovery fails, or two fields sharing a
	 *      key disagree about protection.
	 */
	private function filter_protected_meta(): void {
		$decided = array();

		foreach ( $this->get_all_fields() as $field ) {
			// A field that registers nothing must not decide whether a key it does
			// not own is protected, because this filter answers for every key on the
			// site.
			if ( ! $field->is_enabled() ) {
				continue;
			}

			$protected = $field->is_protected();

			if ( null === $protected ) {
				continue;
			}

			$type = $field->object_type()->value;
			$key  = $field->key();

			if ( isset( $decided[ $type ][ $key ] ) && $decided[ $type ][ $key ] !== $protected ) {
				throw new DiscoveryException(
					\sprintf(
						'Two %1$s fields share the meta key "%2$s" and disagree about is_protected(). Make them agree, or return null from one so the key\'s spelling decides.',
						\esc_html( $type ),
						\esc_html( $key )
					)
				);
			}

			$decided[ $type ][ $key ] = $protected;
		}

		if ( array() === $decided ) {
			return;
		}

		\add_filter(
			'is_protected_meta',
			static function ( $is_protected, $meta_key, $meta_type ) use ( $decided ) {
				return $decided[ $meta_type ][ $meta_key ] ?? $is_protected;
			},
			10,
			3
		);
	}

	/**
	 * Apply each field's `validate()` to every write of its meta key.
	 *
	 * WordPress lets these two filters short-circuit a write of any meta type.
	 * A field's `validate()` therefore applies to `update_post_meta()` and
	 * every other route, not only to `set()`.
	 *
	 * WordPress has no validate callback of its own for meta. These filters are
	 * the closest thing.
	 *
	 * @return void
	 */
	private function guard_every_write(): void {
		foreach ( MetaType::cases() as $type ) {
			// Bind one guard per type and pass the type into the check. These filters
			// fire for every key of their type, and the same key can exist on a post
			// and a term with different meanings.
			$guard = function ( $check, $object_id, $meta_key, $meta_value ) use ( $type ) {
				return $this->block_invalid_write( $type, $check, (int) $object_id, (string) $meta_key, $meta_value );
			};

			\add_filter( 'add_' . $type->value . '_metadata', $guard, 10, 4 );
			\add_filter( 'update_' . $type->value . '_metadata', $guard, 10, 4 );

			// The Custom Fields panel edits a row by its id and never reaches the
			// filter above.
			\add_filter(
				'update_' . $type->value . '_metadata_by_mid',
				function ( $check, $meta_id, $meta_value, $meta_key ) use ( $type ) {
					return $this->block_invalid_write_by_mid( $type, $check, (int) $meta_id, $meta_value, $meta_key );
				},
				10,
				4
			);
		}
	}

	/**
	 * Refuse an array field shown in REST without a schema for its items.
	 *
	 * WordPress refuses to register it, and the field would then have no
	 * sanitizer and no permission check.
	 *
	 * @param Field $field The field being registered.
	 * @return void
	 * @throws DiscoveryException When the field is an array shown in REST and
	 *      its schema has no `items`.
	 */
	private function assert_array_has_items( Field $field ): void {
		$rest = $field->is_shown_in_rest();

		if ( 'array' !== $field->type() || false === $rest || ( \is_array( $rest ) && isset( $rest['schema']['items'] ) ) ) {
			return;
		}

		throw new DiscoveryException(
			\sprintf(
				'The %1$s field "%2$s" has type array and is shown in REST, so WordPress needs a schema for its items. Return array( \'schema\' => array( \'items\' => ... ) ) from is_shown_in_rest(), or return false.',
				\esc_html( $field->object_type()->value ),
				\esc_html( $field->key() )
			)
		);
	}

	/**
	 * Tell the developer WordPress refused a field's registration.
	 *
	 * @param string $type    The object type.
	 * @param string $subtype The subtype, empty for every subtype.
	 * @param string $key     The meta key.
	 * @param Field  $field   The field.
	 * @return void
	 */
	private function report_refused_registration( string $type, string $subtype, string $key, Field $field ): void {
		if ( ! $this->get_plugin()->is_plugin_debug() ) {
			return;
		}

		\_doing_it_wrong(
			\esc_html( __METHOD__ ),
			\esc_html(
				\sprintf(
					'WordPress refused to register the %1$s field "%2$s" for "%3$s", so it is held protected and never written. %4$s',
					$type,
					$key,
					'' === $subtype ? 'every subtype' : $subtype,
					$field->has_revisions() ? 'The post type may not support revisions.' : 'Check the field\'s type and schema.'
				)
			),
			'0.6.0'
		);
	}

	/**
	 * Hold every refused key protected, so no one can edit it.
	 *
	 * Protected meta with no auth callback is refused by `map_meta_cap()` for
	 * add, edit and delete.
	 *
	 * @return void
	 */
	private function protect_refused_keys(): void {
		if ( array() === $this->refused ) {
			return;
		}

		\add_filter(
			'is_protected_meta',
			function ( $is_protected, $meta_key, $meta_type ) {
				foreach ( $this->refused[ $meta_type ] ?? array() as $keys ) {
					if ( isset( $keys[ $meta_key ] ) ) {
						return true;
					}
				}

				return $is_protected;
			},
			10,
			3
		);
	}

	/**
	 * Refuse a subtype on an object type that has none.
	 *
	 * `get_object_subtype()` returns the literal `user` or `comment` for every
	 * user and comment, never a role or a `comment_type`. A field naming a
	 * subtype there registers meta against a name nothing produces:
	 *
	 * - The key is never matched.
	 * - Its `sanitize()` never runs.
	 * - `update_user_meta()` stores whatever it receives.
	 *
	 * Nothing shows the failure, so discovery throws.
	 *
	 * @param string   $file     The file the field came from, for the message.
	 * @param Field    $field    The field being examined.
	 * @param string[] $subtypes What it says it attaches to.
	 * @return void
	 * @throws DiscoveryException When the object type has no subtypes and the
	 *      field names one.
	 */
	private function assert_subtypes_are_possible( string $file, Field $field, array $subtypes ): void {
		if ( array() === $subtypes || $field->object_type()->has_subtypes() ) {
			return;
		}

		throw new DiscoveryException(
			\sprintf(
				'%1$s.php declares subtypes( %2$s ), but every %3$s has the subtype "%3$s", so the field would never apply. Return an empty array to attach the field to every %3$s.',
				\esc_html( $file ),
				\esc_html( \implode( ', ', $subtypes ) ),
				\esc_html( $field->object_type()->value )
			)
		);
	}

	/**
	 * Refuse two files that claim one meta key on the same subtype.
	 *
	 * Sharing a key is legal. It is how `rating` holds an integer on `book` and
	 * a string on `movie`, and WordPress registers those separately.
	 *
	 * Two files claiming the key on one subtype are not legal. The second
	 * registration replaces the first and leaves a file that reads as if it
	 * does something. The check counts switched-off fields too, so switching
	 * one file off does not remove the clash.
	 *
	 * A field attached to every subtype overlaps every other claim on its key.
	 * A per-subtype check alone would miss that.
	 *
	 * Outside plugin debug mode, an add-on's field that the plugin also claims is
	 * left out, with the add-on's file. It is never registered.
	 *
	 * @param array<string, array<string, array<string, string[]>>> $claims
	 *      Object type => meta key => subtype => the files claiming it.
	 * @param bool                                                   $strict Whether a clash nothing settles throws, or is passed over.
	 * @return array<string, true> The files left out, by path in the fields folder.
	 * @throws DiscoveryException When two files claim one key on one subtype, and `$strict` is true.
	 */
	private function settle_overlapping_claims( array $claims, bool $strict ): array {
		$left_out = array();

		foreach ( $claims as $type => $keys ) {
			foreach ( $keys as $key => $by_subtype ) {
				foreach ( $by_subtype as $subtype => $files ) {
					// A named subtype meets the fields attached to every subtype. `''`
					// meets all of them.
					$overlapping = '' === $subtype
						? \array_merge( ...\array_values( $by_subtype ) )
						: \array_merge( $files, $by_subtype[''] ?? array() );

					// A file naming one subtype twice is not two files.
					$overlapping = \array_values( \array_diff( \array_unique( $overlapping ), \array_keys( $left_out ) ) );

					while ( \count( $overlapping ) >= 2 ) {
						[ $first, $second ] = $overlapping;

						$keep = $this->get_plugin()->get_layers()->settle_name_clash( $this->field_files[ $first ], $this->field_files[ $second ], $key );

						if ( null === $keep ) {
							break;
						}

						$loser              = $keep === $this->field_files[ $first ] ? $second : $first;
						$left_out[ $loser ] = true;
						$overlapping        = \array_values( \array_diff( $overlapping, array( $loser ) ) );
					}

					if ( \count( $overlapping ) < 2 || ! $strict ) {
						continue;
					}

					throw new DiscoveryException(
						\sprintf(
							'Both %1$s.php and %2$s.php declare the %3$s meta key "%4$s" for %5$s, and switched-off fields count. Give them different keys, or narrow subtypes() so they do not overlap.',
							\esc_html( $overlapping[0] ),
							\esc_html( $overlapping[1] ),
							\esc_html( $type ),
							\esc_html( $key ),
							'' === $subtype ? 'every subtype' : '"' . \esc_html( $subtype ) . '"'
						)
					);
				}
			}
		}

		return $left_out;
	}
}
