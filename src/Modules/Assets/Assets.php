<?php

/**
 * Assets API: Assets module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Assets;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Layers;
use Zestry\WPToolkit\Modules\Path;

/**
 * Registers what the JavaScript build produced, and composes plugin asset URLs.
 *
 * Your JavaScript is built into `build/`. On `init`, this module registers each
 * built script, so `enqueue_entry( 'settings' )` works from anywhere, with no
 * registration call first.
 *
 * `wp zt add assets` brings the build with it: a `webpack.config.js` that builds
 * three kinds of source.
 *
 * | Source | Built to | Registered by |
 * | --- | --- | --- |
 * | `src/blocks/{name}/` | `build/blocks/{name}/` | WordPress, from `block.json` |
 * | `src/entries/{name}/` | `build/entries/{name}` | this module, as `{plugin-slug}_{name}` |
 * | `src/shared/{name}/` | `build/shared/{name}` | this module, as `{plugin-slug}_shared-{name}` |
 *
 * An entry and a shared package may share a name. Their handles differ, as in
 * `{plugin-slug}_collections` and `{plugin-slug}_shared-collections`. The
 * [JavaScript](../../javascript.md) guide covers the build.
 *
 * An entry is a classic script. A `package.json` beside it with `kind` set to
 * `module` makes it an ES module, registered with `wp_register_script_module()`.
 *
 * Prefer `enqueue_entry()` to `wp_enqueue_script()`.
 *
 * Every method that returns a handle returns the WordPress handle, so you can
 * pass it to `wp_add_inline_script()` and the like.
 *
 * @example Your own script, built and registered
 * `wp zt make script settings` writes `src/entries/settings/`. The build compiles
 * it and this module registers it on `init`. Using it takes one call, from an
 * admin page, a shortcode or anywhere.
 *
 * Inside one of your modules, reach `$assets` with `$this->with( Assets::class )`:
 *
 * ```
 * $assets = $this->with( Assets::class );
 * $assets->enqueue_entry( 'settings' );
 * ```
 *
 * The stylesheet the entry imports is registered under the same handle, so it
 * comes along, including the RTL version.
 *
 * @example An asset the build did not produce
 * `register_script()` and `register_style()` resolve a URL under the plugin's
 * `assets/` directory. They prefix the handle with the plugin slug, so `'app'`
 * becomes `'{plugin-slug}_app'`. The prefix keeps it from colliding with core, a
 * theme or another plugin.
 *
 * `$src` is relative to `assets/`, so you never build asset URLs by hand.
 *
 * ```
 * $app = $assets->register_script( 'app', 'app.js' );
 * $assets->register_script( 'widgets', 'widgets.js', array( $app ) );
 * wp_enqueue_script( $app );
 * ```
 *
 * @example Adding data to a script
 * Call WordPress's own functions with the handle to attach inline code or data.
 *
 * ```
 * $handle = $assets->enqueue_entry( 'dashboard' );
 *
 * wp_add_inline_script(
 *     $handle,
 *     sprintf( 'acmeDashboard.initialize( %s );', wp_json_encode( $data ) ),
 *     'after'
 * );
 * ```
 *
 * **Pass data to the script by calling a function the bundle defines, not by
 * setting a global.** If the bundle did not load, the call throws `initialize is
 * not a function`. A global would be left unread, and the screen would show
 * nothing.
 *
 * Core uses the same shape: `wp.editWidgets.initialize( ... )`.
 *
 * An entry registers in the footer and blocks, so `after` is safe. Do not give
 * the script a `defer` strategy unless you know how inline scripts then run.
 *
 * Encode the data with `wp_json_encode()`. `wp_localize_script()` turns every
 * scalar into a string, so `false` arrives as `""`.
 *
 * @example Sharing code between entries
 * Code used by several entries goes in `src/shared/{name}/`, an npm workspace
 * imported by name. The build compiles it once into `build/shared/`.
 *
 * - WordPress loads the shared code when you load an entry that imports it.
 *   There is usually nothing to call.
 * - A shared package's stylesheet loads with whatever imports it.
 *
 * ES-module entries cannot use `@wordpress/i18n`, because WordPress ships no
 * module for it. The build refuses it. Translate the strings in PHP and pass them
 * with `wp_interactivity_state()` or the data the module receives.
 *
 * Classic scripts that import `@wordpress/i18n` get your plugin's text domain.
 *
 * ```
 * // Only for a package nothing imports, or one a hand-registered script needs.
 * $assets->enqueue_shared( 'formatting' );
 * $assets->register_script( 'legacy', 'legacy.js', array( $assets->get_shared_handle( 'formatting' ) ) );
 * ```
 *
 * @setup-hook init
 */
class Assets extends Module implements Bootable {

	/**
	 * The plugin-relative directory of asset files.
	 */
	const ASSETS_ROOT = 'assets';

	/**
	 * The plugin-relative directory of `@wordpress/scripts` build output.
	 */
	const BUILD_ROOT = 'build';

