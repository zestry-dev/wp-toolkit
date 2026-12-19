<?php

/**
 * DevTools command: `wp zt make view`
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
 * `wp zt make view <name>`: generates a view template.
 */
final class MakeView extends MakeCommand {

	/**
	 * Generate a view template.
	 *
	 * Writes `resources/views/<name>.php`, which the `views` module renders by that name.
	 * A name may contain slashes, so `wp zt make view admin-pages/settings`
	 * writes `resources/views/admin-pages/settings.php` and creates the directory.
	 *
	 * A template gets only the variables its caller passes to `render()`, and
	 * `$this`, the `views` module. A template renders a subview with the same
	 * `render()` call.
	 *
	 * Needs the `views` module: `wp zt add views`. `wp zt add admin-pages` adds it
	 * too, because a page renders its markup this way.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The view name, as the caller will ask for it, e.g. `emails/receipt`.
	 *
	 *
	 * [--yes]
	 * : Overwrite an existing file without asking, for an unattended run.
	 *
	 * [--layer=<name>]
	 * : Write the template into a layer's folder instead, such as
	 * `extras/resources/views/`. `wp zt make layer` sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # Rendered with $views->render( 'emails/receipt', array( ... ) ).
	 *     $ wp zt make view emails/receipt
	 *     Success: Created resources/views/emails/receipt.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	protected function get_stub(): string {
		return 'view.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/views';
	}

	public static function get_type(): string {
		return 'view';
	}
}
