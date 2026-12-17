<?php

/**
 * Migrations API: Migration base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Migrations;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;
use Zestry\WPToolkit\Modules\DB;

/**
 * Base class for a file-based, one-time database migration.
 *
 * A migration file returns a subclass instance. The Migrations module:
 *
 * - wires it, so `with()` reaches every module;
 * - calls `up()` once for a given site;
 * - never runs a migration again after it succeeds.
 *
 * {@see Migrations} explains how the identifier comes from the filename.
 *
 * A migration only goes forward, with no `down()`:
 *
 * - A WordPress plugin has no staging pipeline to roll back through, unlike a Rails or Laravel app.
 * - A schema change ships forward in a later migration or is left alone.
 * - Write a new migration to undo a mistake. Do not reverse an old one in place.
 *
 * A file at `resources/migrations/20260115120000-create-books-table.php` runs
 * once, in filename order. `wp zt make migration <name>` generates a starting
 * point, timestamp prefix included.
 *
 * A migration that needs something `dbDelta()` cannot express uses `$wpdb`
 * directly. Examples are a data backfill, an index `dbDelta()` cannot parse and
 * a one-off `UPDATE`. Reach `$wpdb` with `$this->with( DB::class )` like any
 * other module, or through `$GLOBALS['wpdb']` as WordPress code does.
 *
 * @stub migration.php.stub
 */
abstract class Migration implements PluginAware {

	use WithPlugin;

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * @return void
	 */
	final public function __construct() {}

	/**
	 * Run this migration's schema or data change.
	 *
	 * Called at most once, ever, per site. The Migrations module records this
	 * migration's identifier as run immediately after this returns without
	 * throwing, and never calls it again. Throwing leaves the migration
	 * unrecorded, so it is retried the next time migrations run.
	 *
	 * @return void
	 */
	abstract public function up(): void;

	/**
	 * Run one or more `CREATE TABLE`/`ALTER TABLE` statements through WordPress
	 * core's own `dbDelta()`.
	 *
	 * The method loads `wp-admin/includes/upgrade.php` on demand, since
	 * `dbDelta()` is not available on an ordinary front-end request.
	 *
	 * `dbDelta()` has strict formatting requirements, and this method does not
	 * validate or relax them:
	 *
	 * - two spaces between `PRIMARY KEY` and the column list;
	 * - each `KEY`/`UNIQUE KEY` on its own line;
	 * - others, as the WordPress Codex documents.
	 *
	 * Name the table with {@see get_table()}, and do not compose the name
	 * yourself. The plugin slug is hyphenated by convention. A hyphen is
	 * illegal in an unquoted SQL identifier, which `dbDelta()` needs.
	 *
	 * Afterwards the method checks that every table `dbDelta()` claimed to
	 * create exists, and throws when one does not. The check is needed because:
	 *
	 * - `dbDelta()` reports the statements it decided to run, not the ones that
	 *   succeeded;
	 * - a `CREATE TABLE` that MySQL rejected would report success and create
	 *   nothing;
	 * - `up()` would return without throwing, so the migration would be recorded as
	 *   run and never retried.
	 *
	 * @param string[]|string $queries One or more `CREATE TABLE` statements.
	 * @return string[] dbDelta()'s own per-statement result strings.
	 * @throws \RuntimeException When a table dbDelta() reported creating does not exist.
	 */
	final public function db_delta( array|string $queries ): array {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$result = \dbDelta( $queries ); // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid

		foreach ( \array_keys( $result ) as $table ) {
			if ( ! \str_contains( \strtolower( (string) $result[ $table ] ), 'created table' ) ) {
				continue;
			}

			// `%s`, not `%i`: SHOW TABLES LIKE takes a pattern string, and
			// backtick-quoting it is a syntax error.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$exists = (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;

			if ( ! $exists ) {
				throw new \RuntimeException(
					\sprintf(
						'dbDelta() reported creating "%s", but the table does not exist. %s',
						\esc_html( $table ),
						'' !== $wpdb->last_error ? 'MySQL said: ' . \esc_html( $wpdb->last_error ) : 'MySQL reported no error.'
					)
				);
			}
		}

		return $result;
	}

	/**
	 * The full, plugin-namespaced name of a custom table.
	 *
	 * The method delegates to {@see DB::get_table()}, which everything outside
	 * a migration uses too. Routes, blocks and commands query a table created
	 * here, so all of them must agree on its name.
	 *
	 * @param string $name The local table name, e.g. 'books'.
	 * @return string The `{$wpdb->prefix}{plugin_slug}_{name}` table name.
	 * @throws \InvalidArgumentException When the name is empty, illegal, or too long for MySQL.
	 */
	final public function get_table( string $name ): string {
		return $this->with( DB::class )->get_table( $name );
	}

	/**
	 * The `DEFAULT CHARACTER SET ... COLLATE ...` clause for the current site.
	 *
	 * `dbDelta()` expects each `CREATE TABLE` statement to end with this. A new
	 * table then matches the site's configured charset and collation, and does
	 * not default to the server's.
	 *
	 * @return string
	 */
	final public function get_charset_collate(): string {
		return $this->with( DB::class )->get_charset_collate();
	}
}
