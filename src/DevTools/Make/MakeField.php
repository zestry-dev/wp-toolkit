<?php

/**
 * DevTools command: `wp zt make field`
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Make;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;
use Zestry\WPToolkit\Modules\Fields\MetaType;

/**
 * `wp zt make field <name>`: generates a registered meta field.
 */
final class MakeField extends MakeCommand {

	/**
	 * The object type the generated field is stored against.
	 */
	private MetaType $object_type = MetaType::Post;

	/**
	 * The subtypes it attaches to, empty for every one of them.
	 *
	 * @var string[]
	 */
	private array $subtypes = array();

	/**
	 * Generate a meta field: post, term, user or comment meta.
	 *
	 * Writes a file into the plugin's `resources/fields/` directory, where the
	 * Fields module discovers it. The name becomes the meta key. For a post type
	 * you do not own, prefix the name with your plugin's prefix, such as
	 * `acme_`.
	 *
	 * The command files the file under `{object-type}/{subtype}/`, so
	 * `resources/fields/` reads as an index of what is stored where. Folders are
	 * organization only, and the module never reads the path. It reads the
	 * filename and the field's `subtypes()` method, which names what it attaches
	 * to.
	 *
	 * Move a file whenever the grouping stops helping.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The meta key, e.g. `acme-rating`, written exactly as given. A meta key is
	 * the `meta_key` column and appears in your REST responses, so nothing
	 * respells it.
	 *
	 * To protect the field whatever its name, uncomment `is_protected()` in the
	 * generated file and return true.
	 *
	 * [--object-type=<object-type>]
	 * : Which meta table the key lives in: post, term, user or comment.
	 * Prompted for when not given. Post meta is the common case and the default.
	 *
	 * [--subtypes=<subtypes>]
	 * : What the field attaches to within that table, comma-separated. Prompted
	 * for when not given.
	 *
	 * - Post meta takes post type names. An empty answer means `post`.
	 * - Term meta takes taxonomy names. An empty answer attaches the field to
	 *   every taxonomy.
	 * - User and comment meta have no subtypes, because WordPress answers
	 *   `user` and `comment` for all of them. The command refuses `--subtypes`
	 *   there instead of registering meta that nothing can match.
	 *
	 * Naming subtypes makes the field own its key. `Fields::set()` refuses the
	 * key on any other subtype.
	 *
	 * [--extends=<class>]
	 * : Base the file on a class from `wp zt make abstract`, such as
	 * `EntityField`. A bare name is looked for in your `Abstracts` namespace. The
	 * file stubs only the methods that class leaves abstract.
	 *
	 * [--yes]
	 * : Skip every prompt. Use the default object type and subtypes, overwrite
	 * an existing file, and add the `fields` module if it is missing.
	 *
	 * [--layer=<name>]
	 * : Write the field into a layer's folder instead, such as
	 * `extras/resources/fields/`. `wp zt make layer` sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate a rating on the book post type, prompting for both.
	 *     $ wp zt make field acme-rating
	 *     Which meta table (post, term, user, comment): (default: post)
	 *     Post type(s) this field attaches to, comma-separated: (default: post) book
	 *     Success: Created resources/fields/post/book/acme-rating.php
	 *
	 *     # The same, given explicitly.
	 *     $ wp zt make field acme-rating --object-type=post --subtypes=book
	 *     Success: Created resources/fields/post/book/acme-rating.php
	 *
	 *     # Two post types, so no single folder is right: filed under the table.
	 *     $ wp zt make field acme-rating --subtypes=book,film
	 *     Success: Created resources/fields/post/acme-rating.php
	 *
	 *     # User meta, which has no subtypes.
	 *     $ wp zt make field acme-tier --object-type=user
	 *     Success: Created resources/fields/user/acme-tier.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	public function get_base_class(): ?string {
		return 'Modules\Fields\Field';
	}

	/**
	 * Resolve the object type and subtypes, and render them into the stub.
	 *
	 * Both values are settled here and not in the stub, because both decide the
	 * destination path. {@see get_destination_path()} runs straight after this
	 * method.
	 *
	 * `--extends` writes a different stub, which carries neither placeholder,
	 * because the abstract being extended settles what the field attaches to.
	 * The command still reads the flags but asks no prompts.
	 *
	 * @param string $name       The meta key given on the command line.
	 * @param array  $assoc_args WP-CLI's named arguments, checked before prompting.
	 * @return array{subtypes: string, object_type: string}
	 */
	protected function get_extra_values( string $name, array $assoc_args ): array {
		$asks = null === $this->get_flag( $assoc_args, 'extends', null );

		$this->object_type = $this->resolve_object_type( $assoc_args, $asks );
		$this->subtypes    = $this->resolve_subtypes( $assoc_args, $asks );

		$quoted = \array_map(
			static function ( string $subtype ): string {
				return "'" . $subtype . "'";
			},
			$this->subtypes
		);

		return array(
			// The whole literal, so the empty case is `array()`. Without it the
			// result would be `array(  )`, which only a formatter would close up.
			'subtypes'    => array() === $quoted ? 'array()' : 'array( ' . \implode( ', ', $quoted ) . ' )',
			'object_type' => \ucfirst( $this->object_type->value ),
		);
	}

