<?php

/**
 * DevTools command: `wp zt make taxonomy`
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
use Zestry\WPToolkit\DevTools\StubRenderer;

/**
 * `wp zt make taxonomy <name>`: generates a custom taxonomy.
 */
final class MakeTaxonomy extends MakeCommand {

	/**
	 * Generate a new custom taxonomy.
	 *
	 * The PostTypes module discovers it. On `init` it walks your
	 * `resources/taxonomies/` directory and requires every file in it. Writing
	 * the file is the whole registration.
	 *
	 * The module hands the `Taxonomy` each file returns to `register_taxonomy()`,
	 * attached to the post types the file names.
	 *
	 * Needs the `post-types` module. If the plugin has none, the command offers to add it.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The local name, e.g. 'genre', which becomes the filename (`{name}.php`)
	 * under `resources/taxonomies/` and the registered taxonomy itself.
	 * The name is NOT namespaced to the plugin slug, because WordPress caps a
	 * taxonomy name at 32 characters. Pick a short, globally unique one.
	 *
	 *
	 * [--singular=<singular>]
	 * : The singular display name, e.g. 'Genre'. Defaults to the title-cased
	 * name without prompting.
	 *
	 * [--plural=<plural>]
	 * : The plural display name, e.g. 'Genres'. Prompted for when not given,
	 * since pluralization cannot be guessed reliably from the singular name.
	 *
	 * [--object-type=<object_type>]
	 * : The post type this taxonomy attaches to, e.g. 'book' (or WordPress's
	 * own built-in 'post'). Prompted for when not given.
	 *
	 * [--yes]
	 * : Overwrite an existing file without asking and take each prompt's
	 * default, for an unattended run.
	 *
	 * [--extends=<class>]
	 * : Base the file on a class from `wp zt make abstract`, such as
	 * `EntityField`. A bare name is looked for in your `Abstracts` namespace. The
	 * file stubs only the methods that class leaves abstract.
	 *
	 * [--layer=<name>]
	 * : Write the taxonomy into a layer's folder instead, such as
	 * `extras/resources/taxonomies/`. `wp zt make layer` sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate a taxonomy, prompting for the plural name and object type.
	 *     $ wp zt make taxonomy genre
	 *     Plural name: (default: Genres)
	 *     Post type this taxonomy attaches to: (default: post)
	 *     Success: Created resources/taxonomies/genre.php
	 *
	 *     # Generate one with every value given explicitly.
	 *     $ wp zt make taxonomy genre --singular=Genre --plural=Genres --object-type=book
	 *     Success: Created resources/taxonomies/genre.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	public function get_base_class(): ?string {
		return 'Modules\PostTypes\Taxonomy';
	}

	/**
	 * Derive the singular/plural display names and object type for the
	 * stub's placeholders.
	 *
	 * @param string $name       The local name given on the command line.
	 * @param array  $assoc_args WP-CLI's named arguments, checked before prompting.
	 * @return array{singular: string, plural: string, object_type: string}
	 */
	protected function get_extra_values( string $name, array $assoc_args ): array {
		$default_singular = $this->with( StubRenderer::class )->to_title( $name );

		$singular = $this->get_flag( $assoc_args, 'singular', null ) ?? $default_singular;
		$plural   = $this->get_flag( $assoc_args, 'plural', null )
			?? $this->ask_value( 'plural', 'Plural name:', $default_singular . 's' );

		$object_type = $this->get_flag( $assoc_args, 'object-type', null )
			?? $this->ask_value( 'object-type', 'Post type this taxonomy attaches to:', 'post' );

		return array(
			'singular'    => $singular,
			'plural'      => $plural,
			'object_type' => $object_type,
		);
	}

	protected function get_stub(): string {
		return 'taxonomy.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/taxonomies';
	}

	public static function get_type(): string {
		return 'taxonomy';
	}
}
