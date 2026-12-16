<?php

/**
 * DevTools: generated-file formatting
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

/**
 * Runs a consuming plugin's own formatters over the files a command wrote.
 *
 * A stub is a template with holes, and the stub cannot know what fills them. A
 * block named `send-welcome-email` pushes a type annotation past the line
 * limit.
 *
 * The same stub stays under the limit for a block named `hero`. The result
 * depends on the name, so the stub cannot settle it.
 *
 * So the command formats the generated file after writing it, with the same
 * tools the plugin lints itself with. A generated file then looks like the code
 * around it and not like a template.
 *
 * Every tool is your own, found in your project. The class never installs one.
 *
 * A missing tool is not an error. A plugin that declined the tooling scaffolds,
 * or has not run `composer install` yet, gets its file written and left alone.
 *
 * | File | Tool |
 * | --- | --- |
 * | `.php` | `vendor/bin/phpcbf` |
 * | `.ts`, `.tsx`, `.js`, `.jsx`, `.mjs`, `.cjs` | `node_modules/.bin/eslint --fix` |
 * | `.json`, `.css`, `.scss`, `.sass` | `node_modules/.bin/prettier --write` |
 *
 * ESLint takes the scripts because in a WordPress project it does everything
 * Prettier does. The recommended config of `@wordpress/eslint-plugin` loads
 * `eslint-plugin-prettier` whenever Prettier is installed. `--fix` then formats
 * *and* applies every lint rule that can autofix.
 *
 * That includes the `@wordpress/i18n-text-domain` rule that the generated
 * config pins. The rule corrects a wrong text domain and does not only report
 * it. Prettier takes the scripts instead when ESLint is not installed or has no
 * configuration.
 *
 * > [!IMPORTANT]
 * > **Never format a copied file.** `wp zt add` records a hash of every file it writes, and
 * > `wp zt update` compares against that hash to find your edits.
 * > Formatting after the hash is taken makes `wp zt update` report every copied file as edited.
 */
class Formatter extends Module {

	/**
	 * Extensions `phpcbf` is asked to fix.
	 *
	 * @var array<int, string>
	 */
	public const PHP_EXTENSIONS = array( 'php' );

	/**
	 * Extensions `eslint --fix` is asked to fix, when it is installed.
	 *
	 * Prettier handles them instead when ESLint is not installed, or has no
	 * configuration to apply.
	 *
	 * @var array<int, string>
	 */
	public const ESLINT_EXTENSIONS = array( 'ts', 'tsx', 'js', 'jsx', 'mjs', 'cjs' );

	/**
	 * Extensions `prettier` is asked to fix.
	 *
	 * Every file type a stub directory can hold that is not PHP. Prettier is also
	 * the fallback for anything ESLint would have taken. ESLint has no opinion
	 * on JSON or a stylesheet, so only Prettier formats those.
	 *
	 * @var array<int, string>
	 */
	public const PRETTIER_EXTENSIONS = array(
		'ts',
		'tsx',
		'js',
		'jsx',
		'mjs',
		'cjs',
		'json',
		'css',
		'scss',
		'sass',
	);

	/**
	 * Format the files a command wrote or edited.
	 *
	 * The method groups files by tool and runs each tool once, not once per file.
	 * Each process start takes hundreds of milliseconds.
	 *
	 * The method prints nothing and throws nothing on failure. The file is already
	 * written and correct. A formatter that is absent, disabled or
	 * failing must not turn a successful command into a failed one.
	 *
	 * @param string        $plugin_root Absolute path to the consuming plugin's root.
	 * @param array<string> $files       Absolute paths to the files the command wrote.
	 * @return string[] The files handed to a formatter, empty when none could run.
	 */
	public function format( string $plugin_root, array $files ): array {
		if ( array() === $files || ! $this->can_run() ) {
			return array();
		}

		$root      = \rtrim( $plugin_root, '/\\' );
		$formatted = array();

		$php = $this->filter_by_extension( $files, self::PHP_EXTENSIONS );

		if ( array() !== $php && $this->run( $root, $this->get_phpcbf_command( $root ), $php ) ) {
			$formatted = \array_merge( $formatted, $php );
		}

		$eslint  = $this->filter_by_extension( $files, self::ESLINT_EXTENSIONS );
		$command = array() === $eslint ? null : $this->get_eslint_command( $root );

		if ( null !== $command && $this->run( $root, $command, $eslint ) ) {
			$formatted = \array_merge( $formatted, $eslint );
			$files     = \array_values( \array_diff( $files, $eslint ) );
		}

		// Whatever ESLint did not take: JSON and stylesheets always, and the
		// scripts too when there was no ESLint to take them.
		$prettier = $this->filter_by_extension( $files, self::PRETTIER_EXTENSIONS );

		if ( array() !== $prettier && $this->run( $root, $this->get_prettier_command( $root ), $prettier ) ) {
			$formatted = \array_merge( $formatted, $prettier );
		}

		return $formatted;
	}

