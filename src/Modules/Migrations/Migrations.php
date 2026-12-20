<?php

/**
 * Migrations API: Migrations module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Migrations;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Lock;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Layers;
use Zestry\WPToolkit\Kernel\Traits\WithFolderWalker;
use Zestry\WPToolkit\Modules\CLI\CLI;
use Zestry\WPToolkit\Modules\Options;

/**
 * Discovers plugin database migrations and runs each one, at most once, in
 * filename order.
 *
 * > [!IMPORTANT]
 * > **Nothing in this module runs by itself.** Booting the module only
 * > registers the `wp {slug} migrations run` and `migrations list` commands.
 * > Call {@see run_pending()} from whatever fits your release process.
 *
 * A migrations directory contains PHP files named
 * `{timestamp}-{description}.php`, such as
 * `20260115120000-create-books-table.php`. Each file returns a {@see Migration}
 * instance. The module calls its `up()` once per site, in timestamp order.
 *
 * Give every timestamp the same width, since names sort as plain strings.
 * `wp zt make migration` writes `YYYYMMDDHHmmss` in UTC.
 *
 * **Never rename a migration file after it has run.** The file name is the
 * migration's identity, and a renamed file counts as one your site has never
 * run.
 *
 * @example Triggering a run
 * Call `run_pending()` from wherever fits your release process, here on
 * activation. Other triggers are `wp {slug} migrations run` as a deploy step,
 * or a reviewed action on an admin screen.
 *
 * [`wp zt make activation`](../../commands/make-activation.md) writes the class
 * and declares it. Your entry file must call the plugin's `run()` as it loads:
 * see [`ActivationHandler`](../activation-handler.md).
 *
 * ```
 * class MyActivation extends ActivationHandler {
 *     public function activate( bool $network_wide ): void {
 *         $this->with( Migrations::class )->run_pending();
 *     }
 *
 *     public function deactivate( bool $network_wide ): void {
 *     }
 * }
 * ```
 *
 * ## Running migrations
 *
 * A hook cannot close the gap between new code and its migration. WordPress
 * swaps the code in first, so a request landing mid-migration runs new code
 * against the old schema.
 *
 * The best option is to run `wp {slug} migrations run` as a deploy step, with
 * the site in maintenance mode. Running on activation, as above, is fine for a
 * small plugin.
 *
 * A PHP timeout can cut `run_pending()` off partway through a batch. Call
 * {@see maybe_resume_interrupted_run()} from a periodic hook of your own, such
 * as `admin_init` or a schedule, to resume it.
 *
 * The module registers two commands:
 *
 * - `wp {slug} migrations run` runs every pending migration. It takes `--force`.
 * - `wp {slug} migrations list` prints each identifier with the status `ran`,
 *   `pending` or `orphaned`. It takes `--format=<table|csv|json|yaml|count>`,
 *   default `table`.
 *
 * ## Renames and orphans
 *
 * The module records the file name without `.php` in the database, so a later
 * run skips it. A rename leaves an orphan: a recorded name with no file.
 *
 * - `migrations list` shows the orphan as `orphaned`, next to the new file's
 *   `pending` row with the same timestamp prefix.
 * - `run_pending()` refuses the whole batch when it sees that pair.
 *
 * If you renamed the file, rename it back. If you deleted it, there is nothing
 * to do.
 *
 * ## Layers
 *
 * Each layer keeps its migrations apart from every other layer's:
 *
 * - its own `resources/migrations/` folder;
 * - its own record of what ran, so one identifier may exist in two layers;
 * - its own run order and its own baseline.
 *
 * `run_pending()` runs the plugin's own layer first, then each layer in the
 * order the layers apply. The timestamps order migrations inside one layer only.
 * So a layer's migration that changes one of the plugin's tables runs after
 * every pending migration of the plugin.
 *
 * The record is kept under the layer's name. Renaming a layer runs all its
 * migrations again, so keep a layer's name once it has shipped.
 *
 * A layer added to a site that already has the plugin has no record yet. The
 * next `run_pending()` runs its baseline there. Nothing calls it by itself, and a
 * plugin update fires no activation hook, so run it from an `UpdateHandler`.
 *
 * A layer cannot replace or remove another layer's migration:
 *
 * - A `paths` entry inside the migrations folder throws when a migrations method
 *   runs. An add-on's entry has no effect outside plugin debug mode.
 * - A wider folder entry, such as `resources`, leaves migrations alone.
 *
 * The methods that read one layer's migrations take its name, the plugin's own
 * by default. {@see get_migration_layers()} lists the names.
 *
 * ## Squashing old migrations
 *
 * [`wp zt migrations squash`](../../commands/migrations-squash.md) is a
 * toolkit dev command, not shipped with your plugin. It merges old migrations
 * into a [`Baseline`](baseline.md) from the schema they produced.
 */
