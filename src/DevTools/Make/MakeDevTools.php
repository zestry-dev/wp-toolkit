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
use Zestry\WPToolkit\DevTools\DevToolsMap;
use Zestry\WPToolkit\DevTools\Formatter;
use Zestry\WPToolkit\DevTools\Tooling;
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
	 * The module the tooling is for, read in {@see get_extra_values()}.
	 *
	 * @var string
	 */
	private string $module_class = '';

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
	 * your own, at `dev-tools/{name}DevTools.php`. Each method returns an empty
	 * array until you write it.
	 *
	 * The command also does three things, each only when it is missing:
	 *
	 * - It maps the module to the class in `.dev-tools.config.php`.
	 * - It adds `dev-tools/` to `autoload-dev` in `composer.json`. Run
	 *   `composer dump-autoload` afterwards.
	 * - It adds `/dev-tools` to `.distignore`, so no release zip carries it.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The module's class name, as `wp zt make module` took it, e.g. `Reports`.
	 * The class is `Modules\Reports` in your namespace.
	 *
	 * [--class=<class>]
	 * : The module's full class name, for a module outside `lib/Modules/`. Name a
	 * toolkit module's copied class to replace its tooling.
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
	 *     Success: Created dev-tools/ReportsDevTools.php
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}

	/**
	 * The tooling class's name and namespace, and the module it is for.
	 *
	 * @param string $name       The module's class name, as given.
	 * @param array  $assoc_args WP-CLI's named arguments.
	 * @return array<string, string>
	 */
	protected function get_extra_values( string $name, array $assoc_args ): array {
		$segments = $this->get_name_segments( $name );
		$short    = (string) \array_pop( $segments );
		$module   = $this->get_flag( $assoc_args, 'class', null );

		$this->module_class = \ltrim( $module ?? $this->get_generated_namespace( $segments ) . '\\' . $short, '\\' );

		return array(
			'class_name'      => $short . 'DevTools',
			'class_namespace' => $this->get_tools_namespace( $segments ),
			'module_class'    => $this->module_class,
			'module_short'    => \substr( (string) \strrchr( '\\' . $this->module_class, '\\' ), 1 ),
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
	 * `dev-tools/{Name}DevTools.php`, nested as the name is.
	 *
	 * @param string $dir  The type's own destination directory.
	 * @param string $name The module's class name, as given.
	 * @return string
	 */
	protected function get_destination_path( string $dir, string $name ): string {
		return \trim( $dir, '/\\' ) . '/' . \str_replace( '\\', '/', \trim( $name, '/\\' ) ) . 'DevTools.php';
	}

	/**
	 * Map the module, and make the class loadable and kept out of the zip.
	 *
	 * @param string                                                          $name        The module's class name, as given.
	 * @param string                                                          $plugin_root Absolute path to the plugin's root.
	 * @param array{namespace: string, root: string, text_domain: string|null} $config      The project's zestry.json.
	 * @return void
	 */
	protected function after_write( string $name, string $plugin_root, array $config ): void {
		$segments = $this->get_name_segments( $name );
		$short    = (string) \array_pop( $segments );

		if ( ! \class_exists( $this->module_class ) ) {
			$this->warning( \sprintf( 'No class %s is loaded, so the tooling applies to nothing yet. Check the name, or pass --class.', $this->module_class ) );
		}

		$this->map_module( $plugin_root, $this->get_tools_namespace( $segments ) . '\\' . $short . 'DevTools' );

		$prefix = \rtrim( $config['namespace'], '\\' ) . '\\DevTools';

		if ( $this->with( Tooling::class )->add_composer_autoload_dev( $plugin_root, $prefix, self::DEVTOOLS_DIR ) ) {
			$this->log( 'Added autoload-dev: ' . $prefix . '\\ => ' . self::DEVTOOLS_DIR . '/' );
		}

		$this->ignore_in_release( $plugin_root );
		$this->log( 'Run `composer dump-autoload` so Composer can load the class.' );
	}

	/**
	 * The tooling class's namespace: `DevTools` where the module's has `Modules`.
	 *
	 * @param string[] $segments The namespace segments given before the class name.
	 * @return string Such as `Acme\Plugin\DevTools\Services`.
	 */
	private function get_tools_namespace( array $segments ): string {
		$modules = $this->get_generated_namespace( array() );
		$nested  = $this->get_generated_namespace( $segments );

		return \substr( $modules, 0, -\strlen( '\\Modules' ) ) . '\\DevTools' . \substr( $nested, \strlen( $modules ) );
	}

	/**
	 * Add the module's entry to `.dev-tools.config.php`, writing the file when absent.
	 *
	 * An existing file is yours, so the entry goes after its `'modules' => array(`
	 * line. A file shaped otherwise is left alone, and the line to add is printed.
	 *
	 * @param string $plugin_root Absolute path to the plugin's root.
	 * @param string $tools       The tooling class.
	 * @return void
	 */
	private function map_module( string $plugin_root, string $tools ): void {
		$file  = Str::join_path( $plugin_root, DevToolsMap::CONFIG_FILE );
		$entry = \sprintf( "\t\t\\%s::class => \\%s::class,\n", $this->module_class, $tools );

		if ( ! \is_file( $file ) ) {
			\file_put_contents(
				$file,
				"<?php\n\n/**\n * The development tooling of this plugin's modules, for the `wp zt` commands.\n *\n * Never shipped: `.distignore` leaves it out of the release zip.\n */\n\n"
					. "declare( strict_types=1 );\n\nreturn array(\n\t'modules' => array(\n" . $entry . "\t),\n);\n"
			);
		} else {
			$source = (string) \file_get_contents( $file );

			if ( \str_contains( $source, $this->module_class . '::class' ) ) {
				$this->log( \sprintf( '%s is already mapped in %s.', $this->module_class, DevToolsMap::CONFIG_FILE ) );
				return;
			}

			$updated = \preg_replace( "/('modules'\\s*=>\\s*array\\(\\s*\\n)/", '$1' . \addcslashes( $entry, '\\$' ), $source, 1, $count );

			if ( 1 !== $count ) {
				$this->warning( \sprintf( 'Add this line under `modules` in %s: %s', DevToolsMap::CONFIG_FILE, \trim( $entry ) ) );
				return;
			}

			\file_put_contents( $file, (string) $updated );
		}

		$this->with( Formatter::class )->format( $plugin_root, array( $file ) );
		$this->log( \sprintf( 'Mapped %s in %s.', $this->module_class, DevToolsMap::CONFIG_FILE ) );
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

		if ( \in_array( '/' . self::DEVTOOLS_DIR, $lines, true ) || \in_array( self::DEVTOOLS_DIR, $lines, true ) ) {
			return;
		}

		$source = (string) \file_get_contents( $file );

		\file_put_contents( $file, \rtrim( $source, "\n" ) . "\n/" . self::DEVTOOLS_DIR . "\n" );
		$this->log( 'Added /' . self::DEVTOOLS_DIR . ' to .distignore.' );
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
