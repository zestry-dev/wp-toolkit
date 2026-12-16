<?php

/**
 * Devtool command: `wp zt make migration <name>`.
 *
 * Generates a new, timestamp-prefixed database migration stub into a project
 * already set up with `wp zt init`.
 */

declare( strict_types=1 );

use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;

return new class() extends MakeCommand {

	/**
	 * Generate a new database migration.
	 *
	 * The Migrations module discovers it. Unlike most discovered files, and like
	 * a queued job, a migration does not run itself.
	 *
	 * The module reads your `resources/migrations/` directory in filename order.
	 * It runs each `Migration` at most once per site, when something asks it to:
	 *
	 * - `wp {slug} migrations run`;
	 * - a `run_pending()` call from the trigger your release process uses.
	 *
	 * Needs the `migrations` module, so run `wp zt add migrations` first
	 * if you have not already.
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
	 * : Extend one of your own abstracts instead of the toolkit base. A bare name
	 * is looked for under your Abstracts\ namespace. The generated file stubs the
	 * methods that class leaves abstract, and nothing it has already settled.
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
		return trim( $dir, '/\\' ) . '/' . gmdate( 'YmdHis' ) . '-' . $name . '.php';
	}

	protected function get_stub(): string {
		return 'migration.php.stub';
	}

	protected function get_default_dir( array $config ): string {
		return 'resources/migrations';
	}

	protected static function get_type(): string {
		return 'migration';
	}
};
