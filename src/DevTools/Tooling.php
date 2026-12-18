<?php

/**
 * DevTools: linting and formatting scaffold
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Helpers\Str;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Modules\Path;

/**
 * Sets a consuming plugin up with the linters the toolkit itself is written to.
 *
 * `wp zt init` offers phpcs, ESLint and Prettier. For each one you accept, the
 * class writes a config file, the dev dependencies it needs and a script. The
 * script runs the tool.
 *
 * The class only adds, like {@see GitIgnore}. It keeps a config file already on disk,
 * a dependency already required with its constraint, and a script already defined.
 * Running `init` again in a configured plugin changes nothing.
 *
 * Dependencies are added unversioned (`*` for Composer and for npm), not pinned.
 * The pin belongs in your lock file, which your first install writes.
 * A range written here would freeze your tooling at the release current when the toolkit shipped.
 *
 * Two exceptions apply:
 *
 * - `prettier` is installed as an npm alias of `wp-prettier`, and an alias has to name a range.
 *   See {@see PRETTIER_PACKAGES}.
 * - Two test packages carry a major version, because the files `init` generates are written for it.
 *   See {@see PHPUNIT_PACKAGES}.
 */
class Tooling extends Module {

	/**
	 * Composer packages the generated `phpcs.xml` needs to run.
	 *
	 * These are the three packages the toolkit requires for its own ruleset.
	 * The copy in your tree is written to that standard. A smaller set would flag
	 * the code the toolkit gave you.
	 *
	 * @var array<int, string>
	 */
	public const PHPCS_PACKAGES = array(
		'wp-coding-standards/wpcs',
		'sirbrillig/phpcs-variable-analysis',
		'slevomat/coding-standard',
	);

	/**
	 * npm packages the generated `eslint.config.mjs` imports.
	 *
	 * @var array<int, string>
	 */
	public const ESLINT_PACKAGES = array(
		'eslint',
		'@wordpress/eslint-plugin',
	);

	/**
	 * npm packages the generated `.prettierrc` resolves.
	 *
	 * @var array<int|string, string>
	 */
	public const PRETTIER_PACKAGES = array(
		/*
		 * The WordPress fork, under the name tools look for. Plain prettier makes
		 * `wp-scripts format` refuse to run. It also drops `parenSpacing`, the spaces
		 * in `( $x )`, so `prettier/prettier` flags every correctly formatted file.
		 */
		'prettier' => 'npm:wp-prettier@^3.0.3',
		'@wordpress/prettier-config',
	);

	/**
	 * The file names Prettier looks for, in the order it resolves them.
	 *
	 * Prettier reads the first file it finds and ignores the rest. A second
	 * file under a different name never applies.
	 *
	 * A command checks the whole set, so two commands do not each write their
	 * own. `wp zt init` writes `.prettierrc.js`, and a later command finds it
	 * here.
	 *
	 * The `prettier` key in `package.json` is a key and not a file, so a command checks it
	 * separately. It resolves ahead of all of these files.
	 *
	 * @var array<int, string>
	 */
	public const PRETTIER_CONFIG_FILES = array(
		'.prettierrc',
		'.prettierrc.json',
		'.prettierrc.yaml',
		'.prettierrc.yml',
		'.prettierrc.json5',
		'.prettierrc.js',
		'.prettierrc.cjs',
		'.prettierrc.mjs',
		'prettier.config.js',
		'prettier.config.cjs',
		'prettier.config.mjs',
		'.prettierrc.toml',
	);

	/**
	 * npm packages the generated `webpack.config.js` requires.
	 *
	 * The extraction plugin is a direct dependency and is not reached through
	 * `@wordpress/scripts`. The config imports it by name to replace the instance
	 * the default configuration installs. An undeclared package works only
	 * until npm hoists differently.
	 *
	 * `webpack-remove-empty-scripts` deletes the JavaScript that webpack
	 * generates for an entry that is only a stylesheet. That file holds only
	 * runtime code and would load a `<script>` tag for nothing.
	 *
	 * The plugin detects the case when every source file reachable from the
	 * entry is a stylesheet. A style-only entry is therefore built from its
	 * stylesheet, not from an index that imports one.
	 *
	 * @var array<int, string>
	 */
	public const WEBPACK_PACKAGES = array(
		'@wordpress/scripts',
		'@wordpress/dependency-extraction-webpack-plugin',
		'webpack-remove-empty-scripts',
	);

