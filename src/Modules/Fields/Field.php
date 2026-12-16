<?php

/**
 * Fields API: Field base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Fields;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;
use Zestry\WPToolkit\Kernel\Traits\WithEnablement;

/**
 * One piece of meta (post, term, user or comment) with a type and a schema.
 *
 * A file in `resources/fields/` returns one of these. It names what it attaches
 * to. It works the same for your own post type, another post type, and term,
 * user and comment meta.
 *
 * Registering meta gives it:
 *
 * - a type and a sanitizer,
 * - a permission check, which is WordPress's capability check, and
 * - a place in the REST API.
 *
 * Calling `update_post_meta()` alone gives it none of these. `Fields::set()`
 * called directly checks no permission. The block editor reads and writes meta
 * over REST, so your editor JavaScript binds to a registered field only.
 *
 * **A field holds one value per object.** For several values, return `array`
 * from {@see type()} and store them in one row. REST and the block editor
 * expect that shape.
 *
 * Meta stored as an array cannot be searched by its individual entries. To find
 * posts by one of the values, use a taxonomy.
 *
 * @stub field.php.stub
 *
 * @example A field
 * ```
 * // resources/fields/acme_rating.php
 * use Acme\Plugin\Core\Modules\Fields\Field;
 *
 * return new class extends Field {
 *
 *     public function subtypes(): array {
 *         return array( 'book' );
 *     }
 *
 *     public function type(): string {
 *         return 'integer';
 *     }
 *
 *     public function sanitize( mixed $value ): mixed {
 *         return max( 1, min( 5, (int) $value ) );
 *     }
 * };
 * ```
 *
 * > [!IMPORTANT]
 * > **Choose the key as if every plugin on the site can see it, because the
 * > toolkit adds no prefix.** Two plugins that register `rating` share one meta
 * > key, and the second loses. Put your own prefix in the filename:
 * > `resources/fields/acme_rating.php`.
 */
abstract class Field implements PluginAware {

	use WithPlugin;
	use WithEnablement;

	/**
	 * The effective schema, once assembled.
	 *
	 * Kept because {@see validate()} asks for it on every write, and assembling
	 * it calls three methods of this class.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $schema = null;

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * @return void
	 */
	final public function __construct() {}

	/**
	 * The meta key this field is stored under.
	 *
	 * The key is your filename as written: `resources/fields/acme_rating.php`
	 * stores under `acme_rating`. Every plugin on a post shares its meta keys.
	 * Prefix the filename when the field attaches to a post type you do not
	 * own.
	 *
	 * Only the filename counts, never the folders above it. `wp zt make field`
	 * files each field under `{object-type}/{subtype}/`, and nothing reads
	 * those folders. What a field attaches to is {@see subtypes()}.
	 *
	 * A leading underscore works: `resources/fields/_acme_secret.php` stores
	 * under `_acme_secret`, WordPress's mark for protected meta.
	 * {@see is_protected()} does the same for a key you spell freely.
	 *
	 * Override this for a key a filename cannot hold, or to give two fields one
	 * key. Two fields may share a key only when their {@see subtypes()} do not
	 * overlap.
	 *
	 * @rationale
	 * The toolkit does not prefix meta keys, unlike option names, cookies and
	 * hooks. A meta key appears in your REST responses, so a prefix would
	 * change your API.
	 *
	 * @return string
	 */
	public function key(): string {
		return $this->fields()->get_key_of( $this );
	}

	/**
	 * What kind of object this field is stored against.
	 *
	 * @return MetaType
	 */
	public function object_type(): MetaType {
		return MetaType::Post;
	}

	/**
	 * The subtypes this field attaches to, within its object type.
	 *
	 * Post meta takes post type names, and term meta takes taxonomy names. User
	 * and comment meta have no subtypes. Leave this empty there: naming one
	 * throws a `DiscoveryException`.
	 *
	 * **The subtypes decide that the field owns its key.** WordPress registers
	 * a meta key per subtype. `rating` on `book` and `rating` on `movie` can be
	 * two fields with a type and a schema each.
	 *
	 * Naming subtypes also stops
	 * {@see \Zestry\WPToolkit\Modules\Fields\Fields::set()} writing the key to
	 * a post type the field was not registered for. To WordPress that key
	 * belongs to someone else, so nothing would sanitize or validate the write.
	 *
	 * An empty list attaches the field to **every** subtype. That suits user
	 * meta and rarely suits post meta.
	 *
	 * @return string[]
	 */
	public function subtypes(): array {
		return array();
	}