class Migrations extends Module implements Bootable {

	use WithFolderWalker;

	/**
	 * The Options group the list of migrations that have run is stored under.
	 *
	 * Its own group, so the record cannot collide with a setting of yours.
	 */
	const OPTIONS_GROUP_NAME = '_migrations_';

	/**
	 * The plugin-relative directory of migration files.
	 */
	const MIGRATIONS_ROOT = 'resources/migrations';

	/**
	 * Options key for the array of migration identifiers already run.
	 */
	private const RAN_KEY = 'ran';

	/**
	 * Options key for the in-progress-run timestamp {@see run_pending()}
	 * writes.
	 */
	private const RUNNING_SINCE_KEY = 'running_since';

	/**
	 * Seconds one migration may take before its run is treated as abandoned.
	 *
	 * @var int
	 */
	private int $stale_run_threshold = 300;

	/**
	 * Return the identifiers recorded as run, in the order they ran.
	 *
	 * An identifier is the filename without `.php`, such as
	 * `20260115120000-create-books-table`.
	 *
	 * @param string $layer The layer's name, the plugin's own by default.
	 * @return string[]
	 */
	public function get_ran_migrations( string $layer = Layers::BASE ): array {
		return $this->get_migrations_options()->get( $this->get_ran_key( $layer ), array() );
	}

	/**
	 * Return the name of every layer, in the order their migrations run.
	 *
	 * The plugin's own layer comes first. A layer with no migrations folder is
	 * listed too.
	 *
	 * @return string[]
	 */
	public function get_migration_layers(): array {
		return \array_keys( $this->get_plugin()->get_layers()->get_paths() );
	}

	/**
	 * Return every migration identifier in one layer's migrations folder, in filename order.
	 *
	 * The list includes migrations that have already run. It requires no migration
	 * file, so listing cannot run one.
	 *
	 * @param string $layer The layer's name, the plugin's own by default.
	 * @return string[]
	 * @throws DiscoveryException When a layer lists a path inside the migrations folder.
	 */
	public function get_discovered_migrations( string $layer = Layers::BASE ): array {
		// A key PHP read as a number, from a file named with digits only, is a string again.
		return \array_map( 'strval', \array_keys( $this->get_migration_files( $layer ) ) );
	}

	/**
	 * Return every discovered migration that has not run on this site.
	 *
	 * The result is what the next {@see run_pending()} would run, in run order.
	 * It is empty when the database is level with the code. The method compares
	 * filenames against the recorded list and requires no migration file.
	 *
	 * An [`UpdateHandler`](../update-handler.md) compares plugin versions,
	 * which says whether the code changed and not whether the schema is behind.
	 * This method says whether the schema is behind. The two differ when a
	 * migration is added without a version bump.
	 *
	 * @param string $layer The layer's name, the plugin's own by default.
	 * @return string[] Pending identifiers, in run order.
	 * @throws DiscoveryException When a layer lists a path inside the migrations folder.
	 */
	public function get_pending_migrations( string $layer = Layers::BASE ): array {
		return \array_values(
			\array_diff( $this->get_discovered_migrations( $layer ), $this->get_ran_migrations( $layer ) )
		);
	}

