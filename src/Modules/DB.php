<?php

/**
 * DB API: DB module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;

/**
 * Names a plugin's own database tables, and WordPress's.
 *
 * A custom table is named `{$wpdb->prefix}{plugin_prefix}_{name}`:
 *
 * - Two prefixes, the site's and the plugin's, keep it from colliding with
 *   another plugin's table.
 * - The plugin's prefix defaults to its slug. {@see set_table_prefix()} changes
 *   it.
 * - {@see get_table()} builds the whole name. Nothing else in a plugin should
 *   build it by hand.
 *
 * `Migrations` uses this module to create tables. Every other module, route,
 * block or command uses it to find them afterwards. The naming lives here and
 * not in a method on `Migration`, because a migration's tables are queried
 * everywhere else.
 *
 * @setup
 * Configure it only to shorten the table prefix, which defaults to the plugin
 * slug. MySQL caps a table name at 64 characters. A long slug can leave too
 * little room for the table's own name.
 *
 * Set a shorter prefix rather than renaming the plugin.
 *
 * Decide it before the first migration runs. Changing it later renames nothing,
 * so the existing tables stay under the old name and your plugin stops finding
 * them.
 *
 * A top-level entry's configurator runs as `run()` reaches it. The prefix is
 * set before anything asks for a table name.
 *
 * ```
 * // bootstrap.php
 * return array(
 *     DB::class => static function ( DB $db ): void {
 *         $db->set_table_prefix( 'mc' );   // wp_mc_submissions
 *     },
 * );
 * ```
 *
 * {@see \Zestry\WPToolkit\Kernel\Plugin::configure()} takes the same callback from the
 * entry file, for a plugin that keeps its configuration there instead.
 *
 * @example Naming a table
 * ```
 * $db = $plugin->get( DB::class );
 *
 * $db->get_table( 'submissions' );   // wp_acme_plugin_submissions
 * $db->get_core_table( 'users' );    // wp_users
 * ```
 *
 * @example Reading and writing rows
 * `$wpdb` does the querying, and this module names the table. Assign
 * {@see get_wpdb()} to a variable named `$wpdb`: that method explains why.
 *
 * Pass the table through `%i`, WordPress's identifier placeholder (6.2+), and do
 * not interpolate it. `%i` backtick-quotes what it is given, so the query is
 * correct even for a name that needs quoting. `%s` takes a value: it wraps the
 * table in single quotes, which makes a string, not a table.
 *
 * ```
 * $wpdb = $this->with( DB::class )->get_wpdb();
 *
 * $wpdb->get_results(
 *     $wpdb->prepare(
 *         'SELECT * FROM %i WHERE status = %s',
 *         $this->with( DB::class )->get_table( 'submissions' ),
 *         'unread'
 *     )
 * );
 *
 * $wpdb->insert( $this->with( DB::class )->get_table( 'submissions' ), array( 'status' => 'unread' ), array( '%s' ) );
 * ```
 *
 * This class has no `query()`, `insert()` or `get_results()`: only naming needs
 * help. A local name does not say whether a table is yours or WordPress's.
 * {@see get_table()} and {@see get_core_table()} answer that.
 */
class DB extends Module {

	/**
	 * The longest identifier MySQL accepts, in characters.
	 *
	 * A longer name is an `Incorrect table name` error, not a truncation.
	 * `dbDelta()` swallows that error: the migration reports success and creates
	 * nothing. {@see get_table()} throws for such a name, so the failure is
	 * visible.
	 */
	public const MAX_IDENTIFIER_LENGTH = 64;

	/**
	 * Table prefix set by the configurator, or null to derive it from the slug.
	 *
	 * @var string|null
	 */
	private ?string $table_prefix = null;

