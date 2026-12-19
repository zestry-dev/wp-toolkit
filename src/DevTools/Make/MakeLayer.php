<?php

/**
 * DevTools command: `wp zt make layer`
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
use Zestry\WPToolkit\DevTools\Formatter;
use Zestry\WPToolkit\DevTools\RuntimePlugin;
use Zestry\WPToolkit\DevTools\StubRenderer;
use Zestry\WPToolkit\DevTools\Tooling;
use Zestry\WPToolkit\DevTools\ZestryConfig;
use Zestry\WPToolkit\Kernel\Helpers\Str;
use Zestry\WPToolkit\Kernel\Layers;

/**
 * `wp zt make layer <name>`: sets up a layer folder inside the plugin.
 */
final class MakeLayer extends MakeCommand {

	/**
	 * Folders a plugin already uses for something else, which a layer cannot be.
	 *
	 * @var string[]
	 */
	const RESERVED = array( 'assets', 'build', 'dev-tools', 'languages', 'lib', 'resources', 'src', 'tests', 'vendor' );

	/**
	 * The layer being written, for the per-file checks.
	 *
	 * @var string
	 */
	private string $layer = '';

	/**
	 * Set up a layer folder, which adds to, replaces or removes plugin parts.
	 *
	 * The folder mirrors the plugin's layout. The command writes what a layer
	 * needs before its first file:
	 *
	 * - `bootstrap.php`, which declares the layer's modules and loads its
	 *   autoloader.
	 * - `composer.json`, which maps the layer's namespace to its own `lib/`.
	 *   The plugin's `composer.json` is left alone.
	 *
	 * When the plugin builds JavaScript, which `wp zt add assets` sets up, the
	 * layer gets a build of its own:
	 *
	 * - `webpack.config.js` and `package.json` in the layer's folder. The
	 *   plugin's shared packages stay external to it, so a page loads one copy.
	 * - The `build:<name>` and `start:<name>` npm scripts.
	 * - The `<name>/src/shared/*` npm workspace.
	 * - `/<name>/src` in `.distignore`, when there is one.
	 *
	 * A file that exists is left alone, so running the command twice changes
	 * nothing. The command prints the `add_layer()` line for your entry file,
	 * and does not edit that file.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The layer's name and folder. Lowercase letters and digits, starting with a
	 * letter, with single dashes, such as `extras`.
	 *
	 * [--yes]
	 * : Answer yes to every prompt.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp zt make layer extras
	 *     Wrote extras/webpack.config.js
	 *     Declared the extras/src/shared/* npm workspace in package.json
	 *     Added npm scripts: build:extras, start:extras
	 *     Added /extras/src to .distignore.
	 *     Next:
	 *       1. Run `composer install` in extras/.
	 *       2. Add the layer in your entry file, before run():
	 *          ->add_layer( 'extras', __DIR__ . '/extras' )
	 *       3. Stop the plugin's scripts importing from the layer, in eslint.config.mjs:
	 *          { files: [ 'src/**' ], rules: { 'no-restricted-imports': [ ... ] } }
	 *     Success: Created extras (3 files)
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		$name = (string) ( $args[0] ?? '' );

		// The name becomes the argument of add_layer(), which refuses any other shape.
		if ( \in_array( $name, self::RESERVED, true ) ) {
			$this->error( \sprintf( '"%s" is a folder the plugin uses already. Give the layer another name.', $name ) );
			return;
		}

		if ( '' !== $name && ( 1 !== \preg_match( Layers::NAME_PATTERN, $name ) || Layers::BASE === $name ) ) {
			$this->error(
				\sprintf(
					'"%s" is not a layer name. Use lowercase letters and digits, with single dashes, and not `base`.',
					$this->plain( $name )
				)
			);
			return;
		}

		parent::handle( $args, $assoc_args );
	}

	/**
	 * The layer's namespace, as PHP writes it and as JSON does.
	 *
	 * @param string $name       The layer's name.
	 * @param array  $assoc_args WP-CLI's named arguments.
	 * @return array<string, string>
	 */
	protected function get_extra_values( string $name, array $assoc_args ): array {
		unset( $assoc_args );

		$this->layer = $name;
		$namespace   = $this->get_layer_namespace( $name );

		$plugin_root = $this->with( ConsumerPlugin::class )->get_plugin_root();

		return array(
			'slug'                 => $this->with( StubRenderer::class )->to_slug( $this->with( RuntimePlugin::class )->get_slug_or_default( $plugin_root ) ),
			'layer_namespace'      => $namespace,
			'layer_namespace_json' => \str_replace( '\\', '\\\\', $namespace ),
			// Composer names the autoloader class after the lock's hash, which every layer shares.
			'autoloader_suffix'    => \str_replace( '\\', '', $namespace ),
		);
	}

	protected function get_stub(): string {
		return 'layer';
	}

	protected function get_default_dir( array $config ): string {
		unset( $config );

		return '';
	}

	protected function get_destination_path( string $dir, string $name ): string {
		unset( $dir );

		return $name;
	}

	/**
	 * Skips a file that exists, and the build's `package.json` when the plugin builds nothing.
	 *
	 * @param string $relative_stub The stub's path in the stub folder.
	 * @param array  $assoc_args    WP-CLI's named arguments.
	 * @return bool
	 */
	protected function should_write( string $relative_stub, array $assoc_args ): bool {
		unset( $assoc_args );

		$plugin_root = $this->with( ConsumerPlugin::class )->get_plugin_root();
		$written     = $this->get_written_name( $relative_stub );

		if ( 'package.json' === $written && ! $this->builds_javascript( $plugin_root ) ) {
			return false;
		}

		if ( \is_file( Str::join_path( $plugin_root, $this->layer, $written ) ) ) {
			$this->log( \sprintf( 'Kept %s/%s, which exists.', $this->layer, $written ) );
			return false;
		}

		return true;
	}

