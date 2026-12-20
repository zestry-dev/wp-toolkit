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
use Zestry\WPToolkit\DevTools\DevToolsMap;
use Zestry\WPToolkit\DevTools\LayerApi;
use Zestry\WPToolkit\DevTools\LayerOverrides;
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
	 * These checks each look for a silent mistake. The mistake gives no error at
	 * runtime, or an error that does not say what is wrong:
	 *
	 * - `bootstrap.php` declares modules, but the entry file never reached
	 *   `->bootstrap()->run()`. Nothing built any module. Every hook is unbound
	 *   and every directory unread.
	 * - A module is on disk but `bootstrap.php` does not list it. Nothing builds
	 *   it, so `on_boot()` never runs.
	 * - A declared module asks for an unlisted module with `$this->with()`. The
	 *   call throws the first time the code runs. The problem names both modules:
	 *   `The "cookie" module is used by "admin-pages", and never declared`.
	 * - A declaration's class file is gone.
	 * - `zestry.json` names a root directory that is not there.
	 * - The entry file has no `Requires at least:` header, so WordPress activates
	 *   the plugin on any version.
	 * - A module needs a newer WordPress than the plugin promises. On an older
	 *   site it registers against an API that is not there.
	 * - `zestry.lock.json` cannot be read. `wp zt update` stops on it and does
	 *   not guess which copied files you changed.
	 * - A folder in a module's directory is named like a file the module loads,
	 *   such as `resources/routes/reports.php/`. The module takes it for that
	 *   file. Loading it fails with a PHP error that does not say it is a folder.
	 * - A layer inside the plugin still uses a name the plugin dropped. Each of
	 *   these breaks without an error:
	 *   - It listens to a hook of the plugin's that the plugin no longer names.
	 *   - Its method is marked `#[\Override]`, and nothing it extends has the method.
	 *   - Its script uses a `HOOKS.*` key the plugin's `HOOKS` no longer has.
	 *
	 *   A hook counts as named when code holds its name, or the part after the
	 *   slug. A file under `resources/` named for it counts too.
	 * - A module reports a problem of its own on this site:
	 *   - A cron event whose schedule file is gone or switched off fires unanswered.
	 *   - A queued job whose file is gone or switched off is never claimed.
	 *   - A declared queue whose table is missing runs no job.
	 *
	 * Needs an initialized plugin. With no `zestry.json` in the current directory,
	 * the command exits non-zero and tells you to run `wp zt init`. It stops the
	 * same way when `bootstrap.php` does not parse.
	 *
	 * The command only reads, so it is safe to run at any point.
	 *
	 * ## ALSO WORTH A LOOK
	 *
	 * After the problems, the `report` format lists what may need your attention.
	 * Each item comes with the command that looks into it:
	 *
	 * - a copy from a different release than the installed one;
	 * - edited or missing copied files;
	 * - a missing `zestry.lock.json`.
	 *
	 * These never change the exit code.
	 *
	 * ## WHAT IT LEAVES TO OTHER COMMANDS
	 *
	 * This command checks wiring and is fast enough to run on every build. Other
	 * commands cover the rest:
	 *
	 * - `wp zt update --dry-run --diff`: what an update would change, file by file.
	 * - `wp zt describe`: what the plugin has and where each module looks.
	 * - `wp zt make test`: a new test for one of your files.
	 * - `wp zt migrations squash --check`: whether the migrations baseline is
	 *   behind.
	 *
	 * It does not check whether a module's directory holds files. An empty one is
	 * a module before its first file.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Render output in a particular format. `report` is the default, for a
	 * person.
	 *
	 * - `report` prints a summary, then each problem with what it causes and
	 *   where. The summary lists the namespace and root, the debug mode and its
	 *   cause, and the number of declared classes.
	 * - The other formats print only the problems, with a `file` and a `problem`
	 *   field. They leave out the advice, which is for a reader.
	 *
	 * Every format exits non-zero when it finds a problem, so any of them can
	 * gate a build.
	 *
	 * With `--overrides`, the other formats print one row per link of a chain.
	 * The fields are `kind`, `target`, `position`, `layer`, `value` and
	 * `in_effect`, so CI can compare two builds.
	 *
	 * Position 0 of a module chain is the plugin's class, with an empty `layer`.
	 * Position 0 of a path chain is the first layer with a copy, usually `base`.
	 * ---
	 * default: report
	 * options:
	 *   - report
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * [--overrides]
	 * : Describe what each layer replaces or removes, in place of the checks.
	 * Each replaced module or path is one chain: the layers in order, and what
	 * is in effect. Skipped layers and the parts of add-ons left out follow.
	 *
	 * The plugin must be running. The command exits zero, as it reports no
	 * problem.
	 *
	 * ## EXAMPLES
	 *
	 *     # What the layers change, and what wins.
	 *     $ wp zt doctor --overrides
	 *     layers  base, extras, reports (add-on)
	 *
	 *     MODULES REPLACED
	 *       CssCompiler                         CssCompiler -> extras (CustomCssCompiler)   resolves to CustomCssCompiler
	 *
	 *     PATHS REPLACED
	 *       resources/admin-pages/settings.php  base -> extras                              extras's file
	 *       resources/admin-pages/reports.php   extras -> reports                           reports's file
	 *         ! extras's file is not used.
	 *
	 *     REMOVED
	 *       resources/admin-pages/welcome.php   removed by extras
	 *
	 *     SKIPPED LAYERS
	 *       stats                               It requires version 2.3 of the plugin, and this is 2.1.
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
	 *     # The same fields in a format that is easier to read.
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

		if ( (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'overrides', false ) ) {
			$this->report_overrides( $plugin_root, $format );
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

		// The summary is context for the problems below it. A structured format
		// holds only the problems, or it would not parse.
		if ( 'report' === $format ) {
			$this->report_summary( $plugin_root, $config, $declarations );
		}

		$this->check_plugin_is_running( $plugin_root, $declarations );
		$this->check_declared_modules( $plugin_root, $config, $declarations );
		$this->check_undeclared_modules( $plugin_root, $config, $declarations );
		$this->check_wordpress_version( $plugin_root, $config );
		$this->check_copied_core( $plugin_root, $config );
		$this->check_folders_named_like_files( $plugin_root, $declarations );
		$this->check_module_problems( $plugin_root );
		$this->check_layer_api( $plugin_root );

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

		// The file this plugin reads: `bootstrap.php`, unless its entry file
		// pointed `bootstrap()` elsewhere.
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
	 * The plugin only says yes or no, so this method works out why. A development
	 * site has the environment type `local` or `development`, or an address that
	 * can never be public. When the plugin says it is a development site and the
	 * environment type is neither, the address decided it.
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
	 * No file can answer this check, because whether anything built the modules
	 * is a fact about the request. The check builds nothing.
	 *
	 * `Plugin::run()` publishes itself where {@see RuntimePlugin} looks, as its
	 * last act. An absent instance means `run()` never ran, because reaching this
	 * command proves the plugin is active and its autoloader ran.
	 *
	 * @param string                                 $plugin_root  Absolute path to the plugin root.
	 * @param array<string, array{initialize: bool}> $declarations Declared classes.
	 * @return void
	 */
	private function check_plugin_is_running( string $plugin_root, array $declarations ): void {
		// With nothing declared, nothing should have been built. A plugin may
		// also skip this toolkit at run time.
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
				. ' Check that the entry file constructs a Plugin and calls `->bootstrap()->run()`.'
				. ' Until it does, every module here is inert and nothing reports it.',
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
	 * This failure gives no error. Nothing builds an undeclared module.
	 *
	 * - A Bootable module never has its `on_boot()` run.
	 * - Any other module throws the first time something reaches for it.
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
			// This guards the registry, not the plugin. Every entry is a Module,
			// and only a Module is worth reporting as undeclared.
			if ( ! is_a( $entry['source'], Module::class, true ) ) {
				continue;
			}

			// The same class under the project's own copied-source namespace, and
			// the file PSR-4 puts it in. Both come from the class name, so neither
			// restates a layout that could drift.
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
		 * Who reaches whom, read from the copied source and not from the registry's
		 * `depends`. Some `depends` edges are for copying only: migrations reaches
		 * CLI through a static call and needs no declared CLI. A `with()` aimed at an
		 * undeclared module throws the first time it runs.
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
	 * Reads the file with the tokenizer and resolves each name through the file's
	 * own namespace and imports. A comment or a string that names a class is not
	 * taken for a call.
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
	 * `wp zt add` refuses such a module, so the site moved, not the plugin.
	 * WordPress was rolled back, or a copied tree went to an older install.
	 *
	 * The module still loads but has no API to call. It reports that once per
	 * boot through `_doing_it_wrong()`, a notice on a page nobody may be
	 * reading. The check reads the registry that `add` uses.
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
				'WordPress reads that header to refuse activation on a site too old to run the plugin.'
					. ' Without it nothing stops the plugin from loading on any version, and this command cannot'
					. ' tell whether a copied module has an API to call. Add it beside `Plugin Name:`.',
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
				'On a site older than that, the API this module registers against does not exist. The module binds nothing'
					. ' and the feature is absent without any error. Raise the header, or remove the module.',
				$relative
			);
		}
	}

	/**
	 * Point at `wp zt update` when the copied source has moved since it was copied.
	 *
	 * The check hashes the files on disk against the lock and does nothing more.
	 * The hints name `update --dry-run`, which renders what the installed toolkit
	 * would write now.
	 *
	 * The check counts missing files and does not explain them. `update` tells a
	 * removed module from a deleted file, against the registry.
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
	 * Discovery takes a name ending in `.php`, `.json` or `.svg` for a file
	 * without asking the filesystem. The module then loads a folder with such a
	 * name as a file. PHP's error ("Failed to open stream") does not say it is a
	 * folder.
	 *
	 * The check reads each declared module's directories from its `*_ROOT`
	 * constants. A directory you moved is checked where it is now.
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
	 * Ask each built module's tooling for the problems it sees on this site.
	 *
	 * Only a running plugin has built modules, so a plugin that is not running
	 * has none to ask.
	 *
	 * @param string $plugin_root Absolute path to the plugin root.
	 * @return void
	 */
	private function check_module_problems( string $plugin_root ): void {
		try {
			$live = $this->with( DevToolsMap::class )->get_live_tools( $plugin_root );
		} catch ( \RuntimeException $exception ) {
			$this->add_problem( 'The DevTools map cannot be read.', $exception->getMessage(), DevToolsMap::CONFIG_FILE );
			return;
		}

		foreach ( $live as $class_name => $tools ) {
			// A module copied before its tooling was written may lack what the tooling calls.
			try {
				$problems = $tools['tools']->get_problems( $tools['module'] );
			} catch ( \Throwable $exception ) {
				// The toolkit's own tooling may be newer than the module copy, which `update` fixes.
				$hint = $this->with( DevToolsMap::class )->is_toolkit_tools( $tools['tools'] )
					? ' Run `wp zt update` to bring the module up to date.'
					: ' Fix the tooling class, or the module it reads.';

				$this->add_problem(
					sprintf( 'The checks of %s cannot run.', $class_name ),
					$exception->getMessage() . $hint
				);
				continue;
			}

			foreach ( $problems as $problem ) {
				$this->add_problem( $problem['title'], $problem['detail'], '' === $problem['where'] ? null : $problem['where'] );
			}
		}
	}

	/**
	 * Find where a layer inside the plugin still uses a name the plugin dropped.
	 *
	 * Only a running plugin has layers to read.
	 *
	 * @param string $plugin_root Absolute path to the plugin root.
	 * @return void
	 */
	private function check_layer_api( string $plugin_root ): void {
		$plugin = $this->with( RuntimePlugin::class )->get( $plugin_root );

		if ( null === $plugin || ! method_exists( $plugin, 'get_layers' ) ) {
			return;
		}

		try {
			$problems = LayerApi::get_problems( $plugin );
		} catch ( \Throwable $exception ) {
			$this->add_problem( 'The layer checks cannot run.', $exception->getMessage() );
			return;
		}

		foreach ( $problems as $problem ) {
			$this->add_problem( $problem['title'], $problem['detail'], $problem['where'] );
		}
	}

	/**
	 * Print what each layer replaces or removes, as chains.
	 *
	 * @param string $plugin_root Absolute path to the plugin root.
	 * @param string $format      The output format.
	 * @return void
	 */
	private function report_overrides( string $plugin_root, string $format ): void {
		$plugin = $this->with( RuntimePlugin::class )->get( $plugin_root );

		if ( null === $plugin ) {
			$this->error( 'The plugin is not running, so its layers are unknown. Activate it, then run this again.' );
			return;
		}

		$layers = $plugin->get_layers();
		$rows   = LayerOverrides::get_rows( $layers );

		if ( 'report' !== $format ) {
			\WP_CLI\Utils\format_items( $format, $rows, array( 'kind', 'target', 'position', 'layer', 'value', 'in_effect' ) );
			return;
		}

		$names = array();

		foreach ( $layers->get_applied() as $name => $layer ) {
			$names[] = $layer->is_inside() ? $name : $name . ' (add-on)';
		}

		$this->log( 'layers  ' . implode( ', ', $names ) );

		if ( array() === $rows ) {
			$this->success( 'No layer replaces or removes anything.' );
			return;
		}

		$width    = max( array_map( static fn ( array $row ): int => strlen( self::get_short_target( $row ) ), $rows ) );
		$sections = array(
			'MODULES REPLACED' => array( 'modules.override' ),
			'PATHS REPLACED'   => array( 'paths.override' ),
			'REMOVED'          => array( 'modules.remove', 'paths.remove' ),
			'SKIPPED LAYERS'   => array( 'skipped' ),
			'LEFT OUT'         => array( 'left-out' ),
		);

		foreach ( $sections as $title => $kinds ) {
			$chains = array();

			foreach ( $rows as $row ) {
				if ( in_array( $row['kind'], $kinds, true ) ) {
					$chains[ $row['kind'] . "\0" . $row['target'] ][] = $row;
				}
			}

			if ( array() === $chains ) {
				continue;
			}

			$this->log( '' );
			$this->log( $title );

			foreach ( $chains as $links ) {
				$this->report_chain( $links, $width );
			}
		}
	}

	/**
	 * Print one chain: its target, its links and what is in effect.
	 *
	 * @param array<int, array{kind: string, target: string, position: int, layer: string, value: string, in_effect: bool}> $links The chain's links, in order.
	 * @param int                                                                                                          $width The width of the target column.
	 * @return void
	 */
	private function report_chain( array $links, int $width ): void {
		$first  = $links[0];
		$target = str_pad( self::get_short_target( $first ), $width );

		if ( 'modules.override' !== $first['kind'] && 'paths.override' !== $first['kind'] ) {
			$text = 'modules.remove' === $first['kind'] || 'paths.remove' === $first['kind']
				? 'removed by ' . $first['layer']
				: $first['value'];

			// One left-out row per reason, so each reason gets its own line.
			foreach ( $links as $link ) {
				$this->log( '  ' . $target . '  ' . ( 'left-out' === $link['kind'] ? $link['value'] : $text ) );
			}

			return;
		}

		$steps   = array();
		$effect  = null;
		$effects = array();

		foreach ( $links as $link ) {
			if ( 'modules.override' === $link['kind'] ) {
				$short   = substr( (string) strrchr( '\\' . $link['value'], '\\' ), 1 );
				$steps[] = '' === $link['layer'] ? $short : $link['layer'] . ' (' . $short . ')';
			} else {
				$steps[] = $link['layer'];
			}

			if ( $link['in_effect'] ) {
				$effect    = $link;
				$effects[] = $link['layer'] . "'s " . $link['value'];
			}
		}

		if ( null === $effect ) {
			$result = 'nothing in effect';
		} elseif ( 'modules.override' === $first['kind'] ) {
			$result = 'resolves to ' . substr( (string) strrchr( '\\' . $effect['value'], '\\' ), 1 );
		} else {
			// A folder is read from each layer that adds files to it.
			$result = implode( ', ', $effects );
		}

		$this->log( sprintf( '  %s  %s   %s', $target, implode( ' -> ', $steps ), $result ) );

		// A layer that replaced the path, and was replaced in turn, ships a copy nobody reads.
		foreach ( $links as $link ) {
			if ( 'paths.override' === $link['kind'] && 0 < $link['position'] && ! $link['in_effect'] ) {
				$this->log( sprintf( "    ! %s's %s is not used.", $link['layer'], $link['value'] ) );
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

			// halt() instead of error(): the items are already printed, and the
			// STDERR message of error() would be one more line for a script to ignore.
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
		 * All three lines of a problem go to STDOUT, including the title. A title
		 * on STDERR would split a problem across two streams, so a redirect
		 * captures an explanation without its module name, or a name without its
		 * path. On a terminal the STDERR output would also print ahead of the STDOUT lines.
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
	 * Hints never change the exit code. Each names a command that answers it. A
	 * build should not fail on a sign that something may deserve a look.
	 *
	 * A structured format holds only problems, so a script reads one shape.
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

	/**
	 * A row's target as the report shows it: a class by its short name.
	 *
	 * @param array{kind: string, target: string} $row One row.
	 * @return string
	 */
	private static function get_short_target( array $row ): string {
		return str_starts_with( $row['kind'], 'modules.' )
			? substr( (string) strrchr( '\\' . $row['target'], '\\' ), 1 )
			: $row['target'];
	}
};