	/**
	 * The workspace pattern the generated build configuration reads.
	 *
	 * The pattern is under `src/` with the rest of the plugin's JavaScript.
	 * `@wordpress/scripts` treats `src/` as its source directory, and
	 * `wp zt make block` writes there too.
	 */
	public const WORKSPACE_PATTERN = 'src/shared/*';

	/**
	 * The npm scripts that drive the JavaScript build.
	 *
	 * Two commands write these scripts, and both use this one definition:
	 *
	 * - `add assets`, when it sets up the build configuration.
	 * - `add blocks`, when it writes a block toolchain.
	 *
	 * A script already defined is never rewritten, so two different strings
	 * would let whichever command ran first decide the flags. Each flag
	 * matters:
	 *
	 * - `--webpack-copy-php` copies every PHP file under `src/` to `build/`,
	 *   not only the file a block.json's `render` names.
	 * - `--experimental-modules` builds ES module output. Without it the build skips
	 *   a block's `viewScriptModule` and a `"kind": "module"` package without a message.
	 * - `--blocks-manifest` lets the Blocks module register blocks in one call.
	 *
	 * All three flags are harmless in a plugin without the features they serve.
	 *
	 * @var array<string, string>
	 */
	public const BUILD_SCRIPTS = array(
		'build' => 'wp-scripts build --webpack-copy-php --experimental-modules --blocks-manifest',
		'start' => 'wp-scripts start --webpack-copy-php --experimental-modules --blocks-manifest',
	);

	/**
	 * Composer packages the generated test suite runs on.
	 *
	 * The polyfills are required. WordPress's own PHPUnit bootstrap looks for
	 * `Yoast\PHPUnitPolyfills` and stops with "Please run `composer update`"
	 * when it is absent.
	 *
	 * The last two packages serve your editor, not the test run.
	 * `WP_UnitTestCase` ships with the WordPress test suite, not with a
	 * Composer package.
	 *
	 * Nothing in `vendor/` declares the class a test case extends.
	 * `wp-test-utils` supplies the class the generated base case names.
	 *
	 * `wordpress-tests-stubs` supplies everything from `WP_UnitTestCase` up to
	 * `Yoast\PHPUnitPolyfills\TestCases\TestCase`. Together they close the
	 * chain, and `assertNotWPError()` resolves in the editor. The stubs package
	 * declares no autoloader, so Composer never loads it and the real suite
	 * runs.
	 *
	 * `phpunit/phpunit` and `yoast/wp-test-utils` carry a major version, the exception to
	 * adding packages unversioned. The generated `phpunit.xml.dist` names the 9.6 schema and uses
	 * its `<coverage>` block, which PHPUnit 10 replaced. The base test case
	 * extends `wp-test-utils` 1.x.
	 *
	 * Unversioned, they resolve to these versions only while `wp-test-utils`
	 * 1.x caps PHPUnit. The next `wp-test-utils` major would give a new plugin
	 * a PHPUnit that its own config cannot parse.
	 *
	 * `yoast/phpunit-polyfills` is the one bare entry among them.
	 * `wp-test-utils` requires `^1.1.5`, so the pinned packages decide its
	 * version.
	 *
	 * @var array<int|string, string>
	 */
	public const PHPUNIT_PACKAGES = array(
		'phpunit/phpunit'     => '^9.6',
		'yoast/phpunit-polyfills',
		'yoast/wp-test-utils' => '^1.2',
		'php-stubs/wordpress-tests-stubs',
	);

	/**
	 * npm packages that provide a WordPress to run the tests against.
	 *
	 * @var array<int, string>
	 */
	public const WP_ENV_PACKAGES = array( '@wordpress/env' );

	/**
	 * The wp-env configuration the test suite is run against.
	 *
	 * This is not the `.wp-env.json` that wp-env reads by default. A plugin that already keeps
	 * one for development keeps it. The test file sits beside it on its own port,
	 * and both sites can run at once.
	 *
	 * The separate file also lets it declare `testsEnvironment: false`. Otherwise
	 * wp-env provisions a second WordPress install, to give tests a database
	 * they can destroy. The whole test site is already such a database.
	 */
	public const WP_ENV_CONFIG = '.wp-env.test.json';