	/**
	 * The value's type.
	 *
	 * One of `string`, `boolean`, `integer`, `number`, `array` or `object`. An
	 * `array` or `object` shown in REST needs a schema (see
	 * {@see is_shown_in_rest()}).
	 *
	 * The type describes the REST schema and casts nothing in PHP.
	 * `get_post_meta()` returns a string for a field typed `integer`, so cast
	 * where you read it.
	 *
	 * > [!IMPORTANT]
	 * > **The type also decides what a write may look like,** because
	 * > {@see validate()} holds every write to this schema. The default
	 * > `string` refuses `set( $id, 'acme-count', 5 )`, because 5 is not a
	 * > string, so declare the type you store. `integer` and `number` accept a
	 * > numeric string.
	 *
	 * @return string
	 */
	public function type(): string {
		return 'string';
	}

	/**
	 * The description of this field, shown in the REST schema.
	 *
	 * @return string
	 */
	public function description(): string {
		return '';
	}

	/**
	 * The value returned when nothing is stored.
	 *
	 * Null means no default. With no default, reading an unset key returns `''`
	 * for a single value.
	 *
	 * @return mixed
	 */
	public function default_value(): mixed {
		return null;
	}

	/**
	 * Whether the field appears in the REST API.
	 *
	 * **On by default, where WordPress defaults it off.** The block editor
	 * reads and writes meta over REST, so a field kept out of REST cannot be
	 * edited there.
	 *
	 * Anyone who can read the object can read a field in REST:
	 *
	 * - **Post meta:** anyone who can read the post, so the fields of a
	 *   published post are public.
	 * - **Term meta:** anyone, because terms are public in REST.
	 * - **User meta:** anyone who can see the user in REST. An anonymous
	 *   visitor can see a user who has published a post.
	 * - **Comment meta:** anyone who can read the comment.
	 *
	 * Turn REST off for anything that must not be public.
	 *
	 * **A protected field is the exception** ({@see is_protected()}, or a key
	 * that starts with `_`). REST returns it only in the `edit` context, which
	 * needs permission to edit the object. The block editor asks in that
	 * context.
	 *
	 * A `context` in the `schema` you return here replaces that.
	 *
	 * Two things make a field invisible without an error:
	 *
	 * - **The post type must be in REST too.** A `PostType` here is by default,
	 *   and `post` and `page` are. Another plugin's post type may not be.
	 * - **An `array` or `object` type needs a schema,** given as an array here
	 *   with a `schema` key. Without one WordPress refuses to register the
	 *   field.
	 *
	 * **The `schema` you give here is enforced on every write,** not only on
	 * the REST write. `minimum`, `maximum`, `enum`, `pattern`, `minItems` and
	 * the other keywords hold for `update_post_meta()`, a meta box and WP-CLI.
	 * That is {@see validate()} reading {@see get_schema()}.
	 *
	 * Turning REST off does not turn the constraints off.
	 *
	 * ```
	 * public function is_shown_in_rest(): bool|array {
	 *     return array( 'schema' => array( 'minimum' => 1, 'maximum' => 5 ) );
	 * }
	 * ```
	 *
	 * @return bool|array<string, mixed> True, false, or an array carrying `schema`.
	 */
	public function is_shown_in_rest(): bool|array {
		return true;
	}

	/**
	 * Whether WordPress treats this field as protected meta.
	 *
	 * WordPress decides this from a leading underscore in the key. This method
	 * states it directly, so `submission-payload` and `_submission_payload` can
	 * be the same decision.
	 *
	 * Protection does not decide who may write the field. {@see can_edit()}
	 * decides that, and every field registers an `auth_callback` that calls it.
	 * A protected key is not refused to everyone, as WordPress would do.
	 *
	 * Protection decides:
	 *
	 * - **The Custom Fields panel:** it lists unprotected keys only.
	 * - **Block bindings:** they refuse a protected key as a source.
	 * - **Who reads the field over REST:** only someone who can edit the object
	 *   (see {@see is_shown_in_rest()}).
	 *
	 * > [!NOTE]
	 * > **The answer is per object type, not per subtype.** WordPress passes
	 * > the filter the object type only. A field on `page` alone answers for
	 * > that key on every post type.
	 *
	 * Two fields that share a key and disagree make register_fields() throw a
	 * DiscoveryException on `init`.
	 *
	 * Null, the default, defers to WordPress. A key that starts with an
	 * underscore stays protected.
	 *
	 * @return bool|null True or false to decide, null to let the key's name decide.
	 */
	public function is_protected(): ?bool {
		return null;
	}