	/**
	 * Set the prefix this plugin's tables carry, in place of its slug.
	 *
	 * Call this from the module's `bootstrap.php` entry, or from `configure()` in
	 * your entry file. It throws for a prefix that is not a legal SQL identifier
	 * fragment, hyphens included. Write the underscore.
	 *
	 * The slug's hyphens are replaced because a plugin inherits its slug from its
	 * directory name. You choose this prefix, so the module does not rewrite it.
	 *
	 * @param string $prefix The prefix, without a trailing underscore.
	 * @return void
	 * @throws \InvalidArgumentException When the prefix is empty or not a legal identifier fragment.
	 */
	public function set_table_prefix( string $prefix ): void {
		if ( 1 !== \preg_match( '/^[A-Za-z0-9_]+$/', $prefix ) ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'Table prefix "%s" must contain only letters, digits and underscores.',
					\esc_html( $prefix )
				)
			);
		}

		$this->table_prefix = $prefix;
	}

	/**
	 * The full, plugin-namespaced name of a custom table.
	 *
	 * Each hyphen in the plugin slug becomes an underscore:
	 *
	 * - A hyphen is common in a plugin slug (`contact-form-7`).
	 * - It is not legal in an unquoted SQL identifier, which `dbDelta()` needs.
	 * - `wp_contact-form-7_entries` fails to create, and `dbDelta()` reports
	 *   success anyway.
	 *
	 * @param string $name The local table name, e.g. 'submissions'.
	 * @return string The `{$wpdb->prefix}{plugin_prefix}_{name}` table name.
	 * @throws \InvalidArgumentException When the name is empty, illegal, or too long for MySQL.
	 */
	public function get_table( string $name ): string {
		if ( 1 !== \preg_match( '/^[A-Za-z0-9_]+$/', $name ) ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'Table name "%s" must contain only letters, digits and underscores.',
					\esc_html( $name )
				)
			);
		}

		$wpdb  = $this->get_wpdb();
		$table = $wpdb->prefix . $this->get_table_prefix() . $name;

		if ( \strlen( $table ) > self::MAX_IDENTIFIER_LENGTH ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'Table name "%s" is %d characters; MySQL allows %d. Shorten the local name, or set a shorter prefix with set_table_prefix().',
					\esc_html( $table ),
					(int) \strlen( $table ),
					(int) self::MAX_IDENTIFIER_LENGTH
				)
			);
		}

		return $table;
	}

	/**
	 * The name of one of WordPress's own tables.
	 *
	 * The name is read from `$wpdb`, not built from its prefix, because the two
	 * differ on multisite. `posts` is per site (`wp_2_posts`), while `users` and
	 * `usermeta` are shared by the network (`wp_users`, never `wp_2_users`).
	 * `$wpdb->prefix . 'users'` is correct on a single site and wrong on a
	 * network, with no error.
	 *
	 * Only a name WordPress declares as a table is accepted. Any other name
	 * throws, including the name of a `$wpdb` property that is not a table.
	 *
	 * @rationale
	 * Reading `$wpdb->{$name}` alone would accept any non-empty string:
	 * `get_core_table( 'prefix' )` would return `wp_`, and
	 * `get_core_table( 'last_query' )` the last SQL statement. Read the property
	 * after the check, because `tables()` lists unprefixed names and only the
	 * property carries the multisite-correct prefix.
	 *
	 * @param string $name The core table's own name, e.g. 'posts' or 'users'.
	 * @return string The table name for the current site.
	 * @throws \InvalidArgumentException When WordPress declares no such table.
	 */
	public function get_core_table( string $name ): string {
		$wpdb = $this->get_wpdb();

		/*
		 * Both scopes: `tables( 'all' )` covers the per-site tables and the
		 * network-wide ones together, which is the same set this method's
		 * multisite behaviour depends on.
		 */
		$declared = \method_exists( $wpdb, 'tables' ) ? $wpdb->tables( 'all' ) : array();

		if ( ! \in_array( $name, \array_keys( $declared ), true ) && ! \in_array( $name, $declared, true ) ) {
			throw new \InvalidArgumentException(
				\sprintf( 'WordPress declares no core table named "%s".', \esc_html( $name ) )
			);
		}

		$table = $wpdb->{$name} ?? null;

		if ( ! \is_string( $table ) || '' === $table ) {
			throw new \InvalidArgumentException(
				\sprintf( 'WordPress declares no core table named "%s".', \esc_html( $name ) )
			);
		}

		return $table;
	}

	/**
	 * Whether one of this plugin's tables exists.
	 *
	 * Call it after a migration: `dbDelta()` reports the statements it decided to
	 * run, not the ones that succeeded.
	 *
	 * @param string $name The local table name, e.g. 'submissions'.
	 * @return bool True when the table is present.
	 * @throws \InvalidArgumentException When the name is empty, illegal, or too long for MySQL.
	 */
	public function table_exists( string $name ): bool {
		$wpdb  = $this->get_wpdb();
		$table = $this->get_table( $name );

		// `%s`, not `%i`: SHOW TABLES LIKE takes a pattern string, and
		// backtick-quoting it is a syntax error. `esc_like()` keeps `_` literal.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
	}

	/**
	 * Returns WordPress's `$wpdb`, so your code needs no `global` line.
	 *
	 * > [!CAUTION]
	 * > **Assign the result to a variable named `$wpdb`.** Do not chain a call off
	 * > it. The `WordPress.DB.PreparedSQL` sniff matches that variable name, so a
	 * > chained query with an interpolated value passes `composer lint`.
	 *
	 * ```
	 * $wpdb = $this->with( DB::class )->get_wpdb();
	 *
	 * $rows = $wpdb->get_results(
	 *     $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s', $this->with( DB::class )->get_table( 'submissions' ), 'unread' )
	 * );
	 * ```
	 *
	 * `WordPress.DB.PreparedSQL` catches a value interpolated into a query. It
	 * finds the query through `WPDBTrait::is_wpdb_method_call()`, which tests the
	 * variable name `$wpdb`, and no setting changes that. So
	 * `$wpdb->query( "... $value ..." )` is flagged, and
	 * `$this->with( DB::class )->get_wpdb()->query( "... $value ..." )` is not.
	 *
	 * This class has no `query()`, `prepare()`, `get_var()`, `get_row()`,
	 * `get_col()` or `get_results()`, for the same reason. The assignment costs
	 * one line, as the `global` did, and keeps every sniff working.
	 *
	 * @return \wpdb WordPress's database handle.
	 */
	public function get_wpdb(): \wpdb {
		global $wpdb;

		return $wpdb;
	}

	/**
	 * The `DEFAULT CHARACTER SET ... COLLATE ...` clause for the current site.
	 *
	 * `dbDelta()` expects each `CREATE TABLE` statement to end with this clause.
	 * A new table then matches the site's configured charset and collation, not
	 * the server's default.
	 *
	 * @return string
	 */
	public function get_charset_collate(): string {
		return $this->get_wpdb()->get_charset_collate();
	}

	/**
	 * The plugin's own table-name prefix, normalized for SQL.
	 *
	 * Build names this module does not cover, such as an index name, with the
	 * same prefix.
	 *
	 * @return string The configured prefix, or the slug, with a trailing underscore.
	 */
	public function get_table_prefix(): string {
		$prefix = $this->table_prefix ?? \str_replace( '-', '_', $this->get_plugin()->get_slug() );

		return $prefix . '_';
	}
}