	/**
	 * The wp-env container the test suite is run in.
	 *
	 * It is the only container {@see WP_ENV_CONFIG} provisions. It mounts the core
	 * PHPUnit test suite at `/wordpress-phpunit` and points `WP_TESTS_DIR` at
	 * it. The generated `tests/bootstrap.php` reads that variable.
	 */
	public const WP_ENV_CONTAINER = 'wordpress';

	/**
	 * The Composer script that runs the suite.
	 *
	 * @var array<string, string>
	 */
	public const PHPUNIT_SCRIPTS = array( 'test' => 'phpunit' );

	/**
	 * npm packages the JavaScript unit tests run on.
	 *
	 * `@wordpress/scripts` alone: its `test-unit-js` is Jest with WordPress's
	 * preset, Babel included, so a TypeScript test needs nothing more.
	 *
	 * @var array<int, string>
	 */
	public const UNIT_TEST_PACKAGES = array( '@wordpress/scripts' );

	/**
	 * npm packages the end-to-end tests run on.
	 *
	 * `@playwright/test` is the runner, and `@wordpress/e2e-test-utils-playwright`
	 * is what logs in and gives every spec its `admin`, `editor` and
	 * `requestUtils` fixtures. `@wordpress/scripts` holds the config the
	 * generated one extends, though the scripts call Playwright directly.
	 *
	 * @var array<int, string>
	 */
	public const E2E_TEST_PACKAGES = array(
		'@wordpress/scripts',
		'@wordpress/e2e-test-utils-playwright',
		'@playwright/test',
	);

	/**
	 * The npm scripts that run the JavaScript unit tests.
	 *
	 * `--passWithNoTests` is there because a plugin with no JavaScript of its own
	 * gets no example test. Jest otherwise fails a run that finds none.
	 *
	 * @var array<string, string>
	 */
	public const UNIT_TEST_SCRIPTS = array(
		'test:unit'       => 'wp-scripts test-unit-js --passWithNoTests',
		'test:unit:watch' => 'wp-scripts test-unit-js --watch',
	);

	/**
	 * The npm scripts that run the end-to-end tests.
	 *
	 * The script runs Playwright's own CLI and not
	 * `wp-scripts test-playwright`. The `wp-scripts` command sets `WP_BASE_URL`
	 * from `.wp-env.json` before the config is read.
	 *
	 * That is the test port of the development site, not the port of {@see
	 * WP_ENV_CONFIG}. The generated config reads {@see WP_ENV_CONFIG} instead.
	 *
	 * @var array<string, string>
	 */
	public const E2E_TEST_SCRIPTS = array(
		'test:e2e'       => 'playwright test --config ' . TestMirror::E2E_DIR . '/playwright.config.js',
		'test:e2e:debug' => 'playwright test --config ' . TestMirror::E2E_DIR . '/playwright.config.js --ui',
	);

	/**
	 * Composer plugin phpcs needs allowed to discover installed standards.
	 *
	 * Without this, Composer declines to run the installer without a message.
	 * `phpcs --standard=phpcs.xml` then fails with "the WordPress standard is
	 * not installed", although the package is in vendor/.
	 */
	public const PHPCS_COMPOSER_PLUGIN = 'dealerdirect/phpcodesniffer-composer-installer';

	/**
	 * Write a config file, unless the plugin already has one.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $name        The file's name, relative to the plugin root.
	 * @param string $contents    What to write.
	 * @return bool True when written, false when a file of that name was already there.
	 * @throws \RuntimeException When the file cannot be written.
	 */
	public function write_config_file( string $plugin_root, string $name, string $contents ): bool {
		$path = Str::join_path( $plugin_root, $name );

		if ( \file_exists( $path ) ) {
			return false;
		}

		if ( false === \file_put_contents( $path, $contents ) ) {
			throw new \RuntimeException( 'Failed to write ' . \esc_html( $path ) );
		}

		return true;
	}