	/**
	 * Whether the value is saved with each revision of the post.
	 *
	 * Off by default. Turn it on for a field that is part of the content, such
	 * as a subtitle. The value then reverts when someone restores a revision.
	 *
	 * Leave it off for anything incidental, such as a view count.
	 *
	 * **The post type must support `revisions`, or the field is not
	 * registered.** `register_post_meta()` returns false and the key is never
	 * registered. A `PostType` here supports `title` and `editor` by default,
	 * so add `revisions` to its `supports()` first.
	 *
	 * @return bool
	 */
	public function has_revisions(): bool {
		return false;
	}

	/**
	 * Whether a value is acceptable.
	 *
	 * **By default this enforces your own schema.** The keywords
	 * {@see is_shown_in_rest()} publishes (`minimum`, `maximum`, `enum`,
	 * `pattern`, `minItems` and the rest) hold on **every** write:
	 *
	 * - `update_post_meta()` and `Fields::set()`,
	 * - a meta box, WP-CLI and an ability,
	 * - the REST API.
	 *
	 * WordPress reads that schema only in its REST controller. Without this
	 * method, a field declaring `maximum: 5` would store 9 through any other
	 * route.
	 *
	 * Override it to add a rule a schema cannot express. Call
	 * {@see check_schema()} to keep the declared keywords enforced:
	 *
	 * ```
	 * public function validate( mixed $value ): bool|\WP_Error {
	 *     $checked = $this->check_schema( $value );
	 *
	 *     return true === $checked ? $this->is_a_working_day( $value ) : $checked;
	 * }
	 * ```
	 *
	 * **Return `true` to accept.** Anything else refuses the write: `false`
	 * without a reason, or a `WP_Error` with one. {@see Fields::set()} returns
	 * the `WP_Error` to its caller.
	 *
	 * `update_post_meta()` cannot carry the message, because WordPress casts
	 * the filter's return value to a bool.
	 *
	 * **The value has already been through {@see sanitize()}.** WordPress
	 * sanitizes meta and then offers it for a veto, the reverse of a REST
	 * parameter. If `sanitize()` clamps 99 to 5, this method is asked about 5.
	 *
	 * Give each method one job. `sanitize()` coerces a value into shape. This
	 * method refuses a value.
	 *
	 * @param mixed $value The incoming value.
	 * @return bool|\WP_Error True to accept it, false or a `WP_Error` to refuse.
	 */
	public function validate( mixed $value ): bool|\WP_Error {
		return $this->check_schema( $value );
	}

	/**
	 * Clean a value on its way into the database.
	 *
	 * Runs for every write, including through REST, and before
	 * {@see validate()}. WordPress calls it from inside the write. The default
	 * returns the value unchanged.
	 *
	 * @param mixed $value The incoming value.
	 * @return mixed The value to store.
	 */
	public function sanitize( mixed $value ): mixed {
		return $value;
	}

	/**
	 * Whether a user may write this field on one object.
	 *
	 * WordPress's own edit permission for the object is checked first. This
	 * method adds to it and never replaces it.
	 *
	 * To narrow it, call the default and add your condition:
	 * `parent::can_edit( $object_id, $user_id ) && ...`. The answer stays right
	 * when your own code calls this method with nothing checked before it.
	 *
	 * The default asks whether the user can edit the object: `edit_post`,
	 * `edit_term`, `edit_user` or `edit_comment`, by {@see object_type()}.
	 *
	 * Core decides from the key's name instead and refuses a key that starts
	 * with `_` to everyone.
	 *
	 * A prefix meant to hide a key from the custom fields box also stops the
	 * block editor saving it. No message says why.
	 *
	 * **On a user field, nobody sets their own value by default** unless they
	 * may edit every user (`edit_users`). WordPress lets every logged-in user
	 * edit their own profile. Asking `edit_user` alone would let any subscriber
	 * set a plan or a credit balance for themselves, over REST too.
	 *
	 * For a field that users fill in themselves, such as a bio, allow it:
	 *
	 * ```
	 * public function can_edit( int $object_id, int $user_id ): bool {
	 *     return user_can( $user_id, 'edit_user', $object_id );
	 * }
	 * ```
	 *
	 * Ask about `$user_id` with `user_can()`, never `current_user_can()`.
	 * WordPress checks the user it passes in, who is not always the logged-in
	 * user.
	 *
	 * `user_can( $editor, 'edit_post_meta', $post_id, $key )` asks about
	 * `$editor`, whoever is logged in. From your own code, pass
	 * `get_current_user_id()` to ask about the visitor.
	 *
	 * @param int $object_id The post, term, user or comment being edited.
	 * @param int $user_id   The user asking to write it.
	 * @return bool
	 */
	public function can_edit( int $object_id, int $user_id ): bool {
		$type = $this->object_type();

		if ( ! \user_can( $user_id, 'edit_' . $type->value, $object_id ) ) {
			return false;
		}

		return MetaType::User !== $type || $user_id !== $object_id || \user_can( $user_id, 'edit_users' );
	}

