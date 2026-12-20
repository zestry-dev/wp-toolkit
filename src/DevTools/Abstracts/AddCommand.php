<?php

/**
 * DevTools API: AddCommand base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Abstracts;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Helpers\Str;
use Zestry\WPToolkit\DevTools\Formatter;
use Zestry\WPToolkit\DevTools\JsonFile;
use Zestry\WPToolkit\DevTools\StubRenderer;
use Zestry\WPToolkit\DevTools\Tooling;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\DevTools\ConsumerPlugin;
use Zestry\WPToolkit\DevTools\DeclarationResult;
use Zestry\WPToolkit\DevTools\Manifest;
use Zestry\WPToolkit\DevTools\GitIgnore;
use Zestry\WPToolkit\DevTools\BootstrapFile;
use Zestry\WPToolkit\Kernel\Layers;
use Zestry\WPToolkit\DevTools\Copier;
use Zestry\WPToolkit\DevTools\ZestryConfig;
use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Modules\Migrations\Migrations;
use Zestry\WPToolkit\Modules\Path;
use Zestry\WPToolkit\DevTools\RuntimePlugin;

/**
 * AddCommand class.
 *
 * The flow behind `wp zt add <module>...` (`resources/commands/add.php`).
 *
 * The command does these steps:
 *
 * - Read the project's zestry.json for its namespace, text domain and destination root.
 * - Resolve the transitive dependencies of the requested modules against the registry.
 * - Copy the modules.
 *
 * The `text_domain` of zestry.json may be null. `Copier` then leaves text-domain strings
 * untouched and does not require one.
 *
 * The command skips a module whose destination already exists, so your edits
 * are never replaced silently. `--force` keeps such a module in the batch after
 * one confirmation.
 *
 * The confirmation names every module and every edited file the batch would
 * replace. Declining copies nothing.
 */
abstract class AddCommand extends Command {

	/**
	 * The migration `queue` ships, without its `.php` extension.
	 *
	 * The name is fixed and not generated at copy time. A second `add` then
	 * recognizes the file it already wrote and does not write another.
	 *
	 * The name is the same in every plugin. The module can point at it by name
	 * when the table is missing.
	 *
	 * The timestamp is the Unix epoch, for two reasons:
	 *
	 * - It sorts before anything a plugin can author, because `wp zt make migration` stamps
	 * `gmdate( 'YmdHis' )`. Your own migration may dispatch a job without
	 * knowing this one exists.
	 * - It reads as a sentinel and not as a chosen date. Shipped migrations sit in 1970 and yours
	 *   sit in real time, so the two cannot be mistaken for each other.
	 */
	public const QUEUE_TABLE_MIGRATION = '19700101000000-create-queue-table';

	/**
	 * The layer that declares the modules, from `--layer`, or null for the plugin itself.
	 *
	 * @var string|null
	 */
	private ?string $layer = null;

	/**
	 * Every module the batch resolved, dependencies included.
	 *
	 * @var string[]
	 */
	private array $resolved = array();

	/**
	 * Resolve and copy the requested modules and their dependencies.
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		if ( array() === $args ) {
			$this->error( 'Specify at least one module. Run `wp zt add --help` for the list.' );
			return;
		}

		$plugin_root = $this->with( ConsumerPlugin::class )->get_plugin_root();

		try {
			$config = $this->with( ZestryConfig::class )->read( $plugin_root );
		} catch ( \RuntimeException $exception ) {
			$this->error( $exception->getMessage() );
			return;
		}

		$this->layer = null;

		if ( isset( $assoc_args['layer'] ) && Layers::BASE !== $assoc_args['layer'] ) {
			$problem = $this->with( ConsumerPlugin::class )->get_layer_problem( (string) $assoc_args['layer'], $plugin_root );

			if ( null !== $problem ) {
				$this->error( $problem );
				return;
			}

			$this->layer = (string) $assoc_args['layer'];
		}

		$registry = require $this->with( Path::class )->get_plugin_path( 'src/DevTools/registry.php' );
		$registry = Copier::normalize_registry( $registry );

		try {
			$resolved = $this->with( Copier::class )->resolve_dependencies( $args, $registry );
		} catch ( \InvalidArgumentException $exception ) {
			$this->error(
				\sprintf(
					'%s Known modules: %s',
					$exception->getMessage(),
					\implode( ', ', \array_keys( $registry ) )
				)
			);
			return;
		}

		if ( ! $this->assert_wordpress_requirement_is_met( $resolved, $registry, $args ) ) {
			return;
		}

		$this->resolved = $resolved;

		$extra = \array_diff( $resolved, $args );
		if ( array() !== $extra ) {
			$this->log( 'Also adding required dependencies: ' . \implode( ', ', $extra ) );
		}

		/*
		 * Both ends carry the `Core/` segment and nothing more specific. Each copied file
		 * declares its own `Zestry\WPToolkit\Modules\...` namespace, and Copier's rewrite keeps
		 * the part after the `Zestry\WPToolkit` prefix. Appending `\Modules` here would duplicate it.
		 */
		$project_root = Copier::get_target_root( Str::join_path( $plugin_root, \trim( $config['root'], '/\\' ) ) );
		$namespace    = Copier::get_target_namespace( $config['namespace'] );

		$destinations = array();
		foreach ( $resolved as $name ) {
			$destinations[ $name ] = $project_root . '/' . Copier::get_relative_source( $registry[ $name ]['source'] );
		}

