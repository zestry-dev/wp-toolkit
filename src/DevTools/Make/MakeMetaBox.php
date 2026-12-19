<?php

/**
 * DevTools command: `wp zt make meta-box`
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

/**
 * `wp zt make meta-box <name>`: generates a meta box.
 */
final class MakeMetaBox extends MakeCommand {

	/**
	 * Generate a meta box for the post or comment edit screen.
	 *
	 * Writes a file into the plugin's `resources/meta-boxes/` directory, where the
	 * MetaBoxes module discovers it. The filename becomes the box's identifier,
	 * prefixed with your plugin slug.
	 *
	 * The file's `title()` and `screens()` say what the box is called and where it
	 * shows. `render()` draws it and `save()` stores what it posts.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The box's local name, in kebab-case, e.g. `book-details`.
	 *
	 *
	 * [--extends=<class>]
	 * : Base the file on a class from `wp zt make abstract`, such as
	 * `EntityField`. A bare name is looked for in your `Abstracts` namespace. The
	 * file stubs only the methods that class leaves abstract.
	 *
	 * [--yes]
	 * : Skip every prompt: overwrite an existing file, and add the `meta-boxes`
	 * module when the plugin has none.
	 *
	 * [--layer=<name>]
	 * : Write the meta box into a layer's folder instead, such as
	 * `extras/resources/meta-boxes/`. `wp zt make layer` sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate resources/meta-boxes/book-details.php.
	 *     $ wp zt make meta-box book-details
	 *     Success: Created resources/meta-boxes/book-details.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	public function get_base_class(): ?string {
		return 'Modules\MetaBoxes\MetaBox';
	}

	protected function get_stub(): string {
		return 'meta-box.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/meta-boxes';
	}

	public static function get_type(): string {
		return 'meta-box';
	}
}