	/**
	 * The `phpcbf` invocation for a plugin, or null when it cannot be run.
	 *
	 * The command passes no `--standard`. phpcbf finds `phpcs.xml` or `phpcs.xml.dist`
	 * in the working directory, which is the plugin root. A plugin that
	 * moved or renamed its ruleset has told phpcbf where it is by other means.
	 * Without a ruleset phpcbf has nothing to apply, so the
	 * presence of a ruleset decides whether the command runs.
	 *
	 * @param string $root Absolute path to the consuming plugin's root, without a trailing slash.
	 * @return string|null
	 */
	private function get_phpcbf_command( string $root ): ?string {
		$binary = $root . '/vendor/bin/phpcbf';

		if ( ! \is_file( $binary ) ) {
			return null;
		}

		foreach ( array( 'phpcs.xml', 'phpcs.xml.dist', '.phpcs.xml', '.phpcs.xml.dist' ) as $ruleset ) {
			if ( \is_file( $root . '/' . $ruleset ) ) {
				return \escapeshellarg( $binary ) . ' -q';
			}
		}

		return null;
	}

	/**
	 * The `eslint --fix` invocation for a plugin, or null when it cannot be run.
	 *
	 * ESLint 9 reads flat config only. It refuses to start without one and does not
	 * fall back to defaults. A configuration file therefore decides whether
	 * this command runs, the way a ruleset decides for phpcbf.
	 *
	 * @param string $root Absolute path to the consuming plugin's root, without a trailing slash.
	 * @return string|null
	 */
	private function get_eslint_command( string $root ): ?string {
		$binary = $root . '/node_modules/.bin/eslint';

		if ( ! \is_file( $binary ) ) {
			return null;
		}

		foreach ( array( 'eslint.config.mjs', 'eslint.config.js', 'eslint.config.cjs' ) as $config ) {
			if ( \is_file( $root . '/' . $config ) ) {
				return \escapeshellarg( $binary ) . ' --fix --no-error-on-unmatched-pattern';
			}
		}

		return null;
	}

	/**
	 * The `prettier` invocation for a plugin, or null when it cannot be run.
	 *
	 * Prettier applies its own defaults when a project has no configuration.
	 * Unlike phpcbf, the command runs when the binary is present.
	 *
	 * `wp zt init` writes a `.prettierrc.js` that re-exports WordPress's own. A
	 * plugin that declined it still gets consistently formatted files.
	 *
	 * @param string $root Absolute path to the consuming plugin's root, without a trailing slash.
	 * @return string|null
	 */
	private function get_prettier_command( string $root ): ?string {
		$binary = $root . '/node_modules/.bin/prettier';

		return \is_file( $binary ) ? \escapeshellarg( $binary ) . ' --write --log-level=warn' : null;
	}

	/**
	 * Run one formatter over a set of files, from the plugin root.
	 *
	 * The method ignores the exit status. `phpcbf` exits with 1 when it fixed
	 * something.
	 *
	 * That success cannot be told from a real failure without parsing its
	 * output. The file is already written and correct either way.
	 *
	 * @param string        $root    Absolute path to the consuming plugin's root, without a trailing slash.
	 * @param string|null   $command The formatter invocation, or null when it cannot be run.
	 * @param array<string> $files   Absolute paths to pass to it.
	 * @return bool True when the formatter was actually run.
	 */
	private function run( string $root, ?string $command, array $files ): bool {
		if ( null === $command ) {
			return false;
		}

		$arguments = \implode( ' ', \array_map( '\escapeshellarg', $files ) );
		$output    = array();
		$status    = 0;

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
		\exec(
			\sprintf( 'cd %s && %s %s 2>&1', \escapeshellarg( $root ), $command, $arguments ),
			$output,
			$status
		);

		return true;
	}

	/**
	 * The files among $files whose extension is one of $extensions.
	 *
	 * @param array<string> $files      Absolute paths.
	 * @param array<string> $extensions Lowercase extensions, without a dot.
	 * @return string[]
	 */
	private function filter_by_extension( array $files, array $extensions ): array {
		return \array_values(
			\array_filter(
				$files,
				static function ( string $file ) use ( $extensions ): bool {
					return \in_array(
						\strtolower( (string) \pathinfo( $file, PATHINFO_EXTENSION ) ),
						$extensions,
						true
					);
				}
			)
		);
	}

	/**
	 * Whether this environment can start a process.
	 *
	 * Many shared hosts disable `exec()`, and neither formatter has an in-process
	 * substitute. The method does not fake a format: the file stays as the
	 * stub rendered it.
	 *
	 * @return bool
	 */
	private function can_run(): bool {
		if ( ! \function_exists( 'exec' ) ) {
			return false;
		}

		$disabled = \array_map( 'trim', \explode( ',', (string) \ini_get( 'disable_functions' ) ) );

		return ! \in_array( 'exec', $disabled, true );
	}
}