	/**
	 * Allows the folder to exist, which a second run meets.
	 *
	 * @param string $plugin_root   Absolute path to the consuming plugin's root.
	 * @param string $relative_path The plugin-relative destination path.
	 * @param string $destination   Absolute path of the layer's folder.
	 * @return void
	 * @throws \InvalidArgumentException When a file has the folder's name.
	 */
	protected function detect_collision( string $plugin_root, string $relative_path, string $destination ): void {
		if ( \is_dir( $destination ) ) {
			return;
		}

		if ( \is_file( $destination ) ) {
			throw new \InvalidArgumentException( \sprintf( 'Cannot create the layer folder "%s": a file has that name.', \esc_html( $relative_path ) ) );
		}

		parent::detect_collision( $plugin_root, $relative_path, $destination );
	}

	/**
	 * Sets up the layer's build and release, then prints the next steps.
	 *
	 * @param string                                                          $name        The layer's name.
	 * @param string                                                          $plugin_root Absolute path to the consuming plugin's root.
	 * @param array{namespace: string, root: string, text_domain: string|null} $config      The project's zestry.json.
	 * @return void
	 */
	protected function after_write( string $name, string $plugin_root, array $config ): void {
		unset( $config );

		if ( $this->builds_javascript( $plugin_root ) ) {
			$this->set_up_build( $name, $plugin_root );
		}

		$this->ignore_sources_in_release( $name, $plugin_root );

		$this->log( 'Next:' );
		$this->log( \sprintf( '  1. Run `composer install` in %s/.', $name ) );
		$this->log( '  2. Add the layer in your entry file, before run():' );
		$this->log( \sprintf( "     ->add_layer( '%1\$s', __DIR__ . '/%1\$s' )", $name ) );

		if ( $this->builds_javascript( $plugin_root ) ) {
			$this->log( '  3. Stop the plugin\'s scripts importing from the layer, in eslint.config.mjs:' );
			$this->log( \sprintf( "     { files: [ 'src/**' ], rules: { 'no-restricted-imports': [ 'error', { patterns: [ '**/%s/**' ] } ] } }", $name ) );
		}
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
	 * Whether the plugin has a JavaScript build, which `wp zt add assets` writes.
	 *
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return bool
	 */
	private function builds_javascript( string $plugin_root ): bool {
		return \is_file( Str::join_path( $plugin_root, 'webpack.config.js' ) );
	}

	/**
	 * The namespace of the layer's own classes: the plugin's, then the layer's name.
	 *
	 * @param string $name The layer's name.
	 * @return string Such as `Acme\Plugin\Extras`.
	 */
	private function get_layer_namespace( string $name ): string {
		$config = $this->with( ZestryConfig::class )->read( $this->with( ConsumerPlugin::class )->get_plugin_root() );

		return $this->with( ConsumerPlugin::class )->get_layer_namespace( $config['namespace'], $name );
	}

	/**
	 * Writes the layer's build configuration, its npm scripts and its workspace.
	 *
	 * @param string $name        The layer's name.
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return void
	 */
	private function set_up_build( string $name, string $plugin_root ): void {
		$config = Str::join_path( $plugin_root, $name, 'webpack.config.js' );

		// The plugin's folder is the layer's host: its shared packages stay external.
		if ( ! \is_file( $config ) ) {
			\file_put_contents( $config, $this->with( Tooling::class )->render_webpack_config( $plugin_root, "[ join( __dirname, '..' ) ]" ) );
			$this->with( Formatter::class )->format( $plugin_root, array( $config ) );
			$this->log( \sprintf( 'Wrote %s/webpack.config.js', $name ) );
		}

		// First, as it writes package.json when there is none, and the scripts go into it.
		$pattern   = $name . '/' . Tooling::WORKSPACE_PATTERN;
		$workspace = $this->with( Tooling::class )->add_npm_workspace_pattern( $plugin_root, $pattern );

		if ( true === $workspace ) {
			$this->log( 'Declared the ' . $pattern . ' npm workspace in package.json' );
		} elseif ( null === $workspace ) {
			$this->warning( \sprintf( 'Add "%s" to the workspaces in package.json, so the layer\'s shared packages resolve.', $pattern ) );
		}

		$scripts = array();

		// Run from the layer's folder, which `@wordpress/scripts` reads `src/` from.
		foreach ( Tooling::BUILD_SCRIPTS as $script => $command ) {
			$scripts[ $script . ':' . $name ] = 'cd ' . $name . ' && ' . $command;
		}

		$added = $this->with( Tooling::class )->add_scripts( $plugin_root, 'package.json', $scripts );

		if ( array() !== $added ) {
			$this->log( 'Added npm scripts: ' . \implode( ', ', $added ) );
		}
	}

	/**
	 * Adds the layer's `src/` to `.distignore`, which leaves out only the plugin's own.
	 *
	 * @param string $name        The layer's name.
	 * @param string $plugin_root Absolute path to the consuming plugin's root.
	 * @return void
	 */
	private function ignore_sources_in_release( string $name, string $plugin_root ): void {
		$file  = Str::join_path( $plugin_root, '.distignore' );
		$entry = '/' . $name . '/src';

		if ( ! \is_file( $file ) || \in_array( $entry, \array_map( 'trim', (array) \file( $file ) ), true ) ) {
			return;
		}

		\file_put_contents( $file, \rtrim( (string) \file_get_contents( $file ), "\n" ) . "\n" . $entry . "\n" );
		$this->log( 'Added ' . $entry . ' to .distignore.' );
	}

	public static function get_type(): string {
		return 'layer';
	}
}
