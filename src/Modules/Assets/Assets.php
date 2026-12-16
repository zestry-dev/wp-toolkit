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
use Zestry\WPToolkit\Modules\Path;

/**
 * Registers what the JavaScript build produced, and composes plugin asset URLs.
 *
 * On `init` it registers every entry and shared package the build wrote into
 * its manifest, each under the handle the build composed for it -- so
 * `enqueue_entry( 'settings' )` works from anywhere with no registration call
 * first. For an asset the build did not produce, `register_script()` and
 * `register_style()` resolve a URL under the plugin's `assets/` directory and
 * namespace the handle to the plugin slug, so `'app'` becomes
 * `'{plugin-slug}_app'` and cannot collide with core, a theme or another plugin.
 *
 * **Everything that returns a handle returns a real one**, ready to hand
 * straight to WordPress. Attaching inline code or data, adding registration
 * metadata, and enqueueing something registered by hand are WordPress's own
 * functions, called with that handle:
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
 * **Hand the data to the script, rather than leaving it on a global for the
 * script to find.** Both work. This one fails better: printed `after`, it calls
 * a function the bundle defined, so a bundle that did not load throws
 * `initialize is not a function` in the console instead of leaving an unread
 * global and a screen with nothing on it. It is core's own shape --
 * `wp.editWidgets.initialize( ... )`, `wp.editSite.initialize( ... )`.
 *
 * `after` is safe because an entry registers blocking, in the footer. Give a
 * script a `defer` strategy of your own and the inline code needs core's
 * `wp_add_inline_script( $handle, 'wp.domReady( ... )' )` wrapper too.
 *
 * `wp_json_encode()` rather than `wp_localize_script()`, which casts every
 * scalar it passes to a string -- `bindable: false` arrives as `""`, and every
 * field reads as bindable.
 *
 * `wp zt add assets` brings the build with it: a `webpack.config.js`
 * that compiles three directories, each with a different owner.
 *
 * | Source | Built to | Registered by |
 * | --- | --- | --- |
 * | `src/blocks/{name}/` | `{build}/blocks/{name}/` | WordPress, from `block.json` |
 * | `src/entries/{name}/` | `{build}/entries/{name}` | this module, as `{plugin-slug}_{name}` |
 * | `src/shared/{name}/` | `{build}/shared/{name}` | this module, as `{plugin-slug}_shared-{name}` |
 *
 * That merge is the reason the config exists: a stock `@wordpress/scripts`
 * setup builds one of the three and silently drops the rest. The
 * [JavaScript](../../javascript.md) guide covers why.
 *
 * The build composes every handle, and this module reads them. An entry and a
 * shared package can therefore share a name -- `src/entries/collections` and
 * `src/shared/collections` -- without one silently displacing the other.
 *
 * @example Your own script, built and registered
 * `wp zt make script settings` writes `src/entries/settings/`. The build
 * compiles it, this module registers it on `init`, and using it is one call --
 * from an admin page, a shortcode, anywhere:
 *
 * ```
 * $assets->enqueue_entry( 'settings' );
 * ```
 *
 * The stylesheet the entry imports is registered under that same handle, so it
 * comes along. Nothing derives its filename: `@wordpress/scripts` writes a
 * source file called `style.scss` as `style-{entry}.css` and any other name as
 * `{entry}.css`, so the build records what it actually emitted -- including the
 * RTL variant, which is swapped in the way core does it for block styles.
 *
 * @example An asset the build did not produce
 * `$src` is resolved through `get_asset_url()` -- relative to the plugin's
 * `assets/` directory -- into a full URL via the
 * `path` module, so you never construct asset URLs by hand.
 *
 * ```
 * $app = $assets->register_script( 'app', 'app.js' );
 * $assets->register_script( 'widgets', 'widgets.js', array( $app ) );
 * wp_enqueue_script( $app );
 * ```
 *
 * @example Sharing code between entries
 * A directory under `src/shared/` is an npm workspace imported by name, built
 * once into `{build}/shared/` rather than copied into every entry that imports
 * it. There is usually nothing to call: an importer declares the package in its
 * own `.asset.php`, so loading the importer loads the package. A shared
 * package's stylesheet is loaded with whatever imports it, as the importer's
 * own stylesheet's dependency (or enqueued directly, when the importer has none).
 *
 * A script that imports `@wordpress/i18n` gets its translations pointed at
 * your plugin's text domain and languages folder. A script module cannot yet:
 * WordPress ships no `@wordpress/i18n` module, and the build refuses a module
 * that imports the script. Translate its strings in PHP and hand them over,
 * with `wp_interactivity_state()` or the data the module is given.
 *
 * ```
 * // Only for a package nothing imports, or one a hand-registered script needs.
 * $assets->enqueue_shared( 'formatting' );
 * $assets->register_script( 'legacy', 'legacy.js', array( $assets->get_shared_handle( 'formatting' ) ) );
 * ```
 *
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
	 * One per compilation, since `--experimental-modules` runs two of them into
	 * the same directory and a single name would leave whichever finished last
	 * discarding the other's entries. Both are optional: a plugin that has never
	 * been built has neither, and a hand-rolled build may write neither.
	 *
	 * Each returns a **handle => fields** map, keyed by the name WordPress will
	 * know the thing as. Every field registering it needs is on the row:
	 * `source` (`entry` or `shared`) and `name` for looking it up, `kind` for
	 * which registry it belongs to, `js`/`css`/`rtl` as build-root-relative
	 * paths, `dependencies` and `version` from the extraction plugin, and a
	 * `global` for a shared script.
	 *
	 * That the key is the handle is the point: the build has already written
	 * that name into every importer's own `.asset.php`, so reading it back is
	 * what keeps the two halves agreeing.
	 *
	 * @rationale
	 * Composing a handle here as well would be a second opinion about a name the
	 * build already decided, and the two silently disagreeing is how an entry and
	 * a shared package of the same name ended up claiming one registration.
	 */
	const MANIFEST_FILENAMES = array( 'assets-manifest.php', 'assets-module-manifest.php' );

	/**
	 * Everything the build manifests describe, keyed by entry name, once read.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private ?array $manifest = null;

	/**
	 * The plugin-relative directory `@wordpress/scripts` builds into.
	 *
	 * The module's `BUILD_ROOT` constant, `build`, which is where the generated
	 * `webpack.config.js` writes. The manifest every entry and shared package is
	 * read from lives there too. To build elsewhere, change the constant and the
	 * output path in `webpack.config.js` together. The constant is in your copy of
	 * the module, so `wp zt update` keeps your edit and reports the file as
	 * edited rather than replacing it.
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
	 * Register a `@wordpress/scripts`-built script (and its stylesheet, if
	 * the build produced one) without enqueueing either.
	 *
	 * Reads `{entry}.asset.php` next to `{entry}.js` in the build
	 * directory for the script's WordPress dependencies and content-hash
	 * version, rather than requiring them to be hand-maintained. Any extra
	 * $deps are merged in after the manifest's own dependencies. When the
	 * build also produced `{entry}.css` (an entry that imports a stylesheet),
	 * it is registered too, under the same handle -- scripts and styles are
	 * separate WordPress registries, so this cannot collide -- versioned from
	 * the same manifest, since `@wordpress/scripts` does not generate a
	 * separate one for the stylesheet. Defaults to `in_footer`, since a
	 * script depending on `wp-element`/`wp-api-fetch`/etc. almost always
	 * needs to run after the DOM and those dependencies are available;
	 * pass an explicit $args to opt out.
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
			// Scripts and styles are separate WordPress registries, so the
			// script and its stylesheet can share the same handle -- a caller
			// enqueues both with the same handle rather than having to remember
			// a second, differently suffixed name for the style.
			\wp_register_style(
				$slug,
				$this->get_build_url( $styles['css'] ),
				array(),
				$manifest['version']
			);

			// Mirrors WordPress core's own block-style registration
			// (wp_register_style( ..., 'rtl', 'replace' )): only opt a style
			// into RTL swapping when RTLCSS actually produced a distinct file
			// for it, not on every registration.
			if ( isset( $styles['rtl'] ) ) {
				\wp_style_add_data( $slug, 'rtl', 'replace' );
			}
		}

		return $slug;
	}

	/**
	 * Every built shared package, keyed by its local name.
	 *
	 * The local name is the package directory's -- `src/shared/formatting` is
	 * `formatting` -- not the npm name it publishes itself under. That is the
	 * name the methods here take, and the one `wp zt make script --shared` was given.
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
	 * A directory under `src/entries/` -- `src/entries/settings/index.ts` is
	 * `settings`. Each is registered on `init` under the handle
	 * {@see get_asset_slug()} returns, so using one is a single call:
	 *
	 * ```
	 * $assets->enqueue_entry( 'settings' );
	 * ```
	 *
	 * An entry is a classic script unless a `package.json` beside it declares a
	 * `kind` of `module`, which builds it as an ES module and registers it with
	 * `wp_register_script_module()` instead. The two are separate WordPress
	 * registries, which is why {@see enqueue_entry()} is worth preferring over
	 * `wp_enqueue_script()` here.
	 *
	 * Blocks are not here: WordPress registers those from their own
	 * `block.json`, and registering them again under a second handle would
	 * load each twice.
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
	 * Every entry and every shared package -- but no blocks, which WordPress
	 * registers from their own `block.json` and which a row here would only
	 * describe a second time.
	 *
	 * Empty when the plugin has never been built, or was built by a
	 * configuration that writes no manifest.
	 *
	 * @return array<string, array<string, mixed>>
	 * @throws DiscoveryException When a manifest is present but does not describe entries.
	 */
	public function get_build_manifest(): array {
		if ( null !== $this->manifest ) {
			return $this->manifest;
		}

		$this->manifest = array();

		foreach ( self::MANIFEST_FILENAMES as $filename ) {
			$relative = self::BUILD_ROOT . '/' . $filename;

			if ( ! $this->with( Path::class )->plugin_file_exists( $relative ) ) {
				continue;
			}

			$path    = $this->with( Path::class )->get_plugin_path( $relative );
			$entries = require $path;

			if ( ! \is_array( $entries ) ) {
				throw new DiscoveryException(
					'The build manifest "' . \esc_html( $path ) . '" must return an array of entries.'
				);
			}

			$this->assert_current_manifest( $path, $entries );

			// Merged rather than replaced: the script and module builds each
			// write one, and both halves belong to the same plugin.
			$this->manifest += $entries;
		}

		return $this->manifest;
	}

	/**
	 * What WordPress knows a package as.
	 *
	 * A script's handle, or a module's id. Pass it as a dependency of a script
	 * registered by hand, the way `'wp-element'` would be.
	 *
	 * The build decided it, not this module: for a script it is
	 * `{plugin-slug}_shared-{name}`, and for a module the package's own npm
	 * name, because that is the specifier its importers import. Either way it is
	 * the string already written into every importer's `.asset.php`, which is
	 * why nothing here composes a second one.
	 *
	 * @param string $name The package's local name, e.g. `formatting`.
	 * @return string The registered handle or module id.
	 * @throws \InvalidArgumentException When no package of that name was built.
	 */
	public function get_shared_handle( string $name ): string {
		return $this->get_built_handle( 'shared', $name );
	}

	/**
	 * Whether a package is loaded as an ES module rather than a classic script.
	 *
	 * The two are separate WordPress registries that cannot depend on each
	 * other, so this is what decides which one a caller is dealing with.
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
	 * Rarely needed: an entry that imports a package already declares it as a
	 * dependency, so enqueuing the entry loads both. This is for a package
	 * nothing imports -- one loaded for its side effects, or shared with a
	 * script built outside this plugin.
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
	 * One loop over the manifest, with nothing to branch on but the `kind` each
	 * row states. A row carries the handle the build registered it under, so
	 * there is one way to read it and no name to compose here -- which is what
	 * lets an entry and a shared package share a local name without one of them
	 * claiming the other's registration.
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
	 * separate enqueue functions, so this picks the right one -- and changing an
	 * entry's kind stays a one-line change in its own `package.json`.
	 *
	 * @param string $name The entry's local name, e.g. `settings`.
	 * @return string The handle or module id that was enqueued.
	 * @throws \InvalidArgumentException When no entry of that name was built.
	 */
	public function enqueue_entry( string $name ): string {
		return $this->enqueue_built( 'entry', $name );
	}

	/**
	 * Register everything the build produced, on every request.
	 *
	 * Deferred to `init` because that is the first point WordPress accepts a
	 * registration, and it is still before every hook that enqueues one -- front
	 * end, admin and block editor alike, so one registration serves all three.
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
	 * Passing `false` through to WordPress instead would version the asset with
	 * *WordPress's* version, so a plugin release that changed a script would
	 * ship it behind an unchanged cache key -- invisible in development, where
	 * caches are off, and a support ticket in production.
	 *
	 * A string is used as given, and `null` still means "no version at all".
	 * Only `false` is reinterpreted, and only because WordPress's own meaning
	 * for it is of no use to a plugin.
	 *
	 * A plugin whose entry file declares no `Version:` header has nothing to
	 * fall back to, so the asset registers unversioned rather than carrying a
	 * version that says nothing.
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
	 * Everything the build produced from one source, keyed by local name.
	 *
	 * The manifest is keyed by handle, which is what registering wants and what
	 * looking something up by name does not. Each row already says where it came
	 * from and what it is called, so this is a filter rather than a second
	 * reading of the key.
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
		$source       = $this->get_build_url( $fields['js'] );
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
	 * The module counterpart of {@see set_translations()}: WordPress loads a
	 * module's translations itself only from the `default` text domain, so a
	 * plugin's own has to be named.
	 *
	 * @rationale Unreachable from today's build: WordPress 7.2 registers no
	 * `@wordpress/i18n` script module, and the dependency-extraction plugin
	 * throws for a module importing the script. Kept because it costs nothing
	 * and takes effect the day a build can emit that dependency.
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
	 * Only a script that depends on `wp-i18n` can hold a `@wordpress/i18n`
	 * string, so only that one is asked about. WordPress looks for the JSON file
	 * `wp i18n make-json` wrote (`{domain}-{locale}-{md5 of the build path}.json`)
	 * in the plugin's languages directory when it named one, and in
	 * `wp-content/languages/plugins` always.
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
	 * Under the same handle as its script: scripts and styles are separate
	 * WordPress registries, so the two cannot collide, and a caller enqueues
	 * both with one name.
	 *
	 * A style-only entry has no content hash to version by -- that lives in the
	 * `.asset.php` written beside a script, and there is no script here to have
	 * one -- so it falls back to the plugin's own version.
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
			$this->get_build_url( $fields['css'] ),
			$this->get_style_dependencies( $fields ),
			$fields['version'] ?? $this->get_plugin()->get_version()
		);

		// Mirrors WordPress core's own block-style registration
		// (wp_register_style( ..., 'rtl', 'replace' )): only opt a style into
		// RTL swapping when RTLCSS actually produced a distinct file for it.
		if ( isset( $fields['rtl'] ) ) {
			\wp_style_add_data( $handle, 'rtl', 'replace' );
		}
	}

	/**
	 * Refuse a manifest an older build configuration wrote.
	 *
	 * `wp zt update` refreshes the copied PHP but leaves `webpack.config.js`
	 * alone -- it is generated once and yours to edit -- so an updated plugin can
	 * arrive at a manifest written to the shape before this one. Every row now
	 * says where it came from; a row that does not is from a build that keyed by
	 * entry path and nested its dependencies under `asset`, and reading it would
	 * register nothing while looking like a plugin with no JavaScript. An entry
	 * keyed by any handle but {@see get_asset_slug()}'s is refused the same way.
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
	 * Probed rather than read from the manifest, because this serves the one
	 * path the manifest does not describe: a build entry named by hand through
	 * {@see register_script_from_manifest()}, which may be a block's script or
	 * anything else outside `src/entries/`. Everything the manifest *does*
	 * describe records the stylesheet it actually emitted, and is registered
	 * from that.
	 *
	 * Only `{entry}.css` is looked for. `@wordpress/scripts` splits a source file
	 * called `style.scss` into a chunk of its own and writes it as
	 * `style-{entry}.css`, which is not derivable from the entry name -- an entry
	 * whose stylesheet is named that way needs the manifest, and has it.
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
	 * The per-entry file, not the build manifest: this serves callers naming a
	 * build entry by its path, which is the one thing the build manifest no
	 * longer keys by. Everything it does describe is registered from the row
	 * itself, which already carries these two fields.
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