	/**
	 * Return every identifier recorded as run for which no file exists.
	 *
	 * An orphan's file was renamed or deleted, and this method cannot tell
	 * which:
	 *
	 * - A rename is dangerous, because the migration is about to run a second time
	 *   under its new name.
	 * - A deletion is usually deliberate.
	 *
	 * The identifiers come in the order they ran.
	 *
	 * @param string $layer The layer's name, the plugin's own by default.
	 * @return string[]
	 * @throws DiscoveryException When a layer lists a path inside the migrations folder.
	 */
	public function get_orphaned_migrations( string $layer = Layers::BASE ): array {
		return \array_values(
			\array_diff( $this->get_ran_migrations( $layer ), $this->get_discovered_migrations( $layer ) )
		);
	}

	/**
	 * Return the baseline on disk, if the plugin has one.
	 *
	 * Unlike {@see get_discovered_migrations()}, this requires every migration
	 * file. A baseline is found by its class, not its name.
	 *
	 * The method reads no database, so it works in a build with no MySQL.
	 *
	 * @param string $layer The layer's name, the plugin's own by default.
	 * @return string|null The baseline's identifier, or null when there is none.
	 * @throws DiscoveryException When a file returns the wrong value.
	 * @throws ManyBaselinesException When the layer has more than one baseline.
	 */
	public function get_baseline( string $layer = Layers::BASE ): ?string {
		return $this->find_baseline( $this->get_loaded_migrations( $layer ) );
	}

	/**
	 * Return every migration the baseline does not stand in for.
	 *
	 * A fresh install runs these one by one after the baseline: everything on
	 * disk that {@see Baseline::subsumes()} does not name.
	 *
	 * - An empty return means the squash is current.
	 * - A long return means a new squash is worthwhile.
	 * - With no baseline, the method returns every migration.
	 *
	 * It reads no database, so a build can check it.
	 *
	 * @param string $layer The layer's name, the plugin's own by default.
	 * @return string[] Identifiers the baseline does not cover, in run order.
	 * @throws DiscoveryException When a file returns the wrong value.
	 * @throws ManyBaselinesException When the layer has more than one baseline.
	 */
	public function get_migrations_after_baseline( string $layer = Layers::BASE ): array {
		$loaded   = $this->get_loaded_migrations( $layer );
		$baseline = $this->find_baseline( $loaded );

		if ( null === $baseline ) {
			return \array_keys( $loaded );
		}

		return \array_values(
			\array_diff( \array_keys( $loaded ), $loaded[ $baseline ]->subsumes(), array( $baseline ) )
		);
	}

	/**
	 * Return the pending migrations that look like a rename of one that has
	 * run.
	 *
	 * A pending migration is a probable rename when an orphan has the same
	 * timestamp prefix and a different rest. {@see get_orphaned_migrations()}
	 * lists the orphans. A rename usually keeps the prefix and edits the
	 * description.
	 *
	 * The match is a heuristic, because two migrations authored in the same
	 * second would match. So {@see run_pending()} refuses and does not repair,
	 * and `$force` goes ahead anyway. An identifier with no leading digits has
	 * no timestamp and never matches.
	 *
	 * @param string $layer The layer's name, the plugin's own by default.
	 * @return array<string, string> Each pending identifier, mapped to the orphan it probably renames.
	 * @throws DiscoveryException When a layer lists a path inside the migrations folder.
	 */
	public function get_probable_renames( string $layer = Layers::BASE ): array {
		$discovered = $this->get_discovered_migrations( $layer );
		$ran        = $this->get_ran_migrations( $layer );
		$orphans    = \array_diff( $ran, $discovered );

		if ( array() === $orphans ) {
			return array();
		}

		$renames = array();

		foreach ( $discovered as $identifier ) {
			if ( \in_array( $identifier, $ran, true ) ) {
				continue;
			}

			$timestamp = $this->get_timestamp( $identifier );

			if ( '' === $timestamp ) {
				continue;
			}

			foreach ( $orphans as $orphan ) {
				if ( $timestamp === $this->get_timestamp( $orphan ) ) {
					$renames[ $identifier ] = $orphan;
					break;
				}
			}
		}

		return $renames;
	}

