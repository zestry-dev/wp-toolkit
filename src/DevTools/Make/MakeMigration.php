<?php

/**
 * DevTools command: `wp zt make migration`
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
 * `wp zt make migration <name>`: generates a database migration, named with a timestamp.
 */
final class MakeMigration extends MakeCommand {

	/**
	 * Generate a new database migration.
	 *
	 * The Migrations module discovers it. Unlike most discovered files, a
	 * migration does not run itself.
	 *
	 * The module reads your `resources/migrations/` directory in filename order.
	 * It runs each `Migration` at most once per site, when something asks it to:
	 *
	 * - `wp {slug} migrations run`;
	 * - a `run_pending()` call from your own deploy hook.
	 *
	 * Needs the `migrations` module. If the plugin has none, the command offers to add it.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The local description, e.g. 'create-books-table'. The command writes
	 * `resources/migrations/{timestamp}-{name}.php`. The timestamp prefix makes
	 * migrations run in the order they were created.
	 *
	 * Never rename a migration that may already have run somewhere. The whole
	 * filename is its identity, so a renamed migration reads as never having run.
	 * `migrations run` refuses when it spots a rename, but only after the rename.
	 *
	 *
	 * [--yes]
	 * : Overwrite an existing file without asking, for an unattended run.
	 *
	 * [--extends=<class>]
	 * : Base the file on a class from `wp zt make abstract`, such as
	 * `EntityField`. A bare name is looked for in your `Abstracts` namespace. The
	 * file stubs only the methods that class leaves abstract.
	 *
	 * [--layer=<name>]
	 * : Write the migration into a layer's `resources/migrations/`. A layer's
	 * migrations run and are recorded apart from the plugin's. `wp zt make
	 * layer` sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp zt make migration create-books-table
	 *     Success: Created resources/migrations/20260115120000-create-books-table.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	public function get_base_class(): ?string {
		return 'Modules\Migrations\Migration';
	}

	/**
	 * Prefix the filename with the current timestamp so migrations sort and
	 * run in generation order.
	 *
	 * The prefix uses the fixed-width `YmdHis` format that
	 * {@see \Zestry\WPToolkit\Modules\Migrations\Migrations} documents. A
	 * generated file therefore sorts correctly against any other migration.
	 *
	 * @param string $dir  The resolved destination directory.
	 * @param string $name The local description given on the command line.
	 * @return string The plugin-relative path, e.g. `resources/migrations/20260115120000-create-books-table.php`.
	 */
	protected function get_destination_path( string $dir, string $name ): string {
		return \trim( $dir, '/\\' ) . '/' . \gmdate( 'YmdHis' ) . '-' . $name . '.php';
	}

	protected function get_stub(): string {
		return 'migration.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/migrations';
	}

	public static function get_type(): string {
		return 'migration';
	}
}
