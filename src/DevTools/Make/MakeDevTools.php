<?php

/**
 * DevTools command: `wp zt make devtools`
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Make;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\DevTools\Abstracts\MakeCommand;
use Zestry\WPToolkit\DevTools\Abstracts\ModuleDevTools;
use Zestry\WPToolkit\DevTools\ConsumerPlugin;
use Zestry\WPToolkit\DevTools\Copier;
use Zestry\WPToolkit\DevTools\DevToolsMap;
use Zestry\WPToolkit\DevTools\Formatter;
use Zestry\WPToolkit\DevTools\Tooling;
use Zestry\WPToolkit\DevTools\ZestryConfig;
use Zestry\WPToolkit\Kernel\Helpers\Str;

/**
 * `wp zt make devtools <name>`: generates the development tooling of a module.
 */
final class MakeDevTools extends MakeCommand {

	/**
	 * The folder the tooling classes go in, beside `lib/`.
	 */
	const DEVTOOLS_DIR = 'dev-tools';

	/**
	 * Generate the development tooling of one of your modules.
	 *
	 * The `wp zt` commands ask each module's tooling class about it:
	 *
	 * - `wp zt describe registrations` lists what the module registered.
	 * - `wp zt doctor` reports what is wrong with it on this site.
	 * - `wp zt make` gains the types the module adds.
	 *
	 * The toolkit's modules have theirs. This command writes one for a module of
	 * your own. Each method returns an empty array until you write it.
	 *
	 * The tooling mirrors the module's class under `DevTools`, so two modules
	 * never share one file:
	 *
	 * | Module | Tooling |
	 * | --- | --- |
	 * | `Acme\Plugin\Modules\Reports` | `dev-tools/Modules/ReportsDevTools.php` |
	 * | `Acme\Plugin\Modules\Admin\Reports` | `dev-tools/Modules/Admin/ReportsDevTools.php` |
	 * | `Acme\Plugin\Extras\Modules\Reports` | `dev-tools/Extras/Modules/ReportsDevTools.php` |
	 *
	 * The command also does three things, each only when it is missing:
	 *
	 * - It maps the module to the class in `.dev-tools.config.php`.
	 * - It adds `dev-tools/` to `autoload-dev` in `composer.json`. Run
	 *   `composer dump-autoload` afterwards.
	 * - It adds `/dev-tools` and `/.dev-tools.config.php` to `.distignore`, so no
	 *   release zip carries them. With no `.distignore`, it prints a reminder.
	 *
	 * A module the map already gives another class keeps it, with a warning.
	 *
	 * For a toolkit module's copy, the class extends the toolkit's own tooling,
	 * so its rows, checks and `make` types stay.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The module. `Reports` and `Admin/Reports` mean a class under `Modules`
	 * in your namespace, as `wp zt make module` takes them.
	 *
	 * For a layer's module, give its class in full, such as
	 * `Acme\Plugin\Extras\Modules\Reports`. For a toolkit module, give its copied
	 * class in full to replace its tooling.
	 *
	 * [--yes]
	 * : Overwrite an existing file without asking, for an unattended run.
	 *
	 * ## EXAMPLES
	 *
	 *     # Tooling for lib/Modules/Reports.php.
	 *     $ wp zt make devtools Reports
	 *     Mapped Acme\Plugin\Modules\Reports in .dev-tools.config.php.
	 *     Added autoload-dev: Acme\Plugin\DevTools\ => dev-tools/
	 *     Added /dev-tools and /.dev-tools.config.php to .distignore.
	 *     Success: Created dev-tools/Modules/ReportsDevTools.php
	 *
	 *     # Tooling for a layer's own Reports module.
	 *     $ wp zt make devtools 'Acme\Plugin\Extras\Modules\Reports'
	 *     Success: Created dev-tools/Extras/Modules/ReportsDevTools.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		$problem = self::get_name_problem( (string) ( $args[0] ?? '' ) );

		if ( null !== $problem ) {
			$this->error( $this->plain( $problem ) );
			return;
		}

		parent::handle( $args, $assoc_args );
	}

	/**
	 * The tooling class's name and namespace, and the module it is for.
	 *
	 * @param string $name       The module, as given.
	 * @param array  $assoc_args WP-CLI's named arguments.
	 * @return array<string, string>
	 */
	protected function get_extra_values( string $name, array $assoc_args ): array {
		unset( $assoc_args );

		$resolved = $this->resolve( $name );
		$tools    = $resolved['tools'];
		$split    = (int) \strrpos( $tools, '\\' );

		// A toolkit module's copy keeps what its own tooling does, through `parent::`.
		$parent = $this->get_toolkit_tools( $resolved['module'] ) ?? ModuleDevTools::class;
		$calls  = ModuleDevTools::class !== $parent;

		$class_name = \substr( $tools, $split + 1 );
		$short      = \substr( (string) \strrchr( '\\' . $parent, '\\' ), 1 );

		// A copy's tooling shares its short name with the toolkit's, which the import would clash with.
		$alias = $short === $class_name ? 'Toolkit' . $short : $short;

		return array(
			'class_name'          => $class_name,
			'class_namespace'     => \substr( $tools, 0, $split ),
			'module_class'        => $resolved['module'],
			'module_short'        => \substr( (string) \strrchr( '\\' . $resolved['module'], '\\' ), 1 ),
			'parent_import'       => $alias === $short ? $parent : $parent . ' as ' . $alias,
			'parent_short'        => $alias,
			'registrations_value' => $calls ? 'parent::get_registrations( $module )' : 'array()',
			'problems_value'      => $calls ? 'parent::get_problems( $module )' : 'array()',
			'make_value'          => $calls ? 'parent::get_make_commands()' : 'array()',
		);
	}