	/**
	 * The build manifests the generated `webpack.config.js` writes.
	 *
	 * There is one per compilation. `--experimental-modules` runs two compilations
	 * into one directory. One shared name would let the last to finish discard the
	 * other's entries.
	 *
	 * Both are optional: a plugin that has never been built has neither.
	 *
	 * Each returns a **handle => fields** map, keyed by the name WordPress knows the
	 * thing as. A row carries every field needed to register it:
	 *
	 * - `source` (`entry` or `shared`) and `name`, for looking it up.
	 * - `kind`, for the registry it belongs to.
	 * - `js`, `css` and `rtl`, as build-root-relative paths.
	 * - `dependencies` and `version`, from the extraction plugin.
	 * - `global`, for a shared script.
	 *
	 * The key is the handle the build already wrote into every importer's
	 * `.asset.php`.
	 *
	 * @rationale
	 * This module does not compose a handle itself. A handle composed here could
	 * differ from the one the build wrote, and nothing would report it. That
	 * happened when an entry and a shared package of the same name claimed one
	 * registration.
	 */
	const MANIFEST_FILENAMES = array( 'assets-manifest.php', 'assets-module-manifest.php' );

	/**
	 * The folder under the build root that shared packages build into.
	 *
	 * It is the `SHARED_SEGMENT` of the generated `webpack.config.js`. A layer
	 * replaces a package by listing `build/shared/{name}`.
	 */
	private const SHARED_SEGMENT = 'shared';

	/**
	 * Everything the build manifests describe, keyed by entry name, once read.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private ?array $manifest = null;

	/**
	 * The plugin-relative directory `@wordpress/scripts` builds into.
	 *
	 * Returns the `BUILD_ROOT` constant, `build`, where the generated
	 * `webpack.config.js` writes. To build elsewhere, change the constant and the
	 * output path in `webpack.config.js` together. `wp zt update` keeps your edit
	 * and reports the file as edited.
	 *
	 * @return string
	 */
	public function get_build_root(): string {
		return self::BUILD_ROOT;
	}

	/**
	 * Build the globally namespaced asset handle.
	 *
	 * @param string $name The local asset name.
	 * @return string The namespaced asset handle.
	 */
	public function get_asset_slug( string $name ): string {
		return $this->get_plugin()->get_namespaced_name( $name );
	}

	/**
	 * Get the URL of a file in the plugin's `assets/` directory.
	 *
	 * @param string $path       The resource path relative to the assets directory.
	 * @param array  $query_args Optional query arguments to append to the URL.
	 * @return string The full asset URL.
	 * @throws \InvalidArgumentException When the path escapes the plugin root.
	 */
	public function get_asset_url( string $path, array $query_args = array() ): string {
		return $this->with( Path::class )->get_plugin_url( self::ASSETS_ROOT . '/' . \ltrim( $path, '/\\' ), $query_args );
	}

	/**
	 * Get the URL of a file in the `@wordpress/scripts` build directory (`build/`).
	 *
	 * @param string $path       The resource path relative to the build directory.
	 * @param array  $query_args Optional query arguments to append to the URL.
	 * @return string The full build asset URL.
	 * @throws \InvalidArgumentException When the path escapes the plugin root.
	 */
	public function get_build_url( string $path, array $query_args = array() ): string {
		return $this->with( Path::class )->get_plugin_url( self::BUILD_ROOT . '/' . \ltrim( $path, '/\\' ), $query_args );
	}

	/**
	 * Register a script without enqueueing it.
	 *
	 * @param string           $handle    The local script handle.
	 * @param string           $src       The script path, relative to the `assets/` directory, resolved via get_asset_url().
	 * @param string[]         $deps      Handles this script depends on, as WordPress knows them -- the return value of a previous register_script()/register_script_from_manifest() call for one of your own, or the plain handle ('jquery', 'wp-element') for anything registered outside this module. An external handle is passed straight through; running it through get_asset_slug() would namespace it to your plugin and leave the dependency unregistered.
	 * @param string|bool|null $version   Script version, false for the plugin's own, or null for none.
	 * @param array|bool       $args      Extra registration args, or a bool for the legacy in-footer flag.
	 * @return string The namespaced handle, for use in a dependent asset's $deps.
	 * @throws \InvalidArgumentException When $src escapes the plugin root.
	 */
	public function register_script( string $handle, string $src, array $deps = array(), $version = false, $args = array() ): string {
		$slug = $this->get_asset_slug( $handle );
		\wp_register_script( $slug, $this->get_asset_url( $src ), $deps, $this->get_asset_version( $version ), $args );
		return $slug;
	}

	/**
	 * Register a style without enqueueing it.
	 *
	 * @param string           $handle  The local style handle.
	 * @param string           $src     The style path, relative to the `assets/` directory, resolved via get_asset_url().
	 * @param string[]         $deps    Handles this style depends on, as WordPress knows them -- the return value of a previous register_style() call for one of your own, or the plain handle ('wp-components') for anything registered outside this module. An external handle is passed straight through; running it through get_asset_slug() would namespace it to your plugin and leave the dependency unregistered.
	 * @param string|bool|null $version Style version, false for the plugin's own, or null for none.
	 * @param string           $media   The media type the style applies to.
	 * @return string The namespaced handle, for use in a dependent asset's $deps.
	 * @throws \InvalidArgumentException When $src escapes the plugin root.
	 */
	public function register_style( string $handle, string $src, array $deps = array(), $version = false, string $media = 'all' ): string {
		$slug = $this->get_asset_slug( $handle );
		\wp_register_style( $slug, $this->get_asset_url( $src ), $deps, $this->get_asset_version( $version ), $media );
		return $slug;
	}

