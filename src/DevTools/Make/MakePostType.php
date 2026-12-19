<?php

/**
 * DevTools command: `wp zt make post-type`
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
 * `wp zt make post-type <name>`: generates a custom post type.
 */
final class MakePostType extends MakeCommand {

	/**
	 * Generate a new custom post type.
	 *
	 * The PostTypes module discovers it. On `init` it walks your
	 * `resources/post-types/` directory and requires every file in it. Writing
	 * the file is the whole registration.
	 *
	 * The module hands the `PostType` each file returns to `register_post_type()`.
	 * It builds a full `labels` array from the singular and plural names below.
	 *
	 * Needs the `post-types` module. If the plugin has none, the command offers to add it.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The local name, e.g. 'book', which becomes the filename (`{name}.php`)
	 * under `resources/post-types/` and the registered post type itself.
	 * The name is NOT namespaced to the plugin slug, because WordPress caps a
	 * post type name at 20 characters. Pick a short, globally unique one.
	 *
	 *
	 * [--singular=<singular>]
	 * : The singular display name, e.g. 'Book'. Defaults to the title-cased
	 * name without prompting.
	 *
	 * [--plural=<plural>]
	 * : The plural display name, e.g. 'Books'. Prompted for when not given,
	 * since pluralization cannot be guessed reliably from the singular name.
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
	 * : Write the post type into a layer's folder instead, such as
	 * `extras/resources/post-types/`. `wp zt make layer` sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate a post type, prompting only for the plural name.
	 *     $ wp zt make post-type book
	 *     Plural name: (default: Books)
	 *     Success: Created resources/post-types/book.php
	 *
	 *     # Generate one with both names given explicitly.
	 *     $ wp zt make post-type book --singular=Book --plural=Books
	 *     Success: Created resources/post-types/book.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	public function get_base_class(): ?string {
		return 'Modules\PostTypes\PostType';
	}

	/**
	 * Derive the singular/plural display names for the stub's placeholders.
	 *
	 * @param string $name       The local name given on the command line.
	 * @param array  $assoc_args WP-CLI's named arguments, checked before prompting.
	 * @return array{singular: string, plural: string}
	 */
	protected function get_extra_values( string $name, array $assoc_args ): array {
		$default_singular = $this->with( StubRenderer::class )->to_title( $name );

		$singular = $this->get_flag( $assoc_args, 'singular', null ) ?? $default_singular;
		$plural   = $this->get_flag( $assoc_args, 'plural', null )
			?? $this->ask_value( 'plural', 'Plural name:', $default_singular . 's' );

		return array(
			'singular' => $singular,
			'plural'   => $plural,
		);
	}

	protected function get_stub(): string {
		return 'post-type.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/post-types';
	}

	public static function get_type(): string {
		return 'post-type';
	}
}