	protected function get_stub(): string {
		return 'devtools.php.stub';
	}

	/**
	 * The `dev-tools/` folder, outside `lib/`, so the plugin's autoloader never sees it.
	 *
	 * @param array{namespace: string, root: string} $config The project's zestry.json.
	 * @return string
	 */
	protected function get_default_dir( array $config ): string {
		unset( $config );

		return self::DEVTOOLS_DIR;
	}

	/**
	 * The file that mirrors the module's class, such as `dev-tools/Modules/ReportsDevTools.php`.
	 *
	 * @param string $dir  The type's own destination directory.
	 * @param string $name The module, as given.
	 * @return string
	 */
	protected function get_destination_path( string $dir, string $name ): string {
		return \trim( $dir, '/\\' ) . '/' . $this->resolve( $name )['path'];
	}

	/**
	 * Map the module, and make the class loadable and kept out of the zip.
	 *
	 * @param string                                                          $name        The module, as given.
	 * @param string                                                          $plugin_root Absolute path to the plugin's root.
	 * @param array{namespace: string, root: string, text_domain: string|null} $config      The project's zestry.json.
	 * @return void
	 */
	protected function after_write( string $name, string $plugin_root, array $config ): void {
		$resolved = $this->resolve( $name );

		if ( ! \class_exists( $resolved['module'] ) ) {
			$this->warning( \sprintf( 'No class %s is loaded, so the tooling applies to nothing yet. Check the name.', $resolved['module'] ) );
		}

		$this->map_module( $plugin_root, $resolved['module'], $resolved['tools'] );
		$this->load_from_dev_tools( $plugin_root, \rtrim( $config['namespace'], '\\' ) . '\\DevTools' );
		$this->ignore_in_release( $plugin_root );
		$this->log( 'Run `composer dump-autoload` so Composer can load the class.' );
	}

	/**
	 * A layer holds none of this type's files.
	 *
	 * @return bool
	 */
	protected function supports_layers(): bool {
		return false;
	}

	/**
	 * The module a name means, and the tooling class and file that mirror it.
	 *
	 * @param string $name The module, as given.
	 * @return array{module: string, tools: string, path: string}
	 */
	private function resolve( string $name ): array {
		$config    = $this->with( ZestryConfig::class )->read( $this->with( ConsumerPlugin::class )->get_plugin_root() );
		$namespace = \rtrim( $config['namespace'], '\\' );
		$given     = \str_replace( '/', '\\', \trim( $name, '/\\' ) );

		// This package's name for a module means the plugin's copy of it.
		if ( Copier::get_relative_class( $given ) !== $given ) {
			$given = Copier::get_target_namespace( $namespace ) . '\\' . Copier::get_relative_class( $given );
		}

		$module   = \str_starts_with( $given, $namespace . '\\' ) ? $given : $namespace . '\\Modules\\' . $given;
		$relative = \substr( $module, \strlen( $namespace ) + 1 );

		return array(
			'module' => $module,
			'tools'  => $namespace . '\\DevTools\\' . $relative . 'DevTools',
			'path'   => \str_replace( '\\', '/', $relative ) . 'DevTools.php',
		);
	}