	/**
	 * Whether the plugin already configures Prettier, under any of its names.
	 *
	 * Prettier resolves {@see PRETTIER_CONFIG_FILES} in order and stops at the
	 * first hit. The question "does a config exist" is about the whole set,
	 * not one file name. A command that checks only its own name writes a file
	 * that Prettier never reads.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return bool
	 */
	public function has_prettier_config( string $plugin_root ): bool {
		$root = \rtrim( $plugin_root, '/\\' );

		foreach ( self::PRETTIER_CONFIG_FILES as $name ) {
			if ( \file_exists( $root . '/' . $name ) ) {
				return true;
			}
		}

		$package = $this->read_json( $plugin_root, 'package.json' );

		return isset( $package['prettier'] );
	}

	/**
	 * Add packages to composer.json's `require-dev`, unversioned.
	 *
	 * The shape is the same as add_npm_dev_dependencies(). A bare entry is added as
	 * `*`. An entry keyed by name carries its own constraint, for a package
	 * that a generated file is written against.
	 *
	 * @param string                    $plugin_root Absolute path to the consuming plugin's root.
	 * @param array<int|string, string> $packages    Package names, or name => constraint.
	 * @return string[] The packages actually added, empty when all were already required.
	 * @throws \RuntimeException When composer.json cannot be written.
	 */
	public function add_composer_dev_requires( string $plugin_root, array $packages ): array {
		$composer = $this->read_json( $plugin_root, 'composer.json' );

		if ( null === $composer ) {
			return array();
		}

		$added = array();

		foreach ( $packages as $key => $value ) {
			$package    = \is_int( $key ) ? $value : $key;
			$constraint = \is_int( $key ) ? '*' : $value;

			// A package already in `require` is satisfied; moving it to
			// require-dev would change what ships, which is not this command's
			// call to make.
			if ( isset( $composer['require'][ $package ] ) || isset( $composer['require-dev'][ $package ] ) ) {
				continue;
			}

			$composer['require-dev'][ $package ] = $constraint;
			$added[]                             = $package;
		}

		if ( array() === $added ) {
			return array();
		}

		$this->write_json( $plugin_root, 'composer.json', $composer );

		return $added;
	}

	/**
	 * Allow a Composer plugin to run, leaving any existing decision alone.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $package     The Composer plugin's package name.
	 * @return bool True when the allowance was added.
	 * @throws \RuntimeException When composer.json cannot be written.
	 */
	public function allow_composer_plugin( string $plugin_root, string $package ): bool {
		$composer = $this->read_json( $plugin_root, 'composer.json' );

		// An explicit `false` is a decision someone made; only an absent key is
		// this command's to fill in.
		if ( null === $composer || isset( $composer['config']['allow-plugins'][ $package ] ) ) {
			return false;
		}

		$composer['config']['allow-plugins'][ $package ] = true;

		$this->write_json( $plugin_root, 'composer.json', $composer );

		return true;
	}

	/**
	 * Add scripts to a manifest, skipping any name already defined.
	 *
	 * @param string                $plugin_root Absolute path to the consuming plugin's root.
	 * @param string                $manifest    Either `composer.json` or `package.json`.
	 * @param array<string, string> $scripts     Command keyed by script name.
	 * @return string[] The script names actually added.
	 * @throws \RuntimeException When the manifest cannot be written.
	 */
	public function add_scripts( string $plugin_root, string $manifest, array $scripts ): array {
		$data = $this->read_json( $plugin_root, $manifest );

		if ( null === $data ) {
			return array();
		}

		$added = array();

		foreach ( $scripts as $name => $command ) {
			if ( isset( $data['scripts'][ $name ] ) ) {
				continue;
			}

			$data['scripts'][ $name ] = $command;
			$added[]                  = $name;
		}

		if ( array() === $added ) {
			return array();
		}

		$this->write_json( $plugin_root, $manifest, $data );

		return $added;
	}

