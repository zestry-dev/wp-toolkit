<?php

/**
 * Devtool command: `wp zt describe`.
 *
 * Reports what this plugin is made of -- what is installed, what is declared,
 * where each module looks and what a file there has to return. Reads only.
 */

declare( strict_types=1 );

use Zestry\WPToolkit\Kernel\Helpers\Str;
use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;
use Zestry\WPToolkit\DevTools\BootstrapFile;
use Zestry\WPToolkit\DevTools\ConsumerPlugin;
use Zestry\WPToolkit\DevTools\Copier;
use Zestry\WPToolkit\DevTools\ZestryConfig;
use Zestry\WPToolkit\DevTools\RuntimePlugin;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Modules\Path;

return new class() extends Command {

	/**
	 * Report what this plugin has, where each module looks, and what it expects.
	 *
	 * The report answers what you need to know about an unfamiliar plugin before
	 * you touch it:
	 *
	 * - which features are installed;
	 * - which of them are built;
	 * - which directory each one reads;
	 * - what a file in that directory has to return.
	 *
	 * The command derives all of it from `registry.php`, your `zestry.json`, your
	 * `bootstrap.php` and the classes on disk. It describes the plugin you have.
	 *
	 * `--format=json` gives the same answer for a script or an agent. A docs page
	 * describes the toolkit, and this command describes your plugin.
	 *
	 * The command edits no file and builds no module.
	 *
	 * ## WHAT IT CANNOT TELL YOU
	 *
	 * The command cannot tell what a module was configured to do. A module whose
	 * entry names a configurator is marked `configured`.
	 *
	 * Only running that callback shows what it does. This command does not run
	 * it, as `wp zt doctor` does not. The report says where to look.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Render output in a particular format. `report` is the default, for a
	 * person. The other formats print the same rows for a script.
	 * ---
	 * default: report
	 * options:
	 *   - report
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * [--installed]
	 * : Only what is in this plugin. Without the flag, everything installable is
	 * listed, so you can see what you have not added yet.
	 *
	 * ## EXAMPLES
	 *
	 *     # What this plugin has.
	 *     $ wp zt describe --installed
	 *     Acme\Plugin -> lib/   text domain: acme-plugin   slug: acme-plugin
	 *     Upstream under lib/Core/, yours under lib/
	 *
	 *     MODULES
	 *       ajax           resources/actions/         AjaxAction    wp zt make action
	 *       cli            resources/commands/        Command       wp zt make command
	 *       cron           resources/schedules/       Schedule      wp zt make schedule   NOT DECLARED
	 *       fields         resources/fields/          Field         wp zt make field
	 *           resources/fields/ 40 files via Acme\Plugin\Abstracts\EntityField
	 *       path           —
	 *       views          resources/views/
	 *
	 *     · = installable, not added. `wp zt add <name>` to add one.
	 *
	 *     # For a script, or an agent.
	 *     $ wp zt describe --format=json --installed
	 *     [{"name":"ajax","installed":true,"declared":true,
	 *       "configured":false,"reads":"resources/actions/","returns":"AjaxAction",
	 *       "via":"","make":"action","file":"lib/Core/Modules/Ajax/Ajax.php"}]
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		$format      = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'report' );
		$only_added  = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'installed', false );
		$plugin_root = $this->with( ConsumerPlugin::class )->get_plugin_root();

		if ( ! $this->with( ZestryConfig::class )->exists( $plugin_root ) ) {
			$this->error( 'No zestry.json here. Run `wp zt init` first.' );
			return;
		}

		$config = $this->with( ZestryConfig::class )->read( $plugin_root );

		try {
			$declarations = $this->with( BootstrapFile::class )->read_declarations( $plugin_root );
		} catch ( \RuntimeException $exception ) {
			$this->error( $exception->getMessage() );
			return;
		}

		$entries = $this->describe_entries( $plugin_root, $config, $declarations );

		if ( $only_added ) {
			$entries = array_values(
				array_filter(
					$entries,
					static function ( array $entry ): bool {
						return (bool) $entry['installed'];
					}
				)
			);
		}

		if ( 'report' === $format ) {
			$this->report( $config, $entries, $this->get_slug( $plugin_root ) );
			return;
		}

		\WP_CLI\Utils\format_items(
			$format,
			$entries,
			array( 'name', 'installed', 'declared', 'configured', 'reads', 'returns', 'via', 'make', 'file' )
		);
	}

	/**
	 * Every registry entry, described against this plugin.
	 *
	 * @param string                                              $plugin_root  Absolute path to the plugin root.
	 * @param array{namespace: string, root: string}              $config       The project's zestry.json.
	 * @param array<string, array{initialize: bool}>              $declarations Declared classes.
	 * @return array<int, array<string, string|bool>>
	 */
	private function describe_entries( string $plugin_root, array $config, array $declarations ): array {
		$registry  = Copier::normalize_registry( require $this->with( Path::class )->get_plugin_path( 'src/DevTools/registry.php' ) );
		$namespace = Copier::get_target_namespace( $config['namespace'] );
		$root      = Str::join_path( $plugin_root, trim( $config['root'], '/\\' ) );
		$makers    = $this->get_make_types( $config );

		$entries = array();

		foreach ( $registry as $name => $entry ) {
			$relative = trim( $config['root'], '/\\' ) . '/' . Copier::COPIED_SEGMENT . '/' . Copier::get_relative_source( $entry['source'] );
			$is_dir   = is_dir( $this->with( Path::class )->get_plugin_path( 'src/' . Copier::get_relative_source( $entry['source'] ) ) );
			$on_disk  = $is_dir ? $relative . '/' . basename( $relative ) . '.php' : $relative . '.php';

			$class = $namespace . '\\' . Copier::get_relative_class( $entry['source'] );
			$roots = $this->get_default_roots( $entry['source'] );
			$bases = $this->get_returned_bases( $entry['source'] );
			$via   = $this->get_intermediates( $plugin_root, $bases, $roots, $namespace );

			$entries[] = array(
				'name'       => $name,
				'installed'  => file_exists( rtrim( $plugin_root, '/\\' ) . '/' . $on_disk ),
				// Every registry entry is a Module, so an installed one that is
				// absent from bootstrap.php is genuinely undeclared.
				'declared'   => is_a( $entry['source'], Module::class, true ) ? array_key_exists( $class, $declarations ) : true,
				'configured' => (bool) ( $declarations[ $class ]['initialize'] ?? false ),
				'reads'      => implode(
					', ',
					array_map(
						static function ( string $directory ): string {
							return $directory . '/';
						},
						$roots
					)
				),
				'returns'    => implode( ', ', $bases ),
				'via'        => implode(
					', ',
					array_map(
						static function ( array $found, string $root ): string {
							return sprintf(
								'%s/ %d file%s via %s',
								$root,
								$found['files'],
								1 === $found['files'] ? '' : 's',
								$found['parent']
							);
						},
						$via,
						array_keys( $via )
					)
				),
				'make'       => implode( ', ', array_values( array_intersect_key( $makers, array_flip( $roots ) ) ) ),
				'file'       => $on_disk,
			);

			unset( $root );
		}

		return $entries;
	}

	/**
	 * Print the human-readable form.
	 *
	 * @param array{namespace: string, root: string, text_domain?: string|null} $config  The project's zestry.json.
	 * @param array<int, array<string, string|bool>>                            $entries Described entries.
	 * @param string                                                            $slug    What the plugin registers names under.
	 * @return void
	 */
	private function report( array $config, array $entries, string $slug ): void {
		$this->log(
			sprintf(
				'%s -> %s/   text domain: %s   slug: %s',
				$config['namespace'],
				trim( $config['root'], '/\\' ),
				$config['text_domain'] ?? '(none)',
				$slug
			)
		);
		$this->log(
			sprintf(
				'Upstream under %1$s/%2$s/, yours under %1$s/',
				trim( $config['root'], '/\\' ),
				Copier::COPIED_SEGMENT
			)
		);

		$this->log( '' );
		$this->log( 'MODULES' );

		foreach ( $entries as $entry ) {
			$this->log(
				sprintf(
					'  %s %-14s %-18s %-22s %-24s%s',
					$entry['installed'] ? ' ' : '·',
					$entry['name'],
					'' === $entry['reads'] ? '—' : $entry['reads'],
					'' === $entry['returns'] ? '—' : $entry['returns'],
					'' === $entry['make'] ? '' : 'wp zt make ' . $entry['make'],
					$entry['declared'] ? '' : '  NOT DECLARED'
				)
			);

			/*
			 * On its own line rather than in the table: it is the answer to a
			 * question the table does not ask, and the one thing someone
			 * opening this repository cold cannot find out any other way.
			 */
			foreach ( '' === $entry['via'] ? array() : explode( ', ', (string) $entry['via'] ) as $via ) {
				$this->log( '      ' . $via );
			}
		}

		$this->log( '' );
		$this->log( '· = installable, not added. `wp zt add <name>` to add one.' );
	}

	/**
	 * What this plugin registers its names under.
	 *
	 * The running instance is asked, because nothing on disk holds the slug. The
	 * slug is the entry file's second constructor argument, or the directory name
	 * when that argument is omitted. The report marks the directory name as
	 * assumed, because a plugin that is not running cannot be asked.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string
	 */
	private function get_slug( string $plugin_root ): string {
		$slug = $this->with( RuntimePlugin::class )->get_slug( $plugin_root );

		return null === $slug
			? basename( rtrim( $plugin_root, '/\\' ) ) . ' (assumed; the plugin is not running)'
			: $slug;
	}

	/**
	 * Each `wp zt make` type, keyed by the directory it writes into.
	 *
	 * The method reads each type off its generator. Every type is one file in
	 * `resources/commands/make/`, and each knows its own word and destination.
	 *
	 * The method requires the files itself and does not use what the CLI module
	 * loaded. Each file returns `new class() extends MakeCommand`. Requiring one
	 * twice makes a second instance and no redeclaration.
	 *
	 * The cost is one extra object, and the method depends on nothing having run
	 * first.
	 *
	 * @param array{namespace: string, root: string} $config The project's zestry.json.
	 * @return array<string, string> Directory => the `make` word writing into it.
	 */
	private function get_make_types( array $config ): array {
		$files = glob( $this->with( Path::class )->get_plugin_path( 'resources/commands/make' ) . '/*.php' );
		$types = array();

		foreach ( false === $files ? array() : $files as $file ) {
			$command = require $file;

			if ( ! $command instanceof MakeCommand ) {
				continue;
			}

			$reflection = new \ReflectionObject( $command );

			$word = $reflection->getMethod( 'get_type' );
			$dir  = $reflection->getMethod( 'get_default_dir' );

			$word->setAccessible( true );
			$dir->setAccessible( true );

			$types[ trim( (string) $dir->invoke( $command, $config ), '/\\' ) ] = (string) $word->invoke( null );
		}

		return $types;
	}

	/**
	 * The directories a module reads by default.
	 *
	 * Every discovery module names its own with a `*_ROOT` constant. The method
	 * reads them and does not repeat them. A module with two roots reports both.
	 *
	 * @param string $module The module's class name in this package.
	 * @return string[]
	 */
	private function get_default_roots( string $module ): array {
		$roots = array();

		foreach ( ( new \ReflectionClass( $module ) )->getConstants() as $name => $value ) {
			if ( is_string( $value ) && 1 === preg_match( '/^\w+_ROOT$/', $name ) ) {
				$roots[] = trim( $value, '/\\' );
			}
		}

		sort( $roots );

		return $roots;
	}

	/**
	 * The intermediate abstract a directory's files all extend, if they do.
	 *
	 * An intermediate abstract is a class between the toolkit's base and each
	 * file, holding what every file shares. The report names it only when every
	 * file in the directory shares the parent.
	 *
	 * @rationale
	 * The method reads the source and never reflects a discovered instance.
	 * Booting a module requires every file in its directory, which runs
	 * arbitrary code in a command that only reports.
	 *
	 * Reading the files also answers for a module that is installed but not
	 * declared.
	 *
	 * @param string   $plugin_root Absolute path to the consuming plugin's root.
	 * @param string[] $bases       The base class names files here may return.
	 * @param string[] $roots       The module's default directories.
	 * @param string   $copied      The namespace the toolkit's own classes were copied under.
	 * @return array<string, array{parent: string, files: int}> Keyed by directory.
	 */
	private function get_intermediates( string $plugin_root, array $bases, array $roots, string $copied ): array {
		$found = array();

		foreach ( $roots as $root ) {
			$directory = Str::join_path( rtrim( $plugin_root, '/\\' ), $root );

			if ( ! is_dir( $directory ) ) {
				continue;
			}

			$files = glob( $directory . '/*.php' );
			$files = false === $files ? array() : $files;

			if ( array() === $files ) {
				continue;
			}

			$parents = array();

			foreach ( $files as $file ) {
				$parents[] = $this->get_extended_class( $file );
			}

			// Counted before filtering, so a file that extends nothing counts as
			// not sharing the parent.
			$named  = array_values( array_filter( $parents ) );
			$unique = array_unique( $named );

			if ( count( $named ) !== count( $files ) || 1 !== count( $unique ) ) {
				continue;
			}

			$parent = (string) reset( $unique );

			/*
			 * The base the files extend anyway is not an intermediate: naming it
			 * repeats the `returns` column. The match uses the short name and the
			 * copied namespace, so the plugin's own `Taxonomy` class still counts.
			 * An unqualified name is the toolkit's.
			 */
			$separator = strrpos( $parent, '\\' );
			$short     = false === $separator ? $parent : substr( $parent, $separator + 1 );

			if ( in_array( $short, $bases, true )
				&& ( $short === $parent || str_starts_with( $parent, $copied . '\\' ) )
			) {
				continue;
			}

			$found[ $root ] = array(
				'parent' => $parent,
				'files'  => count( $files ),
			);
		}

		return $found;
	}

	/**
	 * What one discovered file extends, qualified where the file says so.
	 *
	 * A discovered file is `return new class() extends X`, and `X` is an import
	 * in the same file. The `use` line turns the short name into one worth
	 * printing. A name with no matching import is reported as written.
	 *
	 * @param string $file Absolute path to the file.
	 * @return string|null The class extended, or null when the file extends nothing.
	 */
	private function get_extended_class( string $file ): ?string {
		$source = (string) file_get_contents( $file );

		if ( 1 !== preg_match( '/\bextends\s+([A-Za-z_\\\\][\w\\\\]*)/', $source, $match ) ) {
			return null;
		}

		$short = ltrim( $match[1], '\\' );

		if ( 1 === preg_match( '/^use\s+([\w\\\\]*\\\\' . preg_quote( $short, '/' ) . ')\s*;/m', $source, $import ) ) {
			return $import[1];
		}

		return $short;
	}

	/**
	 * The base classes a file discovered by this module has to return.
	 *
	 * The abstracts living beside it: `Modules/Ajax/` holds `Ajax` and
	 * `AjaxAction`, and the second is the one a discovered file returns. Read
	 * from the directory so a base added later is reported by existing.
	 *
	 * @param string $module The module's class name in this package.
	 * @return string[]
	 */
	private function get_returned_bases( string $module ): array {
		$relative = Copier::get_relative_source( $module );
		$dir      = $this->with( Path::class )->get_plugin_path( 'src/' . $relative );

		if ( ! is_dir( $dir ) ) {
			return array();
		}

		$bases = array();

		$files = glob( $dir . '/*.php' );

		foreach ( false === $files ? array() : $files as $file ) {
			if ( 1 === preg_match( '/^abstract class (\w+)/m', (string) file_get_contents( $file ), $match ) ) {
				$bases[] = $match[1];
			}
		}

		sort( $bases );

		return $bases;
	}
};