	/**
	 * Register a built script and its stylesheet without enqueueing either.
	 *
	 * Reads `{entry}.asset.php` next to `{entry}.js` in the build directory. It
	 * takes the script's WordPress dependencies and content-hash version from that
	 * file, so you do not maintain them by hand. Any `$deps` you pass are merged
	 * after the manifest's own dependencies.
	 *
	 * The build may also produce `{entry}.css`, for an entry that imports a
	 * stylesheet. That file is registered under the same handle. It is versioned
	 * from the same manifest, because `@wordpress/scripts` writes no separate one
	 * for the stylesheet.
	 *
	 * You rarely need this. Use `enqueue_entry()`.
	 *
	 * The script defaults to `in_footer`, so it runs after the DOM and after
	 * dependencies such as `wp-element` and `wp-api-fetch`. Pass an explicit `$args`
	 * to opt out.
	 *
	 * @param string     $handle The local script handle.
	 * @param string     $entry  The build entry name, e.g. 'app' for 'app.js' + 'app.asset.php'.
	 * @param string[]   $deps   Extra handles to depend on, as WordPress knows them, merged after the manifest's dependencies.
	 * @param array|bool $args   Extra registration args, or a bool for the legacy in-footer flag; defaults to array( 'in_footer' => true ).
	 * @return string The namespaced handle, for use in a dependent asset's $deps.
	 * @throws \InvalidArgumentException When the entry's manifest file does not exist or is malformed.
	 */
	public function register_script_from_manifest( string $handle, string $entry, array $deps = array(), $args = null ): string {
		$slug     = $this->get_asset_slug( $handle );
		$manifest = $this->get_manifest( $entry );

		\wp_register_script(
			$slug,
			$this->get_build_url( $entry . '.js' ),
			\array_merge( $manifest['dependencies'], $deps ),
			$manifest['version'],
			$args ?? array( 'in_footer' => true )
		);

		$this->set_translations( $slug, \array_merge( $manifest['dependencies'], $deps ) );

		$styles = $this->get_entry_styles( $entry );

		if ( array() !== $styles ) {
			// Scripts and styles are separate WordPress registries, so the script and
			// its stylesheet can share a handle. A caller enqueues both with one
			// handle, not a second, differently suffixed name for the style.
			\wp_register_style(
				$slug,
				$this->get_build_url( $styles['css'] ),
				array(),
				$manifest['version']
			);

			// Mirror core's block-style registration (wp_register_style( ..., 'rtl',
			// 'replace' )): opt a style into RTL swapping only when RTLCSS produced
			// a distinct file for it.
			if ( isset( $styles['rtl'] ) ) {
				\wp_style_add_data( $slug, 'rtl', 'replace' );
			}
		}

		return $slug;
	}

	/**
	 * Every built shared package, keyed by its local name.
	 *
	 * The local name is the package directory's name: `src/shared/formatting` is
	 * `formatting`, not the npm name the package publishes itself under.
	 *
	 * @return array<string, array<string, mixed>> Each package's build manifest, keyed by local name.
	 * @throws DiscoveryException When a manifest is present but does not describe entries.
	 */
	public function get_shared_packages(): array {
		return $this->get_built( 'shared' );
	}

	/**
	 * This plugin's own script entries, keyed by their local name.
	 *
	 * An entry is a directory under `src/entries/`: `src/entries/settings/index.ts` is
	 * `settings`. Each is registered on `init` under the handle
	 * {@see get_asset_slug()} returns, so using one takes a single call:
	 *
	 * ```
	 * $assets->enqueue_entry( 'settings' );
	 * ```
	 *
	 * Blocks are not listed here: WordPress registers them from their own
	 * `block.json`. Registering a block's script again under a second handle would
	 * load it twice.
	 *
	 * @return array<string, array<string, mixed>> Each entry's manifest fields, keyed by local name.
	 * @throws DiscoveryException When a manifest is present but does not describe entries.
	 */
	public function get_entries(): array {
		return $this->get_built( 'entry' );
	}