	/**
	 * File the field under its object type, and its subtype where it has one.
	 *
	 * A field on several subtypes is filed under the object type alone, because
	 * no single folder is right for it. The module reads none of this, since only
	 * the filename is the key. The arrangement is a convention of the generator,
	 * and nothing enforces it.
	 *
	 * @param string $dir  The fields root, or whatever `--dir` overrode it with.
	 * @param string $name The meta key.
	 * @return string
	 */
	protected function get_destination_path( string $dir, string $name ): string {
		$segments = array( \trim( $dir, '/\\' ), $this->object_type->value );

		if ( 1 === \count( $this->subtypes ) ) {
			$segments[] = $this->subtypes[0];
		}

		$segments[] = $name . '.php';

		return \implode( '/', $segments );
	}

	protected function get_stub(): string {
		return 'field.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/fields';
	}

	/**
	 * Which meta table the field is stored in.
	 *
	 * @param array $assoc_args WP-CLI's named arguments.
	 * @param bool  $asks       Whether an unanswered value may be prompted for.
	 * @return MetaType
	 */
	private function resolve_object_type( array $assoc_args, bool $asks ): MetaType {
		$names = \implode( ', ', \array_column( MetaType::cases(), 'value' ) );

		$given = $this->get_flag( $assoc_args, 'object-type', null )
			?? ( $asks ? $this->ask( \sprintf( 'Which meta table (%s):', $names ), MetaType::Post->value ) : MetaType::Post->value );

		$resolved = MetaType::tryFrom( \strtolower( \trim( $given ) ) );

		if ( null === $resolved ) {
			// Refused, not defaulted. The object type decides which table the key
			// lives in. A wrong guess writes a field against the wrong table, and
			// that registers nothing without any error.
			$this->error( \sprintf( '"%1$s" is not a meta table. Use one of: %2$s.', $given, $names ) );
		}

		return $resolved ?? MetaType::Post;
	}

	/**
	 * What the field attaches to within its object type.
	 *
	 * @param array $assoc_args WP-CLI's named arguments.
	 * @param bool  $asks       Whether an unanswered value may be prompted for.
	 * @return string[]
	 */
	private function resolve_subtypes( array $assoc_args, bool $asks ): array {
		$given = $this->get_flag( $assoc_args, 'subtypes', null );

		if ( ! $this->object_type->has_subtypes() ) {
			if ( null !== $given && '' !== \trim( $given ) ) {
				$this->error(
					\sprintf(
						'%1$s meta has no subtypes: WordPress answers "%1$s" for every one of them, so meta registered against "%2$s" is never matched and the field silently does nothing. Drop --subtypes.',
						$this->object_type->value,
						\trim( $given )
					)
				);
			}

			return array();
		}

		if ( null === $given && ! $asks ) {
			return array();
		}

		$answer = $given ?? $this->ask_value(
			'subtypes',
			\sprintf( '%s this field attaches to, comma-separated:', $this->get_subtype_noun() ),
			MetaType::Post === $this->object_type ? 'post' : ''
		);

		$subtypes = \array_values(
			\array_filter(
				\array_map( 'trim', \explode( ',', $answer ) ),
				static function ( string $subtype ): bool {
					return '' !== $subtype;
				}
			)
		);

		$this->warn_about_unregistered( $subtypes );

		return $subtypes;
	}

	/**
	 * What this object type's subtypes are called, for the prompt.
	 *
	 * @return string
	 */
	private function get_subtype_noun(): string {
		return MetaType::Term === $this->object_type ? 'Taxonomy(ies)' : 'Post type(s)';
	}

	/**
	 * Say so when a named subtype is not registered on this site.
	 *
	 * A warning, not a refusal. A plugin that is not installed here may register
	 * the post type, or code written after this file may.
	 *
	 * A typo gives the same silence at runtime: meta registered against a
	 * subtype that nothing matches. One warning line now catches it.
	 *
	 * @param string[] $subtypes The subtypes given.
	 * @return void
	 */
	private function warn_about_unregistered( array $subtypes ): void {
		foreach ( $subtypes as $subtype ) {
			$exists = MetaType::Term === $this->object_type
				? \taxonomy_exists( $subtype )
				: \post_type_exists( $subtype );

			if ( $exists ) {
				continue;
			}

			$this->warning(
				\sprintf(
					'No %1$s named "%2$s" is registered here. If that is a typo, the field registers meta nothing ever matches; if it is registered elsewhere, ignore this.',
					MetaType::Term === $this->object_type ? 'taxonomy' : 'post type',
					$subtype
				)
			);
		}
	}

	public static function get_type(): string {
		return 'field';
	}
}
