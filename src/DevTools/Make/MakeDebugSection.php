<?php

/**
 * DevTools command: `wp zt make debug-section`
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
 * `wp zt make debug-section <name>`: generates a section on the Site Health Info tab.
 */
final class MakeDebugSection extends MakeCommand {

	/**
	 * Generate a Site Health debug section.
	 *
	 * Writes a file into the plugin's `resources/debug-sections/` directory, where the
	 * SiteHealth module discovers it. The filename becomes the section's
	 * identifier, so `status` registers as `{plugin-slug}_status`.
	 *
	 * A debug section is a block of facts on the Info tab of Site Health, under
	 * Tools. Unlike a health check it has no verdict. The file's `label()` names
	 * the section and `fields()` returns its rows.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The section's local name, in kebab-case, e.g. `status`.
	 *
	 *
	 * [--extends=<class>]
	 * : Base the file on a class from `wp zt make abstract`, such as
	 * `EntityField`. A bare name is looked for in your `Abstracts` namespace. The
	 * file stubs only the methods that class leaves abstract.
	 *
	 * [--yes]
	 * : Skip every prompt: overwrite an existing file, and add the `site-health`
	 * module when the plugin has none.
	 *
	 * [--layer=<name>]
	 * : Write the section into a layer's folder instead, such as
	 * `extras/resources/debug-sections/`. `wp zt make layer` sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate resources/debug-sections/status.php.
	 *     $ wp zt make debug-section status
	 *     Success: Created resources/debug-sections/status.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	public function get_base_class(): ?string {
		return 'Modules\SiteHealth\DebugSection';
	}

	protected function get_stub(): string {
		return 'debug-section.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/debug-sections';
	}

	public static function get_type(): string {
		return 'debug-section';
	}
}
