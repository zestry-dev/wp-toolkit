<?php

/**
 * DevTools command: `wp zt make script`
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
use Zestry\WPToolkit\DevTools\RuntimePlugin;
use Zestry\WPToolkit\DevTools\StubRenderer;

/**
 * `wp zt make script <name>`: generates a script entry or a shared package.
 */
final class MakeScript extends MakeCommand {

	/**
	 * Whether this run writes a shared package rather than an entry.
	 *
	 * Set from `--shared` before anything else runs. The stub, the directory and
	 * the name rule depend on it, and none of those hooks receives the command's
	 * arguments.
	 *
	 * @var bool
	 */
	private bool $shared = false;

	/**
	 * The resolved `--kind` value, once resolved.
	 *
	 * @var string|null
	 */
	private ?string $kind = null;

	/**
	 * Generate a script of this plugin's own, or a package its scripts share.
	 *
	 * The command writes one of two things. An entry is a script you enqueue. A
	 * shared package is code that your other scripts import.
	 *
	 * ## ENTRIES
	 *
	 * Without `--shared`, the command writes an entry under
	 * `src/entries/<name>/`. The build compiles it to `build/entries/<name>`, and
	 * the `assets` module registers it on `init`. One call enqueues it, from an
	 * admin page, a shortcode or anywhere else:
	 *
	 *     $this->with( Assets::class )->enqueue_entry( 'settings' );
	 *
	 * The stylesheet beside `index.ts` is imported by it, which gets it built.
	 * It is registered under the same handle, so enqueuing the script brings it
	 * along.
	 *
	 * ## SHARED PACKAGES
	 *
	 * With `--shared`, the command writes an npm workspace under
	 * `src/shared/<name>/`. You import it by name from anywhere in the plugin: an
	 * entry, a block or another shared package:
	 *
	 *     import { greet } from '@acme-plugin/formatting';
	 *
	 * Nothing that imports it bundles a copy. The build compiles it once into
	 * `build/shared/`, and every importer lists it as a dependency, as it does
	 * `@wordpress/element`.
	 *
	 * - The scope is your plugin slug.
	 * - A package name is an npm name, so it takes no capitals or spaces. The
	 *   command writes any other name as the one npm accepts and says what it
	 *   wrote.
	 * - Run `npm install` afterwards. npm links the new directory into
	 *   `node_modules/`, and until then the import resolves to nothing.
	 *
	 * ## BOTH KINDS
	 *
	 * The `webpack.config.js` that `wp zt add assets` writes builds both kinds,
	 * so one build produces blocks, entries and shared packages together. A stock
	 * `@wordpress/scripts` setup cannot do that. The
	 * [JavaScript guide](../javascript.md) says why.
	 *
	 * `--kind=module` registers an ES module:
	 *
	 * - For an entry, it holds Interactivity API code outside a block.
	 * - For a shared package, its importers must be modules themselves.
	 *
	 * An entry defaults to `script`. A shared package asks when you omit the flag.
	 *
	 * ## OPTIONS
	 *
	 * <name>
	 * : The name, in kebab-case, e.g. `settings` or `formatting`.
	 *
	 * [--shared]
	 * : Write a package other scripts import, rather than an entry you enqueue.
	 *
	 * [--kind=<kind>]
	 * : How WordPress loads it. `script` registers a classic handle. `module`
	 * registers an ES module and needs WordPress 6.5 or newer.
	 * ---
	 * options:
	 *   - script
	 *   - module
	 * ---
	 *
	 *
	 * [--yes]
	 * : Overwrite an existing file without asking, and take `script` for an
	 * omitted `--kind` rather than asking.
	 *
	 * [--layer=<name>]
	 * : Write the script into a layer's `src/` instead, which the layer's own
	 * build compiles. `wp zt make layer` sets the layer up.
	 *
	 * ## EXAMPLES
	 *
	 *     # A script for an admin screen.
	 *     $ wp zt make script settings
	 *     Success: Created src/entries/settings (2 files)
	 *
	 *     # An ES module, for Interactivity API code outside a block.
	 *     $ wp zt make script cart --kind=module
	 *     Success: Created src/entries/cart (3 files)
	 *
	 *     # A package your other scripts import by name.
	 *     $ wp zt make script formatting --shared --kind=script
	 *     Success: Created src/shared/formatting (2 files)
	 *
	 *     # A shared ES module, imported by name at run time.
	 *     $ wp zt make script runtime --shared --kind=module
	 *     Success: Created src/shared/runtime (2 files)
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		$this->shared = ! empty( $assoc_args['shared'] );

		parent::handle( $args, $assoc_args );
	}

	/**
	 * Values the stubs need beyond the name.
	 *
	 * @param string $name       The local name.
	 * @param array  $assoc_args WP-CLI's named arguments.
	 * @return array<string, string>
	 */
	protected function get_extra_values( string $name, array $assoc_args ): array {
		/*
		 * Deliberately not the registered handle: the build composes that, and a
		 * guess written into a comment would be a wrong instruction rather than
		 * a missing one. The slug is the npm scope and the CSS class prefix.
		 */
		$slug = $this->get_scope();

		if ( ! $this->shared ) {
			return array( 'slug' => $slug );
		}

		$kind = $this->resolve_kind( $assoc_args );

		/*
		 * Only `kind`. The generated `webpack.config.js` composes a package's
		 * handle and global from this slug and the directory name, and writes the
		 * handle into every importer's `.asset.php`. A second copy here could
		 * disagree with the one that counts.
		 */
		$wordpress = \sprintf( "{\n\t\t\"kind\": \"%s\"\n\t}", $kind );

		$loading = 'script' === $kind
			? \sprintf( 'WordPress loads it as the `%s_shared-%s` script handle.', $slug, $name )
			: \sprintf( 'WordPress loads it as the `@%s/%s` module.', $slug, $name );

		return array(
			'slug'            => $slug,
			'export_name'     => 'greet',
			'wordpress_block' => $wordpress,
			'loading_note'    => $loading,
		);
	}

