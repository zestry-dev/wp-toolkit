<?php

/**
 * Devtool command: `wp zt describe`.
 *
 * Reports what this plugin is made of -- what is installed, what is declared,
 * where each module looks and what a file there has to return. Reads only.
 */

declare( strict_types=1 );

use Zestry\WPToolkit\Kernel\Helpers\Str;
use Zestry\WPToolkit\DevTools\BootstrapFile;
use Zestry\WPToolkit\DevTools\ConsumerPlugin;
use Zestry\WPToolkit\DevTools\Copier;
use Zestry\WPToolkit\DevTools\DevToolsMap;
use Zestry\WPToolkit\DevTools\ZestryConfig;
use Zestry\WPToolkit\DevTools\RuntimePlugin;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Layers;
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
	 * The command derives all of it from your `zestry.json`, your `bootstrap.php`
	 * and the classes on disk. It describes the plugin you have.
	 *
	 * `--format=json` gives the same answer for a script or an agent.
	 *
	 * The command edits no file and builds no module.
	 *
	 * The layers and the registrations come from the running plugin. Run the
	 * command where the plugin is active. Otherwise those two parts say they are
	 * unknown.
	 *
	 * Each registration row has a `layer` field. The report prints a layer's name
	 * after the file when it is not `base`.
	 *
	 * A module built after WP-CLI starts, such as on `admin_init`, shows no
	 * registrations.
	 *
	 * The modules report has one row per module. The columns are the module, its
	 * directory, the class a file there returns, and the command that makes one.
	 *
	 * ## WHAT IT CANNOT TELL YOU
	 *
	 * A module marked `configured` has setup code in `bootstrap.php`, a function
	 * after the class name. The command does not run it, so it cannot say what the
	 * code changes. The report says where to look.
	 *
	 * ## OPTIONS
	 *
	 * [<section>]
	 * : Only one part of the report. Without it, the report has all three, and
	 * the other formats print `modules`:
	 *
	 * - `modules`: what is installed, and where each module looks;
	 * - `layers`: the plugin's layers;
	 * - `registrations`: what each module registered, such as routes and pages.
	 * ---
	 * options:
	 *   - modules
	 *   - layers
	 *   - registrations
	 * ---
	 *
	 * [--module=<name>]
	 * : Only this module, such as `rest-api`. The report then leaves the layers
	 * out, which belong to the whole plugin.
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
	 *       admin-pages    resources/admin-pages/     AdminPage     wp zt make page
	 *       ajax           resources/actions/         AjaxAction    wp zt make action
	 *       cli            resources/commands/        Command       wp zt make command
	 *       cron           resources/schedules/       Schedule      wp zt make schedule   NOT DECLARED
	 *       fields         resources/fields/          Field         wp zt make field
	 *           resources/fields/ 40 files via Acme\Plugin\Abstracts\EntityField
	 *       path           —
	 *       rest-api       resources/routes/          Route         wp zt make route
	 *       views          resources/views/
	 *
	 *     · = installable, not added. `wp zt add <name>` to add one.
	 *
	 *     LAYERS
	 *       base           the plugin folder
	 *       extras         extras/          priority 10, overrides 1 path
	 *
	 *     REGISTRATIONS
	 *       rest-api
	 *         route        GET /acme-plugin/v1/widgets       resources/routes/get-widgets.php
	 *         route        POST /acme-plugin/v1/widgets      extras/resources/routes/save.php  (extras)
	 *       admin-pages
	 *         page         acme-plugin_settings              "Settings", manage_options
	 *
	 *     # Only the REST routes.
	 *     $ wp zt describe registrations --module=rest-api --format=csv
	 *     module,kind,name,detail,layer,file
	 *     rest-api,route,"GET /acme-plugin/v1/widgets",,base,resources/routes/get-widgets.php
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
		$section     = (string) ( $args[0] ?? '' );
		$only_module = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'module', '' );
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

		if ( '' !== $only_module && ! isset( array_column( $entries, 'name', 'name' )[ $only_module ] ) && ! $this->is_own_module( $plugin_root, $config, $only_module ) ) {
			$this->error( sprintf( 'No module is named "%s". `wp zt describe modules` lists them.', $only_module ) );
			return;
		}

		if ( '' !== $only_module ) {
			$entries = array_values(
				array_filter(
					$entries,
					static function ( array $entry ) use ( $only_module ): bool {
						return $entry['name'] === $only_module;
					}
				)
			);

			if ( 'layers' === $section ) {
				$this->warning( 'The layers belong to the whole plugin, so `--module` does not apply to them.' );
			}
		}

		if ( 'report' === $format ) {
			if ( '' === $section || 'modules' === $section ) {
				$this->report( $config, $entries, $this->get_slug( $plugin_root ) );
			}

			// One module's report leaves the layers out, as they belong to the whole plugin.
			if ( ( '' === $section && '' === $only_module ) || 'layers' === $section ) {
				$this->report_layers( $plugin_root );
			}

			if ( '' === $section || 'registrations' === $section ) {
				$this->report_registrations( $plugin_root, $config, $only_module );
			}

			return;
		}

		if ( 'layers' === $section || 'registrations' === $section ) {
			if ( null === $this->get_running_layers( $plugin_root ) ) {
				$this->error( sprintf( 'The plugin is not running, so its %s are unknown. Activate it, then run this again.', $section ) );
				return;
			}

			$rows = 'layers' === $section
				? $this->get_layer_rows( $plugin_root )
				: $this->get_registration_rows( $plugin_root, $config, $only_module );

			\WP_CLI\Utils\format_items(
				$format,
				$rows,
				'layers' === $section
					? array( 'name', 'applied', 'dir', 'priority', 'add_on', 'requires', 'override_paths', 'remove_paths', 'override_modules', 'remove_modules', 'reason' )
					: array( 'module', 'kind', 'name', 'detail', 'layer', 'file' )
			);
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
		$makers    = $this->get_make_types( $plugin_root, $config );

		$entries = array();

		foreach ( $registry as $name => $entry ) {
			$relative = trim( $config['root'], '/\\' ) . '/' . Copier::COPIED_SEGMENT . '/' . Copier::get_relative_source( $entry['source'] );
			$is_dir   = ! str_ends_with( $relative, '.php' );
			// A single-file module's relative path already ends in `.php`.
			$on_disk = $is_dir ? $relative . '/' . basename( $relative ) . '.php' : $relative;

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
	 * Print the plugin's layers, applied and skipped.
	 *
	 * @param string $plugin_root Absolute path to the plugin root.
	 * @return void
	 */
	private function report_layers( string $plugin_root ): void {
		$this->log( '' );
		$this->log( 'LAYERS' );

		if ( null === $this->get_running_layers( $plugin_root ) ) {
			$this->log( '  Unknown: the plugin is not running. Activate it to see its layers.' );
			return;
		}

		foreach ( $this->get_layer_rows( $plugin_root ) as $row ) {
			if ( ! $row['applied'] ) {
				$this->log( sprintf( '  %-14s %-16s skipped: %s', $row['name'], $row['dir'], $row['reason'] ) );
				continue;
			}

			$changes = array_filter(
				array(
					'priority ' . $row['priority'],
					$row['add_on'] ? 'add-on' : '',
					'' === $row['requires'] ? '' : 'requires ' . $row['requires'],
					$this->count_of( 'overrides', $row['override_paths'], 'path' ),
					$this->count_of( 'removes', $row['remove_paths'], 'path' ),
					$this->count_of( 'overrides', $row['override_modules'], 'module' ),
					$this->count_of( 'removes', $row['remove_modules'], 'module' ),
				)
			);

			$this->log(
				Layers::BASE === $row['name']
					? sprintf( '  %-14s the plugin folder', $row['name'] )
					: sprintf( '  %-14s %-16s %s', $row['name'], $row['dir'], implode( ', ', $changes ) )
			);
		}
	}

	/**
	 * Print what each module registered, grouped by module.
	 *
	 * @param string                                 $plugin_root Absolute path to the plugin root.
	 * @param array{namespace: string, root: string} $config      The project's zestry.json.
	 * @param string                                 $only_module A module's name, or empty for all.
	 * @return void
	 */
	private function report_registrations( string $plugin_root, array $config, string $only_module ): void {
		$this->log( '' );
		$this->log( 'REGISTRATIONS' );

		if ( null === $this->get_running_layers( $plugin_root ) ) {
			$this->log( '  Unknown: the plugin is not running. Activate it to see what it registers.' );
			return;
		}

		$rows = $this->get_registration_rows( $plugin_root, $config, $only_module );

		if ( array() === $rows ) {
			$this->log( '  Nothing yet.' );
			return;
		}

		$module = null;

		foreach ( $rows as $row ) {
			if ( $row['module'] !== $module ) {
				$module = $row['module'];
				$this->log( '  ' . $module );
			}

			$this->log(
				rtrim(
					sprintf(
						'    %-14s %-34s %-28s %s%s',
						$row['kind'],
						$row['name'],
						$row['detail'],
						$row['file'],
						Layers::BASE === $row['layer'] || '' === $row['layer'] ? '' : '  (' . $row['layer'] . ')'
					)
				)
			);
		}
	}

	/**
	 * One row per layer, applied first in layer order, then the skipped ones.
	 *
	 * @param string $plugin_root Absolute path to the plugin root.
	 * @return array<int, array<string, string|int|bool>>
	 */
	private function get_layer_rows( string $plugin_root ): array {
		$layers = $this->get_running_layers( $plugin_root );
		$rows   = array();

		foreach ( $layers->get_applied() as $name => $layer ) {
			$rows[] = array(
				'name'             => (string) $name,
				'applied'          => true,
				'dir'              => $this->get_shown_dir( $plugin_root, $layer->get_dir() ),
				'priority'         => $layer->get_priority(),
				'add_on'           => ! $layer->is_inside(),
				'requires'         => (string) $layer->get_requires(),
				'override_paths'   => implode( ', ', $layer->get_overridden_paths() ),
				'remove_paths'     => implode( ', ', $layer->get_removed_paths() ),
				'override_modules' => implode( ', ', $layer->get_overridden_modules() ),
				'remove_modules'   => implode( ', ', $layer->get_removed_modules() ),
				'reason'           => '',
			);
		}

		foreach ( $layers->get_skipped() as $skipped ) {
			$rows[] = array(
				'name'             => $skipped['name'],
				'applied'          => false,
				'dir'              => $this->get_shown_dir( $plugin_root, $skipped['dir'] ),
				'priority'         => '',
				'add_on'           => '',
				'requires'         => '',
				'override_paths'   => '',
				'remove_paths'     => '',
				'override_modules' => '',
				'remove_modules'   => '',
				'reason'           => $skipped['reason'],
			);
		}

		return $rows;
	}

	/**
	 * One row per name a module registered, grouped by module.
	 *
	 * Each module's tooling lists its own. This method adds the module's name,
	 * and turns each file into its layer and a path relative to the plugin.
	 *
	 * @param string                                 $plugin_root Absolute path to the plugin root.
	 * @param array{namespace: string, root: string} $config      The project's zestry.json.
	 * @param string                                 $only_module A module's name, or empty for all.
	 * @return array<int, array{module: string, kind: string, name: string, detail: string, layer: string, file: string}>
	 */
	private function get_registration_rows( string $plugin_root, array $config, string $only_module ): array {
		$dirs = array();

		foreach ( $this->get_running_layers( $plugin_root )->get_applied() as $name => $layer ) {
			$dirs[ (string) $name ] = rtrim( wp_normalize_path( $layer->get_dir() ), '/' ) . '/';
		}

		// Longest first, so a layer inside the plugin folder wins over the plugin.
		uasort(
			$dirs,
			static function ( string $a, string $b ): int {
				return strlen( $b ) <=> strlen( $a );
			}
		);

		$rows = array();

		try {
			$tools = $this->with( DevToolsMap::class )->get_live_tools( $plugin_root );
		} catch ( \RuntimeException $exception ) {
			$this->warning( $exception->getMessage() );
			return $rows;
		}

		foreach ( $tools as $class_name => $live ) {
			$module = $this->get_module_name( $class_name, $config );

			if ( '' !== $only_module && $only_module !== $module ) {
				continue;
			}

			// A module copied before its tooling was written may lack what the tooling calls.
			try {
				$registrations = $live['tools']->get_registrations( $live['module'] );
			} catch ( \Throwable $exception ) {
				$this->warning( sprintf( 'The registrations of %1$s cannot be listed: %2$s', $module, $exception->getMessage() ) );
				continue;
			}

			foreach ( $registrations as $row ) {
				[ $layer, $file ] = $this->get_layer_of( $plugin_root, $dirs, $row['file'] );

				$rows[] = array(
					'module' => $module,
					'kind'   => $row['kind'],
					'name'   => $row['name'],
					'detail' => $row['detail'],
					'layer'  => $layer,
					'file'   => $file,
				);
			}
		}

		return $rows;
	}

	/**
	 * The name the commands use for a module: its registry name, or its own.
	 *
	 * @param string                                 $class_name The plugin's class name for the module.
	 * @param array{namespace: string, root: string} $config     The project's zestry.json.
	 * @return string Such as `rest-api`, or `installs/reports` for the plugin's own `Modules\Installs\Reports`.
	 */
	private function get_module_name( string $class_name, array $config ): string {
		$copied = Copier::get_target_namespace( $config['namespace'] ) . '\\';

		foreach ( $this->get_registry() as $name => $entry ) {
			$relative = Copier::get_relative_class( $entry['source'] );

			if ( $class_name === $entry['source'] || $class_name === $copied . $relative ) {
				return (string) $name;
			}
		}

		/*
		 * A module of the plugin's own is named by its path under the plugin's
		 * namespace, less a leading `Modules`. Two modules sharing a short name,
		 * such as `Installs\Reports` and `Activation\Reports`, stay apart.
		 */
		$namespace = rtrim( $config['namespace'], '\\' ) . '\\';
		$relative  = str_starts_with( $class_name, $namespace ) ? substr( $class_name, strlen( $namespace ) ) : $class_name;
		$segments  = explode( '\\', (string) preg_replace( '/^Modules\\\\/', '', $relative ) );

		if ( ! str_starts_with( $class_name, $namespace ) ) {
			$segments = array( (string) end( $segments ) );
		}

		return implode( '/', array_map( array( Str::class, 'kebab' ), $segments ) );
	}

	/**
	 * Whether a name is one of the plugin's own modules with tooling.
	 *
	 * @param string                                 $plugin_root Absolute path to the plugin root.
	 * @param array{namespace: string, root: string} $config      The project's zestry.json.
	 * @param string                                 $name        The name asked for.
	 * @return bool
	 */
	private function is_own_module( string $plugin_root, array $config, string $name ): bool {
		try {
			$map = $this->with( DevToolsMap::class )->get_plugin_map( $plugin_root );
		} catch ( \RuntimeException $exception ) {
			unset( $exception );
			return false;
		}

		foreach ( array_keys( $map ) as $class_name ) {
			if ( $this->get_module_name( $class_name, $config ) === $name ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The layer a file is in, and its path relative to the plugin.
	 *
	 * A file in an add-on keeps its absolute path, as it is not in the plugin.
	 *
	 * @param string                $plugin_root Absolute path to the plugin root.
	 * @param array<string, string> $dirs        Each layer's folder, longest first.
	 * @param string                $file        An absolute path, or empty.
	 * @return array{0: string, 1: string} The layer, or empty, and the path.
	 */
	private function get_layer_of( string $plugin_root, array $dirs, string $file ): array {
		if ( '' === $file ) {
			return array( '', '' );
		}

		$file = wp_normalize_path( $file );

		foreach ( $dirs as $layer => $dir ) {
			if ( str_starts_with( $file, $dir ) ) {
				return array( $layer, $this->get_shown_dir( $plugin_root, $file ) );
			}
		}

		return array( '', $this->get_shown_dir( $plugin_root, $file ) );
	}

	/**
	 * A path as the report shows it: relative inside the plugin, absolute outside.
	 *
	 * @param string $plugin_root Absolute path to the plugin root.
	 * @param string $path        An absolute path.
	 * @return string
	 */
	private function get_shown_dir( string $plugin_root, string $path ): string {
		$root = rtrim( wp_normalize_path( $plugin_root ), '/' ) . '/';
		$path = wp_normalize_path( $path );

		return str_starts_with( $path . '/', $root ) ? (string) substr( $path, strlen( $root ) ) : $path;
	}

	/**
	 * A count for the layer summary, such as `overrides 2 paths`, or empty.
	 *
	 * @param string $verb  What the layer does.
	 * @param string $joined The entries, joined by commas.
	 * @param string $noun  What an entry is.
	 * @return string
	 */
	private function count_of( string $verb, string $joined, string $noun ): string {
		$count = '' === $joined ? 0 : count( explode( ', ', $joined ) );

		return 0 === $count ? '' : sprintf( '%s %d %s%s', $verb, $count, $noun, 1 === $count ? '' : 's' );
	}

	/**
	 * The running plugin's layers, or null when there are none to read.
	 *
	 * A plugin copied before layers existed has no `get_layers()`. It is
	 * reported as not running, as nothing live can be read from it.
	 *
	 * @param string $plugin_root Absolute path to the plugin root.
	 * @return object|null The plugin's `Layers`.
	 */
	private function get_running_layers( string $plugin_root ): ?object {
		$running = $this->with( RuntimePlugin::class )->get( $plugin_root );

		return null !== $running && method_exists( $running, 'get_layers' ) ? $running->get_layers() : null;
	}

	/**
	 * The toolkit's registry, normalized.
	 *
	 * @return array<string, array{source: string, depends: string[], requires: string|null}>
	 */
	private function get_registry(): array {
		return Copier::normalize_registry( require $this->with( Path::class )->get_plugin_path( 'src/DevTools/registry.php' ) );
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
	 * The types are the ones the DevTools map lists, so a type a plugin adds
	 * shows here too. Each knows its own destination.
	 *
	 * @param string                                 $plugin_root Absolute path to the plugin root.
	 * @param array{namespace: string, root: string} $config      The project's zestry.json.
	 * @return array<string, string> Directory => the `make` word writing into it.
	 */
	private function get_make_types( string $plugin_root, array $config ): array {
		try {
			$commands = $this->with( DevToolsMap::class )->get_make_commands( $plugin_root );
		} catch ( \Throwable $exception ) {
			$this->warning( $exception->getMessage() );
			$commands = $this->with( DevToolsMap::class )->get_make_commands( null );
		}

		$types = array();

		foreach ( $commands as $type => $class_name ) {
			try {
				$dir = new \ReflectionMethod( $class_name, 'get_default_dir' );
				$dir->setAccessible( true );
				$dir = trim( (string) $dir->invoke( new $class_name(), $config ), '/\\' );
			} catch ( \Throwable $exception ) {
				$this->warning( sprintf( '`make %1$s` cannot say where it writes: %2$s', $type, $exception->getMessage() ) );
				continue;
			}

			// Two types may write into one folder, such as a plugin's own beside the toolkit's.
			$types[ $dir ] = isset( $types[ $dir ] ) ? $types[ $dir ] . ', ' . $type : $type;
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