	/**
	 * Everything the build produced, keyed by the handle it registers under.
	 *
	 * It reads the build of every layer, and each row's `layer` names the one it
	 * came from. A layer replaces a shared package when its `paths.override` lists
	 * `build/shared/{name}`. An entry cannot be replaced, so two layers building
	 * one entry throw.
	 *
	 * It lists every entry and every shared package, and no blocks. WordPress
	 * registers blocks from their own `block.json`, so a row here would describe a
	 * block a second time.
	 *
	 * Empty when the plugin has never been built, or when the build configuration
	 * writes no manifest.
	 *
	 * @return array<string, array<string, mixed>>
	 * @throws DiscoveryException When a manifest is present but does not describe entries,
	 *      or two layers build one entry, or one shared package without an override.
	 */
	public function get_build_manifest(): array {
		if ( null !== $this->manifest ) {
			return $this->manifest;
		}

		$layers = $this->get_plugin()->get_layers();
		$rows   = array();

		foreach ( self::MANIFEST_FILENAMES as $filename ) {
			// Each layer builds into its own `build/`, and writes its own manifest there.
			foreach ( $layers->get_paths( self::BUILD_ROOT . '/' . $filename ) as $layer => $path ) {
				if ( ! \is_file( $path ) ) {
					continue;
				}

				$entries = require $path;

				try {
					if ( ! \is_array( $entries ) ) {
						throw new DiscoveryException(
							'The build manifest "' . \esc_html( $path ) . '" must return an array of entries.'
						);
					}

					$this->assert_current_manifest( $path, $entries );
				} catch ( DiscoveryException $exception ) {
					// Outside debug, an add-on built for another version leaves its scripts out.
					if ( $layers->give_way( $path ) ) {
						continue;
					}

					throw $exception;
				}

				foreach ( $entries as $handle => $fields ) {
					// The script build and the module build each write one manifest, and both belong to this layer.
					$rows[ $handle ][ $layer ] ??= $fields + array(
						'layer' => $layer,
						'from'  => $path,
					);
				}
			}
		}

		$this->manifest = array();

		foreach ( $rows as $handle => $by_layer ) {
			$layer = $this->get_row_layer( (string) $handle, $by_layer );

			if ( null !== $layer ) {
				// `from` only names the manifest in an error message.
				$this->manifest[ $handle ] = \array_diff_key( $by_layer[ $layer ], array( 'from' => true ) );
			}
		}

		$this->check_listed_packages( $rows );

		return $this->manifest;
	}

	/**
	 * What WordPress knows a package as: a script's handle or a module's id.
	 *
	 * Pass it as a dependency of a script registered by hand, as you would
	 * `'wp-element'`.
	 *
	 * Use the returned string as a dependency. Do not build it yourself. It is
	 * `{plugin-slug}_shared-{name}` for a script, and the package's own npm name for
	 * a module.
	 *
	 * @param string $name The package's local name, e.g. `formatting`.
	 * @return string The registered handle or module id.
	 * @throws \InvalidArgumentException When no package of that name was built.
	 */
	public function get_shared_handle( string $name ): string {
		return $this->get_built_handle( 'shared', $name );
	}

	/**
	 * Whether a package is loaded as an ES module instead of a classic script.
	 *
	 * Scripts and script modules are separate registries that cannot depend on each
	 * other. This tells you which registry a package is in.
	 *
	 * @param string $name The package's local name.
	 * @return bool
	 * @throws \InvalidArgumentException When no package of that name was built.
	 */
	public function is_shared_module( string $name ): bool {
		$this->get_shared_handle( $name );

		return 'module' === $this->get_shared_packages()[ $name ]['kind'];
	}

	/**
	 * Enqueue a package, and its stylesheet when the build produced one.
	 *
	 * Call it only for a package that no entry imports. An entry that imports a
	 * package already depends on it.
	 *
	 * @param string $name The package's local name.
	 * @return string The handle or module id that was enqueued.
	 * @throws \InvalidArgumentException When no package of that name was built.
	 */
	public function enqueue_shared( string $name ): string {
		return $this->enqueue_built( 'shared', $name );
	}

	/**
	 * Register everything the build produced with WordPress.
	 *
	 * One loop over the manifest branches only on the `kind` each row states. A row
	 * carries the handle the build registered it under, so no name is composed
	 * here.
	 *
	 * @return void
	 * @throws DiscoveryException When a manifest is present but does not describe entries.
	 *
	 * @internal
	 */
	public function register_built(): void {
		foreach ( $this->get_build_manifest() as $handle => $fields ) {
			// No script survived the build: a style-only entry, or one whose
			// JavaScript compiled to nothing but webpack's own runtime.
			if ( isset( $fields['js'] ) ) {
				$this->register_built_script( $handle, $fields );
			}

			$this->register_built_style( $handle, $fields );
		}
	}

	/**
	 * Enqueue one of this plugin's entries, whichever kind it is.
	 *
	 * A classic script and an ES module are separate WordPress registries with
	 * separate enqueue functions. This method picks the right one, so changing an
	 * entry's kind is a one-line change in its own `package.json`.
	 *
	 * @param string $name The entry's local name, e.g. `settings`.
	 * @return string The handle or module id that was enqueued.
	 * @throws \InvalidArgumentException When no entry of that name was built.
	 */
	public function enqueue_entry( string $name ): string {
		return $this->enqueue_built( 'entry', $name );
	}

	/**
	 * The absolute path of the stylesheet an entry built.
	 *
	 * On a right-to-left site it is the `-rtl` file, when the build wrote one.
	 * The stylesheets of shared packages the entry imports are not included.
	 *
	 * @param string $name The entry's local name, e.g. `form`.
	 * @return string|null The path, or null when the entry built no stylesheet.
	 * @throws \InvalidArgumentException When no entry of that name was built.
	 */
	public function get_entry_css_path( string $name ): ?string {
		$file = $this->get_entry_css_file( $name );

		if ( null === $file ) {
			return null;
		}

		$layer = $this->get_build_manifest()[ $this->get_built_handle( 'entry', $name ) ]['layer'] ?? Layers::BASE;

		return Layers::BASE === $layer
			? $this->with( Path::class )->get_plugin_path( self::BUILD_ROOT . '/' . $file )
			: $this->get_plugin()->get_layers()->get_paths( self::BUILD_ROOT . '/' . $file )[ $layer ];
	}