	/**
	 * Add the module's entry to `.dev-tools.config.php`, writing the file when absent.
	 *
	 * An existing file is yours. It is read to see what it maps, and a `::class`
	 * name in it loads no class.
	 *
	 * A module it already maps keeps its class. Otherwise the entry goes after
	 * the `'modules' => array(` line. A file shaped another way gets the line
	 * printed instead.
	 *
	 * @param string $plugin_root Absolute path to the plugin's root.
	 * @param string $module      The module class.
	 * @param string $tools       The tooling class.
	 * @return void
	 */
	private function map_module( string $plugin_root, string $module, string $tools ): void {
		$file  = Str::join_path( $plugin_root, DevToolsMap::CONFIG_FILE );
		$entry = \sprintf( "\t\t\\%s::class => \\%s::class,\n", $module, $tools );

		if ( ! \is_file( $file ) ) {
			\file_put_contents(
				$file,
				"<?php\n\n/**\n * The development tooling of this plugin's modules, for the `wp zt` commands.\n *\n * Never shipped: `.distignore` leaves it out of the release zip.\n */\n\n"
					. "declare( strict_types=1 );\n\nreturn array(\n\t'modules' => array(\n" . $entry . "\t),\n);\n"
			);
		} else {
			try {
				$config = require $file;
			} catch ( \Throwable $exception ) {
				$this->warning( \sprintf( '%1$s cannot be read (%2$s). Fix it, then add this line under `modules`: %3$s', DevToolsMap::CONFIG_FILE, $exception->getMessage(), \trim( $entry ) ) );
				return;
			}

			$mapped  = \is_array( $config ) && \is_array( $config['modules'] ?? null ) ? $config['modules'] : array();
			$package = $this->get_package_class( $module );
			$before  = $mapped[ $module ] ?? ( null === $package ? null : ( $mapped[ $package ] ?? $mapped[ '\\' . $package ] ?? null ) );
			$before  = null === $before ? null : \ltrim( (string) $before, '\\' );

			if ( $tools === $before ) {
				$this->log( \sprintf( '%s is already mapped in %s.', $module, DevToolsMap::CONFIG_FILE ) );
				return;
			}

			if ( null !== $before ) {
				$this->warning(
					\sprintf(
						'%1$s already maps %2$s to %3$s, so the new class is not used. Map it to %4$s to use it.',
						DevToolsMap::CONFIG_FILE,
						$module,
						$before,
						$tools
					)
				);
				return;
			}

			$source  = (string) \file_get_contents( $file );
			$updated = \preg_replace( "/('modules'\\s*=>\\s*array\\(\\s*\\n)/", '$1' . \addcslashes( $entry, '\\$' ), $source, 1, $count );

			if ( 1 !== $count ) {
				$this->warning( \sprintf( 'Add this line under `modules` in %s: %s', DevToolsMap::CONFIG_FILE, \trim( $entry ) ) );
				return;
			}

			\file_put_contents( $file, (string) $updated );
		}

		$this->with( Formatter::class )->format( $plugin_root, array( $file ) );
		$this->log( \sprintf( 'Mapped %s in %s.', $module, DevToolsMap::CONFIG_FILE ) );
	}