	/**
	 * Add packages to package.json's `devDependencies`, unversioned.
	 *
	 * The method creates a minimal `package.json` when the plugin has none.
	 * A JavaScript linter is unusable without one. Refusing to write it would
	 * leave you with a config file nothing can run.
	 *
	 * A bare entry is added unversioned, because the pin belongs in your lock
	 * file. An entry keyed by name carries its own specifier.
	 *
	 * An npm alias needs one, because its specifier says which package the name
	 * resolves to and not which version. An integer key means "no specifier",
	 * the shape `bootstrap.php` uses for an entry with no configuration.
	 *
	 * @param string                $plugin_root Absolute path to the consuming plugin's root.
	 * @param array<int|string, string> $packages Package names, or name => specifier.
	 * @return string[] The packages actually added.
	 * @throws \RuntimeException When package.json cannot be written.
	 */
	public function add_npm_dev_dependencies( string $plugin_root, array $packages ): array {
		$package_json = $this->read_package_json( $plugin_root );

		$added = array();

		foreach ( $packages as $key => $value ) {
			$package   = \is_int( $key ) ? $value : $key;
			$specifier = \is_int( $key ) ? '*' : $value;

			if ( isset( $package_json['dependencies'][ $package ] ) || isset( $package_json['devDependencies'][ $package ] ) ) {
				continue;
			}

			$package_json['devDependencies'][ $package ] = $specifier;
			$added[]                                     = $package;
		}

		if ( array() === $added ) {
			return array();
		}

		$this->write_json( $plugin_root, 'package.json', $package_json );

		return $added;
	}

	/**
	 * Add a folder's own workspace pattern to package.json's list.
	 *
	 * Use this for a pattern under a folder the command itself has created,
	 * such as a layer's `extras/src/shared/*`. Nothing outside that folder joins
	 * the install, so appending to your list adds only what you asked for.
	 *
	 * A list that is not a plain array, such as npm's object form, is left
	 * alone.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $pattern     The glob to add, e.g. `extras/src/shared/*`.
	 * @return bool|null True when added, false when already there, null when the list could not be read.
	 * @throws \RuntimeException When package.json cannot be written.
	 */
	public function add_npm_workspace_pattern( string $plugin_root, string $pattern ): ?bool {
		$package_json = $this->read_package_json( $plugin_root );
		$workspaces   = $package_json['workspaces'] ?? array();

		if ( ! \is_array( $workspaces ) || ! \array_is_list( $workspaces ) ) {
			return null;
		}

		if ( \in_array( $pattern, $workspaces, true ) ) {
			return false;
		}

		$workspaces[]               = $pattern;
		$package_json['workspaces'] = $workspaces;

		$this->write_json( $plugin_root, 'package.json', $package_json );

		return true;
	}

	/**
	 * Render the build configuration for the plugin, or for one of its layers.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $host_roots  The JavaScript for `HOST_ROOTS`: `[]` for the plugin's own build.
	 * @return string The contents of a `webpack.config.js`.
	 */
	public function render_webpack_config( string $plugin_root, string $host_roots = '[]' ): string {
		$renderer = $this->with( StubRenderer::class );
		$slug     = $renderer->to_slug( $this->with( RuntimePlugin::class )->get_slug_or_default( $plugin_root ) );

		return $renderer->render(
			$this->with( Path::class )->get_plugin_path( 'src/DevTools/stubs/webpack.config.js.stub' ),
			array(
				'title'      => $renderer->to_title( $slug ),
				'slug'       => $slug,
				'slug_camel' => $renderer->to_camel( $slug ),
				'host_roots' => $host_roots,
			)
		);
	}

	/**
	 * Declare a workspace pattern in package.json, leaving any existing one alone.
	 *
	 * This makes `import { thing } from '@acme-plugin/shared'` resolve. On the
	 * next install npm links each directory matching the pattern into `node_modules/`.
	 * Webpack, TypeScript and ESLint then find the package by its own name,
	 * with no path aliases to keep in step.
	 *
	 * The method leaves a package.json that already declares workspaces as it is,
	 * even when the pattern is absent. You curate that list, and appending to it
	 * could pull directories into the install that you left out on purpose.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $pattern     The glob to declare, e.g. `packages/*`.
	 * @return bool True when the declaration was added.
	 * @throws \RuntimeException When package.json cannot be written.
	 */
	public function add_npm_workspaces( string $plugin_root, string $pattern ): bool {
		$package_json = $this->read_package_json( $plugin_root );

		if ( isset( $package_json['workspaces'] ) ) {
			return false;
		}

		$package_json['workspaces'] = array( $pattern );

		$this->write_json( $plugin_root, 'package.json', $package_json );

		return true;
	}

