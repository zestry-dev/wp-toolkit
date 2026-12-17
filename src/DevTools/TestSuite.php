<?php

/**
 * DevTools: the test suites `wp zt init` writes
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Helpers\Str;
use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Modules\Path;

/**
 * Writes the test suites a plugin needs, one directory per runner under
 * `tests/`. PHPUnit goes in `tests/php/`, Jest in `tests/js/` and Playwright in
 * `tests/e2e/`.
 *
 * It also writes a `.wp-env.test.json` with the WordPress to run them against.
 * The class only adds files and leaves anything already on disk as it is.
 *
 * This is a step of `wp zt init` and not a command of its own. It is a `Command`
 * because it reports each file it writes and each package it adds.
 * `init` runs it the way `make` runs `add`: it builds the class, wires it and passes the flags.
 */
final class TestSuite extends Command {

	/**
	 * The directories searched, in order, for a package to test.
	 *
	 * @var array<int, string>
	 */
	private const SCRIPT_PACKAGE_DIRS = array( 'src/shared', 'src/entries' );

	/**
	 * Set the plugin up to run PHP, JavaScript and end-to-end tests.
	 *
	 * Each runner collects its own directory under `tests/`:
	 *
	 * - `tests/php/`: PHPUnit, against WordPress's own test suite. Each test builds a
	 *   throwaway `Plugin` pointed at a temporary directory it can write fixtures into.
	 * - `tests/js/`: Jest, through `wp-scripts test-unit-js`, for the JavaScript
	 *   under `src/`. The tree mirrors `src/`.
	 * - `tests/e2e/`: Playwright, on the config `@wordpress/scripts` ships,
	 *   driving a real browser against a real WordPress.
	 *
	 * Run `wp zt init` first. The generated files use your namespace and your
	 * copy of `Plugin`.
	 *
	 * The command changes nothing that is already on disk. An existing file is
	 * kept, a dependency already required keeps its constraint, and an existing
	 * script stays.
	 *
	 * ## WHAT IT WRITES
	 *
	 * For PHPUnit:
	 *
	 * - `phpunit.xml.dist`, collecting `tests/php/`. It excludes `tests/php/Support/`,
	 *   so the base test case is not collected as a test.
	 * - `tests/php/bootstrap.php`, which locates WordPress's test suite through
	 *   `WP_TESTS_DIR` and then the `/wordpress-phpunit` mount, and loads your
	 *   autoloader first. It never loads your plugin's entry file, because that
	 *   file builds and runs the real `Plugin`.
	 * - `tests/php/Support/TestCase.php`, the base every test extends. It declares
	 *   the modules you have installed, because a module that is not declared is
	 *   not built. Add to the list as you add modules.
	 *
	 *   It gives each test `$this->plugin`, `$this->plugin_dir`,
	 *   `write_plugin_file()` and `get_shipped_path()`.
	 * - `tests/php/Support/PluginTestCase.php`, for tests about what you ship.
	 *   It adds a second `Plugin` pointed at your real entry file, so every module
	 *   walks `resources/` itself. It still uses the test slug, so the tests never write
	 *   the rows the real plugin reads.
	 * - `tests/php/Support/wp-cli-stubs.php`, doubles for `WP_CLI` and
	 *   `WP_CLI_Command`. PHPUnit runs without the WP-CLI phar, so a test
	 *   touching a command file needs them.
	 * - `tests/php/ExampleTest.php`, one passing test that proves the suite runs.
	 *   Delete it once you have written your own.
	 *
	 * For Jest, the command writes one example test when there is something to
	 * test. It takes the first package under `src/shared/` or `src/entries/`
	 * whose entry is one file.
	 *
	 * That file is the `main` of its `package.json`, or its single `index`
	 * script. A plugin with no JavaScript of its own gets the scripts and no
	 * test.
	 *
	 * For Playwright:
	 *
	 * - `tests/e2e/playwright.config.js`, which extends the config in
	 *   `@wordpress/scripts` and points it at the port of `.wp-env.test.json`. It starts that
	 *   site with `npm run env:start`. The default config would start your development site.
	 * - `tests/e2e/specs/plugin.spec.js`, one spec that activates the plugin and
	 *   finds it active on the Plugins screen.
	 *
	 * `.wp-env.test.json` is the WordPress that the PHP and end-to-end tests run
	 * against. It has its own port and is not `.wp-env.json`. A plugin that keeps a
	 * development file keeps it, and both sites run at once.
	 *
	 * The manifests change too:
	 *
	 * - `composer.json` gains PHPUnit, three editor packages and an `autoload-dev`
	 *   PSR-4 entry mapping `Tests\` to `tests/php/`.
	 * - `package.json` gains three groups:
	 *   - `@wordpress/env` with the `env:start`, `env:stop` and `test:php` scripts.
	 *   - `@wordpress/scripts` with `test:unit` for Jest.
	 *   - The two Playwright packages with `test:e2e`.
	 * - `.gitignore` gains `.phpunit.result.cache` and the Playwright `artifacts/` folder.
	 *
	 * The three editor packages make a test file resolve in your editor.
	 * `WP_UnitTestCase` ships with the WordPress test suite, not with a
	 * Composer package. An editor then cannot find the parent class and shows
	 * `assertNotWPError()` as undefined.
	 *
	 * `wp-test-utils` gives the base case a real class to name. `phpunit-polyfills`
	 * sits above it, and `wordpress-tests-stubs` fills the gap between them.
	 * `wordpress-tests-stubs` declares no autoloader, so nothing loads it at
	 * run time and your tests still run against the real suite.
	 *
	 * ## RUNNING IT
	 *
	 * Install the new packages, start WordPress, and run the suites:
	 *
	 *     composer update && npm install
	 *     npx playwright install chromium
	 *     npm run env:start
	 *     npm run test:php
	 *     npm run test:unit
	 *     npm run test:e2e
	 *
	 * `npx playwright install` downloads a browser once, so run it yourself.
	 * `test:e2e` starts WordPress when nothing is answering yet.
	 *
	 * `wp-env` needs Docker. Without Docker, take three steps:
	 *
	 * - Install WordPress's test suite locally with `install-wp-tests.sh`.
	 * - Export `WP_TESTS_DIR` for PHPUnit.
	 * - Point `WP_BASE_URL` at any WordPress for Playwright.
	 *
	 * ## FLAGS
	 *
	 * The flags of `wp zt init`, passed through: `--no-php-tests`, `--no-js-tests`,
	 * `--no-e2e-tests` and `--no-wp-env-test` each skip what they name.
	 * `--yes` answers any prompt.
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		$php  = false !== ( $assoc_args['php-tests'] ?? null );
		$unit = false !== ( $assoc_args['js-tests'] ?? null );
		$e2e  = false !== ( $assoc_args['e2e-tests'] ?? null );

		if ( ! $php && ! $unit && ! $e2e ) {
			$this->error( 'Nothing to write: --no-php-tests, --no-js-tests and --no-e2e-tests leave no suite.' );
			return;
		}

		try {
			$plugin_root = $this->with( ConsumerPlugin::class )->get_plugin_root();
			$config      = $this->with( ZestryConfig::class )->read( $plugin_root );
		} catch ( \RuntimeException $exception ) {
			$this->error( $exception->getMessage() );
			return;
		}

		$namespace  = \rtrim( $config['namespace'], '\\' );
		$directory  = \basename( \rtrim( $plugin_root, '/\\' ) );
		$slug       = $this->with( RuntimePlugin::class )->get_slug_or_default( $plugin_root );
		$entry_file = $this->get_entry_file_name( $plugin_root, $directory );

		// Only something that needs a WordPress gets one.
		$wp_env = false !== ( $assoc_args['wp-env-test'] ?? null ) && ( $php || $e2e );

		$values = array(
			'namespace'           => $namespace,
			'copied_namespace'    => Copier::get_target_namespace( $namespace ),
			'root'                => \trim( $config['root'], '/\\' ),
			'title'               => $this->with( StubRenderer::class )->to_title( $slug ),
			'plugin_dir'          => $directory,
			/*
			 * A module composes every name it registers from the slug: option
			 * rows, hook names, AJAX actions and `wp {slug} ...` commands. The tests
			 * use their own slug, so their writes never land where the real plugin reads.
			 */
			'test_slug'           => $slug . '-test',
			/*
			 * The entry file by name, so PluginTestCase can point a Plugin at it.
			 * A plugin without an entry file cannot be asked, so the directory name
			 * is the answer, as in get_slug_or_default(). You correct the generated file.
			 */
			'entry_file'          => $entry_file,
			// How WordPress identifies the plugin, which the example spec activates.
			'plugin_file'         => $directory . '/' . $entry_file,
			'module_imports'      => '',
			'module_declarations' => '',
		);

		if ( $php ) {
			$values = \array_merge( $values, $this->get_module_values( $plugin_root, $config, $slug ) );

			$this->write_php_suite( $plugin_root, $values );
		}

		if ( $unit ) {
			$this->write_unit_example( $plugin_root, $values );
		}

		if ( $e2e ) {
			$this->write_file( $plugin_root, TestMirror::E2E_DIR . '/playwright.config.js', 'tests/playwright.config.js.stub', $values );
			$this->write_file( $plugin_root, TestMirror::E2E_DIR . '/specs/plugin.spec.js', 'tests/plugin.spec.js.stub', $values );
		}

		if ( $wp_env ) {
			$this->write_file( $plugin_root, Tooling::WP_ENV_CONFIG, 'tests/wp-env.test.json.stub', $values );
		}

		if ( $php ) {
			$this->update_composer( $plugin_root, $namespace );
		}

		$this->update_package_json( $plugin_root, $directory, $php, $unit, $e2e, $wp_env );

		$ignored = \array_merge(
			$php ? array( '.phpunit.result.cache' ) : array(),
			// Playwright's traces, screenshots and the saved login.
			$e2e ? array( 'artifacts/' ) : array()
		);

		foreach ( $this->with( GitIgnore::class )->add_entries( $plugin_root, $ignored ) as $entry ) {
			$this->log( 'Added ' . $entry . ' to .gitignore' );
		}

		$this->success( $this->get_next_steps( $php, $unit, $e2e, $wp_env ) );
	}

	/**
	 * Write the PHPUnit suite, skipping any file already there.
	 *
	 * @param string                $plugin_root Absolute path to the consuming plugin's root.
	 * @param array<string, string> $values      Placeholder values for the stubs.
	 * @return void
	 */
	private function write_php_suite( string $plugin_root, array $values ): void {
		$files = array(
			'phpunit.xml.dist'                            => 'phpunit.xml.dist.stub',
			TestMirror::PHP_DIR . '/bootstrap.php'        => 'bootstrap.php.stub',
			TestMirror::SUPPORT_DIR . '/TestCase.php'     => 'test-case.php.stub',
			TestMirror::SUPPORT_DIR . '/PluginTestCase.php' => 'plugin-test-case.php.stub',
			TestMirror::SUPPORT_DIR . '/wp-cli-stubs.php' => 'wp-cli-stubs.php.stub',
			TestMirror::PHP_DIR . '/ExampleTest.php'      => 'example-test.php.stub',
		);

		foreach ( $files as $name => $stub ) {
			$this->write_file( $plugin_root, $name, 'tests/' . $stub, $values );
		}
	}

	/**
	 * Write one unit test against the plugin's own JavaScript, if it has any.
	 *
	 * It is the same test that `wp zt make test` writes for that package, through
	 * the same mapping. The example sits where a second test would.
	 *
	 * @param string                $plugin_root Absolute path to the consuming plugin's root.
	 * @param array<string, string> $values      Placeholder values for the stubs.
	 * @return void
	 */
	private function write_unit_example( string $plugin_root, array $values ): void {
		$script = $this->find_example_script( $plugin_root );

		if ( null === $script ) {
			$this->log( 'No package under ' . \implode( '/ or ', self::SCRIPT_PACKAGE_DIRS ) . '/ to write an example unit test for.' );
			return;
		}

		$test = TestMirror::get_js_test_path( $script );

		$this->write_file(
			$plugin_root,
			$test,
			'test.js.stub',
			\array_merge(
				$values,
				array(
					'source'      => $script,
					'import_path' => TestMirror::get_import_path( $test, $script ),
				)
			)
		);
	}

	/**
	 * The first package whose entry resolves to exactly one script.
	 *
	 * The method passes over an ambiguous or empty package and does not report it.
	 * The test is only an example, and `wp zt make test` reports the reason.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string|null The script, relative to the plugin root.
	 */
	private function find_example_script( string $plugin_root ): ?string {
		foreach ( self::SCRIPT_PACKAGE_DIRS as $packages ) {
			$found = \glob( Str::join_path( $plugin_root, $packages ) . '/*', GLOB_ONLYDIR );
			$found = false === $found ? array() : $found;

			\sort( $found );

			foreach ( $found as $package ) {
				try {
					return TestMirror::resolve_script( $plugin_root, $packages . '/' . \basename( $package ) );
				} catch ( \InvalidArgumentException $exception ) {
					continue;
				}
			}
		}

		return null;
	}

	/**
	 * Render one stub into the plugin, unless that file already exists.
	 *
	 * @param string                $plugin_root Absolute path to the consuming plugin's root.
	 * @param string                $name        The file to write, relative to the plugin root.
	 * @param string                $stub        The stub, relative to src/DevTools/stubs/.
	 * @param array<string, string> $values      Placeholder values for the stub.
	 * @return void
	 */
	private function write_file( string $plugin_root, string $name, string $stub, array $values ): void {
		$destination = Str::join_path( $plugin_root, $name );

		if ( \is_file( $destination ) ) {
			$this->log( $name . ' already exists -- left as it is.' );
			return;
		}

		if ( ! \is_dir( \dirname( $destination ) ) && ! \wp_mkdir_p( \dirname( $destination ) ) ) {
			$this->warning( 'Could not create ' . \dirname( $name ) );
			return;
		}

		$contents = $this->with( StubRenderer::class )->render(
			$this->with( Path::class )->get_plugin_path( 'src/DevTools/stubs/' . $stub ),
			$values
		);

		if ( false === \file_put_contents( $destination, $contents ) ) {
			$this->warning( 'Failed to write ' . $name );
			return;
		}

		// Generated rather than copied, so formatting it is right: nothing
		// records a hash of these, and `wp zt update` never reads them.
		$this->with( Formatter::class )->format( $plugin_root, array( $destination ) );

		$this->log( 'Wrote ' . $name );
	}

	/**
	 * What to run next, for the suites that were written.
	 *
	 * @param bool $php    Whether the PHPUnit suite was written.
	 * @param bool $unit   Whether Jest was set up.
	 * @param bool $e2e    Whether Playwright was set up.
	 * @param bool $wp_env Whether `.wp-env.test.json` was written.
	 * @return string
	 */
	private function get_next_steps( bool $php, bool $unit, bool $e2e, bool $wp_env ): string {
		$install = \array_merge(
			$php ? array( '`composer update`' ) : array(),
			$unit || $e2e || $wp_env ? array( '`npm install`' ) : array(),
			$e2e ? array( '`npx playwright install chromium`' ) : array()
		);

		$run = \array_merge(
			$php && $wp_env ? array( '`npm run env:start`', '`npm run test:php`' ) : array(),
			$php && ! $wp_env ? array( '`vendor/bin/phpunit` with WP_TESTS_DIR set' ) : array(),
			$unit ? array( '`npm run test:unit`' ) : array(),
			$e2e ? array( '`npm run test:e2e`' ) : array()
		);

		return 'Run ' . $this->join_list( $install ) . ', then ' . $this->join_list( $run ) . '.';
	}

	/**
	 * `a`, `a and b`, `a, b and c`.
	 *
	 * @param string[] $items What to list.
	 * @return string
	 */
	private function join_list( array $items ): string {
		$last = \array_pop( $items );

		return array() === $items ? (string) $last : \implode( ', ', $items ) . ' and ' . $last;
	}

	/**
	 * The entry file's own name, for the Plugin PluginTestCase builds.
	 *
	 * The generated file holds only the basename. It reaches the root through
	 * `get_shipped_path()`, because an absolute path would break on another machine.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $directory   The plugin's own directory name, used when there is no entry file yet.
	 * @return string
	 */
	private function get_entry_file_name( string $plugin_root, string $directory ): string {
		$entry_file = $this->with( ConsumerPlugin::class )->get_entry_file( $plugin_root );

		return null === $entry_file ? $directory . '.php' : \basename( $entry_file );
	}

	/**
	 * The `use` lines and bootstrap entries for the modules this plugin has.
	 *
	 * A module that is not declared is not built. The generated base case has to
	 * name every module a test may use. The method finds them the way
	 * `wp zt doctor` does: every registry entry whose file exists under the
	 * plugin's own namespace.
	 *
	 * It does not read the plugin's `bootstrap.php`. Its configurators point at
	 * the real directories and its hook keys name the real slug. The throwaway
	 * plugin is a temporary directory under its own slug.
	 *
	 * The list is written into the file and not read at run time. The file is yours
	 * once written, and a test that needs one module configured differently edits
	 * the list.
	 *
	 * @param string                                 $plugin_root Absolute path to the consuming plugin's root.
	 * @param array{namespace: string, root: string} $config      The project's zestry.json.
	 * @param string                                 $slug        The consuming plugin's own slug.
	 * @return array<string, string> The two placeholder values.
	 */
	private function get_module_values( string $plugin_root, array $config, string $slug ): array {
		$registry  = Copier::normalize_registry( require $this->with( Path::class )->get_plugin_path( 'src/DevTools/registry.php' ) );
		$namespace = Copier::get_target_namespace( $config['namespace'] );
		$imports   = array();
		$plain     = array();
		$acting    = array();

		foreach ( $registry as $entry ) {
			if ( ! \is_a( $entry['source'], Module::class, true ) ) {
				continue;
			}

			$class_name = $namespace . '\\' . Copier::get_relative_class( $entry['source'] );

			/*
			 * The path comes off the *target* class name, not off
			 * get_relative_class() alone: the latter is relative to this
			 * package's own namespace and so has no `Core/` segment, which is
			 * exactly where a copy lands. PSR-4 does the rest.
			 */
			$relative = \trim( $config['root'], '/\\' ) . '/'
				. \str_replace( '\\', '/', \substr( $class_name, \strlen( \rtrim( $config['namespace'], '\\' ) ) + 1 ) ) . '.php';

			if ( ! \is_file( Str::join_path( $plugin_root, $relative ) ) ) {
				continue;
			}

			$imports[] = 'use ' . $class_name . ';';
			$short     = \substr( (string) \strrchr( $class_name, '\\' ), 1 );

			// A Bootable module has to sit under a hook key: one left
			// at the top level throws at run().
			if ( \is_a( $entry['source'], Bootable::class, true ) ) {
				$acting[] = "\t\t\t\t" . $short . '::class,';
				continue;
			}

			$plain[] = "\t\t\t\t" . $short . '::class,';
		}

		if ( array() === $imports ) {
			return array();
		}

		\sort( $imports );
		\sort( $plain );
		\sort( $acting );

		return array(
			'module_imports'      => \implode( "\n", $imports ) . "\n",
			'module_declarations' => $this->get_declarations( $plain, $acting, $slug . '-test' ),
		);
	}

	/**
	 * The body of the generated `declare_multiple()` array.
	 *
	 * @param string[] $plain     Entries for modules without Bootable.
	 * @param string[] $acting    Entries for `Bootable` modules.
	 * @param string   $test_slug The throwaway plugin's slug, whose loaded hook heads the second group.
	 * @return string
	 */
	private function get_declarations( array $plain, array $acting, string $test_slug ): string {
		$lines = $plain;

		if ( array() !== $acting ) {
			if ( array() !== $lines ) {
				$lines[] = '';
			}

			$lines[] = "\t\t\t\t'" . Plugin::get_loaded_hook_of( $test_slug ) . "' => array(";

			foreach ( $acting as $entry ) {
				$lines[] = "\t" . $entry;
			}

			$lines[] = "\t\t\t\t),";
		}

		return \implode( "\n", $lines ) . "\n";
	}

	/**
	 * Add PHPUnit, the tests autoload entry and the `composer test` script.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $plugin_namespace The plugin's own namespace.
	 * @return void
	 */
	private function update_composer( string $plugin_root, string $plugin_namespace ): void {
		$this->report(
			'Added to composer.json: ',
			$this->with( Tooling::class )->add_composer_dev_requires( $plugin_root, Tooling::PHPUNIT_PACKAGES )
		);

		$prefix = $plugin_namespace . '\\Tests';

		if ( $this->with( Tooling::class )->add_composer_autoload_dev( $plugin_root, $prefix, TestMirror::PHP_DIR ) ) {
			$this->log( 'Added autoload-dev: ' . $prefix . '\\ => ' . TestMirror::PHP_DIR . '/' );
		}

		$this->report(
			'Added scripts: composer ',
			$this->with( Tooling::class )->add_scripts( $plugin_root, 'composer.json', Tooling::PHPUNIT_SCRIPTS )
		);
	}

	/**
	 * Add the npm packages and scripts for whichever suites were written.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $directory   The consuming plugin's own directory name.
	 * @param bool   $php         Whether the PHPUnit suite was written.
	 * @param bool   $unit        Whether Jest was set up.
	 * @param bool   $e2e         Whether Playwright was set up.
	 * @param bool   $wp_env      Whether `.wp-env.test.json` was written.
	 * @return void
	 */
	private function update_package_json( string $plugin_root, string $directory, bool $php, bool $unit, bool $e2e, bool $wp_env ): void {
		$packages = array();
		$scripts  = array();

		if ( $wp_env ) {
			$packages = Tooling::WP_ENV_PACKAGES;
			$scripts  = $this->with( Tooling::class )->get_test_scripts( $directory );

			// The PHPUnit runner, which has nothing to run without the suite.
			if ( ! $php ) {
				unset( $scripts['test:php'] );
			}
		}

		if ( $unit ) {
			$packages = \array_merge( $packages, Tooling::UNIT_TEST_PACKAGES );
			$scripts  = \array_merge( $scripts, Tooling::UNIT_TEST_SCRIPTS );
		}

		if ( $e2e ) {
			$packages = \array_merge( $packages, Tooling::E2E_TEST_PACKAGES );
			$scripts  = \array_merge( $scripts, Tooling::E2E_TEST_SCRIPTS );
		}

		if ( array() === $packages ) {
			return;
		}

		$this->report(
			'Added to package.json: ',
			$this->with( Tooling::class )->add_npm_dev_dependencies( $plugin_root, \array_values( \array_unique( $packages ) ) )
		);

		$this->report(
			'Added scripts: npm ',
			$this->with( Tooling::class )->add_scripts( $plugin_root, 'package.json', $scripts )
		);
	}

	/**
	 * Report what a manifest gained, if anything.
	 *
	 * @param string   $lead  The message's opening, ending in a space.
	 * @param string[] $added What was actually added.
	 * @return void
	 */
	private function report( string $lead, array $added ): void {
		if ( array() === $added ) {
			return;
		}

		$this->log( $lead . \implode( ', ', $added ) );
	}
}