	/**
	 * Declare the `DevTools` prefix in `autoload-dev`, or warn when it points elsewhere.
	 *
	 * @param string $plugin_root Absolute path to the plugin's root.
	 * @param string $prefix      The prefix, such as `Acme\Plugin\DevTools`.
	 * @return void
	 */
	private function load_from_dev_tools( string $plugin_root, string $prefix ): void {
		if ( $this->with( Tooling::class )->add_composer_autoload_dev( $plugin_root, $prefix, self::DEVTOOLS_DIR ) ) {
			$this->log( 'Added autoload-dev: ' . $prefix . '\\ => ' . self::DEVTOOLS_DIR . '/' );
			return;
		}

		$composer = \json_decode( (string) @\file_get_contents( Str::join_path( $plugin_root, 'composer.json' ) ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an absent file is answered below.
		$current  = \is_array( $composer ) ? ( $composer['autoload-dev']['psr-4'][ $prefix . '\\' ] ?? null ) : null;

		if ( null === $current ) {
			$this->warning( \sprintf( 'Add `"%s\\\\": "%s/"` to autoload-dev in composer.json, so Composer can load the class.', \str_replace( '\\', '\\\\', $prefix ), self::DEVTOOLS_DIR ) );
			return;
		}

		if ( \trim( (string) ( \is_array( $current ) ? \reset( $current ) : $current ), '/' ) !== self::DEVTOOLS_DIR ) {
			$this->warning(
				\sprintf( 'composer.json loads %1$s\\ from %2$s, so the class in %3$s/ is never found. Point the prefix at %3$s/.', $prefix, \is_array( $current ) ? \implode( ', ', $current ) : $current, self::DEVTOOLS_DIR )
			);
		}
	}

	/**
	 * Add `/dev-tools` to `.distignore`, when there is one and it lacks the line.
	 *
	 * @param string $plugin_root Absolute path to the plugin's root.
	 * @return void
	 */
	private function ignore_in_release( string $plugin_root ): void {
		$file = Str::join_path( $plugin_root, '.distignore' );

		if ( ! \is_file( $file ) ) {
			$this->log( 'No .distignore here. Leave `dev-tools/` and `.dev-tools.config.php` out of your release zip.' );
			return;
		}

		$lines = \array_map( 'trim', (array) \file( $file ) );
		$added = array();

		// A plugin set up before the map existed has no line for it.
		foreach ( array( self::DEVTOOLS_DIR, DevToolsMap::CONFIG_FILE ) as $entry ) {
			if ( ! \in_array( '/' . $entry, $lines, true ) && ! \in_array( $entry, $lines, true ) ) {
				$added[] = '/' . $entry;
			}
		}

		if ( array() === $added ) {
			return;
		}

		$source = (string) \file_get_contents( $file );

		\file_put_contents( $file, \rtrim( $source, "\n" ) . "\n" . \implode( "\n", $added ) . "\n" );
		$this->log( 'Added ' . \implode( ' and ', $added ) . ' to .distignore.' );
	}

	/**
	 * The toolkit's tooling of a module, when the module is a copy of the toolkit's.
	 *
	 * @param string $module The module's class, in the plugin.
	 * @return class-string<ModuleDevTools>|null
	 */
	private function get_toolkit_tools( string $module ): ?string {
		$package = $this->get_package_class( $module );

		if ( null === $package ) {
			return null;
		}

		// Beside this class's folder, whichever plugin built it: the map belongs to the package.
		$map = require \dirname( __DIR__ ) . '/devtools.php';

		return \is_array( $map ) && isset( $map[ $package ] ) ? (string) $map[ $package ] : null;
	}

	/**
	 * This package's name for a module the plugin copied, or null for its own.
	 *
	 * @param string $module The module's class, in the plugin.
	 * @return string|null Such as `Zestry\WPToolkit\Modules\Cron\Cron`.
	 */
	private function get_package_class( string $module ): ?string {
		$config = $this->with( ZestryConfig::class )->read( $this->with( ConsumerPlugin::class )->get_plugin_root() );
		$copied = Copier::get_target_namespace( \rtrim( $config['namespace'], '\\' ) ) . '\\';

		if ( ! \str_starts_with( $module, $copied ) ) {
			return null;
		}

		return Copier::get_source_class( \substr( $module, \strlen( $copied ) ) );
	}

	/**
	 * Says why a name cannot be a module's class name, or returns null.
	 *
	 * The name becomes a class name in the map, which every `wp` command in the
	 * plugin reads. One that is not a class name would break all of them.
	 * `make module --with-devtools` asks this before it writes anything.
	 *
	 * @param string $name The name, as given on the command line.
	 * @return string|null
	 */
	public static function get_name_problem( string $name ): ?string {
		$given = \trim( (string) \preg_replace( '/\.php$/', '', $name ), '/\\' );

		foreach ( '' === $given ? array() : (array) \preg_split( '#[/\\\\]#', $given ) as $segment ) {
			if ( 1 !== \preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $segment ) ) {
				return \sprintf( '"%s" is not a class name. Use letters, digits and _, and start each part with a letter.', (string) $segment );
			}
		}

		return null;
	}

	/**
	 * The `wp zt make <type>` word.
	 *
	 * @return string
	 */
	public static function get_type(): string {
		return 'devtools';
	}
}