		$force    = isset( $assoc_args['force'] ) && false !== $assoc_args['force'];
		$existing = \array_keys( \array_filter( $destinations, 'file_exists' ) );
		$to_copy  = $resolved;

		if ( array() !== $existing && ! $force ) {
			foreach ( $existing as $name ) {
				$this->log( 'Skipped ' . $name . ' (already present)' );
			}

			$this->log( '`wp zt update` brings what is already present up to date, and `--force` replaces it.' );
			$to_copy = \array_values( \array_diff( $to_copy, $existing ) );
		}

		// This release's module beside the kernel and modules of an older release.
		// The module is written against a contract the rest of the copy does not have.
		try {
			$is_current = $this->with( Manifest::class )->is_current( $plugin_root );
		} catch ( \RuntimeException $exception ) {
			$this->error( $exception->getMessage() );
			return;
		}

		if ( array() !== $to_copy && ! $is_current ) {
			$this->error(
				\sprintf(
					'The copied source is from an older wp-toolkit than the one installed (%s), so %s would be copied beside it from a newer one. Run `wp zt update` first, then add it.',
					\esc_html( (string) $this->with( Manifest::class )->get_toolkit_version() ),
					\esc_html( \implode( ', ', $to_copy ) )
				)
			);
			return;
		}

		if ( $force && ! $this->confirm_replacement( $existing, $destinations, $to_copy, $plugin_root ) ) {
			$this->log( 'Cancelled.' );
			return;
		}

		$written = array();

		foreach ( $to_copy as $name ) {
			$source      = $this->with( Path::class )->get_plugin_path( 'src/' . Copier::get_relative_source( $registry[ $name ]['source'] ) );
			$destination = $destinations[ $name ];

			$written += \is_dir( $source )
				? $this->with( Copier::class )->copy_directory( $source, $destination, $namespace, $config['text_domain'] )
				: $this->with( Copier::class )->copy_file( $source, $destination, $namespace, $config['text_domain'] );

			$this->log( ( \in_array( $name, $existing, true ) ? 'Replaced ' : 'Added ' ) . $name );
		}

		// Merge into what previous runs recorded. This copies one module at a time,
		// and the lock describes the whole copied tree.
		$this->with( Manifest::class )->record( $plugin_root, $written );

		$this->after_copy( $to_copy, $plugin_root, $force );

