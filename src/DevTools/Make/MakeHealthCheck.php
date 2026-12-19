<?php

/**
 * DevTools command: `wp zt make health-check`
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
 * `wp zt make health-check <name>`: generates a Site Health check.
 */
final class MakeHealthCheck extends MakeCommand {

	/**
	 * Generate a Site Health check.
	 *
	 * Writes a file into the plugin's `resources/health-checks/` directory, where the
	 * SiteHealth module discovers it. The filename becomes the check's
	 * identifier, so `api-key` registers as `{plugin-slug}_api-key`.
	 *
	 * A health check is one test on the Status tab of Site Health, under Tools.
	 * The file's `label()` names it and `run()` returns the verdict.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The check's local name, in kebab-case, e.g. `api-key`.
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
	 * : Write the check into a layer's folder instead, such as
	 * `extras/resources/health-checks/`. `wp zt make layer` sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate resources/health-checks/api-key.php.
	 *     $ wp zt make health-check api-key
	 *     Success: Created resources/health-checks/api-key.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	public function get_base_class(): ?string {
		return 'Modules\SiteHealth\HealthCheck';
	}

	protected function get_stub(): string {
		return 'health-check.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/health-checks';
	}

	public static function get_type(): string {
		return 'health-check';
	}
}
