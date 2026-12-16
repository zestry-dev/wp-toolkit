<?php

/**
 * Devtool command: `wp zt update`.
 *
 * Brings a plugin's copied source up to the toolkit currently installed --
 * the kernel `init` wrote, plus every module `add` has copied
 * since -- reporting, before it writes anything, which files it would replace
 * and which of those the consumer has edited.
 */

declare( strict_types=1 );

use Zestry\WPToolkit\Kernel\Helpers\Str;
use Zestry\WPToolkit\DevTools\ConsumerPlugin;
use Zestry\WPToolkit\DevTools\Copier;
use Zestry\WPToolkit\DevTools\Diff;
use Zestry\WPToolkit\DevTools\Manifest;
use Zestry\WPToolkit\DevTools\UpgradeNotes;
use Zestry\WPToolkit\DevTools\ZestryConfig;
use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Modules\Path;

return new class() extends Command {

	/**
	 * A copied file the installed toolkit no longer writes, left as it was copied.
	 *
	 * @var string
	 */
	private const RETIRED = 'retired';

	/**
	 * A copied file the installed toolkit no longer writes, that you have edited.
	 *
	 * @var string
	 */
	private const RETIRED_EDITED = 'retired-edited';

	/**
	 * Re-copy the toolkit source this plugin already has.
	 *
	 * Copying is one-way: a later release of the toolkit does not reach a
	 * plugin that has already run `wp zt init`. This is how you go and get
	 * one. It looks at everything under your `Core/` directory -- the kernel,
	 * and each module you have added -- and replaces it with what
	 * the currently installed `zestry-dev/wp-toolkit` would write.
	 *
	 * Nothing outside `Core/` is touched. Your own modules live
	 * beside it, and this command cannot see them.
	 *
	 * ## WHAT IT REPORTS
	 *
	 * Every file is one of five things, and the distinction is the point:
	 *
	 * - **unchanged** -- matches what was copied, and upstream has not moved.
	 *   Nothing to do.
	 * - **upstream** -- upstream changed it and you have not. This is the
	 *   update; taking it loses nothing.
	 * - **missing** -- recorded as copied, and no longer on disk. Written back
	 *   along with the upstream changes, without needing `--force`. A file whose
	 *   whole module you deleted is reported as removed instead, and named with
	 *   the command that puts it back: this copies what the plugin has, so it
	 *   never reintroduces a module you took out.
	 * - **edited** -- you changed it and upstream has not. Replacing it would
	 *   discard your work for no gain, so it is **kept as it is**.
	 * - **conflict** -- both. Only these need a decision. A file the toolkit
	 *   writes that is on disk but missing from `zestry.lock.json`, as after a
	 *   merge that took one side of it, is a conflict when it differs from what
	 *   would be written, and unchanged (and recorded) when it matches.
	 *
	 * A file a later release no longer ships -- removed or renamed upstream,
	 * inside a module you still have -- is deleted, and dropped from
	 * `zestry.lock.json`, as long as you have not edited it. One you have edited
	 * is kept and named on every run, until you delete it or `--force` does.
	 *
	 * Only conflicted files are named individually: they are the ones where a
	 * fix from upstream is waiting behind something of yours. Upstream and
	 * missing files are counted, and so are edited ones, which have nothing to
	 * take -- they are named only with `--force`, the run that would discard
	 * them.
	 *
	 * Telling the two apart needs `zestry.lock.json`, written by `init` and every
	 * `add` since. A plugin that never committed it has none: the command says
	 * so, and every file that differs counts as `upstream` -- **so your edits
	 * are replaced, not kept**. Run `--dry-run` first, and commit or set aside
	 * what you changed.
	 *
	 * A module you have copied that needs another one you have not is named too,
	 * one line each, with the `wp zt add` that fixes it: update never adds a
	 * module, so it only tells you.
	 *
	 * A conflicted file is kept with its entry in `zestry.lock.json` as it was:
	 * the hash and toolkit version from when it was copied. So it is named again
	 * on every run, until `--force` replaces it with the upstream version. A file
	 * the toolkit has not changed since it was copied is never reported, however
	 * many releases ago that was, and whether or not you edited it.
	 *
	 * ## WHAT YOU CHANGE YOURSELF
	 *
	 * Some releases need a change no copy can make: a renamed command, a file the
	 * toolkit generated once and now writes differently, a behaviour your own
	 * code relied on. When your copied files are older than such a release, the
	 * report lists each change on one line, with a link to the Upgrading page for
	 * the details. A dry run shows them too, so you can read them before
	 * anything is written.
	 *
	 * They stop showing once the update has run. A conflicted file you keep still
	 * dates from the old release, so they show again on each run until you take it.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Report and stop. Writes nothing, and exits zero whatever it finds.
	 *
	 * [--force]
	 * : Replace edited and conflicted files too, discarding those changes, and
	 * delete an edited file the toolkit no longer ships. Without this they are
	 * kept. With it, edited files are named too, since this is the run that
	 * would discard them.
	 *
	 * [--diff]
	 * : Show what replacing each named file would change, as a unified diff: an
	 * upstream file's changes, and for a conflict, what `--force` would do to
	 * your version. With `--force`, edited files too.
	 *
	 * [--yes]
	 * : Answer the confirmation prompt affirmatively, for an unattended run.
	 *
	 * ## EXAMPLES
	 *
	 *     # See what a later release would change, before changing anything.
	 *     $ wp zt update --dry-run
	 *     Behind wp-toolkit 1.4.0: 3 files from 1.2.0, 1 from 1.3.0.
	 *     3 files to update, 1 you have edited, 1 conflicted.
	 *       conflict  lib/Core/Kernel/Abstracts/Module.php
	 *     Changes to make yourself (https://zestry-dev.github.io/wp-toolkit/v1.4/upgrading):
	 *       1.3.0  Every cookie is now encrypted, so one set before reads as absent until it is set again.
	 *     Success: Dry run; nothing written.
	 *
	 *     # The same, with what each of those files would become.
	 *     $ wp zt update --dry-run --diff
	 *     ...
	 *     --- lib/Core/Kernel/Abstracts/Module.php (yours)
	 *     +++ lib/Core/Kernel/Abstracts/Module.php (wp-toolkit 1.4.0)
	 *     @@ -40,7 +40,7 @@
	 *     ...
	 *
	 *     # A module deleted from the plugin. This copies what you have, so it
	 *     # says so rather than offering to put back what you took out.
	 *     $ wp zt update
	 *     Everything matches the installed toolkit.
	 *     2 files removed with the "ajax" module. `wp zt add ajax` puts it back.
	 *     Success: Already up to date.
	 *
	 *     # A file a later release no longer ships. Left as it was copied, it goes.
	 *     $ wp zt update
	 *     1 file to update, 1 no longer in the toolkit.
	 *       delete    lib/Core/Modules/Ajax/Retired.php
	 *     Replace 1 file and delete 1 the toolkit no longer ships? [y/N] y
	 *     Success: Updated 1 file, deleted 1.
	 *
	 *     # Take it. Your edited files are kept.
	 *     $ wp zt update
	 *     3 files to update, 1 you have edited, 1 conflicted.
	 *       conflict  lib/Core/Kernel/Abstracts/Module.php
	 *     Replace 3 files? [y/N] y
	 *     Success: Updated 3 files. 2 kept as they are.
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		$plugin_root = $this->with( ConsumerPlugin::class )->get_plugin_root();

		try {
			$config = $this->with( ZestryConfig::class )->read( $plugin_root );
		} catch ( \RuntimeException $exception ) {
			$this->error( $exception->getMessage() );
			return;
		}

		$sources = $this->get_installed_sources( $plugin_root, $config );

		if ( array() === $sources ) {
			$this->error( 'Nothing to update: no copied source found under ' . trim( $config['root'], '/\\' ) . '/' . Copier::COPIED_SEGMENT . '/.' );
			return;
		}

		// Read once up front, so a lock that cannot be trusted stops the run
		// before anything is compared, written or deleted.
		try {
			$this->with( Manifest::class )->read( $plugin_root );
		} catch ( \RuntimeException $exception ) {
			$this->error( $exception->getMessage() );
			return;
		}

		if ( ! $this->with( Manifest::class )->exists( $plugin_root ) ) {
			$this->warning( 'No zestry.lock.json, so an edited file cannot be told from an upstream change. Every difference is reported as "upstream".' );
		}

		$contents = $this->render_current( $plugin_root, $config, $sources );
		$rendered = array_map(
			static function ( string $content ): string {
				return hash( 'sha256', $content );
			},
			$contents
		);
		$statuses = $this->with( Manifest::class )->compare( $plugin_root, $rendered );
		$grouped  = $this->group_by_status( $statuses );

		/*
		 * A recorded file whose whole module is gone is not missing, it is
		 * removed: an update copies what the plugin already has, so nothing here
		 * can put a deleted module back, and reporting it as pending promises a
		 * write that never happens.
		 */
		$removed                      = $this->get_removed_modules( $plugin_root, $config, $grouped[ Manifest::MISSING ] ?? array() );
		$gone                         = array_merge( array(), ...array_values( $removed ) );
		$grouped[ Manifest::MISSING ] = array_values( array_diff( $grouped[ Manifest::MISSING ] ?? array(), $gone ) );
		$grouped                      = $this->group_retired( $plugin_root, $sources, $rendered, $grouped );

		$this->report_behind( $plugin_root, $grouped );
		$this->report_counts( $grouped );
		$this->report_files( $grouped, $this->is_flag( $assoc_args, 'force' ) );
		$this->report_removed( $removed );
		$this->report_missing_dependencies( $plugin_root, $config );
		$this->report_notes( $plugin_root, $config );

		if ( $this->is_flag( $assoc_args, 'diff' ) ) {
			$this->report_diffs( $plugin_root, $grouped, $contents, $this->is_flag( $assoc_args, 'force' ) );
		}

		if ( $this->is_flag( $assoc_args, 'dry-run' ) ) {
			$this->success( 'Dry run; nothing written.' );
			return;
		}

		$this->apply( $plugin_root, $config, $sources, $grouped, $gone, $assoc_args, $rendered );
	}

	/**
	 * Copy every installed source over, and re-record what was written.
	 *
	 * @param array<string, string> $config     The project's zestry.json.
	 * @param array<string, string> $sources    Source path => destination path, as get_installed_sources() returns.
	 * @param array<string, string[]> $grouped  Status => plugin-relative paths.
	 * @param string[]              $gone       Recorded files whose module was deleted, to drop from the lock.
	 * @param array<string, mixed>  $assoc_args The command's flags.
	 * @param string                $plugin_root Absolute path to the plugin root.
	 * @param array<string, string> $rendered   Plugin-relative path => sha256 of what a copy writes now.
	 * @return void
	 */
	private function apply( string $plugin_root, array $config, array $sources, array $grouped, array $gone, array $assoc_args, array $rendered ): void {
		$force = $this->is_flag( $assoc_args, 'force' );

		// The files carrying local work, which --force is the decision to
		// discard. Kept separate from $keep: emptying that to force them would
		// also empty what gets replaced, which is the opposite of forcing.
		$risky  = array_merge( $grouped[ Manifest::EDITED ] ?? array(), $grouped[ Manifest::CONFLICT ] ?? array() );
		$keep   = $force ? array() : $risky;
		$change = array_merge( $grouped[ Manifest::UPSTREAM ] ?? array(), $grouped[ Manifest::MISSING ] ?? array() );

		if ( $force ) {
			$change = array_merge( $change, $risky );
		}

		// Files whose copy the installed toolkit still writes byte for byte, so
		// their entry is as current as anything copied today -- an edited one
		// included, since its entry describes the copy, not the edit.
		$current = array_merge( $grouped[ Manifest::UNCHANGED ] ?? array(), $force ? array() : $grouped[ Manifest::EDITED ] ?? array() );

		// Files the toolkit no longer writes. One left as it was copied is the
		// toolkit's to take back; an edited one is yours, unless --force.
		$delete = array_merge( $grouped[ self::RETIRED ] ?? array(), $force ? $grouped[ self::RETIRED_EDITED ] ?? array() : array() );

		/*
		 * The lock records what was copied here, and the files of a deleted
		 * module no longer are -- left in, they are reported again on every run
		 * for as long as the plugin exists. Dropped with the other writes, so a
		 * cancelled run leaves the lock as it was.
		 */
		if ( array() === $change && array() === $delete ) {
			$this->with( Manifest::class )->forget( $plugin_root, $gone );
			$this->with( Manifest::class )->stamp( $plugin_root, $current, $rendered );
			$this->success( 'Already up to date.' );
			return;
		}

		if ( array() === $change ) {
			if ( ! $this->confirm( sprintf( 'Delete %d file%s the toolkit no longer ships?', count( $delete ), 1 === count( $delete ) ? '' : 's' ), false ) ) {
				$this->log( 'Cancelled.' );
				return;
			}

			$this->with( Manifest::class )->forget( $plugin_root, $gone );
			$this->delete_retired( $plugin_root, $delete );
			$this->with( Manifest::class )->stamp( $plugin_root, $current, $rendered );
			$this->success( sprintf( 'Deleted %d file%s.', count( $delete ), 1 === count( $delete ) ? '' : 's' ) );
			return;
		}

		/*
		 * One count answers the prompt and the result, because it is one piece of
		 * work: every file left in $change belongs to a module that is installed,
		 * so the copy below writes it. What that copy *returns* is every file in
		 * every tree it walked -- the right input for the manifest a few lines
		 * down, and never a count of what changed.
		 */
		$question = sprintf( 'Replace %d file%s', count( $change ), 1 === count( $change ) ? '' : 's' )
			. ( array() === $delete ? '?' : sprintf( ' and delete %d the toolkit no longer ships?', count( $delete ) ) );

		if ( ! $this->confirm( $question, false ) ) {
			$this->log( 'Cancelled.' );
			return;
		}

		/*
		 * Copy whole trees, then restore the files being kept. Copying only the
		 * changed files would mean re-deriving each one's source path from its
		 * destination, which is the mapping `Copier` already owns -- and getting
		 * it subtly wrong is how a file ends up written from the wrong module.
		 */
		$kept = $this->read_kept( $plugin_root, $keep );

		if ( null === $kept ) {
			return;
		}

		$backup = $this->back_up_kept( $kept );

		// Nothing is copied over an edit that exists only in memory: a fatal
		// error partway through would take it with the process.
		if ( array() !== $kept && null === $backup ) {
			$this->error( sprintf( 'Could not write a backup of the %d file%s you edited to %s, so nothing was updated.', count( $kept ), 1 === count( $kept ) ? '' : 's', get_temp_dir() ) );
			return;
		}

		$written = array();
		$failure = null;

		/*
		 * The kept files go back however the copy ends: a copy that throws
		 * halfway has already run over some of them. A fatal error skips even
		 * this, which is what the backup is for.
		 */
		try {
			foreach ( $sources as $source => $destination ) {
				$written += is_dir( $source )
					? $this->with( Copier::class )->copy_directory( $source, $destination, Copier::get_target_namespace( $config['namespace'] ), $config['text_domain'] )
					: $this->with( Copier::class )->copy_file( $source, $destination, Copier::get_target_namespace( $config['namespace'] ), $config['text_domain'] );
			}
		} catch ( \Throwable $exception ) {
			$failure = $exception;
		}

		$unrestored = $this->restore_kept( $plugin_root, $kept );

		if ( array() !== $unrestored ) {
			$this->error(
				sprintf(
					'%sCould not put back %s, which you had edited. Each one\'s contents are in %s, keyed by its path.',
					null === $failure ? '' : 'The update stopped partway (' . $failure->getMessage() . '). ',
					implode( ', ', $unrestored ),
					$backup
				)
			);
			return;
		}

		if ( null !== $backup ) {
			wp_delete_file( $backup );
		}

		if ( null !== $failure ) {
			$this->error(
				sprintf(
					'The update stopped partway: %s The files you edited are as they were, the rest of %s may be half updated, and nothing was recorded. Fix the cause and run it again.',
					rtrim( $failure->getMessage(), '.' ) . '.',
					Copier::COPIED_SEGMENT . '/'
				)
			);
			return;
		}

		// A kept file keeps the entry it had: the hash and release it was copied
		// as are what the next run compares it against. Recording what is on disk
		// instead made the edit read as the copy, so the next run saw only an
		// upstream change and replaced the file without asking.
		$this->with( Manifest::class )->forget( $plugin_root, $gone );
		$this->with( Manifest::class )->record( $plugin_root, $this->without_kept( $plugin_root, $written, $kept ) );
		$this->with( Manifest::class )->stamp( $plugin_root, $current, $rendered );
		$this->delete_retired( $plugin_root, $delete );

		$this->success(
			sprintf(
				'Updated %d file%s%s.%s',
				count( $change ),
				1 === count( $change ) ? '' : 's',
				array() === $delete ? '' : sprintf( ', deleted %d', count( $delete ) ),
				array() === $keep ? '' : sprintf( ' %d kept as %s.', count( $keep ), 1 === count( $keep ) ? 'it is' : 'they are' )
			)
		);
	}

	/**
	 * The recorded files whose module is no longer installed, by module name.
	 *
	 * An update copies what the plugin already has, so a module deleted from
	 * disk is left alone rather than reintroduced. Its recorded files therefore
	 * cannot be written back, however missing they look.
	 *
	 * @param string                $plugin_root Absolute path to the plugin root.
	 * @param array<string, string> $config      The project's zestry.json.
	 * @param string[]              $missing     Plugin-relative paths recorded but not on disk.
	 * @return array<string, string[]> Module name => the paths it accounts for.
	 */
	private function get_removed_modules( string $plugin_root, array $config, array $missing ): array {
		if ( array() === $missing ) {
			return array();
		}

		$target_root = Copier::get_target_root( trim( $config['root'], '/\\' ) );
		$registry    = Copier::normalize_registry( require $this->with( Path::class )->get_plugin_path( 'src/DevTools/registry.php' ) );
		$removed     = array();

		foreach ( $registry as $name => $entry ) {
			$source   = Copier::get_relative_source( $entry['source'] );
			$relative = $target_root . '/' . $source;

			if ( file_exists( rtrim( $plugin_root, '/\\' ) . '/' . $relative ) ) {
				continue;
			}

			// A directory module accounts for everything beneath it; a
			// single-file module accounts for itself.
			$paths = array_values(
				array_filter(
					$missing,
					static function ( string $path ) use ( $relative ) {
						return $path === $relative || str_starts_with( $path, $relative . '/' );
					}
				)
			);

			if ( array() !== $paths ) {
				$removed[ $name ] = $paths;
			}
		}

		return $removed;
	}

	/**
	 * Say what was removed, and the one command that puts it back.
	 *
	 * @param array<string, string[]> $removed Module name => the paths it accounts for.
	 * @return void
	 */
	private function report_removed( array $removed ): void {
		foreach ( $removed as $name => $paths ) {
			$this->log(
				sprintf(
					'%d file%s removed with the "%s" module. `wp zt add %s` puts it back.',
					count( $paths ),
					1 === count( $paths ) ? '' : 's',
					$name,
					$name
				)
			);
		}
	}

	/**
	 * Which of this package's directories this plugin has copied in.
	 *
	 * The kernel is always there, since `init` wrote it. Everything else is a
	 * registry entry whose destination exists -- so what gets updated is exactly
	 * what was added, and a module the consumer never wanted is never introduced
	 * by an update.
	 *
	 * @param string                $plugin_root Absolute path to the plugin root.
	 * @param array<string, string> $config      The project's zestry.json.
	 * @return array<string, string> Source path => destination path.
	 */
	private function get_installed_sources( string $plugin_root, array $config ): array {
		$target_root = Copier::get_target_root( Str::join_path( $plugin_root, trim( $config['root'], '/\\' ) ) );
		$sources     = array();

		if ( is_dir( $target_root . '/Kernel' ) ) {
			$sources[ $this->with( Path::class )->get_plugin_path( 'src/Kernel' ) ] = $target_root . '/Kernel';
		}

		$registry = Copier::normalize_registry( require $this->with( Path::class )->get_plugin_path( 'src/DevTools/registry.php' ) );

		foreach ( $registry as $entry ) {
			$relative    = Copier::get_relative_source( $entry['source'] );
			$destination = $target_root . '/' . $relative;

			if ( file_exists( $destination ) ) {
				$sources[ $this->with( Path::class )->get_plugin_path( 'src/' . $relative ) ] = $destination;
			}
		}

		return $sources;
	}

	/**
	 * Name each module a copied one depends on that is not copied in.
	 *
	 * `add` brings a module's dependencies with it, but one deleted later, or a
	 * dependency a later release added, is not here: update copies only what
	 * the plugin has.
	 *
	 * @param string                $plugin_root Absolute path to the plugin root.
	 * @param array<string, string> $config      The project's zestry.json.
	 * @return void
	 */
	private function report_missing_dependencies( string $plugin_root, array $config ): void {
		$registry  = Copier::normalize_registry( require $this->with( Path::class )->get_plugin_path( 'src/DevTools/registry.php' ) );
		$installed = $this->get_installed_modules( $plugin_root, $config );
		$missing   = array();

		foreach ( $installed as $name ) {
			foreach ( $registry[ $name ]['depends'] ?? array() as $dependency ) {
				if ( ! in_array( $dependency, $installed, true ) ) {
					$missing[ $dependency ][] = $name;
				}
			}
		}

		foreach ( $missing as $dependency => $users ) {
			$this->log(
				sprintf(
					'"%s" needs the "%s" module, which is not copied in. `wp zt add %s` adds it.',
					implode( '", "', $users ),
					$dependency,
					$dependency
				)
			);
		}
	}

	/**
	 * The modules this plugin has copied in, by `wp zt add` name.
	 *
	 * @param string                $plugin_root Absolute path to the plugin root.
	 * @param array<string, string> $config      The project's zestry.json.
	 * @return string[]
	 */
	private function get_installed_modules( string $plugin_root, array $config ): array {
		$target_root = Copier::get_target_root( Str::join_path( $plugin_root, trim( $config['root'], '/\\' ) ) );
		$registry    = Copier::normalize_registry( require $this->with( Path::class )->get_plugin_path( 'src/DevTools/registry.php' ) );
		$names       = array();

		foreach ( $registry as $name => $entry ) {
			if ( file_exists( $target_root . '/' . Copier::get_relative_source( $entry['source'] ) ) ) {
				$names[] = (string) $name;
			}
		}

		return $names;
	}

	/**
	 * What the installed toolkit would write, keyed as the manifest is.
	 *
	 * @param string                $plugin_root Absolute path to the plugin root.
	 * @param array<string, string> $config      The project's zestry.json.
	 * @param array<string, string> $sources     Source path => destination path.
	 * @return array<string, string> Plugin-relative path => contents.
	 */
	private function render_current( string $plugin_root, array $config, array $sources ): array {
		$namespace = Copier::get_target_namespace( $config['namespace'] );
		$rendered  = array();

		foreach ( $sources as $source => $destination ) {
			$rendered += $this->with( Copier::class )->render_contents( $source, $destination, $namespace, $config['text_domain'] );
		}

		$relative = array();
		$root     = rtrim( wp_normalize_path( $plugin_root ), '/' ) . '/';

		foreach ( $rendered as $absolute => $contents ) {
			$absolute = wp_normalize_path( $absolute );
			$key      = str_starts_with( $absolute, $root ) ? substr( $absolute, strlen( $root ) ) : $absolute;

			$relative[ $key ] = $contents;
		}

		return $relative;
	}

	/**
	 * Invert the per-file statuses into lists per status.
	 *
	 * @param array<string, string> $statuses Plugin-relative path => status.
	 * @return array<string, string[]> Status => plugin-relative paths.
	 */
	private function group_by_status( array $statuses ): array {
		$grouped = array();

		foreach ( $statuses as $relative => $status ) {
			$grouped[ $status ][] = $relative;
		}

		return $grouped;
	}

	/**
	 * Report the files the toolkit has changed since they were copied, by the
	 * release each was copied from.
	 *
	 * Only those. A file the installed toolkit still writes exactly as it was
	 * copied is not behind, however old its `from` -- nothing upstream has
	 * happened to it -- so it is left out rather than shown as an old release.
	 *
	 * @param string                  $plugin_root Absolute path to the plugin root.
	 * @param array<string, string[]> $grouped     Status => plugin-relative paths.
	 * @return void
	 */
	private function report_behind( string $plugin_root, array $grouped ): void {
		$files  = $this->with( Manifest::class )->read( $plugin_root )['files'];
		$counts = array();

		foreach ( array_merge( $grouped[ Manifest::UPSTREAM ] ?? array(), $grouped[ Manifest::CONFLICT ] ?? array() ) as $relative ) {
			// A file new upstream was never copied, so it has no release to be behind from.
			if ( ! isset( $files[ $relative ] ) ) {
				continue;
			}

			$from            = $files[ $relative ]['from'] ?? 'an unrecorded version';
			$counts[ $from ] = ( $counts[ $from ] ?? 0 ) + 1;
		}

		if ( array() === $counts ) {
			return;
		}

		// Oldest first: unrecorded, then releases, then a branch such as
		// `dev-main`, which version_compare() would put before every release.
		$rank = static function ( string $from ): int {
			if ( 'an unrecorded version' === $from ) {
				return 0;
			}

			return 1 === preg_match( '/^v?\d/', $from ) ? 1 : 2;
		};

		uksort(
			$counts,
			static function ( string $a, string $b ) use ( $rank ): int {
				return $rank( $a ) === $rank( $b ) ? version_compare( $a, $b ) : $rank( $a ) <=> $rank( $b );
			}
		);

		$parts = array();

		foreach ( $counts as $from => $count ) {
			$parts[] = array() === $parts
				? sprintf( '%d file%s from %s', $count, 1 === $count ? '' : 's', $from )
				: sprintf( '%d from %s', $count, $from );
		}

		$this->log(
			sprintf(
				'Behind wp-toolkit %s: %s.',
				$this->with( Manifest::class )->get_toolkit_version() ?? 'as installed',
				implode( ', ', $parts )
			)
		);
	}

	/**
	 * List the changes the plugin has to make itself, if its copy is old enough.
	 *
	 * @param string                $plugin_root Absolute path to the plugin root.
	 * @param array<string, string> $config      The project's zestry.json.
	 * @return void
	 */
	private function report_notes( string $plugin_root, array $config ): void {
		$files     = $this->with( Manifest::class )->read( $plugin_root )['files'];
		$froms     = array() === $files ? array( null ) : array_column( $files, 'from' );
		$installed = $this->with( Manifest::class )->get_toolkit_version();
		$notes     = $this->with( UpgradeNotes::class )->get_applicable( $froms, $installed, $this->get_installed_modules( $plugin_root, $config ) );

		if ( array() === $notes ) {
			return;
		}

		$this->log( sprintf( 'Changes to make yourself (%s):', $this->with( UpgradeNotes::class )->get_page_url( $installed ) ) );

		$width = max( array_map( 'strlen', array_map( 'strval', array_keys( $notes ) ) ) );

		foreach ( $notes as $release => $list ) {
			foreach ( $list as $note ) {
				$this->log( sprintf( '  %-' . $width . 's  %s', $release, $note['summary'] ) );
			}
		}
	}

	/**
	 * Report how many files fall into each status.
	 *
	 * @param array<string, string[]> $grouped Status => plugin-relative paths.
	 * @return void
	 */
	private function report_counts( array $grouped ): void {
		$parts = array();

		foreach ( array(
			Manifest::UPSTREAM   => '%d file%s to update',
			Manifest::MISSING    => '%d missing',
			Manifest::EDITED     => '%d you have edited',
			Manifest::CONFLICT   => '%d conflicted',
			self::RETIRED        => '%d no longer in the toolkit',
			self::RETIRED_EDITED => '%d no longer in the toolkit that you have edited',
		) as $status => $format ) {
			$count = count( $grouped[ $status ] ?? array() );

			if ( 0 === $count ) {
				continue;
			}

			$parts[] = str_contains( $format, '%s' )
				? sprintf( $format, $count, 1 === $count ? '' : 's' )
				: sprintf( $format, $count );
		}

		$this->log( array() === $parts ? 'Everything matches the installed toolkit.' : ucfirst( implode( ', ', $parts ) ) . '.' );
	}

	/**
	 * Name the files that need a decision.
	 *
	 * Conflicted ones: an upstream change is waiting behind an edit of yours.
	 * An edited file has no upstream change to take, so it is only counted --
	 * unless `--force` is about to discard it, when it is named too.
	 *
	 * @param array<string, string[]> $grouped Status => plugin-relative paths.
	 * @param bool                    $force   Whether edited files are about to be replaced.
	 * @return void
	 */
	private function report_files( array $grouped, bool $force ): void {
		foreach ( $force ? array( Manifest::CONFLICT, Manifest::EDITED ) : array( Manifest::CONFLICT ) as $status ) {
			foreach ( $grouped[ $status ] ?? array() as $relative ) {
				$this->log( sprintf( '  %-9s %s', $status, $relative ) );
			}
		}

		foreach ( $grouped[ self::RETIRED ] ?? array() as $relative ) {
			$this->log( sprintf( '  %-9s %s', 'delete', $relative ) );
		}

		foreach ( $grouped[ self::RETIRED_EDITED ] ?? array() as $relative ) {
			$this->log( sprintf( '  %-9s %s', $force ? 'delete' : 'keep', $relative . ( $force ? '' : ' (edited; delete it by hand, or pass --force)' ) ) );
		}
	}

	/**
	 * Print what the update would do to each file it names, as a unified diff.
	 *
	 * From the file on disk to what the installed toolkit writes, which is
	 * exactly what replacing it does. For an upstream file that is the upstream
	 * change alone, since the file on disk is still the copy. For a conflict it
	 * is what `--force` would do: your edit going, the upstream change arriving,
	 * in one diff. An edited file has nothing to take and is shown only under
	 * `--force`, which would discard it.
	 *
	 * @param string                  $plugin_root Absolute path to the plugin root.
	 * @param array<string, string[]> $grouped     Status => plugin-relative paths.
	 * @param array<string, string>   $contents    Plugin-relative path => what the toolkit writes now.
	 * @param bool                    $force       Whether edited files are about to be replaced.
	 * @return void
	 */
	private function report_diffs( string $plugin_root, array $grouped, array $contents, bool $force ): void {
		$root     = rtrim( $plugin_root, '/\\' ) . '/';
		$version  = $this->with( Manifest::class )->get_toolkit_version() ?? 'installed';
		$statuses = $force
			? array( Manifest::UPSTREAM, Manifest::CONFLICT, Manifest::EDITED )
			: array( Manifest::UPSTREAM, Manifest::CONFLICT );

		foreach ( $statuses as $status ) {
			foreach ( $grouped[ $status ] ?? array() as $relative ) {
				if ( ! isset( $contents[ $relative ] ) ) {
					continue;
				}

				$on_disk = is_file( $root . $relative ) ? (string) file_get_contents( $root . $relative ) : '';
				$lines   = $this->with( Diff::class )->get_unified(
					$on_disk,
					$contents[ $relative ],
					$relative . ( is_file( $root . $relative ) ? ' (yours)' : ' (new file)' ),
					$relative . ' (wp-toolkit ' . $version . ')'
				);

				if ( array() === $lines ) {
					continue;
				}

				\WP_CLI::log( '' );

				foreach ( $lines as $line ) {
					\WP_CLI::log( $this->colorize_diff_line( $this->plain( $line ) ) );
				}
			}
		}
	}

	/**
	 * Colour a diff line the way `git diff` does, when the terminal takes colour.
	 *
	 * The line is cleaned of control characters before it gets here, so the only
	 * escape codes in the output are the ones added now. WP-CLI drops them when
	 * the output is not a terminal.
	 *
	 * @param string $line One line of a unified diff.
	 * @return string
	 */
	private function colorize_diff_line( string $line ): string {
		if ( ! method_exists( \WP_CLI::class, 'colorize' ) ) {
			return $line;
		}

		$color = match ( true ) {
			str_starts_with( $line, '---' ), str_starts_with( $line, '+++' ) => '%W',
			str_starts_with( $line, '@@' ) => '%c',
			str_starts_with( $line, '+' ) => '%g',
			str_starts_with( $line, '-' ) => '%r',
			default => null,
		};

		return null === $color ? $line : \WP_CLI::colorize( $color ) . $line . \WP_CLI::colorize( '%n' );
	}

	/**
	 * Read the files an update is keeping, before it overwrites them.
	 *
	 * @param string   $plugin_root Absolute path to the plugin root.
	 * @param string[] $keep        Plugin-relative paths to preserve.
	 * @return array<string, string>|null Plugin-relative path => its current contents, or null when one could not be read (already reported).
	 */
	private function read_kept( string $plugin_root, array $keep ): ?array {
		$root = rtrim( $plugin_root, '/\\' ) . '/';
		$kept = array();

		foreach ( $keep as $relative ) {
			if ( ! is_file( $root . $relative ) ) {
				continue;
			}

			$contents = file_get_contents( $root . $relative );

			// Read as empty, it would be put back empty after the copy.
			if ( false === $contents ) {
				$this->error( sprintf( 'Could not read %s, which you edited, so nothing was updated.', $relative ) );
				return null;
			}

			$kept[ $relative ] = $contents;
		}

		return $kept;
	}

	/**
	 * Move the recorded files the installed toolkit no longer writes into
	 * groups of their own.
	 *
	 * A file the lock recorded, inside a tree this plugin still has, that no
	 * render produces: removed or renamed upstream. Judged on the disk alone it
	 * read as unchanged, and stayed -- shipping a class nothing loads any more.
	 *
	 * @param string                  $plugin_root Absolute path to the plugin root.
	 * @param array<string, string>   $sources     Source path => destination path.
	 * @param array<string, string>   $rendered    Plugin-relative path => hash of what the toolkit writes now.
	 * @param array<string, string[]> $grouped     Status => plugin-relative paths.
	 * @return array<string, string[]>
	 */
	private function group_retired( string $plugin_root, array $sources, array $rendered, array $grouped ): array {
		$root  = rtrim( wp_normalize_path( $plugin_root ), '/' ) . '/';
		$trees = array();

		foreach ( $sources as $source => $destination ) {
			$relative = substr( wp_normalize_path( $destination ), strlen( $root ) );
			$trees[]  = is_dir( $source ) ? rtrim( $relative, '/' ) . '/' : $relative;
		}

		foreach ( array(
			Manifest::UNCHANGED => self::RETIRED,
			Manifest::MISSING   => self::RETIRED,
			Manifest::EDITED    => self::RETIRED_EDITED,
		) as $status => $retired ) {
			foreach ( $grouped[ $status ] ?? array() as $index => $relative ) {
				if ( array_key_exists( $relative, $rendered ) || ! $this->is_in_trees( $relative, $trees ) ) {
					continue;
				}

				unset( $grouped[ $status ][ $index ] );

				// A missing one is already gone, and only its lock entry goes.
				$grouped[ $retired ][] = $relative;
			}

			$grouped[ $status ] = array_values( $grouped[ $status ] ?? array() );
		}

		return $grouped;
	}

	/**
	 * Whether a plugin-relative path lies in one of the copied trees.
	 *
	 * @param string   $relative A plugin-relative path.
	 * @param string[] $trees    Plugin-relative directories, with a trailing slash, or files.
	 * @return bool
	 */
	private function is_in_trees( string $relative, array $trees ): bool {
		foreach ( $trees as $tree ) {
			if ( $relative === $tree || ( str_ends_with( $tree, '/' ) && str_starts_with( $relative, $tree ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Delete the files the toolkit no longer ships, and drop them from the lock.
	 *
	 * @param string   $plugin_root Absolute path to the plugin root.
	 * @param string[] $relatives   Plugin-relative paths.
	 * @return void
	 */
	private function delete_retired( string $plugin_root, array $relatives ): void {
		$root = rtrim( $plugin_root, '/\\' ) . '/';

		foreach ( $relatives as $relative ) {
			if ( is_file( $root . $relative ) ) {
				wp_delete_file( $root . $relative );
			}
		}

		$this->with( Manifest::class )->forget( $plugin_root, $relatives );
	}

	/**
	 * Put the kept files back after the copy has run over them.
	 *
	 * @param string                $plugin_root Absolute path to the plugin root.
	 * @param array<string, string> $kept        Plugin-relative path => contents.
	 * @return string[] The plugin-relative paths that could not be written back.
	 */
	private function restore_kept( string $plugin_root, array $kept ): array {
		$root   = rtrim( $plugin_root, '/\\' ) . '/';
		$failed = array();

		foreach ( $kept as $relative => $contents ) {
			if ( false === file_put_contents( $root . $relative, $contents ) ) {
				$failed[] = $relative;
			}
		}

		return $failed;
	}

	/**
	 * Write the kept files' contents somewhere the copy cannot reach.
	 *
	 * Held in memory alone, they would be lost to a fatal error between the
	 * copy and the restore, and the copy has run over them by then.
	 *
	 * @param array<string, string> $kept Plugin-relative path => contents.
	 * @return string|null The backup's path, or null when there is nothing to back up or it could not be written.
	 */
	private function back_up_kept( array $kept ): ?string {
		if ( array() === $kept ) {
			return null;
		}

		$path = trailingslashit( get_temp_dir() ) . 'zestry-update-kept-' . gmdate( 'YmdHis' ) . '-' . wp_generate_password( 6, false ) . '.json';

		return false === file_put_contents( $path, (string) wp_json_encode( $kept, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) ? null : $path;
	}

	/**
	 * What the copy wrote, less the files that were put back afterwards.
	 *
	 * @param string                $plugin_root Absolute path to the plugin root.
	 * @param array<string, string> $written     Absolute path => sha256, as the Copier returns it.
	 * @param array<string, string> $kept        Plugin-relative path => contents.
	 * @return array<string, string>
	 */
	private function without_kept( string $plugin_root, array $written, array $kept ): array {
		$root = rtrim( wp_normalize_path( $plugin_root ), '/' ) . '/';

		return array_filter(
			$written,
			static function ( string $absolute ) use ( $root, $kept ): bool {
				return ! array_key_exists( substr( wp_normalize_path( $absolute ), strlen( $root ) ), $kept );
			},
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Whether a boolean flag was passed.
	 *
	 * @param array<string, mixed> $assoc_args The command's flags.
	 * @param string               $name       The flag's name, without `--`.
	 * @return bool
	 */
	private function is_flag( array $assoc_args, string $name ): bool {
		return isset( $assoc_args[ $name ] ) && false !== $assoc_args[ $name ];
	}
};