	/**
	 * The URL of the file {@see get_entry_css_path()} returns, unversioned.
	 *
	 * To load the stylesheet on a page, use `enqueue_entry()`.
	 *
	 * @param string $name The entry's local name, e.g. `form`.
	 * @return string|null The URL, or null when the entry built no stylesheet.
	 * @throws \InvalidArgumentException When no entry of that name was built.
	 */
	public function get_entry_css_url( string $name ): ?string {
		$file = $this->get_entry_css_file( $name );

		return null === $file ? null : $this->get_row_url( $this->get_build_manifest()[ $this->get_built_handle( 'entry', $name ) ], $file );
	}

	/**
	 * The CSS of the file {@see get_entry_css_path()} returns, read from disk.
	 *
	 * Use it where WordPress takes CSS as text, such as a block editor's `styles`
	 * setting. Enqueued stylesheets do not reach the editor's canvas iframe.
	 *
	 * ```
	 * $settings['styles'][] = array( 'css' => $assets->get_entry_css( 'form' ) );
	 * ```
	 *
	 * @param string $name The entry's local name, e.g. `form`.
	 * @return string The CSS, or an empty string when the entry built no stylesheet.
	 * @throws \InvalidArgumentException When no entry of that name was built.
	 * @throws \RuntimeException When the manifest names a stylesheet that cannot be read.
	 */
	public function get_entry_css( string $name ): string {
		$path = $this->get_entry_css_path( $name );

		return null === $path ? '' : $this->with( Path::class )->read_file( $path );
	}

	/**
	 * Register everything the build produced, on every request.
	 *
	 * Runs under the `init` hook key in `bootstrap.php`. `init` is the first point at
	 * which WordPress accepts a registration, and it is before every hook that
	 * enqueues one. Those hooks cover the front end, the admin and the block
	 * editor, so one registration serves all three.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		$this->register_built();
	}

	/**
	 * Resolve the version an asset registers with.
	 *
	 * `false` means the plugin's own version, read from its entry file header.
	 * Passed through as `false`, WordPress would use its own version. A plugin
	 * release that changed a script would then keep the old cache key.
	 *
	 * A string is used as given, and `null` still means "no version". A plugin whose
	 * entry file declares no `Version:` header registers the asset unversioned.
	 *
	 * @param string|bool|null $version The version as the caller gave it.
	 * @return string|null The version to register with.
	 */
	private function get_asset_version( $version ) {
		if ( false !== $version ) {
			return $version;
		}

		return $this->get_plugin()->get_version();
	}

	/**
	 * Which layer's row is used for a handle more than one layer may build.
	 *
	 * @param string                              $handle   The handle.
	 * @param array<string, array<string, mixed>> $by_layer Each layer's row, by layer name.
	 * @return string|null The layer whose row is used, or null when one removed the package.
	 * @throws DiscoveryException When two layers build one entry, or one package without an override.
	 */
	private function get_row_layer( string $handle, array $by_layer ): ?string {
		$first = (array) \reset( $by_layer );

		if ( 'shared' === ( $first['source'] ?? null ) ) {
			$path = self::BUILD_ROOT . '/' . self::SHARED_SEGMENT . '/' . $first['name'];

			return $this->get_plugin()->get_layers()->choose_layer( $path, \array_map( static fn ( array $row ): string => (string) $row['from'], $by_layer ) );
		}

		$kept = (string) \array_key_first( $by_layer );

		// Outside debug, an add-on's entry is left out for the plugin's, or for an earlier add-on's.
		foreach ( $by_layer as $layer => $row ) {
			if ( $layer === $kept ) {
				continue;
			}

			$keep = $this->get_plugin()->get_layers()->settle_name_clash( (string) $by_layer[ $kept ]['from'], (string) $row['from'], $handle );

			if ( null === $keep ) {
				throw DiscoveryException::layer_entry_collision( \esc_html( (string) ( $first['name'] ?? $handle ) ), \esc_html( (string) $by_layer[ $kept ]['from'] ), \esc_html( (string) $row['from'] ) );
			}

			$kept = $keep === (string) $row['from'] ? (string) $layer : $kept;
		}

		return $kept;
	}

	/**
	 * Reports a `build/shared/{name}` entry naming a package no layer built.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $rows Every row read, by handle and layer.
	 * @return void
	 * @throws DiscoveryException When a layer lists a package that no layer built.
	 */
	private function check_listed_packages( array $rows ): void {
		$prefix = self::BUILD_ROOT . '/' . self::SHARED_SEGMENT . '/';
		$built  = array();

		foreach ( $rows as $by_layer ) {
			$first = (array) \reset( $by_layer );

			if ( 'shared' === ( $first['source'] ?? null ) ) {
				$built[ $prefix . $first['name'] ] = true;
			}
		}

		foreach ( $this->get_plugin()->get_layers()->get_applied() as $layer ) {
			foreach ( \array_merge( $layer->get_overridden_paths(), $layer->get_removed_paths() ) as $entry ) {
				if ( \str_starts_with( $entry, $prefix ) && ! isset( $built[ $entry ] ) && ! \str_contains( \substr( $entry, \strlen( $prefix ) ), '/' ) ) {
					$this->get_plugin()->get_layers()->choose_layer( $entry, array() );
				}
			}
		}
	}

