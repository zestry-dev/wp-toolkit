<?php

/**
 * Devtool command: `wp zt init`.
 *
 * One-time setup for a consuming plugin: asks for a target namespace and a
 * text domain, copies the kernel (Plugin, Module, ActivationHandler, the contracts, the exceptions,
 * the PluginAware contract, the shared traits, attributes and helpers) into
 * `{root}/Core/Kernel/` -- with every
 * `namespace Zestry\WPToolkit\...;`/`use Zestry\WPToolkit\...;` rewritten to the chosen namespace, and
 * every `'zestry-toolkit'` text-domain string literal rewritten to the chosen text
 * domain -- then writes `zestry.json` recording those choices, `zestry.lock.json`
 * recording what was written, a `bootstrap.php`, and a `.gitignore` covering
 * what is built rather than authored, and adds a matching PSR-4 autoload entry
 * to the plugin's own composer.json. Run `wp zt add <name>` afterward
 * to copy in individual feature modules.
 */

declare( strict_types=1 );

use Zestry\WPToolkit\Kernel\Helpers\Str;
use Zestry\WPToolkit\DevTools\AgentInstructions;
use Zestry\WPToolkit\DevTools\ConsumerPlugin;
use Zestry\WPToolkit\DevTools\JsonFile;
use Zestry\WPToolkit\DevTools\Copier;
use Zestry\WPToolkit\DevTools\GitIgnore;
use Zestry\WPToolkit\DevTools\Manifest;
use Zestry\WPToolkit\DevTools\ZestryConfig;
use Zestry\WPToolkit\DevTools\RuntimePlugin;
use Zestry\WPToolkit\DevTools\StubRenderer;
use Zestry\WPToolkit\DevTools\TestSuite;
use Zestry\WPToolkit\DevTools\Formatter;
use Zestry\WPToolkit\DevTools\Tooling;
use Zestry\WPToolkit\Modules\CLI\Command;
use Zestry\WPToolkit\Modules\Path;

