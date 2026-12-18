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
use Zestry\WPToolkit\DevTools\ConsumerPlugin;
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
	 * - It adds `/dev-tools` to `.distignore`, so no release zip carries it.
	 *
	 * A module the map already gives another class keeps it, with a warning.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The module. `Reports` and `Admin/Reports` mean a class under `Modules`
	 * in your namespace, as `wp zt make module` takes them. Give any other
	 * module's class in full, such as a layer's, or a toolkit module's copy to
	 * replace its tooling.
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
	 *     Added /dev-tools to .distignore.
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
		// The name becomes a class name in the map, which every `wp` command in
		// the plugin reads. One that is not a class name would break all of them.
		$given = \trim( (string) \preg_replace( '/\.php$/', '', (string) ( $args[0] ?? '' ) ), '/\\' );

		foreach ( '' === $given ? array() : (array) \preg_split( '#[/\\\\]#', $given ) as $segment ) {
			if ( 1 !== \preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $segment ) ) {
				$this->error(
					\sprintf(
						'"%s" is not a class name. Use letters, digits and _, and start each part with a letter.',
						$this->plain( (string) $segment )
					)
				);
				return;
			}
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

		return array(
			'class_name'      => \substr( $tools, $split + 1 ),
			'class_namespace' => \substr( $tools, 0, $split ),
			'module_class'    => $resolved['module'],
			'module_short'    => \substr( (string) \strrchr( '\\' . $resolved['module'], '\\' ), 1 ),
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
	 * The module a name means, and the tooling class and file that mirror it.
	 *
	 * @param string $name The module, as given.
	 * @return array{module: string, tools: string, path: string}
	 */
	private function resolve( string $name ): array {
		$config    = $this->with( ZestryConfig::class )->read( $this->with( ConsumerPlugin::class )->get_plugin_root() );
		$namespace = \rtrim( $config['namespace'], '\\' );
		$given     = \str_replace( '/', '\\', \trim( $name, '/\\' ) );
		$module    = \str_starts_with( $given, $namespace . '\\' ) ? $given : $namespace . '\\Modules\\' . $given;
		$relative  = \substr( $module, \strlen( $namespace ) + 1 );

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

			$mapped = \is_array( $config ) && \is_array( $config['modules'] ?? null ) ? $config['modules'] : array();
			$before = isset( $mapped[ $module ] ) ? \ltrim( (string) $mapped[ $module ], '\\' ) : null;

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
	 * The `wp zt make <type>` word.
	 *
	 * @return string
	 */
	public static function get_type(): string {
		return 'devtools';
	}
}