	/**
	 * The URL of a file a row names, in the build of the row's layer.
	 *
	 * @param array<string, mixed> $fields The row.
	 * @param string               $file   A path relative to the build root.
	 * @return string
	 */
	private function get_row_url( array $fields, string $file ): string {
		$layer = (string) ( $fields['layer'] ?? Layers::BASE );

		return Layers::BASE === $layer
			? $this->get_build_url( $file )
			: $this->get_plugin()->get_layers()->get_url( $layer, self::BUILD_ROOT . '/' . \ltrim( $file, '/\\' ) );
	}

	/**
	 * Everything the build produced from one source, keyed by local name.
	 *
	 * The manifest is keyed by handle, which suits registering and does not suit
	 * lookup by name. Each row says where it came from and what it is called. This
	 * method filters the manifest and does not read the key a second time.
	 *
	 * @param string $source Which the caller wants: `entry` or `shared`.
	 * @return array<string, array<string, mixed>> Manifest fields plus `handle`, keyed by local name.
	 * @throws DiscoveryException When a manifest is present but does not describe entries.
	 */
	private function get_built( string $source ): array {
		$found = array();

		foreach ( $this->get_build_manifest() as $handle => $fields ) {
			if ( $source !== ( $fields['source'] ?? null ) ) {
				continue;
			}

			$found[ $fields['name'] ] = $fields + array( 'handle' => $handle );
		}

		return $found;
	}