	/**
	 * Run every pending migration of every layer, in filename order, once each.
	 *
	 * Nothing calls this method automatically. Call it from an
	 * `ActivationHandler::activate()`, a reviewed admin action, a deploy
	 * script, `wp {slug} migrations run`, or a hook of your own.
	 *
	 * > [!IMPORTANT]
	 * > **A failing migration stops the batch, and its exception propagates.**
	 * > Later migrations likely build on the failed one, so continuing would
	 * > compound the damage silently.
	 *
	 * Special cases:
	 *
	 * - Each layer runs its own batch, the plugin's own layer first. A layer's
	 *   baseline is judged by that layer's record alone.
	 * - An add-on whose migration throws, or that has a probable rename, is left
	 *   out with an admin notice. In plugin debug mode it throws. The next call to
	 *   `run_pending()` tries it again, and `maybe_resume_interrupted_run()` does not.
	 * - A probable rename ({@see get_probable_renames()}) in any layer stops the batch before
	 *   anything runs. Running a renamed migration a second time is the damage
	 *   itself. Pass `$force` to go ahead: the rename then runs as a new migration,
	 *   and the old identifier stays recorded.
	 * - A {@see Baseline} changes the run only on a site where nothing has ever run.
	 *   The baseline runs first, and every migration it {@see Baseline::subsumes()}
	 *   names is recorded without being executed. On a site with a history, the
	 *   baseline is recorded without being executed, and everything else runs one by
	 *   one.
	 * - Two runs never overlap. A call made while another request is running
	 *   migrations runs nothing and returns false.
	 * - A run whose request was killed holds its place after its last migration
	 *   finished. It holds it for five minutes, or what
	 *   {@see set_stale_run_threshold()} set. The next call after that takes over.
	 *
	 * @param bool $force Run even when a pending migration looks like a rename of one that already ran.
	 * @return bool False when another run was in progress, so nothing ran here.
	 * @throws DiscoveryException When a file returns the wrong value.
	 * @throws RenamedMigrationException When a pending migration looks like a rename and $force is false.
	 * @throws \RuntimeException When one migration ran past the threshold and another run took over.
	 */
	public function run_pending( bool $force = false ): bool {
		return $this->get_plugin()->with_lock(
			'migrations',
			function ( Lock $lock ) use ( $force ): void {
				$this->run_pending_holding( $lock, $force );
			},
			$this->get_stale_run_threshold()
		);
	}

	/**
	 * Run `run_pending()` again if a previous run never reached its end.
	 *
	 * `run_pending()` records a `running_since` timestamp before it starts and
	 * clears it when every pending migration has run. A migration that throws
	 * leaves it set, so a later call resumes the run. PHP killed mid-run, by
	 * `max_execution_time` or an out-of-memory kill, leaves it set too, because
	 * no `try`/`finally` catches those.
	 *
	 * The module never calls this method, as it never calls `run_pending()`.
	 * For automatic recovery, call it from a periodic hook of your own, such as
	 * `admin_init` or a cron schedule. Without that, an interrupted run stays
	 * incomplete until your own trigger calls `run_pending()` again.
	 *
	 * A `running_since` younger than {@see set_stale_run_threshold()} (five
	 * minutes by default) is left alone:
	 *
	 * - A failing migration is retried every few minutes, not on every request.
	 * - A run still going on another request is never resumed beside it.
	 *
	 * @return void
	 * @throws DiscoveryException When a file returns the wrong value.
	 */
	public function maybe_resume_interrupted_run(): void {
		$running_since = $this->get_migrations_options()->get( self::RUNNING_SINCE_KEY );

		if ( null === $running_since ) {
			return;
		}

		if ( \time() - $running_since < $this->get_stale_run_threshold() ) {
			return;
		}

		$this->run_pending();
	}