		$this->success( 'Done.' );
	}

	/**
	 * Set up anything a copied module needs beyond its own source files.
	 *
	 * The method runs once, after every module is copied, with the names that
	 * were copied. A module skipped as already present is not in the list, so
	 * its setup does not run again.
	 *
	 * `blocks` and `assets` use it to write the npm scripts, TypeScript config
	 * and build configuration they need. `queue` uses it to write the migration
	 * for its table.
	 *
	 * `--force` reaches one of those files: `webpack.config.js`. It decides the
	 * shape of the manifest that the Assets module reads. A release that
	 * changes the shape needs the file rewritten.
	 *
	 * `--force` reaches nothing else. The block toolchain's files are shared
	 * with `init`'s own, and a migration may already have run.
	 *
	 * @param string[] $copied      The module names that were copied.
	 * @param string   $plugin_root Absolute path to the consuming plugin's root.
	 * @param bool     $force       Whether `--force` was given.
	 * @return void
	 */
	protected function after_copy( array $copied, string $plugin_root, bool $force = false ): void {
		// A layer declares every module it asked for that the plugin does not declare already.
		$declared = null === $this->layer ? $copied : $this->get_undeclared( $plugin_root );

		$this->declare_in_bootstrap( $declared, $plugin_root );

		/*
		 * The method formats the declarations and not the copied files. The lock records
		 * every copied file's hash as the file is written, and `wp zt update` compares against
		 * it to find your edits. Formatting afterwards would report all of them as edited.
		 */
		$this->with( Formatter::class )->format( $plugin_root, array( \rtrim( $this->get_declaring_root( $plugin_root ), '/\\' ) . '/bootstrap.php' ) );

		if ( \in_array( 'blocks', $copied, true ) ) {
			$this->set_up_block_build( $plugin_root );
		}

		if ( \in_array( 'assets', $copied, true ) ) {
			$this->set_up_asset_build( $plugin_root, $force );
		}

		// The layer that declares the queue creates its table, as its migrations are its own.
		// A layer writes it whenever it declares the queue, copied now or before. When the plugin declares
		// the queue, the plugin's migration owns the table.
		if ( \in_array( 'queue', $declared, true ) ) {
			$this->set_up_queue_table( $plugin_root, $this->get_declaring_root( $plugin_root ) );
		}
	}

	/**
	 * Declare each copied module in the plugin's `bootstrap.php`.
	 *
	 * Copying a module's files is half of adding it. A module binds no hooks until the plugin
	 * builds it, and the declaration here builds it. Declaring the module as it is copied
	 * makes it active at once, with no manual edit.
	 *
	 * The method declares every copied module, whether or not it is {@see Bootable}.
	 * `bootstrap.php` is the whole inventory, and nothing outside it is built.
	 *
	 * @param string[] $copied      The module names that were copied.
	 * @param string   $plugin_root Absolute path to the consuming plugin's root.
	 * @return void
	 */
	protected function declare_in_bootstrap( array $copied, string $plugin_root ): void {
		if ( array() === $copied ) {
			return;
		}

		$config    = $this->with( ZestryConfig::class )->read( $plugin_root );
		$namespace = Copier::get_target_namespace( $config['namespace'] );
		$registry  = require $this->with( Path::class )->get_plugin_path( 'src/DevTools/registry.php' );
		$registry  = Copier::normalize_registry( $registry );

		$classes        = array();
		$declared_names = array();

		foreach ( $copied as $name ) {
			$source = $registry[ $name ]['source'];

			/*
			 * This guards the registry and not the copy. Every entry is a Module,
			 * and a declaration only means something for a Module.
			 */
			if ( ! \is_a( $source, Module::class, true ) ) {
				continue;
			}

			// The same class under your namespace. Only the root namespace differs, so a
			// directory module keeps its `Ajax\Ajax` tail. The method removes the whole root
			// namespace and not only up to the first backslash, because the root has two segments.
			$class_name = $namespace . '\\' . Copier::get_relative_class( $source );

			$source_path      = $this->with( Path::class )->get_plugin_path( 'src/' . Copier::get_relative_source( $source ) );
			$declared_names[] = $name;

			$classes[ $class_name ] = \array_merge(
				array( 'config' => $this->get_bootstrap_config( $source_path ) ),
				$this->get_boot_timing( $source_path, $source, $plugin_root )
			);
		}

		/*
		 * A plugin may have no bootstrap.php. It may declare its modules in the entry file,
		 * or it may have been initialized before this file existed. Neither is an error, so
		 * the command logs and does not warn, and it prints the entries to paste in.
		 */
		$target = $this->get_declaring_root( $plugin_root );
		$file   = null === $this->layer ? 'bootstrap.php' : $this->layer . '/bootstrap.php';

		if ( ! $this->with( BootstrapFile::class )->exists( $target ) ) {
			$this->log(
				null === $this->layer
					? 'No bootstrap.php found. Declare these modules in your entry file:'
					: \sprintf( 'No %s found. Declare these modules in it:', $file )
			);

			foreach ( $classes as $class_name => $entry ) {
				$this->log(
					$this->with( BootstrapFile::class )->get_entry_line( $class_name, $entry['config'], $entry['hook'], $entry['priority'] )
				);
			}

			return;
		}

		$result = $this->with( BootstrapFile::class )->declare_modules( $target, $classes );

		if ( DeclarationResult::Declared === $result ) {
			$this->log( 'Declared in ' . $file . ': ' . \implode( ', ', $declared_names ) );

			return;
		}

		// Already declared is the ordinary result of re-running the command.
		// It needs no action from you.
		if ( DeclarationResult::AlreadyDeclared === $result ) {
			return;
		}

		// Anything else means the modules are on disk but inert, so the command warns.
		// It prints the paste-ready lines of the no-file branch above, so recovery is one paste.
		$this->warning( 'Could not write to ' . $file . '. Declare these modules by hand:' );

		foreach ( $classes as $class_name => $entry ) {
			$this->log(
				$this->with( BootstrapFile::class )->get_entry_line( $class_name, $entry['config'], $entry['hook'], $entry['priority'] )
			);
		}
	}

	/**
	 * When a module says it has to boot, read from its own docblock.
	 *
	 * `@setup-hook` names the hook and `@setup-hook-priority` the priority. A
	 * module that names neither and is {@see Bootable} gets the plugin's
	 * `{slug}_loaded` action. That action suits almost every module.
	 *
	 * It fires once every module is built, so the module boots after every other
	 * module. A module that sets the tag boots on that hook instead.
	 *
	 * A module that is not {@see Bootable} gets no hook. It has no `on_boot()` to run, so there
	 * is nothing to time, and a bare entry says so.
	 *
	 * The method writes the hook key into `bootstrap.php` and does not default it at runtime.
	 * The kernel refuses a `Bootable` module whose entry says nothing about timing, so the
	 * written hook key completes the entry.
	 *
	 * @param string $source_path Absolute path to the module's own source.
	 * @param string $class_name  The module class, for whether it is Bootable.
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return array{hook: string|null, priority: int}
	 */
	protected function get_boot_timing( string $source_path, string $class_name, string $plugin_root ): array {
		$file = \is_dir( $source_path )
			? $source_path . '/' . \basename( $source_path ) . '.php'
			: $source_path;

		$declared = null;
		$priority = array();

		if ( \is_file( $file ) ) {
			$source = (string) \file_get_contents( $file );

			\preg_match( '/^\s*\*\s*@setup-hook\s+(\S+)/m', $source, $hook );
			\preg_match( '/^\s*\*\s*@setup-hook-priority\s+(\d+)/m', $source, $priority );

			$declared = $hook[1] ?? null;
		}

		if ( null === $declared && \is_a( $class_name, Bootable::class, true ) ) {
			$declared = $this->with( RuntimePlugin::class )->get_loaded_hook( $plugin_root );
		}

		return array(
			'hook'     => $declared,
			'priority' => isset( $priority[1] ) ? (int) $priority[1] : 10,
		);
	}

	/**
	 * Write the JavaScript build wiring a block needs.
	 *
	 * Copying the Blocks module gives a plugin the PHP half of a block. The
	 * other half is a build, and a plugin that never built JavaScript has
	 * nothing to run one with.
	 *
	 * The method writes no `webpack.config.js`, because `wp-scripts` finds
	 * every block by globbing `src/**\/block.json`. {@see set_up_asset_build()}
	 * writes one, because `wp-scripts` has no opinion about shared packages.
	 *
	 * The method only adds. It skips an existing script, dependency or `.gitignore`
	 * entry and reports it as skipped, so a second run changes nothing.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return void
	 */
	protected function set_up_block_build( string $plugin_root ): void {
		$root = \rtrim( $plugin_root, '/\\' );

		$this->merge_package_json( $root . '/package.json' );
		$this->write_if_absent( $root . '/tsconfig.json', $this->get_tsconfig() );
		$this->write_if_absent( $root . '/src/types.d.ts', $this->get_ambient_types() );
		$this->write_if_absent( $root . '/eslint.config.mjs', $this->get_eslint_config() );
		$this->write_prettier_config( $root );
		foreach ( $this->with( GitIgnore::class )->add_entries( $root, array( 'build/', 'vendor/', 'node_modules/' ) ) as $entry ) {
			$this->log( 'Added ' . $entry . ' to .gitignore' );
		}

		$this->log( 'Run `npm install && npm run build` to build your blocks.' );
	}

	/**
	 * Write the migration that creates the queue table.
	 *
	 * The Queue module needs a table. The table comes from a migration in your
	 * own `resources/migrations/` directory. It runs with the rest of your
	 * migrations.
	 *
	 * Nothing creates the table behind your back. A schema change on a request
	 * that only wanted to queue an email is a surprise this toolkit avoids.
	 *
	 * The method only adds, like everything else here. It leaves alone any migration that ends in
	 * `-create-queue-table.php`, whatever its timestamp. A second `wp zt add queue` writes
	 * nothing, and an edited migration keeps its edits.
	 *
	 * @param string      $plugin_root Absolute path to the consuming plugin's root.
	 * @param string|null $owner_root  The folder whose migrations get it: the plugin's, or a layer's.
	 * @return void
	 */
	protected function set_up_queue_table( string $plugin_root, ?string $owner_root = null ): void {
		$root      = \rtrim( $owner_root ?? $plugin_root, '/\\' );
		$directory = $root . '/' . Migrations::MIGRATIONS_ROOT;
		$existing  = \glob( $directory . '/*-create-queue-table.php' );

		// Match by suffix and not by the whole filename. A plugin that renamed the timestamp
		// still has the migration. A second migration would create the table twice or,
		// once the first has run, report a rename and refuse the whole batch.
		if ( \is_array( $existing ) && array() !== $existing ) {
			$this->log( 'Kept your existing queue table migration: ' . \basename( $existing[0] ) );

			return;
		}

		try {
			$config = $this->with( ZestryConfig::class )->read( $plugin_root );
		} catch ( \RuntimeException $exception ) {
			// The module is copied and declared either way. Only the migration is
			// missing, and a message helps more than a failed command.
			$this->warning( 'Could not write the queue table migration: ' . $exception->getMessage() );

			return;
		}

		$file = $directory . '/' . self::QUEUE_TABLE_MIGRATION . '.php';

		$written = $this->write_if_absent(
			$file,
			$this->with( StubRenderer::class )->render(
				$this->with( Path::class )->get_plugin_path( 'src/DevTools/stubs/queue-table.php.stub' ),
				array(
					'copied_namespace' => Copier::get_target_namespace( \rtrim( $config['namespace'], '\\' ) ),
				)
			)
		);

		if ( ! $written ) {
			return;
		}

		$this->with( Formatter::class )->format( $plugin_root, array( $file ) );
		$this->log( 'Run your migrations to create the queue table, then write a job with `wp zt make job <name>`.' );
	}

	/**
	 * Write the build configuration the Assets module reads.
	 *
	 * Assets registers what the build produced, so something has to produce it
	 * in a shape Assets understands. That is a `webpack.config.js` that
	 * compiles each `src/shared/*` package once and writes the manifest naming
	 * them.
	 *
	 * `@wordpress/scripts` has no opinion about either, so Assets is the one
	 * module whose config file is required. Without it,
	 * `wp zt make script --shared` writes a workspace that nothing builds.
	 *
	 * The method only adds, like everything else here. It leaves an existing `webpack.config.js`
	 * as it is, so you can edit the generated file safely. `--force`, once confirmed, replaces
	 * the file, which brings one written by an older release up to date.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param bool   $force       Whether to replace an existing `webpack.config.js`.
	 * @return void
	 */
	protected function set_up_asset_build( string $plugin_root, bool $force = false ): void {
		$root = \rtrim( $plugin_root, '/\\' );

		$config = $root . '/webpack.config.js';
		// The plugin's own build is no layer, so it externalises no other folder's packages.
		$contents = $this->with( Tooling::class )->render_webpack_config( $plugin_root );

		$replaced = $force && \is_file( $config );

		if ( $replaced ) {
			\file_put_contents( $config, $contents );
			$this->log( 'Replaced webpack.config.js' );
		}

		$written = $replaced || $this->write_if_absent( $config, $contents );

		// This does not use merge_package_json(). That method writes the block toolchain,
		// and a plugin sharing a formatter has no use for `@wordpress/blocks`.
		$added = $this->with( Tooling::class )->add_npm_dev_dependencies( $plugin_root, Tooling::WEBPACK_PACKAGES );

		if ( array() !== $added ) {
			$this->log( 'Added to package.json: ' . \implode( ', ', $added ) );
		}

		$scripts = $this->with( Tooling::class )->add_scripts( $plugin_root, 'package.json', Tooling::BUILD_SCRIPTS );

		if ( array() !== $scripts ) {
			$this->log( 'Added npm scripts: ' . \implode( ', ', $scripts ) );
		}

		if ( $this->with( Tooling::class )->add_npm_workspaces( $plugin_root, Tooling::WORKSPACE_PATTERN ) ) {
			$this->log( 'Declared the ' . Tooling::WORKSPACE_PATTERN . ' npm workspace in package.json' );
		}

		foreach ( $this->with( GitIgnore::class )->add_entries( $root, array( 'build/', 'node_modules/' ) ) as $entry ) {
			$this->log( 'Added ' . $entry . ' to .gitignore' );
		}

		if ( $written ) {
			$this->with( Formatter::class )->format( $plugin_root, array( $config ) );
		}

		if ( $written && ! $replaced ) {
			$this->log( 'Write shared code with `wp zt make script <name> --shared`.' );
		}
	}

	/**
	 * Ask once before `--force` replaces anything.
	 *
	 * The method asks one question for the whole batch, not one per module. It
	 * names every module already present.
	 *
	 * The question also names every file you edited since the copy, when
	 * `zestry.lock.json` can tell. A named list of files is a decision you can
	 * make.
	 *
	 * A general warning about local changes is a disclaimer to click through. A
	 * batch where nothing is present yet asks nothing.
	 *
	 * Declining copies nothing, not even the modules that were not there yet, so a batch is
	 * never left half-replaced.
	 *
	 * @param string[]              $existing     Resolved module names whose destination already exists.
	 * @param array<string, string> $destinations Every resolved module's destination path, keyed by name.
	 * @param string[]              $to_copy      The modules about to be copied.
	 * @param string                $plugin_root  Absolute path to the consuming plugin's root.
	 * @return bool False when declined, and the caller should stop.
	 */
	protected function confirm_replacement( array $existing, array $destinations, array $to_copy, string $plugin_root ): bool {
		$replaced = $existing;

		// The one build file `--force` reaches; see after_copy().
		if ( \in_array( 'assets', $to_copy, true ) && \is_file( \rtrim( $plugin_root, '/\\' ) . '/webpack.config.js' ) ) {
			$replaced[] = 'webpack.config.js';
		}

		if ( array() === $replaced ) {
			return true;
		}

		$this->warning( 'This replaces what is already present: ' . \implode( ', ', $replaced ) );

		$edited = $this->get_edited_files( \array_intersect_key( $destinations, \array_flip( $existing ) ) );

		foreach ( $edited as $relative ) {
			$this->log( '  edited  ' . $relative );
		}

		$question = array() === $edited
			? 'Any local changes to these files will be lost. Continue?'
			: \sprintf( 'Your edits to %d file%s will be lost. Continue?', \count( $edited ), 1 === \count( $edited ) ? '' : 's' );

		return $this->confirm( $question, false );
	}

	/**
	 * Which files under the given destinations you have edited.
	 *
	 * A warning by module name says how much is at stake only if you already know what you
	 * changed. This lists the files that a re-copy would destroy. A module copied and never
	 * touched has none.
	 *
	 * The method filters the lock and does not walk the destinations. The lock
	 * lists every copied file with the hash it was written at.
	 *
	 * A file on disk that no longer matches was edited since. A plugin with no
	 * lock gets an empty list, and the warning falls back to module names.
	 *
	 * @param array<string, string> $destinations Module name => absolute destination path.
	 * @return string[] Plugin-relative paths, sorted.
	 */
	protected function get_edited_files( array $destinations ): array {
		$plugin_root = $this->with( ConsumerPlugin::class )->get_plugin_root();
		$recorded    = $this->with( Manifest::class )->read( $plugin_root )['files'];
		$root        = \rtrim( \wp_normalize_path( $plugin_root ), '/' ) . '/';
		$edited      = array();

		foreach ( $recorded as $relative => $entry ) {
			$absolute = $root . $relative;

			if ( ! \is_file( $absolute ) || ! $this->is_under_any( $absolute, $destinations ) ) {
				continue;
			}

			if ( \hash_file( 'sha256', $absolute ) !== $entry['hash'] ) {
				$edited[] = $relative;
			}
		}

		\sort( $edited );

		return $edited;
	}

	/**
	 * Whether a path is one of the given destinations, or inside one.
	 *
	 * @param string   $absolute     An absolute file path.
	 * @param string[] $destinations Absolute destination paths, each a file or a directory.
	 * @return bool
	 */
	protected function is_under_any( string $absolute, array $destinations ): bool {
		foreach ( $destinations as $destination ) {
			$destination = \wp_normalize_path( $destination );

			if ( $absolute === $destination || \str_starts_with( $absolute, \rtrim( $destination, '/' ) . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Refuse anything the plugin does not promise a new enough WordPress for.
	 *
	 * The method compares each module with the plugin's own
	 * `Requires at least:` header and never with the WordPress on the
	 * developer's machine. A laptop on trunk says nothing about the oldest site
	 * the plugin is installed on.
	 *
	 * That site is where a module registering against a missing API does its
	 * damage. WordPress also enforces the header, so raising it stops the
	 * plugin activating where it cannot work.
	 *
	 * An undeclared minimum fails the same way and the message names the line to add. A plugin
	 * that promises nothing is one WordPress activates on any version, which is not "old enough".
	 *
	 * The method checks the whole resolved set, not only the names you typed. A
	 * dependency is written into your tree as surely as the module that asked for it.
	 * The message names the dependency that fails, even when you did not type its name.
	 *
	 * The command refuses and does not only warn. A copied module becomes the
	 * plugin's own source. A module whose API does not exist compiles and then
	 * reports at every boot that it registered nothing.
	 *
	 * The command refuses before it writes. It copies nothing when any module
	 * fails. A partial copy would leave a `depends` half-satisfied, a state
	 * that neither `add` nor `update` can describe.
	 *
	 * @param string[]                                                                                       $resolved The full resolved set, dependencies included.
	 * @param array<string, array{source: string, depends: string[], requires: string|null}> $registry The flattened registry.
	 * @param string[]                                                                                       $args     The names given on the command line.
	 * @return bool False when one was refused, and the caller should stop.
	 */
	protected function assert_wordpress_requirement_is_met( array $resolved, array $registry, array $args ): bool {
		$declared = $this->with( ConsumerPlugin::class )->get_required_wordpress( $this->with( ConsumerPlugin::class )->get_plugin_root() );
		$unmet    = array();
		$highest  = '0';

		foreach ( $resolved as $name ) {
			$required = $registry[ $name ]['requires'] ?? null;

			if ( null === $required ) {
				continue;
			}

			if ( null !== $declared && \version_compare( $declared, $required, '>=' ) ) {
				continue;
			}

			$unmet[] = \sprintf(
				'%s needs WordPress %s%s',
				$name,
				$required,
				\in_array( $name, $args, true ) ? '' : ', and is required by what you asked for'
			);

			if ( \version_compare( $required, $highest, '>' ) ) {
				$highest = $required;
			}
		}

		if ( array() === $unmet ) {
			// No module needed a version, so an absent header blocks nothing today.
			// The command still adds one line, because it is the same missing fact and
			// the moment code is added is the cheapest time to write it down.
			if ( null === $declared ) {
				$this->warning( 'This plugin does not declare a `Requires at least:` header, so WordPress will activate it on any version.' );
			}

			return true;
		}

		$this->error(
			\sprintf(
				'%s Nothing was copied: %s. Set `Requires at least: %s` in the entry file header, or leave these out.',
				null === $declared
					? 'This plugin does not declare which WordPress it needs.'
					: \sprintf( 'This plugin declares `Requires at least: %s`.', $declared ),
				\implode( '; ', $unmet ),
				$highest
			)
		);

		return false;
	}

	/**
	 * The folder whose `bootstrap.php` declares the modules: the plugin's, or a layer's.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string
	 */
	private function get_declaring_root( string $plugin_root ): string {
		return null === $this->layer ? $plugin_root : Str::join_path( $plugin_root, $this->layer );
	}

	/**
	 * Every module of the batch that the plugin's own `bootstrap.php` does not declare.
	 *
	 * A module both declared would be built twice, so a layer leaves the plugin's alone.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string[] Module names.
	 */
	private function get_undeclared( string $plugin_root ): array {
		$config    = $this->with( ZestryConfig::class )->read( $plugin_root );
		$namespace = Copier::get_target_namespace( $config['namespace'] );
		$registry  = Copier::normalize_registry( require $this->with( Path::class )->get_plugin_path( 'src/DevTools/registry.php' ) );

		try {
			$declared = $this->with( BootstrapFile::class )->read_declarations( $plugin_root );
		} catch ( \RuntimeException $exception ) {
			$this->warning( $exception->getMessage() );
			$declared = array();
		}

		return \array_values(
			\array_filter(
				$this->resolved,
				static fn ( string $name ): bool => ! isset( $declared[ $namespace . '\\' . Copier::get_relative_class( $registry[ $name ]['source'] ) ] )
			)
		);
	}

	/**
	 * Merge the block build's scripts and devDependencies into package.json.
	 *
	 * The build commands come from {@see Tooling::BUILD_SCRIPTS}, which `wp zt init` also writes.
	 * A script already defined is never rewritten, so two spellings would let whichever
	 * command ran first decide the flags.
	 *
	 * @param string $file Absolute path to the consuming plugin's package.json.
	 * @return void
	 */
	private function merge_package_json( string $file ): void {
		$scripts = array(
			'format'          => 'wp-scripts format',
			'lint:css'        => 'wp-scripts lint-style',
			'lint:js'         => 'wp-scripts lint-js',
			'lint:pkg-json'   => 'wp-scripts lint-pkg-json',
			'lint:types'      => 'tsc --noEmit',
			'check-engines'   => 'wp-scripts check-engines',
			'check-licenses'  => 'wp-scripts check-licenses',
			'packages-update' => 'wp-scripts packages-update',
			'plugin-zip'      => 'wp-scripts plugin-zip',
		);

		$scripts = \array_merge( Tooling::BUILD_SCRIPTS, $scripts );

		/*
		 * These are devDependencies and not dependencies. wp-scripts externalises every
		 * `@wordpress/*` import to the `wp.*` globals that WordPress enqueues, so none of
		 * these packages ships in the built bundle.
		 */
		$dev_dependencies = array(
			'@wordpress/scripts',
			'@wordpress/block-editor',
			'@wordpress/blocks',
			'@wordpress/components',
			'@wordpress/compose',
			'@wordpress/core-data',
			'@wordpress/data',
			'@wordpress/data-controls',
			'@wordpress/element',
			'@wordpress/hooks',
			'@wordpress/i18n',
			'@wordpress/icons',
			'@wordpress/interactivity',
			'@wordpress/interactivity-router',
			'@wordpress/a11y',
			'@wordpress/api-fetch',
			'@wordpress/dom-ready',
			'@wordpress/keyboard-shortcuts',
			'@wordpress/keycodes',
			'@wordpress/media-utils',
			'@wordpress/notices',
			'@wordpress/plugins',
			'@wordpress/url',
			'@types/wordpress__blocks',
			// Both packages are needed, because a generated block imports from each.
			// `registerBlockType` and `BlockEditProps` come from the first and `useBlockProps`
			// from the second. Without the second, `npm run lint:types` fails with TS7016.
			'@types/wordpress__block-editor',
			'typescript',
		);

		$existed  = \is_file( $file );
		$original = $existed ? (string) \file_get_contents( $file ) : '';

		$package = $existed ? JsonFile::decode( $original ) : array( 'private' => true );

		if ( null === $package ) {
			$this->error( \basename( $file ) . ' exists but is not valid JSON, so nothing was changed. Fix or remove it and run the command again.' );

			return;
		}

		$skipped = array();

		foreach ( $scripts as $name => $command ) {
			if ( isset( $package['scripts'][ $name ] ) ) {
				$skipped[] = $name;
				continue;
			}

			$package['scripts'][ $name ] = $command;
		}

		foreach ( $dev_dependencies as $name ) {
			if ( ! isset( $package['devDependencies'][ $name ] ) ) {
				// "*" and not a pinned range. npm resolves the newest version that works,
				// and the toolkit does not dictate the version of the editor packages.
				$package['devDependencies'][ $name ] = '*';
			}
		}

		if ( isset( $package['devDependencies'] ) ) {
			\ksort( $package['devDependencies'] );
		}

		\file_put_contents(
			$file,
			(string) JsonFile::encode( $package, $original ) . "\n"
		);

		$this->log( ( $existed ? 'Updated ' : 'Created ' ) . \basename( $file ) );

		if ( array() !== $skipped ) {
			$this->log( 'Kept your existing scripts: ' . \implode( ', ', $skipped ) );
		}
	}

	/**
	 * Write a file, unless the plugin already has one.
	 *
	 * @param string $file     Absolute path to write.
	 * @param string $contents What to write.
	 * @return bool True when written, false when one was already there.
	 */
	private function write_if_absent( string $file, string $contents ): bool {
		if ( \is_file( $file ) ) {
			$this->log( 'Kept your existing ' . \basename( $file ) . '.' );
			return false;
		}

		// A plugin adding its first block has no `src/` yet. This call writes the
		// ambient type declarations there.
		if ( ! \is_dir( \dirname( $file ) ) ) {
			\wp_mkdir_p( \dirname( $file ) );
		}

		\file_put_contents( $file, $contents );
		$this->log( 'Created ' . \basename( $file ) );

		return true;
	}

	/**
	 * Build the commented lead-in written above one module's entry.
	 *
	 * The entry is bare, because a declaration is all a module needs. A module
	 * that takes configuration gets its configurator written above the entry,
	 * commented out, listing the setters it accepts.
	 *
	 * Configuration is optional for every module, so an active callback would
	 * be a change nobody asked for. Writing no comment would leave the options
	 * discoverable only in the documentation, away from the file where you set
	 * them.
	 *
	 * @param string $source_path Absolute path to the module's copied source.
	 * @return string The commented configuration, or an empty string when the module takes none.
	 */
	private function get_bootstrap_config( string $source_path ): string {
		$setters = $this->get_module_setters( $source_path );

		// Nothing to configure: the entry is only the class, and that builds the module.
		if ( array() === $setters ) {
			return '';
		}

		$class    = \basename( $source_path, '.php' );
		$variable = $this->get_module_variable( $source_path, $class );

		/*
		 * The comment sits above the entry and not inside it. The commented form is the whole
		 * configured entry, which you uncomment over the bare line. Until you do, the module works.
		 */
		$lines = array(
			"\t// " . $class . '::class => static function ( ' . $class . ' $' . $variable . ' ): void {',
		);

		foreach ( $setters as $setter => $sample ) {
			$lines[] = "\t//     $" . $variable . '->' . $setter . '( ' . $sample . ' );';
		}

		$lines[] = "\t// },";

		return \implode( "\n", $lines ) . "\n";
	}

	/**
	 * The variable name a module's own documentation uses for itself.
	 *
	 * Every configurable module's `@setup` block shows a `configure()` call. The parameter
	 * name there is the one a reader has already seen: `$pages` for AdminPages and `$api` for
	 * RestApi. Lowercasing the class name would produce `$adminpages` and `$restapi`.
	 *
	 * @param string $source_path Absolute path to the module's copied source.
	 * @param string $class_name  The module's short class name.
	 * @return string The variable name, without its `$`.
	 */
	private function get_module_variable( string $source_path, string $class_name ): string {
		$file = \is_dir( $source_path )
			? $source_path . '/' . \basename( $source_path ) . '.php'
			: $source_path;

		if ( \is_file( $file ) && \preg_match(
			'/function \(\s*' . \preg_quote( $class_name, '/' ) . '\s+\$(\w+)/',
			(string) \file_get_contents( $file ),
			$match
		) ) {
			return $match[1];
		}

		return \strtolower( $class_name );
	}

	/**
	 * The `set_*()` methods a module's own source declares.
	 *
	 * The method reads the copied file and not a list in the registry. A module that
	 * gains or loses an option then cannot leave the registry describing it wrongly.
	 *
	 * @param string $source_path Absolute path to the module's copied source.
	 * @return array<string, string> A sample argument of the first parameter's type, keyed by setter name, in declaration order.
	 */
	private function get_module_setters( string $source_path ): array {
		// A module with a directory of its own keeps the class in a file of the same name inside it.
		$file = \is_dir( $source_path )
			? $source_path . '/' . \basename( $source_path ) . '.php'
			: $source_path;

		if ( ! \is_file( $file ) ) {
			return array();
		}

		\preg_match_all(
			'/public function (set_\w+)\(\s*([^$,)]*)/',
			(string) \file_get_contents( $file ),
			$matches,
			PREG_SET_ORDER
		);

		$setters = array();

		foreach ( $matches as $match ) {
			$setters[ $match[1] ] = $this->get_sample_argument( \trim( $match[2] ) );
		}

		return $setters;
	}

	/**
	 * An empty value of a parameter type, written as PHP.
	 *
	 * @param string $type The declared type, such as `int`, `?string` or `array`.
	 * @return string
	 */
	private function get_sample_argument( string $type ): string {
		$first = \strtolower( (string) \strtok( \ltrim( $type, '?' ), '|' ) );

		return match ( $first ) {
			'int'   => '0',
			'float' => '0.0',
			'bool'  => 'false',
			'array' => 'array()',
			default => "''",
		};
	}

	/**
	 * Ambient declarations for what a generated block imports but TypeScript cannot see.
	 *
	 * A block's `index.tsx` imports its own stylesheets for their side effect, so webpack picks
	 * them up. TypeScript has no declaration for a `.css` module and reports `TS2882` twice per
	 * block. Declaring the modules once under `src/`, which `tsconfig.json` includes, fixes it.
	 *
	 * @return string
	 */
	private function get_ambient_types(): string {
		return \implode(
			"\n",
			array(
				'// Stylesheets are imported for their side effect, so webpack emits them.',
				'// TypeScript needs telling they are modules at all.',
				"declare module '*.css';",
				"declare module '*.scss';",
				'',
			)
		);
	}

	/**
	 * The TypeScript config a generated block type-checks against.
	 *
	 * `resolveJsonModule` lets a block's index.tsx import its own block.json for the name,
	 * so the name is written once.
	 *
	 * @return string
	 */
	private function get_tsconfig(): string {
		return (string) \json_encode(
			array(
				'compilerOptions' => array(
					'target'            => 'ES2020',
					'module'            => 'ESNext',
					'moduleResolution'  => 'bundler',
					'jsx'               => 'react-jsx',
					'strict'            => true,
					'noEmit'            => true,
					'resolveJsonModule' => true,
					'esModuleInterop'   => true,
					'skipLibCheck'      => true,
				),
				'include'         => array( 'src' ),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		) . "\n";
	}

	/**
	 * An ESLint config extending the one `wp-scripts` already ships.
	 *
	 * `create-block` writes no config, because `wp-scripts lint-js` falls back to its own.
	 * That fallback does not cover `.ts` and `.tsx`, which `make block` generates. The config
	 * widens the extension list so ESLint does not skip those files without a message.
	 *
	 * @return string
	 */
	private function get_eslint_config(): string {
		return \implode(
			"\n",
			array(
				'// Extends the config @wordpress/scripts ships, widening it to the',
				'// TypeScript files `wp zt make block` generates. Edit freely.',
				"import wordpress from '@wordpress/scripts/config/eslint.config.cjs';",
				'',
				'export default [',
				'	...wordpress,',
				'	{',
				"		files: [ 'src/**/*.{js,jsx,ts,tsx}' ],",
				'		languageOptions: {',
				'			parserOptions: {',
				'				ecmaFeatures: { jsx: true },',
				'			},',
				'		},',
				'	},',
				'	{',
				"		ignores: [ 'build/**', 'vendor/**', 'node_modules/**' ],",
				'	},',
				'];',
				'',
			)
		);
	}

	/**
	 * Point Prettier at WordPress's own formatting rules, if nothing else has.
	 *
	 * `wp-scripts format` uses those rules whether or not a config file exists.
	 * A config file makes your editor's format-on-save agree with that command.
	 * The editor then does not reformat every file the other way on each save.
	 *
	 * The file is the one `wp zt init` writes, from the same stub. The method skips it when any of
	 * {@see Tooling::PRETTIER_CONFIG_FILES} is already there. Prettier reads the first name it
	 * resolves and ignores the rest, so a second config under another name never applies.
	 *
	 * @param string $root Absolute path to the consuming plugin's root, without a trailing slash.
	 * @return void
	 */
	private function write_prettier_config( string $root ): void {
		if ( $this->with( Tooling::class )->has_prettier_config( $root ) ) {
			$this->log( 'Kept your existing Prettier configuration.' );
			return;
		}

		$this->write_if_absent(
			$root . '/.prettierrc.js',
			$this->with( StubRenderer::class )->render(
				$this->with( Path::class )->get_plugin_path( 'src/DevTools/stubs/prettierrc.js.stub' ),
				array()
			)
		);
	}
}
