<?php

/**
 * Devtool command: `wp zt doctor`.
 *
 * Checks a plugin's own wiring -- zestry.json, bootstrap.php, and the modules
 * declared in it -- for the mistakes that fail silently rather than loudly.
 * Reads only; it never edits a file.
 */

declare( strict_types=1 );

use Zestry\WPToolkit\Kernel\Helpers\Str;
use Zestry\WPToolkit\DevTools\BootstrapFile;
use Zestry\WPToolkit\DevTools\ConsumerPlugin;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\DevTools\Copier;
use Zestry\WPToolkit\DevTools\Manifest;
use Zestry\WPToolkit\DevTools\ZestryConfig;
use Zestry\WPToolkit\DevTools\RuntimePlugin;
use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Modules\Path;

return new class() extends Command {

	/**
	 * Problems found so far, in the order they were found.
	 *
	 * @var array<int, array{title: string, detail: string, where: string|null}>
	 */
	private array $problems = array();

	/**
	 * Things worth a look that are not problems, each with the command to run.
	 *
	 * @var array<int, array{text: string, next: string}>
	 */
	private array $hints = array();

	/**
	 * Check this plugin's module wiring for silent misconfiguration.
	 *
	 * Eight checks, each targeting a mistake that produces no error at runtime,
	 * or one whose error does not say what is wrong:
	 *
	 * - a `bootstrap.php` that declares modules where nothing built any of them,
	 *   because the entry file never reached `->bootstrap()->run()` -- so every
	 *   module is inert, every hook unbound and every directory unread;
	 * - a module on disk that `bootstrap.php` does not list -- never built, so
	 *   `on_boot()` never runs and the feature is simply absent. When another
	 *   declared module reaches that one with `with()`, the problem says which
	 *   ("The "cookie" module is used by "admin-pages", and never declared"),
	 *   since that one throws the first time the code runs;
	 * - a declaration whose class file is gone;
	 * - a `zestry.json` naming a root directory that is not there;
	 * - no `Requires at least:` header, so WordPress will activate the plugin on
	 *   any version it likes;
	 * - a module needing a newer WordPress than the plugin promises, which on an
	 *   older site registers against an API that is not there;
	 * - a `zestry.lock.json` that cannot be read, which `wp zt update` stops on
	 *   rather than guessing which copied files you changed;
	 * - a folder inside a module's directory named like a file the module loads
	 *   (`resources/routes/reports.php/`), which the module takes for that file:
	 *   loading it fails with a PHP error that never says it is a folder.
	 *
	 * Needs an initialized plugin: with no `zestry.json` in the current directory
	 * it exits non-zero telling you to run `wp zt init` first, and it stops the
	 * same way when `bootstrap.php` does not parse.
	 *
	 * Reads only. Nothing here edits a file, so it is safe to run at any point.
	 *
	 * ## ALSO WORTH A LOOK
	 *
	 * After the problems, the report lists things that are not wrong but may be
	 * worth your attention, each with the command that looks into it:
	 *
	 * - the copied source under `Core/` came from a different toolkit release
	 *   than the one installed;
	 * - copied files you have changed since they were copied;
	 * - copied files that are no longer on disk;
	 * - no `zestry.lock.json`, so an update cannot tell your edits from the
	 *   toolkit's;
	 * - another active plugin whose slug extends this one's with a dash, or
	 *   that this one's extends (`acme` and `acme-pro`), so the names both build
	 *   by joining their slug to a name with a dash can be the same.
	 *
	 * These never change the exit code, and only the `report` format shows them.
	 *
	 * ## WHAT IT LEAVES TO OTHER COMMANDS
	 *
	 * This command checks wiring, and stays quick enough to run on every build.
	 * The rest has a command of its own:
	 *
	 * - What an update would change in the copied source, file by file:
	 *   `wp zt update --dry-run --diff`.
	 * - What the plugin has, where each module looks and what a file there must
	 *   return: `wp zt describe`.
	 * - A new test for one of your files: `wp zt make test`.
	 * - Whether the migrations baseline has fallen behind:
	 *   `wp zt migrations squash --check`.
	 *
	 * Whether a module's directory holds anything is not checked. Every module
	 * reads one fixed directory, so this command can see them all -- but an empty
	 * one is what a module looks like before its first file is written, which is
	 * ordinary and not worth failing a build over.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Render output in a particular format. `report` is the default read by a
	 * person: the summary (the namespace and root, whether plugin debug mode is on
	 * and what decided it, and how many classes `bootstrap.php` declares), then
	 * each problem with what it causes and
	 * where. The machine-readable formats print the problems alone, with a
	 * `file` and a `problem` field -- the advice is guidance for a reader, not
	 * data for a script, so it is left out. Every format exits non-zero when
	 * there is at least one problem, so any of them can gate a build.
	 * ---
	 * default: report
	 * options:
	 *   - report
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Check the plugin in the current directory.
	 *     $ wp zt doctor
	 *     zestry.json    Acme\Plugin -> lib/
	 *     debug mode     on (ACME_PLUGIN_DEBUG is not set, and the environment type is "local")
	 *     bootstrap.php  6 classes declared
	 *
	 *     ! The "cron" module is copied in but never declared.
	 *       A module is built because bootstrap.php lists it, so one that is not
	 *       listed is never built: it discovers no files and binds no hooks.
	 *       lib/Core/Modules/Cron/Cron.php
	 *
	 *     Error: 1 problem found.
	 *
	 *     # Nothing wrong.
	 *     $ wp zt doctor
	 *     Success: No problems found.
	 *
	 *     # For tooling. Exits non-zero, so it gates a build on its own.
	 *     $ wp zt doctor --format=json
	 *     [{"file":"lib\/Core\/Modules\/Cron\/Cron.php","problem":"The \"cron\" module is copied in but never declared."}]
	 *
	 *     # Same fields, easier to read over someone's shoulder.
	 *     $ wp zt doctor --format=yaml
	 *     ---
	 *     -
	 *       file: lib/Core/Modules/Cron/Cron.php
	 *       problem: The "cron" module is copied in but never declared.
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		$format      = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'report' );
		$plugin_root = $this->with( ConsumerPlugin::class )->get_plugin_root();

		if ( ! $this->with( ZestryConfig::class )->exists( $plugin_root ) ) {
			$this->error( 'No zestry.json here. Run `wp zt init` first.' );
			return;
		}

		$config = $this->with( ZestryConfig::class )->read( $plugin_root );

		$this->check_root_directory( $plugin_root, $config );

		try {
			$declarations = $this->with( BootstrapFile::class )->read_declarations( $plugin_root );
		} catch ( \RuntimeException $exception ) {
			$this->error( $exception->getMessage() );
			return;
		}

		// The summary is context for reading the problems below it. A structured
		// format is a list of problems and nothing else, or it would not parse.
		if ( 'report' === $format ) {
			$this->report_summary( $plugin_root, $config, $declarations );
		}

		$this->check_plugin_is_running( $plugin_root, $declarations );
		$this->check_declared_modules( $plugin_root, $config, $declarations );
		$this->check_undeclared_modules( $plugin_root, $config, $declarations );
		$this->check_wordpress_version( $plugin_root, $config );
		$this->check_copied_core( $plugin_root, $config );
		$this->check_folders_named_like_files( $plugin_root, $declarations );
		$this->check_sibling_slugs( $plugin_root );

		$this->report_problems( $format );
	}

	/**
	 * Print the facts every other check is read against.
	 *
	 * @param string                                 $plugin_root  Absolute path to the plugin root.
	 * @param array{namespace: string, root: string} $config       The project's zestry.json.
	 * @param array<string, array{initialize: bool}> $declarations Declared classes.
	 * @return void
	 */
	private function report_summary( string $plugin_root, array $config, array $declarations ): void {
		$this->log( sprintf( 'zestry.json    %s -> %s/', $config['namespace'], trim( $config['root'], '/\\' ) ) );
		$this->log( 'debug mode     ' . $this->describe_debug_mode( $plugin_root ) );

		// The name this plugin actually reads, which is `bootstrap.php` unless its
		// entry file pointed `bootstrap()` somewhere else.
		$file = $this->with( BootstrapFile::class )->get_display_path( $plugin_root );

		if ( ! $this->with( BootstrapFile::class )->exists( $plugin_root ) ) {
			$this->log( $file . '  absent (modules declared in the entry file instead)' );
			return;
		}

		$this->log(
			sprintf(
				'%s  %d class%s declared',
				$file,
				count( $declarations ),
				1 === count( $declarations ) ? '' : 'es'
			)
		);
	}

	/**
	 * Whether the plugin's debug mode is on, and what decided it.
	 *
	 * The plugin itself only says yes or no; working out why is done here. A
	 * development site is one whose environment type is `local` or
	 * `development`, or whose address can never be public -- so when the
	 * plugin says it is one and the environment type is neither, the address
	 * is what made it so.
	 *
	 * @param string $plugin_root Absolute path to the plugin root.
	 * @return string
	 */
	private function describe_debug_mode( string $plugin_root ): string {
		$runtime  = $this->with( RuntimePlugin::class );
		$constant = Plugin::get_debug_constant( $runtime->get_slug_or_default( $plugin_root ) );

		if ( defined( $constant ) ) {
			return sprintf( '%s (%s is set in wp-config.php)', constant( $constant ) === true ? 'on' : 'off', $constant );
		}

		$plugin = $runtime->get( $plugin_root );

		// Not running, or a copy from before a development site turned it on.
		if ( null === $plugin || ! method_exists( $plugin, 'is_development_site' ) || ! $plugin->is_development_site() ) {
			return sprintf( 'off (%s is not set, and this is not a development site)', $constant );
		}

		$environment = wp_get_environment_type();

		if ( in_array( $environment, array( 'local', 'development' ), true ) ) {
			return sprintf( 'on (%s is not set, and the environment type is "%s")', $constant, $environment );
		}

		return sprintf( 'on (%s is not set, and %s is an address that is never public)', $constant, (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Flag a plugin that declares modules and never built any of them.
	 *
	 * The largest silent failure there is, and the one thing here that no file
	 * can answer. `bootstrap.php` listing a module means it *should* be built;
	 * whether anything built it is a fact about the request, not about the
	 * repository. An entry file that constructs a `Plugin` and never reaches
	 * `run()` -- or never constructs one at all -- leaves every module
	 * unbuilt, every hook unbound and every directory unread, with no error
	 * anywhere and every other check on this page passing.
	 *
	 * Reaching this command at all proves the plugin is active and its
	 * autoloader ran, so an absent instance is not "not installed": it is a
	 * plugin that loaded and then did nothing.
	 *
	 * Nothing is built to find out. `Plugin::run()` publishes itself where
	 * {@see RuntimePlugin} looks, as its last act, so presence means it
	 * finished and absence means it never ran.
	 *
	 * @param string                                 $plugin_root  Absolute path to the plugin root.
	 * @param array<string, array{initialize: bool}> $declarations Declared classes.
	 * @return void
	 */
	private function check_plugin_is_running( string $plugin_root, array $declarations ): void {
		// With nothing declared there is nothing that should have been built,
		// and a plugin is free not to use this toolkit at run time at all.
		if ( array() === $declarations || null !== $this->with( RuntimePlugin::class )->get( $plugin_root ) ) {
			return;
		}

		$this->add_problem(
			sprintf(
				'bootstrap.php declares %d class%s, and nothing in this plugin built any of them.',
				count( $declarations ),
				1 === count( $declarations ) ? '' : 'es'
			),
			'Declaring a module is only half of it: something has to build the plugin for any of it to happen.'
				. ' Check the entry file constructs a Plugin and calls `->bootstrap()->run()` -- until it does,'
				. ' every module here is inert and nothing reports it.',
			'the entry file'
		);
	}

	/**
	 * Flag a zestry.json naming a root directory that is not there.
	 *
	 * @param string                                 $plugin_root Absolute path to the plugin root.
	 * @param array{namespace: string, root: string} $config      The project's zestry.json.
	 * @return void
	 */
	private function check_root_directory( string $plugin_root, array $config ): void {
		$root = trim( $config['root'], '/\\' );

		if ( is_dir( rtrim( $plugin_root, '/\\' ) . '/' . $root ) ) {
			return;
		}

		$this->add_problem(
			sprintf( 'zestry.json names "%s/" as this project\'s root, but there is no such directory.', $root ),
			'Every `wp zt add` and `wp zt make` writes there, and the PSR-4 entry in composer.json points at it.',
			'zestry.json'
		);
	}

	/**
	 * Flag a declaration whose class file is gone.
	 *
	 * @param string                                 $plugin_root  Absolute path to the plugin root.
	 * @param array{namespace: string, root: string} $config       The project's zestry.json.
	 * @param array<string, array{initialize: bool}> $declarations Declared classes.
	 * @return void
	 */
	private function check_declared_modules( string $plugin_root, array $config, array $declarations ): void {
		foreach ( $declarations as $class_name => $declaration ) {
			$relative = $this->get_relative_class_path( $class_name, $config );

			if ( null === $relative ) {
				continue;
			}

			$file = Str::join_path( $plugin_root, $relative );

			if ( ! is_file( $file ) ) {
				$this->add_problem(
					sprintf( '%s is declared in bootstrap.php but its file does not exist.', $this->get_short_name( $class_name ) ),
					'The plugin will fail to resolve it. Remove the declaration, or restore the file.',
					$relative
				);
				continue;
			}
		}
	}

	/**
	 * Flag a copied-in module that nothing declares.
	 *
	 * The one failure that produces no error at all. Nothing builds an
	 * undeclared module, so one that acts on its own never runs its `on_boot()`
	 * and any other throws the first time something reaches for it.
	 *
	 * @param string                                 $plugin_root  Absolute path to the plugin root.
	 * @param array{namespace: string, root: string} $config       The project's zestry.json.
	 * @param array<string, array{initialize: bool}> $declarations Declared classes.
	 * @return void
	 */
	private function check_undeclared_modules( string $plugin_root, array $config, array $declarations ): void {
		$registry    = Copier::normalize_registry( require $this->with( Path::class )->get_plugin_path( 'src/DevTools/registry.php' ) );
		$namespace   = Copier::get_target_namespace( $config['namespace'] );
		$target_root = Copier::get_target_root( Str::join_path( $plugin_root, trim( $config['root'], '/\\' ) ) );
		$copied      = array();

		foreach ( $registry as $name => $entry ) {
			// Guards the registry rather than the plugin: every entry is a
			// Module, and only a Module is worth reporting as undeclared.
			if ( ! is_a( $entry['source'], Module::class, true ) ) {
				continue;
			}

			// The same class under the project's own copied-source namespace,
			// and the file PSR-4 puts it in -- both from the class name, so
			// neither restates a layout that could drift.
			$class_name = $namespace . '\\' . Copier::get_relative_class( $entry['source'] );
			$relative   = (string) $this->get_relative_class_path( $class_name, $config );

			if ( is_file( rtrim( $plugin_root, '/\\' ) . '/' . $relative ) ) {
				$copied[ $class_name ] = array(
					'name'     => (string) $name,
					'relative' => $relative,
					'source'   => $target_root . '/' . Copier::get_relative_source( $entry['source'] ),
				);
			}
		}

		/*
		 * Who reaches whom, read from the copied source rather than the
		 * registry's `depends`: some of those edges are for copying only --
		 * migrations reaches CLI through a static call, and needs no CLI
		 * declared -- while a `with()` aimed at an undeclared module throws the
		 * first time it runs. That is how one undeclared Cookie made every
		 * admin page answer with an error.
		 */
		$used_by = array();

		foreach ( $copied as $class_name => $module ) {
			if ( ! array_key_exists( $class_name, $declarations ) ) {
				continue;
			}

			foreach ( $this->get_reached_modules( $module['source'] ) as $reached ) {
				if ( isset( $copied[ $reached ] ) && ! array_key_exists( $reached, $declarations ) ) {
					$used_by[ $reached ][ $module['name'] ] = $module['name'];
				}
			}
		}

		foreach ( $copied as $class_name => $module ) {
			if ( array_key_exists( $class_name, $declarations ) ) {
				continue;
			}

			if ( isset( $used_by[ $class_name ] ) ) {
				$users = array_values( $used_by[ $class_name ] );

				$this->add_problem(
					sprintf( 'The "%s" module is used by "%s", and never declared.', $module['name'], implode( '", "', $users ) ),
					sprintf(
						'%s reach%s it with `with()`, which throws for a module bootstrap.php does not list, so the code that asks fails every time it runs. Add it to bootstrap.php.',
						1 === count( $users ) ? 'That module' : 'Those modules',
						1 === count( $users ) ? 'es' : ''
					),
					$module['relative']
				);

				continue;
			}

			$this->add_problem(
				sprintf( 'The "%s" module is copied in but never declared.', $module['name'] ),
				'A module is built because bootstrap.php lists it, so one that is not listed is never built: it discovers no files and binds no hooks. Add it to bootstrap.php.',
				$module['relative']
			);
		}
	}

	/**
	 * The classes a copied module reaches with `$this->with( X::class )`.
	 *
	 * Read with the tokenizer, resolving each name through the file's own
	 * namespace and imports, so a comment or a string naming a class is not
	 * mistaken for a call.
	 *
	 * @param string $source The module's copied file, or its directory.
	 * @return string[] Fully qualified class names.
	 */
	private function get_reached_modules( string $source ): array {
		$files = array( $source );

		if ( is_dir( $source ) ) {
			$files = array();

			foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $source, \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
				if ( 'php' === $file->getExtension() ) {
					$files[] = $file->getPathname();
				}
			}
		}

		$reached = array();

		foreach ( $files as $file ) {
			if ( ! is_string( $file ) || ! is_file( $file ) ) {
				continue;
			}

			foreach ( $this->get_with_calls( (string) file_get_contents( $file ) ) as $class_name ) {
				$reached[ $class_name ] = $class_name;
			}
		}

		return array_values( $reached );
	}

	/**
	 * The classes one file names in `->with( X::class )`.
	 *
	 * @param string $code PHP source.
	 * @return string[] Fully qualified class names.
	 */
	private function get_with_calls( string $code ): array {
		$tokens = array_values(
			array_filter(
				token_get_all( $code ),
				static function ( $token ): bool {
					return ! is_array( $token ) || ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
				}
			)
		);

		$namespace = '';
		$imports   = array();
		$depth     = 0;
		$found     = array();
		$names     = array( T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED );
		$count     = count( $tokens );

		for ( $i = 0; $i < $count; $i++ ) {
			$token = $tokens[ $i ];

			if ( '{' === $token || ( is_array( $token ) && in_array( $token[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
				++$depth;
				continue;
			}

			if ( '}' === $token ) {
				--$depth;
				continue;
			}

			if ( ! is_array( $token ) ) {
				continue;
			}

			if ( T_NAMESPACE === $token[0] && isset( $tokens[ $i + 1 ] ) && is_array( $tokens[ $i + 1 ] ) && in_array( $tokens[ $i + 1 ][0], $names, true ) ) {
				$namespace = ltrim( $tokens[ $i + 1 ][1], '\\' );
				continue;
			}

			// An import: only at the top level, where `use` is not a closure's.
			if ( T_USE === $token[0] && 0 === $depth && isset( $tokens[ $i + 1 ] ) && is_array( $tokens[ $i + 1 ] ) && in_array( $tokens[ $i + 1 ][0], $names, true ) ) {
				$imported = ltrim( $tokens[ $i + 1 ][1], '\\' );
				$alias    = substr( (string) strrchr( '\\' . $imported, '\\' ), 1 );

				if ( isset( $tokens[ $i + 2 ], $tokens[ $i + 3 ] ) && is_array( $tokens[ $i + 2 ] ) && T_AS === $tokens[ $i + 2 ][0] && is_array( $tokens[ $i + 3 ] ) ) {
					$alias = $tokens[ $i + 3 ][1];
				}

				$imports[ $alias ] = $imported;
				continue;
			}

			// -> with ( Name :: class
			if ( T_STRING !== $token[0] || 'with' !== strtolower( $token[1] ) || ! isset( $tokens[ $i + 5 ] ) ) {
				continue;
			}

			$before = $tokens[ $i - 1 ] ?? null;
			$name   = $tokens[ $i + 2 ];

			if ( ! is_array( $before ) || T_OBJECT_OPERATOR !== $before[0] || '(' !== $tokens[ $i + 1 ] || ! is_array( $name ) || ! in_array( $name[0], $names, true )
				|| ! is_array( $tokens[ $i + 3 ] ) || T_DOUBLE_COLON !== $tokens[ $i + 3 ][0] || ! is_array( $tokens[ $i + 4 ] ) || T_CLASS !== $tokens[ $i + 4 ][0] ) {
				continue;
			}

			$found[] = $this->resolve_name( $name, $namespace, $imports );
		}

		return $found;
	}

	/**
	 * A class name as one file wrote it, fully qualified.
	 *
	 * @param array{0: int, 1: string} $name      The name token.
	 * @param string                   $current   The file's namespace.
	 * @param array<string, string>    $imports   Alias => imported class.
	 * @return string
	 */
	private function resolve_name( array $name, string $current, array $imports ): string {
		if ( T_NAME_FULLY_QUALIFIED === $name[0] ) {
			return ltrim( $name[1], '\\' );
		}

		$first = explode( '\\', $name[1] )[0];
		$rest  = substr( $name[1], strlen( $first ) );

		if ( isset( $imports[ $first ] ) ) {
			return $imports[ $first ] . $rest;
		}

		return ( '' === $current ? '' : $current . '\\' ) . $name[1];
	}

	/**
	 * Flag a copied-in entry this site's WordPress is too old for.
	 *
	 * `wp zt add` refuses one of these outright, so arriving here means the site
	 * moved rather than the plugin: WordPress rolled back, or a copied tree
	 * carried to an older install. The module still loads and is still declared;
	 * it simply has no API to call, and reports that once per boot through
	 * `_doing_it_wrong()` -- a notice on a page nobody is reading, on a site where
	 * the feature is quietly absent.
	 *
	 * Read from the same registry `add` gates on, so the two cannot disagree about
	 * what a module needs.
	 *
	 * @param string                                 $plugin_root Absolute path to the plugin root.
	 * @param array{namespace: string, root: string} $config      The project's zestry.json.
	 * @return void
	 */
	private function check_wordpress_version( string $plugin_root, array $config ): void {
		$registry   = Copier::normalize_registry( require $this->with( Path::class )->get_plugin_path( 'src/DevTools/registry.php' ) );
		$namespace  = Copier::get_target_namespace( $config['namespace'] );
		$declared   = $this->with( ConsumerPlugin::class )->get_required_wordpress( $plugin_root );
		$entry_file = $this->with( ConsumerPlugin::class )->get_entry_file( $plugin_root );

		if ( null === $declared ) {
			$this->add_problem(
				'This plugin does not declare a `Requires at least:` header.',
				'WordPress reads that header to refuse activation on a site too old to run the plugin, so'
					. ' without it there is nothing stopping it from loading anywhere -- and nothing here can'
					. ' tell whether a copied module would have an API to call. Add it beside `Plugin Name:`.',
				null === $entry_file ? null : basename( $entry_file )
			);
		}

		foreach ( $registry as $name => $entry ) {
			if ( null === $entry['requires'] ) {
				continue;
			}

			if ( null !== $declared && version_compare( $declared, $entry['requires'], '>=' ) ) {
				continue;
			}

			$class_name = $namespace . '\\' . Copier::get_relative_class( $entry['source'] );
			$relative   = (string) $this->get_relative_class_path( $class_name, $config );

			if ( ! is_file( rtrim( $plugin_root, '/\\' ) . '/' . $relative ) ) {
				continue;
			}

			$this->add_problem(
				sprintf(
					'The "%s" module needs WordPress %s, which this plugin does not promise: %s.',
					$name,
					$entry['requires'],
					null === $declared
						? 'nothing declares a minimum'
						: sprintf( 'it declares `Requires at least: %s`', $declared )
				),
				'On a site older than that, the API this registers against does not exist: it binds nothing and'
					. ' the feature is silently absent. Raise the header, or remove it.',
				$relative
			);
		}
	}

	/**
	 * Point at `wp zt update` when the copied source has moved since it was copied.
	 *
	 * Cheap on purpose: the lock already records what was written and by which
	 * release, so this hashes the files on disk against it and nothing more.
	 * What the installed toolkit would write *now* takes rendering every file,
	 * and that is `update --dry-run`'s job -- these lines name it rather than
	 * repeat it.
	 *
	 * Missing files are counted, not explained. A file can be gone because its
	 * whole module was removed or because it was deleted by mistake, and
	 * telling those apart is `update`'s call against the registry; making it
	 * here too would be a second answer that can disagree.
	 *
	 * @param string                $plugin_root Absolute path to the plugin root.
	 * @param array<string, string> $config      The project's zestry.json.
	 * @return void
	 */
	private function check_copied_core( string $plugin_root, array $config ): void {
		$core = Copier::get_target_root( trim( $config['root'], '/\\' ) );

		// Nothing copied, so nothing to have drifted.
		if ( ! is_dir( Str::join_path( $plugin_root, $core ) ) ) {
			return;
		}

		$manifest = $this->with( Manifest::class );

		if ( ! $manifest->exists( $plugin_root ) ) {
			$this->add_hint(
				'No zestry.lock.json, so `wp zt update` cannot tell your edits from toolkit changes: it reports every difference as the toolkit\'s.',
				'Read what it would replace first: `wp zt update --dry-run --diff`'
			);
			return;
		}

		try {
			$files    = $manifest->read( $plugin_root )['files'];
			$statuses = $manifest->compare( $plugin_root, array() );
		} catch ( \RuntimeException $exception ) {
			$this->add_problem(
				'zestry.lock.json cannot be read.',
				'It records what was copied into ' . $core . '/, and `wp zt update` stops without it. ' . $exception->getMessage(),
				'zestry.lock.json'
			);
			return;
		}

		$installed = $manifest->get_toolkit_version();
		$copied    = array();

		foreach ( $files as $entry ) {
			if ( null !== $entry['from'] && $entry['from'] !== $installed ) {
				$copied[ $entry['from'] ] = true;
			}
		}

		if ( null !== $installed && array() !== $copied ) {
			$versions = array_keys( $copied );
			sort( $versions );

			$this->add_hint(
				sprintf( '%s/ was copied from %s, and %s is installed.', $core, implode( ' and ', $versions ), $installed ),
				'See what would change: `wp zt update --dry-run`'
			);
		}

		$counts = array_count_values( $statuses );
		$edited = $counts[ Manifest::EDITED ] ?? 0;
		$gone   = $counts[ Manifest::MISSING ] ?? 0;

		if ( $edited > 0 ) {
			$this->add_hint(
				sprintf( '%d copied file%s changed since %s copied. `wp zt update` keeps them unless you pass --force.', $edited, 1 === $edited ? '' : 's', 1 === $edited ? 'it was' : 'they were' ),
				'See the changes: `wp zt update --dry-run --diff`'
			);
		}

		if ( $gone > 0 ) {
			$this->add_hint(
				sprintf( '%d copied file%s no longer on disk.', $gone, 1 === $gone ? ' is' : 's are' ),
				'See whether a module was removed or files would be restored: `wp zt update --dry-run`'
			);
		}
	}

	/**
	 * The PSR-4 path of a class inside this project, relative to its root.
	 *
	 * @param string                                 $class_name The fully qualified class name.
	 * @param array{namespace: string, root: string} $config     The project's zestry.json.
	 * @return string|null Null when the class is not under the project's own namespace.
	 */
	private function get_relative_class_path( string $class_name, array $config ): ?string {
		$namespace = rtrim( $config['namespace'], '\\' ) . '\\';

		if ( ! str_starts_with( $class_name, $namespace ) ) {
			return null;
		}

		return trim( $config['root'], '/\\' ) . '/'
			. str_replace( '\\', '/', substr( $class_name, strlen( $namespace ) ) ) . '.php';
	}

	/**
	 * A class name without its namespace.
	 *
	 * @param string $class_name The fully qualified class name.
	 * @return string
	 */
	private function get_short_name( string $class_name ): string {
		$position = strrpos( $class_name, '\\' );

		return false === $position ? $class_name : substr( $class_name, $position + 1 );
	}

	/**
	 * Flag a folder in a module's directory named like a file the module loads.
	 *
	 * Discovery takes a name ending in `.php` -- or `.json`, `.svg` for the
	 * modules reading those -- for a file without asking the filesystem, which
	 * is what keeps it cheap. A folder named that way is handed to the module as
	 * a file, and PHP's error for loading it ("Failed to open stream") never
	 * says it is a folder.
	 *
	 * Each declared module's directories come from its own `*_ROOT` constants,
	 * so a plugin that moved one is checked where it moved it to.
	 *
	 * @param string                                 $plugin_root  Absolute path to the plugin root.
	 * @param array<string, array{initialize: bool}> $declarations Declared classes.
	 * @return void
	 */
	private function check_folders_named_like_files( string $plugin_root, array $declarations ): void {
		$plugin_root = rtrim( wp_normalize_path( $plugin_root ), '/' );
		$roots       = array();

		foreach ( array_keys( $declarations ) as $class_name ) {
			if ( ! class_exists( $class_name ) ) {
				continue;
			}

			foreach ( ( new \ReflectionClass( $class_name ) )->getConstants() as $name => $value ) {
				if ( is_string( $value ) && 1 === preg_match( '/^\w+_ROOT$/', $name ) ) {
					$roots[ trim( $value, '/\\' ) ] = true;
				}
			}
		}

		foreach ( array_keys( $roots ) as $root ) {
			if ( ! is_dir( $plugin_root . '/' . $root ) ) {
				continue;
			}

			$folders = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $plugin_root . '/' . $root, \FilesystemIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::SELF_FIRST
			);

			foreach ( $folders as $folder ) {
				if ( ! $folder->isDir() || 1 !== preg_match( '/\.(php|json|svg)$/', $folder->getFilename() ) ) {
					continue;
				}

				$relative = substr( wp_normalize_path( $folder->getPathname() ), strlen( $plugin_root ) + 1 );

				// Under a private name, as discovery never walks into one.
				if ( 1 === preg_match( '#(?:^|/)[.\-]#', substr( $relative, strlen( $root ) + 1 ) ) ) {
					continue;
				}

				$this->add_problem(
					sprintf( '%s/ is a folder named like a file.', $relative ),
					'The module reading this directory takes it for a file and fails to load it. Rename the folder so its name does not end in a file extension.',
					$relative
				);
			}
		}
	}

	/**
	 * Hint at an active plugin whose slug and this one's differ by a dash and
	 * more.
	 *
	 * Most names a plugin builds are its slug, a dash and a local name, and a
	 * slug may contain dashes itself, so `acme` + `pro-sync` and `acme-pro` +
	 * `sync` are one name. Nothing fails until two such names meet, and then
	 * one plugin reads or answers for the other.
	 *
	 * @param string $plugin_root Absolute path to the plugin root.
	 * @return void
	 */
	private function check_sibling_slugs( string $plugin_root ): void {
		$slug    = $this->with( RuntimePlugin::class )->get_slug_or_default( $plugin_root );
		$active  = (array) \get_option( 'active_plugins', array() );
		$network = \is_multisite() ? \array_keys( (array) \get_site_option( 'active_sitewide_plugins', array() ) ) : array();

		foreach ( \array_unique( \array_merge( $active, $network ) ) as $basename ) {
			$basename = (string) $basename;
			$other    = \str_contains( $basename, '/' ) ? \dirname( $basename ) : \basename( $basename, '.php' );

			if ( $other === $slug ) {
				continue;
			}

			if ( \str_starts_with( $other, $slug . '-' ) ) {
				$tail = \substr( $other, \strlen( $slug ) + 1 );
				$this->add_hint(
					\sprintf(
						'The active plugin %1$s has a slug that starts with %2$s-, so a name this plugin builds from %3$s-x is the same as one %1$s builds from x: hooks, transients, handles, AJAX actions, table names.',
						$other,
						$slug,
						$tail
					),
					\sprintf( 'Start no local name in this plugin with `%s-`.', $tail )
				);
			} elseif ( \str_starts_with( $slug, $other . '-' ) ) {
				$tail = \substr( $slug, \strlen( $other ) + 1 );
				$this->add_hint(
					\sprintf(
						'This plugin\'s slug starts with %1$s-, the slug of the active plugin %1$s, so a name %1$s builds from %2$s-x is the same as one this plugin builds from x: hooks, transients, handles, AJAX actions, table names.',
						$other,
						$tail
					),
					\sprintf( 'Check that %s starts no local name with `%s-`.', $other, $tail )
				);
			}
		}
	}

	/**
	 * Record a problem to be reported once every check has run.
	 *
	 * @param string      $title  One sentence naming what is wrong.
	 * @param string      $detail What it causes, and what to do about it.
	 * @param string|null $where  Plugin-relative path the problem is in.
	 * @return void
	 */
	private function add_problem( string $title, string $detail, ?string $where = null ): void {
		$this->problems[] = array(
			'title'  => $title,
			'detail' => $detail,
			'where'  => $where,
		);
	}

	/**
	 * Record something worth a look, with the one command that looks at it.
	 *
	 * @param string $text What was noticed.
	 * @param string $next The command to run about it, with a few words saying why.
	 * @return void
	 */
	private function add_hint( string $text, string $next ): void {
		$this->hints[] = array(
			'text' => $text,
			'next' => $next,
		);
	}

	/**
	 * Print every problem found, and exit non-zero if there were any.
	 *
	 * @param string $format One of the formats the command declares.
	 * @return void
	 */
	private function report_problems( string $format ): void {
		if ( 'report' !== $format ) {
			$items = array_map(
				static function ( array $problem ): array {
					return array(
						'file'    => $problem['where'] ?? '',
						'problem' => $problem['title'],
					);
				},
				$this->problems
			);

			\WP_CLI\Utils\format_items( $format, $items, array( 'file', 'problem' ) );

			// halt() rather than error(): the items have already been printed,
			// and error()'s own message on STDERR would be one more thing for a
			// caller parsing this to have to ignore.
			$this->halt( array() === $this->problems ? 0 : 1 );
			return;
		}

		if ( array() === $this->problems ) {
			$this->report_hints();

			if ( array() !== $this->hints ) {
				$this->log( '' );
			}

			$this->success( 'No problems found.' );
			return;
		}

		/*
		 * All three lines of a problem go to STDOUT, including the title. Using
		 * warning() for the title put it on STDERR while its own detail and path
		 * went to STDOUT: `doctor > report.txt` then captured an explanation with
		 * no module name, `doctor 2> report.txt` captured names with no paths,
		 * and on a terminal the unbuffered STDERR writes overtook the STDOUT
		 * ones, printing the final summary in the middle of a problem.
		 */
		foreach ( $this->problems as $problem ) {
			$this->log( '' );
			$this->log( '! ' . $problem['title'] );
			$this->log( '  ' . $problem['detail'] );

			if ( null !== $problem['where'] ) {
				$this->log( '  ' . $problem['where'] );
			}
		}

		$this->report_hints();
		$this->log( '' );
		$this->error(
			sprintf(
				'%d problem%s found.',
				count( $this->problems ),
				1 === count( $this->problems ) ? '' : 's'
			)
		);
	}

	/**
	 * Print the hints, in the report format only.
	 *
	 * Never part of the exit code: each one names a command that answers it
	 * properly, and a build should not fail on a sign that something might be
	 * worth looking at. A structured format is a list of problems and nothing
	 * else, or a script reading it would have to learn a second shape.
	 *
	 * @return void
	 */
	private function report_hints(): void {
		if ( array() === $this->hints ) {
			return;
		}

		$this->log( '' );
		$this->log( 'Also worth a look:' );

		foreach ( $this->hints as $hint ) {
			$this->log( '  - ' . $hint['text'] );
			$this->log( '    ' . $hint['next'] );
		}
	}
};