	/**
	 * Declare a PSR-4 prefix in composer.json's `autoload-dev`.
	 *
	 * The prefix goes in `autoload-dev` and not `autoload`, so the test classes stay out of the
	 * autoloader that ships. `composer install --no-dev` on a production deploy
	 * drops them, and nothing in the plugin can reach a test helper by accident.
	 *
	 * The method keeps a prefix already declared, like every other manifest edit here.
	 * That includes a prefix pointing somewhere else. A plugin that maps its tests
	 * to another directory has said where they are.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $prefix      The namespace prefix to declare, without a trailing backslash.
	 * @param string $directory   The directory it maps to, relative to the plugin root.
	 * @return bool True when the declaration was added.
	 * @throws \RuntimeException When composer.json cannot be written.
	 */
	public function add_composer_autoload_dev( string $plugin_root, string $prefix, string $directory ): bool {
		$composer = $this->read_json( $plugin_root, 'composer.json' );
		$key      = \rtrim( $prefix, '\\' ) . '\\';

		if ( null === $composer || isset( $composer['autoload-dev']['psr-4'][ $key ] ) ) {
			return false;
		}

		$composer['autoload-dev']['psr-4'][ $key ] = \trim( $directory, '/\\' ) . '/';

		$this->write_json( $plugin_root, 'composer.json', $composer );

		return true;
	}

	/**
	 * The npm scripts that start the test environment and run the suite.
	 *
	 * This is a method and not a constant, unlike {@see BUILD_SCRIPTS}. The suite
	 * runs inside the container at the plugin's own path under `wp-content/plugins/`.
	 * The plugin's directory name is part of the string, so no constant can state it.
	 *
	 * @param string $plugin_directory The consuming plugin's own directory name.
	 * @return array<string, string> Command keyed by script name.
	 */
	public function get_test_scripts( string $plugin_directory ): array {
		$env = 'wp-env --config ' . self::WP_ENV_CONFIG;

		return array(
			'env:start' => $env . ' start',
			'env:stop'  => $env . ' stop',
			'test:php'  => \sprintf(
				"%s run --env-cwd='wp-content/plugins/%s' %s vendor/bin/phpunit",
				$env,
				$plugin_directory,
				self::WP_ENV_CONTAINER
			),
		);
	}

	/**
	 * Read package.json, falling back to the minimal one a plugin would need.
	 *
	 * A JavaScript toolchain is unusable without the file. Refusing to create it
	 * would leave you with a config nothing can run.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return array<string, mixed>
	 */
	private function read_package_json( string $plugin_root ): array {
		return $this->read_json( $plugin_root, 'package.json' ) ?? array(
			'name'    => \basename( \rtrim( $plugin_root, '/\\' ) ),
			'private' => true,
		);
	}

	/**
	 * Read and decode a JSON manifest from the plugin root.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $name        The manifest's file name.
	 * @return array<string, mixed>|null Null when the file is absent.
	 * @throws \RuntimeException When the file exists and is not valid JSON.
	 */
	private function read_json( string $plugin_root, string $name ): ?array {
		$path = Str::join_path( $plugin_root, $name );

		if ( ! \is_file( $path ) ) {
			return null;
		}

		$contents = \file_get_contents( $path );
		$data     = false === $contents ? null : JsonFile::decode( $contents );

		if ( null === $data ) {
			throw new \RuntimeException( \esc_html( $name . ' exists but is not valid JSON, so nothing was changed. Fix or remove it and run the command again.' ) );
		}

		return $data;
	}

	/**
	 * Encode and write a JSON manifest back to the plugin root.
	 *
	 * @param string               $plugin_root Absolute path to the consuming plugin's root.
	 * @param string               $name        The manifest's file name.
	 * @param array<string, mixed> $data        The data to encode.
	 * @return void
	 * @throws \RuntimeException When encoding or writing fails.
	 */
	private function write_json( string $plugin_root, string $name, array $data ): void {
		$path     = Str::join_path( $plugin_root, $name );
		$original = \is_file( $path ) ? (string) \file_get_contents( $path ) : '';
		$encoded  = JsonFile::encode( $data, $original );

		if ( false === $encoded || false === \file_put_contents( $path, $encoded . "\n" ) ) {
			throw new \RuntimeException( 'Failed to update ' . \esc_html( $path ) );
		}
	}
}