	/**
	 * A classic entry needs no `package.json`; only a module entry declares itself.
	 *
	 * A shared package always has one, since that is what makes it a workspace.
	 *
	 * @param string $relative_stub The stub file's path relative to the stub directory.
	 * @param array  $assoc_args    WP-CLI's named arguments.
	 * @return bool
	 */
	protected function should_write( string $relative_stub, array $assoc_args ): bool {
		if ( ! $this->shared && 'package.json.stub' === $relative_stub ) {
			return 'module' === ( $assoc_args['kind'] ?? 'script' );
		}

		return true;
	}

	/**
	 * Either one is a directory, not a file, so the `.php` default does not apply.
	 *
	 * @param string $dir  The resolved destination directory.
	 * @param string $name The local name given on the command line.
	 * @return string
	 */
	protected function get_destination_path( string $dir, string $name ): string {
		return \trim( $dir, '/\\' ) . '/' . $name;
	}

	protected function get_stub(): string {
		return $this->shared ? 'script/shared' : 'script/entry';
	}

	/**
	 * The name npm will accept, for a shared package; an entry's is written as given.
	 *
	 * @param string $name The local name given on the command line.
	 * @return string
	 */
	protected function normalize_name( string $name ): string {
		return $this->shared ? $this->with( StubRenderer::class )->to_slug( $name ) : $name;
	}

	/**
	 * @return string
	 */
	protected function get_name_constraint(): string {
		return 'a shared package is an npm workspace, and an npm package name takes no capitals or spaces.';
	}

	protected function get_default_dir( array $config ): string {
		return $this->shared ? 'src/shared' : 'src/entries';
	}

	/**
	 * The npm scope this plugin's shared packages sit under.
	 *
	 * The plugin's own slug, which the generated `webpack.config.js` also carries.
	 * The import name of a package and the handle the build registers it under
	 * both come from that one string. `wp zt make block` takes a block namespace
	 * from the same place, and `add assets` writes the build configuration from
	 * it.
	 *
	 * Not the text domain: that names a translation catalog, and is free to
	 * differ from the slug.
	 *
	 * @return string
	 */
	private function get_scope(): string {
		return $this->with( StubRenderer::class )->to_slug(
			$this->with( RuntimePlugin::class )->get_slug_or_default( $this->with( ConsumerPlugin::class )->get_plugin_root() )
		);
	}

	/**
	 * How WordPress should load a shared package, asking when `--kind` was not given.
	 *
	 * @param array<string, mixed> $assoc_args WP-CLI's named arguments.
	 * @return string
	 */
	private function resolve_kind( array $assoc_args ): string {
		if ( null !== $this->kind ) {
			return $this->kind;
		}

		$given = $assoc_args['kind'] ?? null;

		if ( 'script' === $given || 'module' === $given ) {
			$this->kind = $given;

			return $this->kind;
		}

		/*
		 * Not confirm()'s own --yes handling: that answers yes, which would make
		 * an unattended run produce a module. An omitted --kind takes the
		 * documented default instead, the way every other generator does.
		 */
		if ( ! empty( $assoc_args['yes'] ) ) {
			$this->kind = 'script';

			return $this->kind;
		}

		$this->kind = $this->confirm( 'Load it as an ES module? (script handle otherwise)', false )
			? 'module'
			: 'script';

		return $this->kind;
	}

	public static function get_type(): string {
		return 'script';
	}
}