	/**
	 * The schema this field's values are held to.
	 *
	 * It combines what {@see type()} and {@see description()} return with the
	 * `schema` key of {@see is_shown_in_rest()}. WordPress assembles it the
	 * same way for REST. The constraints a caller reads in your API are
	 * therefore the constraints a write is checked against.
	 *
	 * @return array<string, mixed>
	 */
	final public function get_schema(): array {
		if ( null !== $this->schema ) {
			return $this->schema;
		}

		$rest     = $this->is_shown_in_rest();
		$declared = \is_array( $rest ) && isset( $rest['schema'] ) && \is_array( $rest['schema'] )
			? $rest['schema']
			: array();

		$schema = array(
			'type'        => $this->type(),
			'description' => $this->description(),
		);

		if ( null !== $this->default_value() ) {
			$schema['default'] = $this->default_value();
		}

		// Declared keys last, the order WP_REST_Meta_Fields merges them in, so a
		// schema saying `type => integer` over a `type()` of string means it.
		$this->schema = \array_merge( $schema, $declared );

		return $this->schema;
	}

	/**
	 * The arguments WordPress registers this field with.
	 *
	 * @return array<string, mixed>
	 *
	 * @internal
	 */
	final public function get_args(): array {
		$args = array(
			'type'              => $this->type(),
			'description'       => $this->description(),
			'single'            => true,
			'show_in_rest'      => $this->get_rest_visibility(),
			'revisions_enabled' => $this->has_revisions(),
			'sanitize_callback' => function ( $value ) {
				return $this->sanitize( $value );
			},
			'auth_callback'     => function ( $allowed, $meta_key, $object_id, $user_id ) {
				return $this->can_edit( (int) $object_id, (int) $user_id );
			},
		);

		// Passing a null default is not the same as passing none: WordPress
		// treats the key as present and returns null where it would otherwise
		// give the type's own empty value.
		if ( null !== $this->default_value() ) {
			$args['default'] = $this->default_value();
		}

		return $args;
	}

	/**
	 * Check a value against the declared schema and return the reason it fails.
	 *
	 * {@see validate()} does this by default, and this method lets an override
	 * keep it. `rest_validate_value_from_schema()` does the work. It is in
	 * `wp-includes/rest-api.php`, which is always loaded, so no REST request is
	 * needed.
	 *
	 * **An empty value is accepted whatever the schema says.** A key never
	 * written reads back as `''`, and `''` fails `type: integer` and every
	 * `enum`. Checking it would make a field refuse its own absence, and `enum`
	 * would be unusable on optional fields.
	 *
	 * Put `'required' => true` in the schema for a field that must be filled
	 * in.
	 *
	 * @param mixed $value The sanitized value.
	 * @return bool|\WP_Error True to accept it, or why it was refused.
	 */
	final protected function check_schema( mixed $value ): bool|\WP_Error {
		$schema = $this->get_schema();

		if ( ( null === $value || '' === $value ) && true !== ( $schema['required'] ?? false ) ) {
			return true;
		}

		return \rest_validate_value_from_schema( $value, $schema, $this->key() );
	}

	/**
	 * The module that discovered this field.
	 *
	 * @return Fields
	 */
	final protected function fields(): Fields {
		return $this->with( Fields::class );
	}

	/**
	 * The value WordPress gets as `show_in_rest`.
	 *
	 * It is {@see is_shown_in_rest()}, with a protected field kept to the
	 * `edit` context unless its schema names a context.
	 *
	 * @return bool|array<string, mixed>
	 */
	private function get_rest_visibility(): bool|array {
		$rest = $this->is_shown_in_rest();

		if ( false === $rest || ! \is_protected_meta( $this->key(), $this->object_type()->value ) ) {
			return $rest;
		}

		$rest           = true === $rest ? array() : $rest;
		$rest['schema'] = ( \is_array( $rest['schema'] ?? null ) ? $rest['schema'] : array() ) + array( 'context' => array( 'edit' ) );

		return $rest;
	}
}
