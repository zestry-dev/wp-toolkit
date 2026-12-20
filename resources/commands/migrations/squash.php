<?php

/**
 * Devtool command: `wp zt migrations squash`.
 *
 * Writes a migrations baseline from the schema the plugin's migrations have
 * produced on this site.
 */

declare( strict_types=1 );

use Zestry\WPToolkit\DevTools\ConsumerPlugin;
use Zestry\WPToolkit\DevTools\RuntimePlugin;
use Zestry\WPToolkit\Kernel\Layers;
use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Modules\DB;
use Zestry\WPToolkit\Modules\Migrations\Baseline;
use Zestry\WPToolkit\Modules\Migrations\Migrations;
use Zestry\WPToolkit\Modules\Path;

return new class() extends Command {

	/**
	 * The plugin's own Migrations module.
	 *
	 * @var object|null
	 */
	private ?object $migrations = null;

	/**
	 * The plugin's own DB module.
	 *
	 * @var object|null
	 */
	private ?object $db = null;

	/**
	 * The plugin's own migrations directory, absolute.
	 *
	 * @var string
	 */
	private string $migrations_dir = '';

	/**
	 * The migrations folder of every layer, by layer name.
	 *
	 * @var array<string, string>
	 */
	private array $layer_dirs = array();

	/**
	 * The plugin's own migrations directory, relative to the plugin, for messages.
	 *
	 * @var string
	 */
	private string $migrations_root = '';

	/**
	 * The plugin's own name for the Baseline class, which the written file extends.
	 *
	 * @var string
	 */
	private string $baseline_class = '';

	/**
	 * The plugin's slug, for naming its own commands in messages.
	 *
	 * @var string
	 */
	private string $slug = '';

	/**
	 * The layer whose migrations this squashes, `base` for the plugin's own.
	 *
	 * @var string
	 */
	private string $layer = Layers::BASE;

	/**
	 * The local names of the tables the baseline creates, or null for every table.
	 *
	 * @var string[]|null
	 */
	private ?array $tables = null;

	/**
	 * Write a baseline: one migration that creates the schema all the others
	 * build up to.
	 *
	 * A fresh install runs every migration you have written, in order. Each one
	 * changes the tables a step further. Squash writes one migration that creates
	 * the final tables in one go.
	 *
	 * This command dumps that schema and writes it as one
	 * [`Baseline`](../modules/migrations/baseline.md):
	 *
	 * - A fresh install runs the baseline instead of the migrations it lists.
	 * - The command lists every migration on disk when it writes the file.
	 * - An existing install is untouched. It has a history, so it keeps migrating
	 *   one step at a time.
	 *
	 * > [!IMPORTANT]
	 * > **A baseline carries schema and only schema.** The baseline records each
	 * > subsumed migration as run, without running it. Non-schema work such as
	 * > seeding an option then stops on fresh installs, so move it into the
	 * > baseline's own `up()`.
	 *
	 * Run the command from your plugin's directory, on a development site. The
	 * plugin must be active and every migration must have run. The command reads
	 * that site's database and writes `resources/migrations/baseline.php`.
	 *
	 * Review and commit that file like any other source file.
	 *
	 * There is one baseline per layer, and squashing again rewrites it in place.
	 *
	 * Each layer keeps its own migrations and its own baseline. The tables of
	 * every layer share the plugin's prefix, so the command cannot tell them
	 * apart. When more than one layer has migrations, `--tables` names the
	 * layer's own.
	 *
	 * Forgetting to squash is safe, because a migration the baseline does not
	 * name still runs. A fresh install is only slower. `--check` is how a build
	 * notices.
	 *
	 * ## OPTIONS
	 *
	 * [--check]
	 * : Report whether the committed baseline still covers every migration, and
	 * exit non-zero when it does not. Reads files only and runs no query. A
	 * plugin with no baseline passes, because squashing is opt-in.
	 *
	 * [--layer=<name>]
	 * : Squash a layer's migrations into its own `resources/migrations/baseline.php`,
	 * such as `extras`. Without it, the command squashes the plugin's own.
	 *
	 * [--tables=<names>]
	 * : The tables the baseline creates, by their name without any prefix, such
	 * as `books,authors`. Required when more than one layer has migrations.
	 * Without it, the baseline creates every table with the plugin's prefix.
	 *
	 * [--yes]
	 * : Replace an existing baseline without asking, for an unattended run.
	 *
	 * ## EXAMPLES
	 *
	 *     # Squash, on a development site whose migrations have all run.
	 *     $ wp zt migrations squash
	 *     Dumped 3 tables. 12 migrations are now subsumed.
	 *     Success: Wrote resources/migrations/baseline.php
	 *
	 *     # Squash a layer's migrations, which created one table.
	 *     $ wp zt migrations squash --layer=extras --tables=reports
	 *     Dumped 1 table. 4 migrations are now subsumed.
	 *     Success: Wrote extras/resources/migrations/baseline.php
	 *
	 *     # Fail a build when the committed baseline has fallen behind.
	 *     $ wp zt migrations squash --check
	 *     Error: 5 migrations are newer than the baseline.
	 *
	 * @rationale
	 * The command never ships with your plugin. wordpress.org refuses a plugin
	 * that writes into its own folder.
	 *
	 * `migrations run` never regenerates a baseline. It must work on a read-only
	 * production tree. A dump there would be the schema of the wrong site.
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		try {
			$this->resolve_plugin( (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'layer', Layers::BASE ) );
		} catch ( \RuntimeException $exception ) {
			$this->error( $exception->getMessage() );

			return;
		}

		$tables = \WP_CLI\Utils\get_flag_value( $assoc_args, 'tables', null );

		$this->tables = null === $tables
			? null
			: \array_values( \array_filter( \array_map( 'trim', \explode( ',', (string) $tables ) ), 'strlen' ) );

		if ( array() === $this->tables ) {
			$this->error( '--tables names no table. List them, such as --tables=books,loans.' );

			return;
		}

		if ( (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'check', false ) ) {
			$this->check();

			return;
		}

		try {
			$this->squash();
		} catch ( \Throwable $exception ) {
			$this->error( $exception->getMessage() );
		}
	}

	/**
	 * Find the plugin this runs for, and the modules of its own this reads.
	 *
	 * The method uses the plugin's own instances and creates no new ones. How the
	 * plugin built them decides the table prefix, the migrations directory and
	 * what has run.
	 *
	 * @param string $layer The layer whose migrations to squash.
	 * @return void
	 * @throws \RuntimeException When the plugin is not running, does not use migrations, or has no such layer.
	 */
	private function resolve_plugin( string $layer ): void {
		$plugin_root = $this->with( ConsumerPlugin::class )->get_plugin_root();
		$runtime     = $this->with( RuntimePlugin::class );

		if ( null === $runtime->get( $plugin_root ) ) {
			throw new \RuntimeException(
				\sprintf(
					'%s is not running on this site, so there is no database to dump. Activate it, then run this again.',
					\esc_html( \basename( $plugin_root ) )
				)
			);
		}

		$migrations = $runtime->get_module( $plugin_root, Migrations::class );
		$db         = $runtime->get_module( $plugin_root, DB::class );
		$path       = $runtime->get_module( $plugin_root, Path::class );

		if ( null === $migrations || null === $db || null === $path ) {
			throw new \RuntimeException(
				'This plugin does not use the migrations module, or it is not built yet. Add it with'
					. ' `wp zt add migrations`, and run this from WP-CLI, after the plugin has loaded.'
			);
		}

		$module_class = \get_class( $migrations );
		$namespace    = \substr( $module_class, 0, (int) \strrpos( $module_class, '\\' ) );

		// A copy from before layers had their own migrations would read the plugin's for every layer.
		if ( ! \method_exists( $migrations, 'get_migration_layers' ) ) {
			throw new \RuntimeException( 'The copied migrations module predates layers. Run `wp zt update` first.' );
		}

		if ( ! \in_array( $layer, $migrations->get_migration_layers(), true ) ) {
			throw new \RuntimeException(
				\sprintf( 'No layer named "%s" applies. These do: %s.', \esc_html( $layer ), \esc_html( \implode( ', ', $migrations->get_migration_layers() ) ) )
			);
		}

		$root = (string) \constant( $module_class . '::MIGRATIONS_ROOT' );
		$dir  = (string) $migrations->get_plugin()->get_layers()->get_paths( $root )[ $layer ];
		$base = \rtrim( (string) $path->get_plugin_path( '' ), '/\\' ) . '/';

		$this->migrations      = $migrations;
		$this->db              = $db;
		$this->layer           = $layer;
		$this->migrations_dir  = $dir;
		$this->layer_dirs      = \array_map( 'strval', $migrations->get_plugin()->get_layers()->get_paths( $root ) );
		$this->migrations_root = \str_starts_with( $dir, $base ) ? \substr( $dir, \strlen( $base ) ) : $dir;
		$this->baseline_class  = $namespace . '\\' . \substr( Baseline::class, (int) \strrpos( Baseline::class, '\\' ) + 1 );
		$this->slug            = (string) $runtime->get_slug( $plugin_root );
	}

	/**
	 * Report whether the baseline still covers every migration.
	 *
	 * @return void
	 */
	private function check(): void {
		try {
			$baseline = $this->migrations->get_baseline( $this->layer );
			$after    = $this->migrations->get_migrations_after_baseline( $this->layer );
		} catch ( \Throwable $exception ) {
			$this->error( $exception->getMessage() );

			return;
		}

		if ( null === $baseline ) {
			// Not a failure. A plugin that has never squashed is in the state
			// every plugin was in before baselines existed, and a fresh install
			// of it is slow rather than broken.
			$this->success( 'No baseline. Fresh installs run every migration; `wp zt migrations squash` is how that changes.' );

			return;
		}

		if ( array() === $after ) {
			$this->success( \sprintf( 'The baseline (%s) covers every migration.', $baseline ) );

			return;
		}

		foreach ( $after as $identifier ) {
			$this->log( $identifier );
		}

		$this->error(
			\sprintf(
				'%d migration%s newer than the baseline (%s). Fresh installs run %s one by one;'
					. ' squash again to fold %s in.',
				\count( $after ),
				1 === \count( $after ) ? ' is' : 's are',
				$baseline,
				1 === \count( $after ) ? 'it' : 'them',
				1 === \count( $after ) ? 'it' : 'them'
			)
		);
	}

	/**
	 * Dump the schema and write the baseline.
	 *
	 * @return void
	 * @throws \RuntimeException When the database is not in a state worth dumping.
	 */
	private function squash(): void {
		$discovered = $this->migrations->get_discovered_migrations( $this->layer );
		$pending    = $this->migrations->get_pending_migrations( $this->layer );

		// A schema dumped halfway through a batch is a schema no release ever
		// has, and it would be recorded as the one every fresh install starts
		// from.
		if ( array() !== $pending ) {
			throw new \RuntimeException(
				\sprintf(
					'%d migration%s still pending here, so this database is not the schema a baseline should describe.'
						. ' Run `wp %s migrations run` first: %s',
					\count( $pending ),
					1 === \count( $pending ) ? ' is' : 's are',
					\esc_html( $this->slug ),
					\esc_html( \implode( ', ', $pending ) )
				)
			);
		}

		$tables = $this->get_chosen_tables( $this->get_table_definitions() );

		if ( array() === $tables ) {
			throw new \RuntimeException(
				'No tables carrying this plugin\'s prefix exist, so there is no schema to dump. A baseline'
					. ' describes tables; a plugin whose migrations only touch options or posts does not need one.'
			);
		}

		$existing = $this->migrations->get_baseline( $this->layer );

		if ( null !== $existing && ! $this->replace_existing( $existing ) ) {
			return;
		}

		$identifier = Baseline::FILENAME;

		// Everything on disk except the baseline itself. A squash is taken from a
		// database every one of these has already run against, which is what
		// entitles it to stand in for them.
		$subsumed = \array_values( \array_diff( $discovered, array( $identifier, $existing ) ) );

		if ( ! \is_dir( $this->migrations_dir ) ) {
			\wp_mkdir_p( $this->migrations_dir );
		}

		\file_put_contents(
			$this->migrations_dir . '/' . $identifier . '.php',
			$this->render( $tables, $subsumed )
		);

		$this->log(
			\sprintf(
				'Dumped %d table%s. %d migration%s now subsumed.',
				\count( $tables ),
				1 === \count( $tables ) ? '' : 's',
				\count( $subsumed ),
				1 === \count( $subsumed ) ? ' is' : 's are'
			)
		);

		$this->warning(
			'A baseline carries schema only. Anything those migrations did besides dbDelta() -- seeding an option,'
				. ' inserting a row -- no longer happens on a fresh install. Check them, and move it into the'
				. " baseline's own up()."
		);

		$this->success( 'Wrote ' . $this->migrations_root . '/' . $identifier . '.php' );
	}

	/**
	 * Ask before replacing a baseline that is already there.
	 *
	 * @param string $existing The existing baseline's identifier.
	 * @return bool True when the caller should go ahead.
	 */
	private function replace_existing( string $existing ): bool {
		if ( $this->confirm( \sprintf( 'Rewrite the existing baseline, %s?', $existing ) ) ) {
			return true;
		}

		$this->log( 'Left ' . $existing . ' alone; nothing was written.' );

		return false;
	}

	/**
	 * Keep the tables `--tables` names, and refuse a guess when layers share the prefix.
	 *
	 * @param array<string, string> $definitions Every table with the plugin's prefix, by local name.
	 * @return array<string, string> The tables the baseline creates.
	 * @throws \RuntimeException When `--tables` is needed and missing, or names a table that is not here.
	 */
	private function get_chosen_tables( array $definitions ): array {
		if ( null === $this->tables ) {
			$others = \array_filter(
				$this->migrations->get_migration_layers(),
				fn ( string $layer ): bool => $layer !== $this->layer && array() !== $this->migrations->get_discovered_migrations( $layer )
			);

			if ( array() !== $others ) {
				throw new \RuntimeException(
					\sprintf(
						'The %s layer has migrations too, and its tables share the plugin\'s prefix. Name this baseline\'s tables with --tables, such as --tables=%s.',
						\esc_html( \implode( ', ', $others ) ),
						\esc_html( \implode( ',', \array_slice( \array_keys( $definitions ), 0, 2 ) ) )
					)
				);
			}

			return $definitions;
		}

		$missing = \array_diff( $this->tables, \array_keys( $definitions ) );

		if ( array() !== $missing ) {
			throw new \RuntimeException(
				\sprintf( 'No table named %s here. These are: %s.', \esc_html( \implode( ', ', $missing ) ), \esc_html( \implode( ', ', \array_keys( $definitions ) ) ) )
			);
		}

		// A table belongs to one layer's baseline. Another layer's migrations naming it means that layer creates it.
		foreach ( $this->tables as $table ) {
			$owner = $this->get_other_owner( $table );

			if ( null !== $owner ) {
				throw new \RuntimeException(
					\sprintf( 'The %1$s layer\'s migrations name the table %2$s, so its baseline creates it. Leave it out of --tables.', \esc_html( $owner ), \esc_html( $table ) )
				);
			}
		}

		return \array_intersect_key( $definitions, \array_flip( $this->tables ) );
	}

	/**
	 * The other layer whose migrations name a table, or null.
	 *
	 * A migration names its table as a quoted string, such as `get_table( 'books' )`.
	 *
	 * @param string $table The table, without any prefix.
	 * @return string|null The layer's name.
	 */
	private function get_other_owner( string $table ): ?string {
		foreach ( $this->layer_dirs as $layer => $dir ) {
			if ( $layer === $this->layer || ! \is_dir( $dir ) ) {
				continue;
			}

			foreach ( (array) \glob( $dir . '/*.php' ) as $file ) {
				$source = (string) \file_get_contents( (string) $file );

				if ( \str_contains( $source, "'" . $table . "'" ) || \str_contains( $source, '"' . $table . '"' ) ) {
					return (string) $layer;
				}
			}
		}

		return null;
	}

	/**
	 * Every table carrying this plugin's prefix, as a `CREATE TABLE` statement.
	 *
	 * The method reads the statements back out of MySQL and does not reconstruct
	 * them from the migrations. A baseline has to agree with what the migrations
	 * produced, and not with what they say.
	 *
	 * @return array<string, string> Local table name => normalized CREATE TABLE statement.
	 */
	private function get_table_definitions(): array {
		$wpdb   = $this->db->get_wpdb();
		$prefix = $wpdb->prefix . $this->db->get_table_prefix();

		// esc_like(), because `_` is a single-character wildcard in LIKE and a
		// table prefix is mostly underscores. Without it the query matches tables
		// that belong to other plugins.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$names = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix ) . '%' ) );

		$definitions = array();

		foreach ( \is_array( $names ) ? $names : array() as $name ) {
			$name = (string) $name;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row( $wpdb->prepare( 'SHOW CREATE TABLE %i', $name ), ARRAY_N );

			if ( ! \is_array( $row ) || ! isset( $row[1] ) ) {
				continue;
			}

			$definitions[ \substr( $name, \strlen( $prefix ) ) ] = $this->normalize( (string) $row[1], $name );
		}

		\ksort( $definitions );

		return $definitions;
	}

	/**
	 * Make one `SHOW CREATE TABLE` statement fit to be written down.
	 *
	 * Five changes, each fixing something that would be wrong on another site:
	 *
	 * - the table name becomes a `get_table()` call, so the baseline works under
	 *   any `$wpdb->prefix`;
	 * - `DEFAULT CHARSET`/`COLLATE` become `get_charset_collate()`, so a new
	 *   table matches the site it is created on;
	 * - `AUTO_INCREMENT=N` goes, since it is this database's row count;
	 * - `PRIMARY KEY (` gains the second space and index names lose their
	 *   backticks, which is the shape `dbDelta()` can read;
	 * - `TEMPORARY` goes, because a baseline must not create a table that
	 *   disappears with the connection. WordPress's PHPUnit bootstrap makes every
	 *   `CREATE TABLE` in a test temporary, so a squash against a test database
	 *   dumps exactly that.
	 *
	 * @param string $create The raw statement.
	 * @param string $table  The full table name it was dumped from.
	 * @return string
	 */
	private function normalize( string $create, string $table ): string {
		$create = \str_replace( '`' . $table . '`', '{{table}}', $create );
		$create = (string) \preg_replace( '/^CREATE\s+TEMPORARY\s+TABLE/i', 'CREATE TABLE', $create );
		$create = (string) \preg_replace( '/\s*AUTO_INCREMENT=\d+/i', '', $create );
		$create = (string) \preg_replace( '/\s*DEFAULT CHARSET=\S+(\s+COLLATE=\S+)?/i', ' {{charset_collate}}', $create );
		$create = (string) \preg_replace( '/^(\s*PRIMARY KEY) \(/mi', '$1  (', $create );

		return (string) \preg_replace( '/^(\s*(?:UNIQUE |FULLTEXT |SPATIAL )?KEY )`([^`]+)`/mi', '$1$2', $create );
	}

	/**
	 * The baseline file's source.
	 *
	 * Built here rather than rendered from a `.stub`, since the one thing that
	 * varies is a list of statements.
	 *
	 * @param array<string, string> $tables   Local table name => CREATE TABLE statement.
	 * @param string[]              $subsumed The identifiers this baseline stands in for.
	 * @return string
	 */
	private function render( array $tables, array $subsumed ): string {
		$lines = array(
			'<?php',
			'/**',
			' * Baseline: the schema this plugin\'s migrations build up to, in one step.',
			' *',
			' * Generated by `wp zt migrations squash` on ' . \gmdate( 'Y-m-d' ) . ', and yours from here on.',
			' */',
			'',
			'declare( strict_types=1 );',
			'',
			'// Loaded by WordPress, never requested directly.',
			'\defined( \'ABSPATH\' ) || exit;',
			'',
			'use ' . $this->baseline_class . ';',
			'',
			'return new class() extends Baseline {',
			'',
			'	// Runs ONLY on a site where no migration has ever run, and stands in for',
			'	// exactly the migrations subsumes() names. An existing site ignores it and',
			'	// keeps migrating one step at a time.',
			'	//',
			'	// SCHEMA ONLY. The migrations named below are recorded as run WITHOUT',
			'	// running, so anything they did besides dbDelta() -- seeding an option,',
			'	// inserting a row, registering a term -- no longer happens on a fresh',
			'	// install. Check them, and move it into up().',
			'	//',
			'	// This list is the mechanism, not a note: a migration not named here still',
			'	// runs, even one whose filename sorts earlier. Rewritten wholesale by the',
			'	// next squash.',
			'	public function subsumes(): array {',
			'		return array(',
		);

		foreach ( $subsumed as $identifier ) {
			$lines[] = '			\'' . $identifier . '\',';
		}

		$lines[] = '		);';
		$lines[] = '	}';
		$lines[] = '';
		$lines[] = '	public function up(): void {';
		$lines[] = '		$this->db_delta(';
		$lines[] = '			array(';

		foreach ( $tables as $name => $create ) {
			$lines[] = '				"' . $this->to_php_string( $create, $name ) . ';",';
		}

		$lines[] = '			)';
		$lines[] = '		);';
		$lines[] = '	}';
		$lines[] = '};';
		$lines[] = '';

		return \implode( "\n", $lines );
	}

	/**
	 * One CREATE TABLE statement, as the body of a double-quoted PHP string.
	 *
	 * Escaped first and interpolated second. A default value with a dollar sign
	 * or a backslash then cannot become something PHP reads as code.
	 *
	 * @param string $create The normalized statement, carrying the two placeholders.
	 * @param string $name   The local table name.
	 * @return string
	 */
	private function to_php_string( string $create, string $name ): string {
		$escaped = \str_replace( array( '\\', '"', '$' ), array( '\\\\', '\"', '\$' ), $create );

		// Re-indented to sit inside the generated array(). MySQL's own two-space
		// continuation indent is dropped first, or it would be added to this one.
		$lines   = \explode( "\n", $escaped );
		$escaped = \ltrim( (string) \array_shift( $lines ) );

		foreach ( $lines as $line ) {
			$line = \ltrim( $line );

			// The closing paren sits a level out from the columns, where a reader
			// expects it.
			$escaped .= ( \str_starts_with( $line, ')' ) ? "\n\t\t\t\t" : "\n\t\t\t\t\t" ) . $line;
		}

		return \str_replace(
			array( '{{table}}', '{{charset_collate}}' ),
			array(
				'{$this->get_table( \'' . $name . '\' )}',
				'{$this->get_charset_collate()}',
			),
			$escaped
		);
	}
};