	/**
	 * The handle one built thing registered under.
	 *
	 * @param string $source Which set to look in: `entry` or `shared`.
	 * @param string $name   Its local name.
	 * @return string The registered handle or module id.
	 * @throws \InvalidArgumentException When nothing of that name was built.
	 */
	private function get_built_handle( string $source, string $name ): string {
		$built = $this->get_built( $source );

		if ( ! isset( $built[ $name ] ) ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'No built %s named "%s". Built: %s',
					'shared' === $source ? 'package' : 'entry',
					\esc_html( $name ),
					array() === $built ? 'none' : \esc_html( \implode( ', ', \array_keys( $built ) ) )
				)
			);
		}

		return $built[ $name ]['handle'];
	}

	/**
	 * The build-root-relative stylesheet of an entry, right-to-left on such a site.
	 *
	 * @param string $name The entry's local name.
	 * @return string|null The file, or null when the entry built no stylesheet.
	 * @throws \InvalidArgumentException When no entry of that name was built.
	 */
	private function get_entry_css_file( string $name ): ?string {
		$fields = $this->get_build_manifest()[ $this->get_built_handle( 'entry', $name ) ];
		$file   = \is_rtl() && isset( $fields['rtl'] ) ? $fields['rtl'] : ( $fields['css'] ?? null );

		return \is_string( $file ) && '' !== $file ? \ltrim( $file, '/\\' ) : null;
	}

	/**
	 * Enqueue one built thing, into whichever registry it belongs to.
	 *
	 * @param string $source Which set to look in: `entry` or `shared`.
	 * @param string $name   Its local name.
	 * @return string The handle or module id that was enqueued.
	 * @throws \InvalidArgumentException When nothing of that name was built.
	 */
	private function enqueue_built( string $source, string $name ): string {
		$handle = $this->get_built_handle( $source, $name );
		$fields = $this->get_build_manifest()[ $handle ] ?? array();

		if ( 'module' === ( $fields['kind'] ?? 'script' ) ) {
			\wp_enqueue_script_module( $handle );
		} elseif ( \wp_script_is( $handle, 'registered' ) ) {
			// A style-only entry has no script to enqueue, and asking for one
			// would be WordPress's "dependency is not registered" notice.
			\wp_enqueue_script( $handle );
		}

		if ( \wp_style_is( $handle, 'registered' ) ) {
			\wp_enqueue_style( $handle );
		}

		// An entry with no stylesheet of its own has nothing to hang the shared
		// packages' stylesheets on, so they are enqueued here.
		foreach ( $this->get_style_dependencies( $fields ) as $style ) {
			\wp_enqueue_style( $style );
		}

		return $handle;
	}

	/**
	 * Register one built row's script, into whichever registry its kind names.
	 *
	 * @param string               $handle The handle the build assigned it.
	 * @param array<string, mixed> $fields Its manifest fields.
	 * @return void
	 */
	private function register_built_script( string $handle, array $fields ): void {
		$source       = $this->get_row_url( $fields, $fields['js'] );
		$dependencies = $fields['dependencies'] ?? array();
		$version      = $fields['version'] ?? null;

		if ( 'module' === ( $fields['kind'] ?? 'script' ) ) {
			\wp_register_script_module( $handle, $source, $dependencies, $version );

			$this->set_module_translations( $handle, $dependencies );

			return;
		}

		// Defaults to the footer: a script depending on wp-element or
		// wp-api-fetch almost always needs to run after the DOM and after those
		// are available.
		\wp_register_script( $handle, $source, $dependencies, $version, array( 'in_footer' => true ) );

		$this->set_translations( $handle, $dependencies );
	}

	/**
	 * Tell WordPress where a registered script module's translations are.
	 *
	 * The module counterpart of {@see set_translations()}. WordPress loads module
	 * translations itself only from the `default` text domain. The plugin's own
	 * domain has to be named.
	 *
	 * @rationale This method is unreachable from today's build. WordPress 7.2
	 * registers no `@wordpress/i18n` script module, and the dependency-extraction
	 * plugin throws for a module that imports the script. It stays because it costs
	 * nothing and takes effect once a build can emit that dependency.
	 *
	 * @param string            $handle       The registered module id.
	 * @param array<int, mixed> $dependencies What it imports.
	 * @return void
	 */
	private function set_module_translations( string $handle, array $dependencies ): void {
		// 7.0 and later only; the module loads, untranslated, on 6.9.
		if ( ! \function_exists( 'wp_set_script_module_translations' ) || ! \in_array( '@wordpress/i18n', $this->get_dependency_ids( $dependencies ), true ) ) {
			return;
		}

		$plugin = $this->get_plugin();

		// An empty path is core's own "look where languages always are", which
		// a plugin naming no `Domain Path` leaves as null.
		\wp_set_script_module_translations( $handle, $plugin->get_text_domain(), $plugin->get_languages_path() ?? '' );
	}

	/**
	 * The stylesheets of the shared packages a built row imports, however deep.
	 *
	 * A shared package that imports another needs that one's stylesheet too, so
	 * the walk follows each package's own dependencies.
	 *
	 * @param array<string, mixed> $fields The row, as the build manifest has it.
	 * @return string[] Style handles.
	 */
	private function get_style_dependencies( array $fields ): array {
		$manifest = $this->get_build_manifest();
		$queue    = $this->get_dependency_ids( $fields['dependencies'] ?? array() );
		$seen     = array();
		$styles   = array();

		while ( array() !== $queue ) {
			$dependency = (string) \array_shift( $queue );

			if ( isset( $seen[ $dependency ] ) || ! isset( $manifest[ $dependency ] ) ) {
				continue;
			}

			$seen[ $dependency ] = true;

			if ( isset( $manifest[ $dependency ]['css'] ) ) {
				$styles[] = $dependency;
			}

			\array_push( $queue, ...$this->get_dependency_ids( $manifest[ $dependency ]['dependencies'] ?? array() ) );
		}

		return $styles;
	}

	/**
	 * Each dependency's handle, whether written as one or as a module import.
	 *
	 * @param array<int, mixed> $dependencies Handles, or `array( 'id' => … )` for a module.
	 * @return string[]
	 */
	private function get_dependency_ids( array $dependencies ): array {
		$ids = array();

		foreach ( $dependencies as $dependency ) {
			$id = \is_array( $dependency ) ? ( $dependency['id'] ?? null ) : $dependency;

			if ( \is_string( $id ) ) {
				$ids[] = $id;
			}
		}

		return $ids;
	}

	/**
	 * Tell WordPress where a registered script's translations are.
	 *
	 * Only a script that depends on `wp-i18n` can hold a `@wordpress/i18n` string,
	 * so only that one is asked about. WordPress looks for the JSON file that
	 * `wp i18n make-json` wrote (`{domain}-{locale}-{md5 of the build path}.json`):
	 *
	 * - in the plugin's languages directory, when the plugin names one;
	 * - in `wp-content/languages/plugins`, always.
	 *
	 * @param string   $handle       The registered script handle.
	 * @param string[] $dependencies The handles it depends on.
	 * @return void
	 */
	private function set_translations( string $handle, array $dependencies ): void {
		if ( ! \in_array( 'wp-i18n', $dependencies, true ) ) {
			return;
		}

		$plugin = $this->get_plugin();

		\wp_set_script_translations( $handle, $plugin->get_text_domain(), $plugin->get_languages_path() );
	}

	/**
	 * Register one built row's stylesheet, when the build produced one.
	 *
	 * It uses the same handle as its script, so a caller enqueues both with one name.
	 * A style-only entry has no `.asset.php` to take a content hash from, so it uses
	 * the plugin's own version.
	 *
	 * @param string               $handle The handle the build assigned it.
	 * @param array<string, mixed> $fields Its manifest fields.
	 * @return void
	 */
	private function register_built_style( string $handle, array $fields ): void {
		if ( ! isset( $fields['css'] ) ) {
			return;
		}

		// The stylesheets of the shared packages it imports go with it:
		// WordPress prints a script's dependencies, never the stylesheets that
		// share their handles.
		\wp_register_style(
			$handle,
			$this->get_row_url( $fields, $fields['css'] ),
			$this->get_style_dependencies( $fields ),
			$fields['version'] ?? $this->get_plugin()->get_version()
		);

		// Mirror core's block-style registration (wp_register_style( ..., 'rtl',
		// 'replace' )): opt a style into RTL swapping only when RTLCSS produced
		// a distinct file for it.
		if ( isset( $fields['rtl'] ) ) {
			\wp_style_add_data( $handle, 'rtl', 'replace' );
		}
	}

	/**
	 * Refuse a manifest that an older build configuration wrote.
	 *
	 * `wp zt update` refreshes the copied PHP but leaves `webpack.config.js` alone,
	 * because it is generated once and yours to edit. An updated plugin can
	 * therefore meet a manifest in the older shape.
	 *
	 * Every row now says where it came from. A row that does not comes from a build
	 * that keyed by entry path and nested its dependencies under `asset`. Reading it
	 * would register nothing and look like a plugin with no JavaScript.
	 *
	 * An entry keyed by any handle other than {@see get_asset_slug()}'s is refused the
	 * same way.
	 *
	 * @param string               $path    The manifest that was read.
	 * @param array<string, mixed> $entries What it returned.
	 * @return void
	 * @throws DiscoveryException When the manifest predates the current shape.
	 */
	private function assert_current_manifest( string $path, array $entries ): void {
		foreach ( $entries as $handle => $fields ) {
			if ( ! \is_array( $fields ) || ! isset( $fields['source'] ) ) {
				throw new DiscoveryException(
					\sprintf(
						'The build manifest "%s" was written by an older build configuration. Run '
							. '`wp zt add assets --force` to refresh webpack.config.js, then rebuild.',
						\esc_html( $path )
					)
				);
			}

			// The handle is how WordPress finds it; the name is how you do. A row
			// without one registers fine and answers to nothing.
			if ( ! isset( $fields['name'] ) || ! \is_string( $fields['name'] ) ) {
				throw new DiscoveryException(
					\sprintf(
						'The build manifest row "%s" in "%s" declares no "name" to look it up by.',
						\esc_html( $handle ),
						\esc_html( $path )
					)
				);
			}

			// An entry is registered under the handle you would compose for it.
			// One that is not was keyed by an older configuration, before the
			// slug was joined with `_`.
			if ( 'entry' === $fields['source'] && $handle !== $this->get_asset_slug( $fields['name'] ) ) {
				throw new DiscoveryException(
					\sprintf(
						'The build manifest "%1$s" registers the entry "%2$s" as "%3$s" rather than "%4$s": it was written by an older build configuration. Run '
							. '`wp zt add assets --force` to refresh webpack.config.js, then rebuild.',
						\esc_html( $path ),
						\esc_html( $fields['name'] ),
						\esc_html( (string) $handle ),
						\esc_html( $this->get_asset_slug( $fields['name'] ) )
					)
				);
			}
		}
	}

	/**
	 * The stylesheet one entry produced, and whether it has an RTL variant.
	 *
	 * This method probes the build directory instead of reading the manifest. It
	 * serves the one path the manifest does not describe: a build entry named by
	 * hand through {@see register_script_from_manifest()}. Such an entry may be a
	 * block's script or anything else outside `src/entries/`.
	 *
	 * Everything the manifest describes records the stylesheet it emitted and is
	 * registered from that.
	 *
	 * Only `{entry}.css` is looked for. A source file called `style.scss` is written
	 * as `style-{entry}.css`, which cannot be derived from the entry name. An entry
	 * with such a stylesheet needs the manifest, and has it.
	 *
	 * @param string $entry The build entry name.
	 * @return array{css?: string, rtl?: string} Build-root-relative paths, empty when there is no stylesheet.
	 */
	private function get_entry_styles( string $entry ): array {
		if ( ! $this->with( Path::class )->plugin_file_exists( self::BUILD_ROOT . '/' . $entry . '.css' ) ) {
			return array();
		}

		$styles = array( 'css' => $entry . '.css' );

		if ( $this->with( Path::class )->plugin_file_exists( self::BUILD_ROOT . '/' . $entry . '-rtl.css' ) ) {
			$styles['rtl'] = $entry . '-rtl.css';
		}

		return $styles;
	}

	/**
	 * Read a `@wordpress/scripts`-generated `{entry}.asset.php` manifest.
	 *
	 * This is the per-entry file, not the build manifest. It serves callers that name
	 * a build entry by its path, which the build manifest no longer keys by.
	 *
	 * @param string $entry The build entry name, e.g. 'app' for 'app.asset.php'.
	 * @return array{dependencies: string[], version: string} The manifest's dependencies and version.
	 * @throws \InvalidArgumentException When the manifest file does not exist or is malformed.
	 */
	private function get_manifest( string $entry ): array {
		$manifest_path = $this->with( Path::class )->get_plugin_path( self::BUILD_ROOT . '/' . $entry . '.asset.php' );

		if ( ! \is_file( $manifest_path ) ) {
			throw new \InvalidArgumentException( 'Asset manifest does not exist: ' . \esc_html( $manifest_path ) );
		}

		$manifest = require $manifest_path;

		if ( ! \is_array( $manifest ) || ! isset( $manifest['dependencies'], $manifest['version'] )
			|| ! \is_array( $manifest['dependencies'] ) || ! \is_string( $manifest['version'] )
		) {
			throw new \InvalidArgumentException(
				\sprintf(
					'Asset manifest "%s" must return an array with "dependencies" (array) and "version" (string) keys. Got: %s',
					\esc_html( $manifest_path ),
					\esc_html( \is_object( $manifest ) ? $manifest::class : \gettype( $manifest ) )
				)
			);
		}

		return $manifest;
	}
}