	/**
	 * Set the seconds one migration may take before its run is treated as abandoned.
	 *
	 * Call it from the module's configurator in `bootstrap.php`. Raise it above
	 * your longest migration: one still running when another run takes over
	 * runs twice at once.
	 *
	 * ```
	 * Migrations::class => static fn ( Migrations $m ) => $m->set_stale_run_threshold( 20 * MINUTE_IN_SECONDS ),
	 * ```
	 *
	 * @param int $seconds Seconds; five minutes unless you change it. Never below one.
	 * @return void
	 */
	public function set_stale_run_threshold( int $seconds ): void {
		$this->stale_run_threshold = \max( 1, $seconds );
	}

	/**
	 * Register the `wp {slug} migrations run` and `list` commands, under WP-CLI
	 * only.
	 *
	 * The module never decides when migrations run, and the commands are
	 * invoked by hand, so registering them is safe unconditionally.
	 *
	 * Registration goes through CLI's `static` entry point, which needs no CLI
	 * instance. A plugin that uses migrations without file-based commands never
	 * builds the CLI module.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		if ( $this->get_plugin()->is_wp_cli() ) {
			CLI::register_command_for( $this->get_plugin(), 'migrations run', new RunMigrationsCommand() );
			CLI::register_command_for( $this->get_plugin(), 'migrations list', new ListMigrationsCommand() );
		}
	}

	/**
	 * Return the seconds one migration may take before its run is treated as
	 * abandoned.
	 *
	 * The run's lock is renewed after each migration, so this bounds a single
	 * migration and not the batch. Past it, another `run_pending()` call takes
	 * over, and `maybe_resume_interrupted_run()` resumes a run that left its
	 * `running_since` behind.
	 *
	 * @return int Seconds; five minutes unless {@see set_stale_run_threshold()} changed it.
	 */
	protected function get_stale_run_threshold(): int {
		return $this->stale_run_threshold;
	}

	/**
	 * Run every pending migration, holding the migrations lock.
	 *
	 * @param Lock $lock  The lock this run holds.
	 * @param bool $force Run even when a pending migration looks like a rename.
	 * @return void
	 * @throws DiscoveryException When a file returns the wrong value.
	 * @throws RenamedMigrationException When a pending migration looks like a rename and $force is false.
	 * @throws \RuntimeException When the lock was taken over during a migration.
	 */
	private function run_pending_holding( Lock $lock, bool $force ): void {
		$options = $this->get_migrations_options();

		// What the run before this one recorded, not what this request read
		// before it had the lock.
		$options->reload();

		$layers = $this->get_migration_layers();

		if ( ! $force ) {
			$layers = $this->refuse_probable_renames( $layers );
		}

		// Save at once, not at shutdown. A run that never reaches the end of this
		// method, killed by max_execution_time or an OOM kill, then leaves a
		// durable trace for maybe_resume_interrupted_run(). A hard kill would skip
		// a shutdown callback.
		$options->set( self::RUNNING_SINCE_KEY, \time() );
		$options->save();

		foreach ( $layers as $layer ) {
			try {
				$this->run_layer( $lock, $layer, $options );
			} catch ( \Throwable $exception ) {
				// An add-on's failure leaves its own migrations for the next run, and the plugin's run completes.
				if ( Layers::BASE === $layer || ! $lock->renew() || ! $this->get_plugin()->get_layers()->give_way_layer( $layer, 'Its migrations: ' . $exception->getMessage() ) ) {
					throw $exception;
				}
			}
		}

		// Clear it only on normal completion. An exception above leaves it set, so
		// the next run_pending() or maybe_resume_interrupted_run() call retries a
		// failing migration, and it fails again visibly.
		$options->set( self::RUNNING_SINCE_KEY, null );
		$options->save();
	}