return new class() extends Command {

	/**
	 * How often a prompt asks again before it gives up.
	 */
	private const MAX_PROMPT_ATTEMPTS = 3;

	/**
	 * Set up a plugin to receive wp-toolkit source.
	 *
	 * One-time, interactive setup for a plugin that required `wp-toolkit` as a
	 * Composer dependency. The command prompts for two values:
	 *
	 * - the namespace that the copied source is rewritten to;
	 * - the text domain that its translation calls are rewritten to.
	 *
	 * It then copies the kernel into `{root}/Core/Kernel/`. The kernel holds:
	 *
	 * - Plugin, Module and ActivationHandler;
	 * - the Bootable and PluginAware contracts;
	 * - the exceptions your plugin catches;
	 * - the shared traits and helpers.
	 *
	 * The command writes four files around that copy:
	 *
	 * - `zestry.json`, which records the namespace and the text domain.
	 * - `zestry.lock.json`, which records the hash of every copied file as written.
	 *   `wp zt update` uses it to tell your edit from an upstream change.
	 * - `bootstrap.php`, the file your modules are declared in.
	 * - `.gitignore`, which covers the directories that are built and not authored.
	 *
	 * It then adds a matching PSR-4 entry to your composer.json and runs
	 * `composer dump-autoload`. The copied classes load without a further step.
	 *
	 * The command refuses to run when zestry.json exists, because the plugin is
	 * already initialized. Run `wp zt add <name>` to copy in more feature modules.
	 *
	 * **`lib/` is where your own classes belong too**, beside the copied source.
	 * After this command all the code is the plugin's own, under one namespace
	 * and one PSR-4 entry. A second root would need a second PSR-4 prefix.
	 *
	 * Two directories are fixed:
	 *
	 * - `lib/` holds classes, reached by namespace.
	 * - `resources/` holds the files that are features, reached by being there.
	 *   Examples are a command, an admin page and a view.
	 *
	 * `@wordpress/scripts` treats `src/` as its own source path, so the toolkit
	 * leaves `src/` to that tool.
	 *
	 * ## TOOLING
	 *
	 * After the source is copied, the command sets up what a plugin usually wants.
	 * It writes each item without asking. Pass the matching `--no-` flag below to
	 * skip one.
	 *
	 * Each item writes only what is missing:
	 *
	 * - An existing config file stays.
	 * - A dependency already required keeps its constraint.
	 * - An existing script is never rewritten.
	 *
	 * Running the command in a configured plugin therefore changes nothing.
	 *
	 * The items:
	 *
	 * - `phpcs.xml`, with the ruleset the copied source is written to. Then
	 *   `composer lint` passes on the code you were handed. The command also adds
	 *   the three phpcs packages, allows the standards installer to run, and adds
	 *   `composer lint` and `composer lint:fix`.
	 * - `eslint.config.mjs`, extending `@wordpress/eslint-plugin`. It is flat
	 *   config, the only format the ESLint in current `@wordpress/scripts` reads.
	 *   The command adds its npm packages and `npm run lint:js`.
	 * - `.prettierrc.js`, re-exporting `@wordpress/prettier-config`. It is
	 *   CommonJS, so rename it to `.prettierrc.cjs` if your package.json declares
	 *   `"type": "module"`. The command adds its npm packages and
	 *   `npm run format`.
	 * - `.prettierignore`, which keeps the format script off your `composer.json`
	 *   and your Markdown.
	 * - `AGENTS.md`, the invariants an agent working in this plugin needs, and a
	 *   `.claude/CLAUDE.md` that points at it. It holds invariants only.
	 *   `wp zt describe` describes your plugin.
	 * - The test suites: PHPUnit in `tests/php/`, Jest in `tests/js/` and
	 *   Playwright in `tests/e2e/`. The command also writes a `.wp-env.test.json`
	 *   to run them against, and the Composer and npm entries that run them. The
	 *   [testing guide](../testing.md) lists every file.
	 * - `.distignore`, which lists what `wp dist-archive` leaves out of the
	 *   release zip: `src/`, the tests and every config file above. The command
	 *   always writes it and never rewrites it once it exists.
	 *
	 * The PHP base test case declares the installed modules, which at this point
	 * is none. Add each module to its list as you run `wp zt add`.
	 *
	 * Dependencies are added unversioned. The pin belongs in your lock file,
	 * written the first time you install. Two test packages are held to one major
	 * version and still take every update inside it:
	 *
	 * - PHPUnit 9 (`^9.6`), the config format of the generated `phpunit.xml.dist`.
	 * - `yoast/wp-test-utils` 1 (`^1.2`), the base class of the generated test case.
	 *
	 * The next major of either changes what those files rely on.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Take the default answer to every prompt, for an unattended run.
	 *
	 * - The namespace is inferred from the PSR-4 entry in composer.json.
	 * - The text domain comes from the `Text Domain:` header of the entry file.
	 *   Without a header it is the directory name.
	 * - When either inferred value is unusable, the command fails with a message
	 *   that names what to fix.
	 *
	 * A brand-new plugin has no PSR-4 entry yet, because `init` writes it. The
	 * command has nothing to infer a namespace from and stops. For an unattended
	 * first run, declare the entry in composer.json yourself before calling it.
	 *
	 * [--no-phpcs]
	 * : Skip the phpcs.xml and its Composer dev dependencies.
	 *
	 * [--no-eslint]
	 * : Skip the ESLint config and its npm dev dependencies.
	 *
	 * [--no-agents]
	 * : Skip AGENTS.md, the instructions an agent working in this plugin reads.
	 *
	 * [--no-prettier]
	 * : Skip the Prettier config and its npm dev dependencies.
	 *
	 * [--no-php-tests]
	 * : Skip the PHPUnit suite and its Composer entries.
	 *
	 * [--no-js-tests]
	 * : Skip Jest: no `test:unit` scripts.
	 *
	 * [--no-e2e-tests]
	 * : Skip Playwright: no config, no spec, no `test:e2e` scripts.
	 *
	 * [--no-wp-env-test]
	 * : Skip `.wp-env.test.json`, `@wordpress/env` and the scripts that start
	 * it. For a plugin that already has a WordPress to test against.
	 *
	 * ## EXAMPLES
	 *
	 *     # A full run. The copied source becomes the plugin's own code, so a
	 *     # plain project namespace is normal here.
	 *     $ wp zt init
	 *     Namespace (e.g. Vendor\MyPlugin): Vendor\MyPlugin
	 *     Text domain: (default: my-plugin) my-plugin
	 *     Copy the kernel into lib/Core/Kernel/ under Vendor\MyPlugin? [Y/n] y
	 *     Created bootstrap.php. Read it with `$plugin->bootstrap()` in your entry file.
	 *     Added to .gitignore: build/, vendor/, node_modules/, .DS_Store, *.log
	 *     Wrote phpcs.xml
	 *     Added to composer.json: wp-coding-standards/wpcs, ...
	 *     Wrote eslint.config.mjs
	 *     Wrote .prettierrc.js
	 *     Wrote .prettierignore
	 *     Added to package.json: eslint, @wordpress/eslint-plugin, prettier, ...
	 *     Wrote .distignore
	 *     Wrote phpunit.xml.dist
	 *     Wrote tests/php/bootstrap.php
	 *     ...
	 *     Wrote .wp-env.test.json
	 *     Success: Run `composer update`, `npm install` and `npx playwright install chromium`, then `npm run env:start`, `npm run test:php`, `npm run test:unit` and `npm run test:e2e`.
	 *     Success: Initialized. Run `wp zt add <name>` to copy in feature modules.
	 *
	 *     # Unattended, taking every inferred default and setting up everything.
	 *     $ wp zt init --yes
	 *     Success: Initialized. Run `wp zt add <name>` to copy in feature modules.
	 *
	 *     # Unattended, without the JS tooling or the browser tests.
	 *     $ wp zt init --yes --no-eslint --no-prettier --no-e2e-tests
	 *     Success: Initialized. Run `wp zt add <name>` to copy in feature modules.
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		$plugin_root = $this->with( ConsumerPlugin::class )->get_plugin_root();

		if ( $this->with( ZestryConfig::class )->exists( $plugin_root ) ) {
			$this->error( 'zestry.json already exists at ' . $plugin_root . ', so this plugin is already initialized. Run `wp zt add <name>` to copy in a module.' );
			return;
		}

		$composer_path = $plugin_root . '/composer.json';
		$composer      = $this->read_composer_json( $composer_path );

		$namespace   = $this->ask_for_namespace( $composer );
		$text_domain = $this->ask_for_text_domain( $plugin_root );
		$root        = ZestryConfig::ROOT;

		/*
		 * A prompt returns '' when it gave up, after saying why. The check does not
		 * rely on `error()` exiting, because a caller that keeps running, such as a
		 * test, must not write a plugin from a rejected answer.
		 */
		if ( '' === $namespace || '' === $text_domain ) {
			return;
		}

		$target_root = Copier::get_target_root( Str::join_path( $plugin_root, trim( $root, '/\\' ) ) );

		if ( ! $this->confirm(
			sprintf( 'Copy the kernel into %s/%s/Kernel/ under %s?', trim( $root, '/\\' ), Copier::COPIED_SEGMENT, $namespace ),
			true
		) ) {
			$this->log( 'Cancelled.' );
			return;
		}

		/*
		 * Only the kernel. `wp zt add` copies feature modules beside it under the
		 * same `Core/` segment. `wp zt update` may replace all of `Core/`, and
		 * the rest of `{root}/` is yours.
		 */
		$written = $this->with( Copier::class )->copy_directory(
			$this->with( Path::class )->get_plugin_path( 'src/Kernel' ),
			$target_root . '/Kernel',
			Copier::get_target_namespace( $namespace ),
			$text_domain
		);

		$this->with( ZestryConfig::class )->write( $plugin_root, $namespace, $root, $text_domain );

		// Recorded as it is written, so `wp zt update` can later tell a file
		// this wrote from one the consumer has since edited.
		$this->with( Manifest::class )->record( $plugin_root, $written );
		$this->update_composer_autoload( $plugin_root, $composer_path, $composer, $namespace, $root );
		$this->write_bootstrap_file( $plugin_root, $text_domain );
		$this->write_gitignore( $plugin_root );
		$this->offer_tooling( $plugin_root, $root, $text_domain, $assoc_args );
		$this->write_distignore( $plugin_root );
		$this->set_up_tests( $assoc_args );

		$this->success( 'Initialized. Run `wp zt add <name>` to copy in feature modules.' );
	}

	/**
	 * Read and decode the consuming plugin's composer.json, if it has one.
	 *
	 * @param string $composer_path Absolute path to the plugin's composer.json.
	 * @return array<string, mixed>|null The decoded data, or null if the file is missing or unreadable.
	 */
	private function read_composer_json( string $composer_path ): ?array {
		if ( ! is_file( $composer_path ) ) {
			return null;
		}

		$content = file_get_contents( $composer_path );
		$data    = false === $content ? null : json_decode( $content, true );

		return is_array( $data ) ? $data : null;
	}

	/**
	 * Find the first PSR-4 namespace already declared in composer.json, if any.
	 *
	 * The command uses it as the default of the namespace prompt. A plugin with
	 * one PSR-4 namespace almost always wants the copied source under it, and
	 * not under a second one.
	 *
	 * @return string|null The first declared namespace prefix (with trailing backslash trimmed), or null.
	 */
	private function get_existing_namespace( ?array $composer ): ?string {
		$psr4 = $composer['autoload']['psr-4'] ?? null;
		if ( ! is_array( $psr4 ) || array() === $psr4 ) {
			return null;
		}

		return rtrim( (string) array_key_first( $psr4 ), '\\' );
	}

	/**
	 * Find the directory a given namespace already maps to in composer.json, if any.
	 *
	 * @param array<string, mixed>|null $composer         Decoded composer.json data, or null.
	 * @param string                    $target_namespace The namespace to look up.
	 * @return string|null The mapped directory (trailing slash trimmed), or null if not declared.
	 */
	private function get_existing_root( ?array $composer, string $target_namespace ): ?string {
		$mapped = $composer['autoload']['psr-4'][ $target_namespace . '\\' ] ?? null;

		return is_string( $mapped ) ? rtrim( $mapped, '/' ) : null;
	}

	/**
	 * Prompt for and validate the target namespace.
	 *
	 * The default is a namespace that composer.json already declares for PSR-4
	 * autoloading. The copied source becomes the plugin's own code, and most
	 * plugins have one project-wide namespace they want it under.
	 *
	 * @param array<string, mixed>|null $composer Decoded composer.json data, or null.
	 * @param int                       $attempt  Which try this is. The prompt gives up after three.
	 * @return string
	 */
	private function ask_for_namespace( ?array $composer, int $attempt = 1 ): string {
		$existing  = $this->get_existing_namespace( $composer );
		$prompt    = 'Namespace (e.g. Vendor\\MyPlugin):';
		$namespace = $this->ask( $prompt, $existing ?? '' );

		if ( '' === $namespace || 1 !== preg_match( ZestryConfig::NAMESPACE_PATTERN, $namespace ) ) {
			// Re-asking under --yes would return this same rejected answer
			// forever, since nothing reads STDIN to change it.
			if ( ! empty( $this->get_assoc_args()['yes'] ) ) {
				$this->error( 'No usable namespace: composer.json has no PSR-4 entry to infer one from. Add one, or run without --yes and type it.' );
				return '';
			}

			if ( $attempt >= self::MAX_PROMPT_ATTEMPTS ) {
				$this->error( 'No usable namespace after three tries, or there is no input to read. Type one such as Vendor\\MyPlugin, or add a PSR-4 entry to composer.json and use --yes.' );
				return '';
			}

			$this->warning( 'Invalid namespace format.' );
			return $this->ask_for_namespace( $composer, $attempt + 1 );
		}

		return $namespace;
	}

	/**
	 * Prompt for and validate the target text domain.
	 *
	 * The default is the text domain the plugin's own entry file declares, or its
	 * directory name when it declares none. {@see get_default_text_domain()} says why
	 * the declaration wins.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param int    $attempt     Which try this is. The prompt gives up after three.
	 * @return string
	 */
	private function ask_for_text_domain( string $plugin_root, int $attempt = 1 ): string {
		$default     = $this->get_default_text_domain( $plugin_root );
		$text_domain = $this->ask( 'Text domain:', $default );

		if ( '' === $text_domain || 1 !== preg_match( ZestryConfig::TEXT_DOMAIN_PATTERN, $text_domain ) ) {
			if ( ! empty( $this->get_assoc_args()['yes'] ) ) {
				$this->error( sprintf( 'Cannot derive a text domain from "%s". Run without --yes and give one.', basename( $plugin_root ) ) );
				return '';
			}

			if ( $attempt >= self::MAX_PROMPT_ATTEMPTS ) {
				$this->error( 'No usable text domain after three tries, or there is no input to read. Type one, or use --yes to take the plugin\'s own.' );
				return '';
			}

			$this->warning( 'Invalid text domain format. Use lowercase letters, digits and hyphens only.' );
			return $this->ask_for_text_domain( $plugin_root, $attempt + 1 );
		}

		return $text_domain;
	}

	/**
	 * The text domain to offer, preferring the plugin's own declaration.
	 *
	 * The `Text Domain:` header of the entry file is authoritative, because
	 * WordPress loads the plugin's translations under that domain. Copied source
	 * stamped with a different domain would leave every `__()` call pointing at a
	 * domain nothing loads. The strings would never translate, and no error appears.
	 *
	 * The directory name is the fallback for a plugin with no header. WordPress
	 * falls back to the directory name for an omitted `Text Domain` too.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return string A text domain matching the validator's grammar, or '' if neither source yields one.
	 */
	private function get_default_text_domain( string $plugin_root ): string {
		$declared = $this->get_entry_file_header( $plugin_root, 'Text Domain' );

		// Taken verbatim. The plugin already ships under this domain, and changing
		// it would create the mismatch this method avoids. An invalid one falls
		// through to the directory name.
		if ( null !== $declared && 1 === preg_match( '/^[a-z0-9]+(-[a-z0-9]+)*$/', $declared ) ) {
			return $declared;
		}

		/*
		 * Normalized, not the bare directory name. `AcmePlugin`, `My_Plugin` and
		 * `acme_plugin` are ordinary plugin directories, and the caller's validator
		 * rejects all three. The bare name would propose a default that is refused.
		 */
		return $this->to_text_domain( basename( $plugin_root ) );
	}

	/**
	 * Read one header from the plugin's own entry file.
	 *
	 * The entry file is the top-level PHP file that carries a `Plugin Name:`
	 * header, which is how WordPress identifies it. `{dirname}.php` is a
	 * convention, and many plugins do not follow it.
	 *
	 * The method uses `get_file_data()` and not `get_plugin_data()`, which needs
	 * `wp-admin` loaded and is unavailable here. This matches
	 * {@see \Zestry\WPToolkit\Kernel\Plugin::get_header()}.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $header      The header to read, e.g. `Text Domain`.
	 * @return string|null The trimmed value, or null when there is no entry file or no such header.
	 */
	private function get_entry_file_header( string $plugin_root, string $header ): ?string {
		$files = glob( rtrim( $plugin_root, '/\\' ) . '/*.php' );

		foreach ( false === $files ? array() : $files as $file ) {
			$data = get_file_data(
				$file,
				array(
					'name'   => 'Plugin Name',
					'header' => $header,
				)
			);

			if ( '' === trim( $data['name'] ) ) {
				continue;
			}

			$value = trim( $data['header'] );

			return '' === $value ? null : $value;
		}

		return null;
	}

	/**
	 * A directory name as a text domain.
	 *
	 * It splits camel case first, so `AcmePlugin` becomes `acme-plugin` and not
	 * `acmeplugin`. It then reduces anything else outside the grammar to a single
	 * hyphen.
	 *
	 * @param string $name The plugin directory's own name.
	 * @return string A text domain matching the validator's grammar.
	 */
	private function to_text_domain( string $name ): string {
		$split = (string) preg_replace( '/([a-z0-9])([A-Z])/', '$1-$2', $name );

		return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $split ) ), '-' );
	}

	/**
	 * Write a `.prettierignore`, so `npm run format` stays inside your source.
	 *
	 * The script is `prettier --write .`, which covers the whole directory.
	 * Without an ignore file it reformats `composer.json`, a `.wp-env.json` and
	 * any Markdown at the root.
	 *
	 * The ignore file also lists `zestry.json` and `zestry.lock.json`, because
	 * Prettier reindents the four-space `JSON_PRETTY_PRINT` output of the lock.
	 * The command writes the file only when it is absent.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return void
	 */
	private function write_prettier_ignore( string $plugin_root ): void {
		$file = $plugin_root . '/.prettierignore';

		if ( \is_file( $file ) ) {
			return;
		}

		$written = \file_put_contents(
			$file,
			\implode(
				"\n",
				array(
					'# Built output and dependencies.',
					'build/',
					'vendor/',
					'node_modules/',
					'',
					'# Files whose formatting is decided elsewhere.',
					'composer.json',
					'composer.lock',
					'package-lock.json',
					'zestry.json',
					'zestry.lock.json',
					'.wp-env.json',
					'*.md',
					'',
				)
			)
		);

		if ( false !== $written ) {
			$this->log( 'Wrote .prettierignore' );
		}
	}

	/**
	 * Cover what a generated plugin should not commit.
	 *
	 * `vendor/` and `node_modules/` are installed from a lockfile and `build/` is
	 * compiled output. All three are reproducible and none belongs in history. A
	 * plugin scaffolded by hand often has no `.gitignore`, and the first
	 * `git add .` shows it.
	 *
	 * The method is additive, like everything else this command writes. An
	 * existing file keeps its content and gains only what is missing.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return void
	 */
	private function write_gitignore( string $plugin_root ): void {
		$added = $this->with( GitIgnore::class )->add_entries( $plugin_root );

		if ( array() === $added ) {
			return;
		}

		$this->log( 'Added to .gitignore: ' . implode( ', ', $added ) );
	}

	/**
	 * Set up each linter that was not declined.
	 *
	 * Each linter is opt-out. The linters write to composer.json and package.json,
	 * and a plugin may already have its own tooling there. Pass `--no-phpcs`,
	 * `--no-eslint` or `--no-prettier` to skip one.
	 *
	 * All three lint the source `init` copied, which is why `init` offers them.
	 * The command sets up no WordPress to develop against, because reaching it
	 * needed an active plugin in a running install.
	 *
	 * The WordPress that set_up_tests() writes has another reason. The running
	 * install has no PHPUnit suite, and it has no database a test may destroy.
	 *
	 * @param string               $plugin_root Absolute path to the consuming plugin's root.
	 * @param string               $root        The plugin-relative directory the source was copied into.
	 * @param string               $text_domain The text domain the copied source was rewritten to.
	 * @param array<string, mixed> $assoc_args  WP-CLI's named arguments.
	 * @return void
	 */
	private function offer_tooling( string $plugin_root, string $root, string $text_domain, array $assoc_args ): void {
		$slug = basename( rtrim( $plugin_root, '/\\' ) );

		if ( ! $this->is_declined( $assoc_args, 'phpcs' ) ) {
			$this->write_tooling_file(
				$plugin_root,
				'phpcs.xml',
				'phpcs.xml.stub',
				array(
					'title'       => $this->with( StubRenderer::class )->to_title( $slug ),
					'root'        => trim( $root, '/\\' ),
					'text_domain' => $text_domain,
				)
			);

			$this->report_packages(
				'composer.json',
				$this->with( Tooling::class )->add_composer_dev_requires( $plugin_root, Tooling::PHPCS_PACKAGES )
			);

			// Without this, Composer declines to run the standards installer and
			// phpcs then reports the WordPress standard as missing despite it
			// being installed.
			$this->with( Tooling::class )->allow_composer_plugin( $plugin_root, Tooling::PHPCS_COMPOSER_PLUGIN );

			$this->report_scripts(
				'composer',
				$this->with( Tooling::class )->add_scripts(
					$plugin_root,
					'composer.json',
					array(
						'lint'     => 'phpcs --standard=phpcs.xml',
						'lint:fix' => 'phpcbf --standard=phpcs.xml',
					)
				)
			);
		}

		if ( ! $this->is_declined( $assoc_args, 'eslint' ) ) {
			$this->write_tooling_file(
				$plugin_root,
				'eslint.config.mjs',
				'eslint.config.mjs.stub',
				array( 'text_domain' => $text_domain )
			);
			$this->report_packages(
				'package.json',
				$this->with( Tooling::class )->add_npm_dev_dependencies( $plugin_root, Tooling::ESLINT_PACKAGES )
			);
			$this->report_scripts(
				'npm',
				$this->with( Tooling::class )->add_scripts( $plugin_root, 'package.json', array( 'lint:js' => 'eslint .' ) )
			);
		}

		if ( ! $this->is_declined( $assoc_args, 'prettier' ) ) {
			$this->write_tooling_file( $plugin_root, '.prettierrc.js', 'prettierrc.js.stub', array() );
			$this->report_packages(
				'package.json',
				$this->with( Tooling::class )->add_npm_dev_dependencies( $plugin_root, Tooling::PRETTIER_PACKAGES )
			);
			$this->report_scripts(
				'npm',
				$this->with( Tooling::class )->add_scripts( $plugin_root, 'package.json', array( 'format' => 'prettier --write .' ) )
			);
			$this->write_prettier_ignore( $plugin_root );
		}

		if ( ! $this->is_declined( $assoc_args, 'agents' ) ) {
			$this->write_agent_instructions( $plugin_root );
		}
	}

	/**
	 * Write the test suites.
	 *
	 * `TestSuite` reports as a command does, so `init` runs it as one. It builds
	 * the command, wires it and hands it this command's own flags, `--yes`
	 * included.
	 *
	 * @param array<string, mixed> $assoc_args WP-CLI's named arguments.
	 * @return void
	 */
	private function set_up_tests( array $assoc_args ): void {
		$suites = array( 'php-tests', 'js-tests', 'e2e-tests' );

		// All three declined is a choice, not the error TestSuite makes of it.
		$wanted = \array_filter(
			$suites,
			function ( string $suite ) use ( $assoc_args ): bool {
				return ! $this->is_declined( $assoc_args, $suite );
			}
		);

		if ( array() === $wanted ) {
			return;
		}

		$flags   = \array_intersect_key( $assoc_args, \array_flip( array_merge( $suites, array( 'wp-env-test', 'yes' ) ) ) );
		$command = new TestSuite();

		$this->get_plugin()->wire( $command );

		$command->set_arguments( array(), $flags );
		$command->handle( array(), $flags );
	}

	/**
	 * Say what a release zip leaves out, for `wp dist-archive`.
	 *
	 * Everything else `init` writes is for developing the plugin. Plugin Check
	 * from wordpress.org refuses several of those files. A dotfile is an error.
	 *
	 * The command writes the file only when it is absent, like `.prettierignore`.
	 * A plugin with its own release list keeps it.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return void
	 */
	private function write_distignore( string $plugin_root ): void {
		$file = $plugin_root . '/.distignore';

		if ( \is_file( $file ) ) {
			return;
		}

		$written = \file_put_contents(
			$file,
			\implode(
				"\n",
				array(
					'# What `wp dist-archive` leaves out of the release zip: everything here is',
					'# for developing the plugin, and none of it runs on a site.',
					'#',
					'# vendor/ ships, since the autoloader is in it. Build the zip after',
					'# `composer install --no-dev`, so the development packages are not.',
					'#',
					'# src/ does not ship, only what it builds into build/. wordpress.org asks',
					'# that the source of built JavaScript stays available, so link your public',
					'# repository from readme.txt.',
					'',
					'/.git',
					'/.github',
					'/.claude',
					'/node_modules',
					'/src',
					'/tests',
					'/artifacts',
					'.distignore',
					'.gitignore',
					'.prettierignore',
					'.prettierrc.js',
					'.wp-env.json',
					'.wp-env.test.json',
					'.phpunit.result.cache',
					'AGENTS.md',
					'composer.json',
					'composer.lock',
					'eslint.config.mjs',
					'package.json',
					'package-lock.json',
					'phpcs.xml',
					'phpunit.xml.dist',
					'tsconfig.json',
					'webpack.config.js',
					'zestry.json',
					'zestry.lock.json',
					'',
				)
			)
		);

		if ( false !== $written ) {
			$this->log( 'Wrote .distignore' );
		}
	}

	/**
	 * Leave the invariants where an agent working in this plugin will find them.
	 *
	 * An agent opening this plugin sees a `Core/` tree it did not write and a
	 * `bootstrap.php` whose entries look optional. The conventions that explain
	 * them are in the toolkit's documentation, which the plugin does not carry.
	 * The agent infers them or goes looking, and inference gets the load-bearing
	 * ones wrong.
	 *
	 * The method is additive like everything else here. It leaves an existing
	 * file as it is, so a plugin with its own instructions keeps them.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return void
	 */
	private function write_agent_instructions( string $plugin_root ): void {
		try {
			// From zestry.json, not from this run's variables. The file is written
			// before this point and every later command reads it, so the
			// instructions describe the plugin the way the tooling does.
			$contents = $this->with( AgentInstructions::class )->render( $this->with( ZestryConfig::class )->read( $plugin_root ) );
		} catch ( \RuntimeException $exception ) {
			$this->warning( $exception->getMessage() );
			return;
		}

		try {
			$written = $this->with( Tooling::class )->write_config_file( $plugin_root, 'AGENTS.md', $contents );
		} catch ( \RuntimeException $exception ) {
			$this->warning( $exception->getMessage() );
			return;
		}

		$this->log( $written ? 'Wrote AGENTS.md' : 'AGENTS.md already exists and was left as it is.' );

		// A pointer, not a copy. Claude Code reads CLAUDE.md and most other tools
		// read AGENTS.md. Two files with the same text would drift apart.
		$claude_dir = \rtrim( $plugin_root, '/\\' ) . '/.claude';

		if ( ! \is_dir( $claude_dir ) && ! \wp_mkdir_p( $claude_dir ) ) {
			return;
		}

		try {
			$this->with( Tooling::class )->write_config_file( $plugin_root, '.claude/CLAUDE.md', $this->with( AgentInstructions::class )->render_pointer() );
		} catch ( \RuntimeException $exception ) {
			$this->warning( $exception->getMessage() );
		}
	}

	/**
	 * Whether `--no-<name>` was passed.
	 *
	 * WP-CLI's own negation of a declared `[--<name>]` flag arrives as `false`.
	 * That is the only way any of this is turned off. The linters are set up
	 * without asking, so opting out is an explicit act, not a prompt answer.
	 *
	 * @param array<string, mixed> $assoc_args WP-CLI's named arguments.
	 * @param string               $name       The flag's name.
	 * @return bool
	 */
	private function is_declined( array $assoc_args, string $name ): bool {
		return false === ( $assoc_args[ $name ] ?? null );
	}

	/**
	 * Render a stub into the plugin root, unless that file already exists.
	 *
	 * @param string                $plugin_root Absolute path to the consuming plugin's root.
	 * @param string                $name        The file to write, relative to the plugin root.
	 * @param string                $stub        The stub's file name within src/DevTools/stubs/.
	 * @param array<string, string> $values      Placeholder values for the stub.
	 * @return void
	 */
	private function write_tooling_file( string $plugin_root, string $name, string $stub, array $values ): void {
		$contents = $this->with( StubRenderer::class )->render(
			$this->with( Path::class )->get_plugin_path( 'src/DevTools/stubs/' . $stub ),
			$values
		);

		try {
			$written = $this->with( Tooling::class )->write_config_file( $plugin_root, $name, $contents );
		} catch ( \RuntimeException $exception ) {
			$this->warning( $exception->getMessage() );
			return;
		}

		if ( $written ) {
			$this->with( Formatter::class )->format( $plugin_root, array( Str::join_path( $plugin_root, $name ) ) );
		}

		$this->log( $written ? 'Wrote ' . $name : $name . ' already exists and was left as it is.' );
	}

	/**
	 * Report the packages a manifest gained, if any.
	 *
	 * @param string   $manifest The manifest's file name.
	 * @param string[] $added    Packages actually added.
	 * @return void
	 */
	private function report_packages( string $manifest, array $added ): void {
		if ( array() === $added ) {
			return;
		}

		$this->log( 'Added to ' . $manifest . ': ' . implode( ', ', $added ) );
	}

	/**
	 * Report the scripts a manifest gained, if any.
	 *
	 * @param string   $runner The tool that runs them, for the message.
	 * @param string[] $added  Script names actually added.
	 * @return void
	 */
	private function report_scripts( string $runner, array $added ): void {
		if ( array() === $added ) {
			return;
		}

		$this->log( 'Added scripts: ' . $runner . ' ' . implode( ', ' . $runner . ' ', $added ) );
	}

	/**
	 * Write the `bootstrap.php` that `wp zt add` appends to.
	 *
	 * The method leaves an existing file alone. It is the plugin's own file once
	 * written, and `init` must not replace declarations someone has made in it.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @param string $text_domain The text domain the copied source was rewritten to.
	 * @return void
	 */
	private function write_bootstrap_file( string $plugin_root, string $text_domain ): void {
		$destination = rtrim( $plugin_root, '/\\' ) . '/bootstrap.php';

		if ( is_file( $destination ) ) {
			$this->log( 'bootstrap.php already exists and was left as it is.' );
			return;
		}

		$stub = $this->with( Path::class )->get_plugin_path( 'src/DevTools/stubs/bootstrap.php.stub' );

		/*
		 * Rendered rather than copied: the file explains headings using this
		 * plugin's own loaded action, and a placeholder there would be the one
		 * hook name in the file that is not real.
		 */
		$contents = $this->with( StubRenderer::class )->render(
			$stub,
			array(
				'text_domain' => $text_domain,
				'loaded_hook' => $this->with( RuntimePlugin::class )->get_loaded_hook( $plugin_root ),
			)
		);

		if ( false === file_put_contents( $destination, $contents ) ) {
			$this->warning( 'Failed to write bootstrap.php -- create it yourself, returning an empty array.' );
			return;
		}

		$this->log( 'Created bootstrap.php. Read it with `$plugin->bootstrap()` in your entry file.' );
	}

	/**
	 * Add a PSR-4 entry for the copied namespace to composer.json, then refresh
	 * the autoloader.
	 *
	 * When composer.json already maps the chosen namespace to a different
	 * directory, the method warns and asks for confirmation before overwriting.
	 * The plugin may still rely on the existing entry elsewhere.
	 *
	 * @param string                    $plugin_root      Absolute path to the consuming plugin's root.
	 * @param string                    $composer_path    Absolute path to the plugin's composer.json.
	 * @param array<string, mixed>|null $composer         Decoded composer.json data, as read before prompting, or null.
	 * @param string                    $target_namespace The namespace the copied source was rewritten to.
	 * @param string                    $root             The plugin-relative directory the source was copied into.
	 * @return void
	 */
	private function update_composer_autoload( string $plugin_root, string $composer_path, ?array $composer, string $target_namespace, string $root ): void {
		if ( null === $composer ) {
			$this->warning( 'No composer.json found at ' . $plugin_root . ', so add the autoload entry yourself: "' . $target_namespace . '\\\\": "' . $root . '/"' );
			return;
		}

		$existing_root = $this->get_existing_root( $composer, $target_namespace );
		if ( null !== $existing_root && $existing_root !== rtrim( $root, '/' ) ) {
			/*
			 * `confirm()` answers yes under `--yes`, which would repoint a PSR-4
			 * entry that the plugin's existing classes autoload through. Those are
			 * classes this command never touched. The unattended answer is therefore
			 * the safe one: the command leaves the entry alone and names it, as if
			 * you had declined the prompt.
			 */
			$overwrite = empty( $this->get_assoc_args()['yes'] )
				&& $this->confirm(
					sprintf(
						'composer.json already maps "%s\\" to "%s/", not "%s/". Overwrite it?',
						$target_namespace,
						$existing_root,
						rtrim( $root, '/' )
					),
					false
				);

			if ( ! $overwrite ) {
				$this->warning( 'Left composer.json untouched -- add the autoload entry yourself: "' . $target_namespace . '\\\\": "' . $root . '/"' );
				return;
			}
		}

		$composer['autoload']['psr-4'][ $target_namespace . '\\' ] = rtrim( $root, '/' ) . '/';

		$encoded = JsonFile::encode( $composer, is_file( $composer_path ) ? (string) file_get_contents( $composer_path ) : '' );
		if ( false === $encoded || false === file_put_contents( $composer_path, $encoded ) ) {
			$this->warning( 'Failed to update composer.json at ' . $composer_path );
			return;
		}

		$this->debug( 'Running composer dump-autoload.' );
		exec( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec, WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			sprintf( 'composer dump-autoload --working-dir=%s', escapeshellarg( $plugin_root ) ),
			$output,
			$exit_code
		);

		if ( 0 !== $exit_code ) {
			$this->warning( 'composer dump-autoload failed -- run it yourself in ' . $plugin_root );
		}
	}
};