	/**
	 * Run one layer's pending migrations, holding the migrations lock.
	 *
	 * @param Lock    $lock    The lock this run holds.
	 * @param string  $layer   The layer's name.
	 * @param Options $options The group the record is written to.
	 * @return void
	 * @throws DiscoveryException When a file returns the wrong value.
	 * @throws \RuntimeException When the lock was taken over during a migration.
	 */
	private function run_layer( Lock $lock, string $layer, Options $options ): void {
		$files       = $this->get_migration_files( $layer );
		$identifiers = \array_map( 'strval', \array_keys( $files ) );
		$key         = $this->get_ran_key( $layer );
		$ran         = $options->get( $key, array() );

		/*
		 * Load every pending file before any of them runs. A baseline has to be
		 * found before the migrations it subsumes run. Loading is `require`, not
		 * `require_once`, so reading a file to see what it is and again to run it
		 * would be fatal for a migration that declares a named class.
		 */
		$pending = array();

		foreach ( $identifiers as $identifier ) {
			if ( \in_array( $identifier, $ran, true ) ) {
				continue;
			}

			$pending[ $identifier ] = $this->load_migration( $files[ $identifier ] );
		}

		$ran = $this->apply_baseline( $pending, $identifiers, $ran, $options, $key );

		$baseline = $this->find_baseline( $pending );

		if ( null !== $baseline && ! $lock->renew() ) {
			throw new \RuntimeException(
				\esc_html(
					\sprintf(
						'Baseline %s ran longer than %d seconds, and another run has taken over. Raise it with set_stale_run_threshold() in a bootstrap.php configurator.',
						$this->get_label( $layer, $baseline ),
						$this->get_stale_run_threshold()
					)
				)
			);
		}

		foreach ( $pending as $identifier => $instance ) {
			$identifier = (string) $identifier;

			if ( \in_array( $identifier, $ran, true ) ) {
				continue;
			}

			$instance->up();

			$ran[] = $identifier;
			$options->set( $key, $ran );
			$options->save();

			if ( ! $lock->renew() ) {
				throw new \RuntimeException(
					\esc_html(
						\sprintf(
							'Migration %s ran longer than %d seconds, and another run has taken over. Raise it with set_stale_run_threshold() in a bootstrap.php configurator.',
							$this->get_label( $layer, $identifier ),
							$this->get_stale_run_threshold()
						)
					)
				);
			}
		}
	}

	/**
	 * Throw if any pending migration looks like a rename of one that has run.
	 *
	 * The exception lists every match in every layer. Renaming three files back is
	 * then one pass.
	 *
	 * An add-on's match leaves its layer out of this run instead, outside plugin
	 * debug mode.
	 *
	 * @param string[] $layers The layers to run.
	 * @return string[] The layers left to run.
	 * @throws RenamedMigrationException When a pending migration looks like a rename.
	 */
	private function refuse_probable_renames( array $layers ): array {
		$lines = array();

		foreach ( $layers as $index => $layer ) {
			$found = array();

			foreach ( $this->get_probable_renames( $layer ) as $pending => $orphan ) {
				$found[] = \sprintf(
					'%s looks like a rename of %s, which has already run. Running it would execute it a second time.',
					$this->get_label( $layer, (string) $pending ),
					$orphan
				);
			}

			if ( array() !== $found && Layers::BASE !== $layer && $this->get_plugin()->get_layers()->give_way_layer( $layer, 'Its migrations: ' . \implode( ' ', $found ) ) ) {
				unset( $layers[ $index ] );
				continue;
			}

			$lines = \array_merge( $lines, $found );
		}

		if ( array() === $lines ) {
			return \array_values( $layers );
		}

		$lines[] = '';
		$lines[] = 'Rename the file back, or force the run to execute it as a new migration'
			. ' (--force on the command, run_pending( true ) in PHP).';

		throw new RenamedMigrationException( \esc_html( \implode( "\n", $lines ) ) );
	}

	/**
	 * Return the leading timestamp of an identifier: its digits up to the first
	 * `-`.
	 *
	 * The result is empty when the identifier does not start with digits. A
	 * plugin that names migrations another way then never reaches the rename
	 * heuristic.
	 *
	 * @param string $identifier A migration identifier.
	 * @return string
	 */
	private function get_timestamp( string $identifier ): string {
		\preg_match( '/^\d+/', $identifier, $matches );

		return $matches[0] ?? '';
	}

	/**
	 * Apply the pending baseline, and return what is now recorded as run.
	 *
	 * The method does nothing when no baseline is pending: the plugin never
	 * squashed, or the site already recorded one.
	 *
	 * The site's history decides what happens:
	 *
	 * - Nothing recorded for the layer means a fresh install of it. The baseline creates the schema
	 *   directly, and the migrations it subsumes are work that was never needed.
	 * - Anything recorded means the site got here step by step. The baseline's schema
	 *   is already present, and the migrations it would subsume have run or are
	 *   genuinely pending.
	 *
	 * @param array<string, Migration> $pending     Pending instances, keyed by identifier, in run order.
	 * @param string[]                 $identifiers Every discovered identifier, in run order.
	 * @param string[]                 $ran         Identifiers already recorded as run.
	 * @param Options                  $options     The group the record is written to.
	 * @param string                   $key         The layer's key in that group.
	 * @return string[] The recorded identifiers, with whatever this added.
	 * @throws ManyBaselinesException When more than one baseline is pending.
	 */
	private function apply_baseline( array $pending, array $identifiers, array $ran, Options $options, string $key ): array {
		$baseline = $this->find_baseline( $pending );

		if ( null === $baseline ) {
			return $ran;
		}

		$subsumed = array();

		if ( array() === $ran ) {
			$pending[ $baseline ]->up();

			/*
			 * Record exactly what the baseline names and what is still on disk.
			 * Nothing checks that those migrations would have produced the same
			 * schema. The generated baseline is dumped from a database they made,
			 * which is the check.
			 */
			$subsumed = \array_values(
				\array_diff( \array_intersect( $identifiers, $pending[ $baseline ]->subsumes() ), array( $baseline ) )
			);
		}

		$ran = \array_merge( $ran, $subsumed, array( $baseline ) );

		$options->set( $key, $ran );
		$options->save();

		return $ran;
	}

	/**
	 * The pending baseline, if there is one.
	 *
	 * @param array<string, Migration> $pending Pending instances, keyed by identifier.
	 * @return string|null The baseline's identifier.
	 * @throws ManyBaselinesException When more than one is pending.
	 */
	private function find_baseline( array $pending ): ?string {
		$found = array();

		foreach ( $pending as $identifier => $instance ) {
			if ( $instance instanceof Baseline ) {
				$found[] = (string) $identifier;
			}
		}

		if ( 1 < \count( $found ) ) {
			throw ManyBaselinesException::for_identifiers( \array_map( 'esc_html', $found ) );
		}

		return $found[0] ?? null;
	}

	/**
	 * Return every discovered migration, loaded and wired, keyed by identifier.
	 *
	 * Unlike {@see get_discovered_migrations()}, this requires every file. It
	 * serves questions about what a file is, not what it is called. It reads no
	 * database.
	 *
	 * @param string $layer The layer's name.
	 * @return array<string, Migration> Wired instances, in run order.
	 * @throws DiscoveryException When a file returns the wrong value.
	 */
	private function get_loaded_migrations( string $layer ): array {
		$instances = array();

		foreach ( $this->get_migration_files( $layer ) as $identifier => $file ) {
			$instances[ $identifier ] = $this->load_migration( $file );
		}

		return $instances;
	}

	/**
	 * Returns one layer's migration files, keyed by identifier in run order.
	 *
	 * The identifier is the filename without `.php`. The timestamp it starts
	 * with is what the sort orders by, and so the run order. No other layer's
	 * files are read, and no `paths` entry reaches them.
	 *
	 * @param string $layer The layer's name.
	 * @return array<string, string> Absolute paths, by identifier.
	 * @throws DiscoveryException When a layer lists a path inside the migrations folder.
	 */
	private function get_migration_files( string $layer ): array {
		$this->refuse_migration_entries();

		$root = $this->get_plugin()->get_layers()->get_paths( self::MIGRATIONS_ROOT )[ $layer ] ?? null;

		if ( null === $root || ! \is_dir( $root ) ) {
			return array();
		}

		$files = array();

		foreach ( $this->walk_folder( $root, array( 'php' ), 1 ) as $file ) {
			$files[ \basename( $file, '.php' ) ] = $root . '/' . $file;
		}

		return $files;
	}

	/**
	 * Throw for a layer that lists a path inside the migrations folder.
	 *
	 * A migration that ran stays run, so no layer may replace or remove one.
	 * An add-on outside plugin debug mode is let through, as its entry changes
	 * nothing.
	 *
	 * @return void
	 * @throws DiscoveryException When a layer lists such a path.
	 */
	private function refuse_migration_entries(): void {
		$debug = $this->get_plugin()->is_plugin_debug();

		foreach ( $this->get_plugin()->get_layers()->get_applied() as $name => $layer ) {
			if ( ! $debug && ! $layer->is_inside() ) {
				continue;
			}

			$lists = array(
				'override' => $layer->get_overridden_paths(),
				'remove'   => $layer->get_removed_paths(),
			);

			foreach ( $lists as $intent => $entries ) {
				foreach ( $entries as $entry ) {
					if ( \str_starts_with( $entry . '/', self::MIGRATIONS_ROOT . '/' ) ) {
						throw DiscoveryException::layer_path_refused(
							\esc_html( (string) $name ),
							\esc_html( $intent ),
							\esc_html( $entry ),
							'each layer keeps its own migrations. Add a migration to this layer instead.'
						);
					}
				}
			}
		}
	}

	/**
	 * Require and wire one migration file, without running it.
	 *
	 * The caller runs it, so `run_pending()` can read what a file is before
	 * deciding whether it runs.
	 *
	 * @param string $file Absolute path to the migration file.
	 * @return Migration The wired instance.
	 * @throws DiscoveryException When the file does not return a Migration instance.
	 */
	private function load_migration( string $file ): Migration {
		/** @var Migration $instance */
		$instance = require $file;

		if ( ! $instance instanceof Migration ) {
			throw new DiscoveryException(
				\sprintf(
					'The file "%s" must return an instance of %s. Got: %s',
					\esc_html( $file ),
					Migration::class,
					\esc_html( \is_object( $instance ) ? $instance::class : \gettype( $instance ) )
				)
			);
		}

		$this->get_plugin()->wire( $instance );

		// The caller records the identifier. run_pending() saves $ran right after
		// up() returns, so a migration recorded as run has always completed.

		return $instance;
	}

	/**
	 * Return the key one layer's record of what ran is stored under.
	 *
	 * The plugin's own layer keeps the key it had before layers existed.
	 *
	 * @param string $layer The layer's name.
	 * @return string
	 */
	private function get_ran_key( string $layer ): string {
		return Layers::BASE === $layer ? self::RAN_KEY : self::RAN_KEY . ':' . $layer;
	}

	/**
	 * Name a migration in a message, with its layer unless it is the plugin's own.
	 *
	 * @param string $layer      The layer's name.
	 * @param string $identifier The migration's identifier.
	 * @return string
	 */
	private function get_label( string $layer, string $identifier ): string {
		return Layers::BASE === $layer ? $identifier : $layer . ': ' . $identifier;
	}

	/**
	 * Return the Options group that records which migrations have run.
	 *
	 * The group is separate from the plugin's default Options instance, so your
	 * own settings cannot collide with this module's keys. Like any Options
	 * group, it is not autoloaded.
	 *
	 * A frequent hook that calls `maybe_resume_interrupted_run()`, such as
	 * `admin_init`, can save that query by autoloading the group:
	 *
	 * ```
	 * $plugin->get( Options::class )->add_autoloaded_groups( array( Migrations::OPTIONS_GROUP_NAME ) );
	 * ```
	 *
	 * @return Options
	 */
	private function get_migrations_options(): Options {
		return $this->with( Options::class )->group( self::OPTIONS_GROUP_NAME );
	}
}
