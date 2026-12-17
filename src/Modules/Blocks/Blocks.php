<?php

/**
 * Blocks API: Blocks module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Blocks;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Traits\WithFolderWalker;
use Zestry\WPToolkit\Modules\Path;
use WP_Block_Type_Registry;

/**
 * Discovers plugin editor blocks and registers them with WordPress.
 *
 * > [!NOTE]
 * > **This module registers blocks; it does not help you write one.** It covers
 * > the PHP half: discovery, registration, wiring and rendering. The editor half
 * > is React against `@wordpress/block-editor`, and `wp zt make block` writes a
 * > working `edit.tsx` and stops there.
 *
 * A blocks directory holds one subdirectory per block, each with the `block.json`
 * that `@wordpress/scripts` compiled there. The module registers every one it
 * finds, so adding a block means building it, not writing another
 * `register_block_type()` call.
 *
 * The root is the built directory (`build/blocks`), not the source directory.
 * The `file:` paths in `block.json` are relative to the file, so they resolve
 * from the build output without rewriting.
 *
 * A block declares its PHP with `"supports": { "{plugin-slug}-php":
 * "file:./block.php" }`. That file returns a {@see Block} instance.
 *
 * - The module loads the file the first time the block renders.
 * - It wires the instance, so its PHP reaches the plugin's modules with
 *   `with()`.
 * - A file returning anything else throws a `DiscoveryException`.
 *
 * **A block's namespace must be exactly your plugin slug.** The module skips the
 * PHP of any other block. That block still registers and works in the editor, but
 * its render never runs.
 *
 * `wp zt make block` writes the right namespace into `block.json`, and the
 * toolkit renames nothing.
 *
 * A block that declares WordPress's own `render` field is left alone. A block
 * that declares neither is static. Both still register.
 *
 * A block is dynamic when it declares PHP. `wp zt make block --dynamic` writes the
 * `block.php`, and asks when you leave the flag out.
 * {@see \Zestry\WPToolkit\Modules\Blocks\Block} covers what that file returns.
 *
 * Registration reads `blocks-manifest.php` when one is present (see
 * `wp-scripts build --blocks-manifest`), which saves WordPress one `block.json`
 * read and decode per block. Without a manifest, the module walks the blocks
 * directory.
 *
 * @setup-hook init
 * @setup Group them in the inserter
 * ```
 * // bootstrap.php
 * return array(
 *     'init' => array(
 *         Blocks::class => static function ( Blocks $blocks ): void {
 *             $blocks->add_categories(
 *                 array(
 *                     'reports' => __( 'Reports', 'acme-plugin' ),
 *                     'charts'  => array(
 *                         'title' => __( 'Charts', 'acme-plugin' ),
 *                         'icon'  => 'chart-bar',
 *                     ),
 *                 )
 *             );
 *         },
 *     ),
 * );
 * ```
 *
 * The callback runs on that hook, right before the module registers anything,
 * so `__()` is safe there. A callback that runs at plugin load is before `init`.
 * A text domain used there logs `_load_textdomain_just_in_time` on every
 * request.
 */
class Blocks extends Module implements Bootable {

	use WithFolderWalker;

	/**
	 * The plugin-relative directory of built block directories.
	 */
	const BLOCKS_ROOT = 'build/blocks';

	/**
	 * Filename `wp-scripts build --blocks-manifest` writes into the build root.
	 */
	const MANIFEST_FILENAME = 'blocks-manifest.php';

	/**
	 * Block categories registered via add_categories(), in declaration order.
	 *
	 * @var array<int, array{slug: string, title: string, icon: string|null}>
	 */
	private array $categories = array();

	/**
	 * Block names already prepared this request.
	 *
	 * A block is prepared the first time it is about to render. Its assets are
	 * enqueued and, if it asks, its inner blocks are left to it. Both happen per
	 * block, not per occurrence, so a block that appears three times repeats
	 * neither.
	 *
	 * @var array<string, true>
	 */
	private array $prepared = array();

	/**
	 * What each of this plugin's blocks needs to find its render file.
	 *
	 * Keyed by block name.
	 *
	 * Recorded as blocks register, because `pre_render_block` receives a parsed block
	 * that names the block but not where its PHP lives. A key being present also marks
	 * the block as this plugin's.
	 *
	 * Holds `[ metadata file, render field, false ]` until the block first renders,
	 * then `[ metadata file, resolved path, true ]` once {@see get_render_file()} has
	 * built the path.
	 *
	 * @var array<string, array{0: string, 1: string, 2: bool}>
	 */
	private array $render_files = array();

	/**
	 * Each render file's class name, keyed by the file's path.
	 *
	 * @var array<string, class-string<Block>>
	 */
	private array $renderer_classes = array();

	/**
	 * Declare the block categories this plugin's blocks sit in.
	 *
	 * Call this from the module's entry in `bootstrap.php`, as its callback. A block
	 * claims a category with the `category` field in its own `block.json`. Declaring
	 * the category here makes the inserter show it as a group with its own title.
	 *
	 * Pass an array keyed by slug. A plain string is the title, and an array carries
	 * an `icon` alongside it:
	 *
	 * ```
	 * // bootstrap.php
	 * return array(
	 *     'init' => array(
	 *         Blocks::class => static function ( Blocks $blocks ): void {
	 *             $blocks->add_categories(
	 *                 array(
	 *                     'reports' => __( 'Reports', 'acme-plugin' ),
	 *                     'charts'  => array(
	 *                         'title' => __( 'Charts', 'acme-plugin' ),
	 *                         'icon'  => 'chart-bar',
	 *                     ),
	 *                 )
	 *             );
	 *         },
	 *     ),
	 * );
	 *
	 * // src/blocks/sales/block.json
	 * { "name": "acme-plugin/sales", "category": "reports" }
	 * ```
	 *
	 * The category and the block that claims it live in two files, and nothing checks
	 * that they match. A block that names an undeclared category is filed under
	 * Uncategorized, with no error. Keep the two in step by hand.
	 *
	 * A slug is registered as given. It is not prefixed with your plugin slug,
	 * because it must match what a hand-written `block.json` says. Prefixing would
	 * register `{plugin-slug}_reports` while every block still asked for `reports`.
	 *
	 * Choose a distinctive slug. Reusing a WordPress slug adds a second entry and
	 * does not rename the first. Those slugs are `text`, `media`, `design`,
	 * `widgets`, `theme` and `embed`.
	 *
	 * Categories appear in the inserter after WordPress's own, in the order declared.
	 * A later call appends to an earlier one.
	 *
	 * > [!IMPORTANT]
	 * > **Call `add_categories()` from the entry's callback, as the example does.**
	 * > The callback runs as the module is built, on `init` for an entry under
	 * > `'init'`, where `__()` works. A call while the plugin file loads logs
	 * > `_load_textdomain_just_in_time` on every request.
	 *
	 * @param array<string, string|array{title: string, icon?: string|null}> $categories Titles or configuration, keyed by slug.
	 * @return void
	 * @throws \InvalidArgumentException When an entry is an array without a title.
	 */
	public function add_categories( array $categories ): void {
		foreach ( $categories as $slug => $category ) {
			$is_config = \is_array( $category );

			if ( $is_config && ! isset( $category['title'] ) ) {
				throw new \InvalidArgumentException(
					\sprintf( 'Block category "%s" needs a title.', \esc_html( (string) $slug ) )
				);
			}

			$this->categories[] = array(
				'slug'  => (string) $slug,
				'title' => $is_config ? $category['title'] : $category,
				'icon'  => $is_config ? ( $category['icon'] ?? null ) : null,
			);
		}
	}

	/**
	 * Merge this plugin's declared categories into the editor's own.
	 *
	 * @param array<int, array<string, mixed>> $categories WordPress's own registered categories.
	 * @return array<int, array<string, mixed>> The merged categories.
	 *
	 * @internal
	 */
	public function filter_block_categories( array $categories ): array {
		// Appended, so this plugin's groups sit after WordPress's own in the
		// inserter, in the order they were declared.
		return \array_merge( $categories, $this->categories );
	}

	/**
	 * Prepare one of this plugin's blocks before WordPress renders it.
	 *
	 * Two things must happen after `init` and before a block renders. This is the
	 * only hook that fits both:
	 *
	 * - `skip_inner_blocks`: `WP_Block::render()` reads it from the block type
	 *   moments after this filter returns. Setting it here costs nothing for a block
	 *   that never renders. Setting it at registration would load every block's PHP
	 *   on `init` to answer a question most pages never ask.
	 * - `enqueue_assets()`: it needs the same timing. Calling it here, not in the
	 *   render callback, means a block whose render another filter short-circuits
	 *   still gets its library.
	 *
	 * Returns `$pre_render` unchanged, because this method reads the block and does
	 * not replace it.
	 *
	 * @param string|null          $pre_render   Whatever an earlier filter decided to render instead, or null.
	 * @param array<string, mixed> $parsed_block The block about to render.
	 * @return string|null $pre_render, unchanged.
	 * @throws DiscoveryException When the render file does not return a Block instance.
	 *
	 * @internal
	 */
	public function filter_pre_render_block( $pre_render, array $parsed_block ) {
		$name = (string) ( $parsed_block['blockName'] ?? '' );

		if ( ! isset( $this->render_files[ $name ] ) || isset( $this->prepared[ $name ] ) ) {
			return $pre_render;
		}

		$this->prepared[ $name ] = true;

		$class = $this->get_renderer_class( $this->get_render_file( $name ) );
		$class::enqueue_assets( $this->get_plugin() );

		if ( $class::skips_inner_blocks() ) {
			$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $name );

			if ( null !== $block_type ) {
				$block_type->skip_inner_blocks = true;
			}
		}

		return $pre_render;
	}

	/**
	 * Discover every built block and register it with WordPress.
	 *
	 * @return void
	 * @throws DiscoveryException When a render file returns the wrong value.
	 *
	 * @internal
	 */
	public function register_blocks(): void {
		$root_dir = $this->with( Path::class )->get_plugin_path( self::BLOCKS_ROOT );

		if ( ! $this->with( Path::class )->is_plugin_dir( self::BLOCKS_ROOT ) ) {
			// Absent: this plugin has none of these yet, which is not an error.
			return;
		}

		// Bound before any registration: it fires while a block registers, and
		// is what supplies each dynamic block's render callback.
		\add_filter( 'block_type_metadata_settings', array( $this, 'filter_block_settings' ), 10, 2 );
		\add_filter( 'pre_render_block', array( $this, 'filter_pre_render_block' ), 10, 2 );

		/*
		 * `wp-scripts build --blocks-manifest` writes the manifest beside the
		 * blocks directory, not inside it: for `build/blocks/*` that is
		 * `build/blocks-manifest.php`. Core resolves each manifest key as
		 * `{collection path}/{key}/block.json`, so the collection path is the
		 * blocks root and the manifest sits one level above it.
		 */
		$manifest_path = \rtrim( \dirname( self::BLOCKS_ROOT ), '/\\.' ) . '/' . self::MANIFEST_FILENAME;
		$manifest_path = \ltrim( $manifest_path, '/' );
		$manifest      = $this->with( Path::class )->get_plugin_path( $manifest_path );
		$has_manifest  = $this->with( Path::class )->plugin_file_exists( $manifest_path );

		// The manifest lists every block, so it is checked before the filesystem
		// is walked at all: one call registers the lot, reading no block.json.
		if ( $has_manifest ) {
			\wp_register_block_types_from_metadata_collection( $root_dir, $manifest );
			return;
		}

		foreach ( $this->get_discovered_directories() as $directory ) {
			// Returns false when the directory holds no readable `block.json`,
			// which would otherwise leave a built block simply absent from the
			// inserter.
			if ( false === \register_block_type( $directory ) ) {
				throw DiscoveryException::registration_refused( 'block', \esc_html( \basename( $directory ) ) );
			}
		}
	}

	/**
	 * Point a block's render at the Block instance its block.php returns.
	 *
	 * Installing a `render_callback` is what makes WordPress treat the block as
	 * dynamic. This filter fires before the block type is registered. It fires for
	 * a block from a manifest and for one from its own `block.json`.
	 *
	 * It receives the block's metadata. The module records the file here and reads
	 * it only when the block renders.
	 *
	 * @param array<string, mixed> $settings The settings the block is about to be registered with.
	 * @param array<string, mixed> $metadata The block's own metadata.
	 * @return array<string, mixed> The settings, with this module's renderer bound in when it has one.
	 *
	 * @internal
	 */
	public function filter_block_settings( array $settings, array $metadata ): array {
		$name = (string) ( $metadata['name'] ?? '' );

		if ( ! $this->owns( $name ) ) {
			return $settings;
		}

		// A block declaring WordPress's own `render` has asked for WordPress's
		// handling, and gets exactly that.
		if ( isset( $metadata['render'] ) ) {
			return $settings;
		}

		/*
		 * Read from `supports`, not the root. The block schema at
		 * `https://schemas.wp.org/trunk/block.json` sets `additionalProperties: false`
		 * on the root, so editors that read the `$schema` line flag a top-level
		 * `{namespace}-php`. `supports` allows extra properties, and WordPress passes
		 * an entry it does not recognize through untouched.
		 */
		$field    = $this->get_block_namespace() . '-php';
		$supports = $metadata['supports'] ?? array();
		$declared = \is_array( $supports ) ? ( $supports[ $field ] ?? null ) : null;

		if ( ! \is_string( $declared ) || '' === $declared ) {
			return $settings;
		}

		/*
		 * Record the two strings the path is built from, not the path. This runs at
		 * registration for every block, and a path is needed only when a block
		 * renders. The pair also tells filter_pre_render_block() the block is ours.
		 */
		$this->render_files[ $name ] = array( (string) $metadata['file'], $declared, false );

		// A fresh instance per occurrence, so anything a block stores on `$this`
		// during a render belongs to that occurrence alone.
		$settings['render_callback'] = function ( $attributes, $content, $block ) use ( $name ): string {
			return $this->load_renderer( $this->get_render_file( $name ) )
				->render( (array) $attributes, (string) $content, $block );
		};

		return $settings;
	}

	/**
	 * Every discovered block directory, keyed by its own directory name.
	 *
	 * @return array<string, string> Absolute directory paths keyed by directory name.
	 */
	public function get_discovered_blocks(): array {
		return $this->get_discovered_directories();
	}

	/**
	 * Register every block, and add this plugin's categories to the editor.
	 *
	 * Runs under the `init` hook key in `bootstrap.php`, where WordPress expects
	 * block types. Keep it there:
	 *
	 * - Earlier, the registry is not ready.
	 * - Later, the editor has already asked for the list.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		\add_filter( 'block_categories_all', array( $this, 'filter_block_categories' ) );

		$this->register_blocks();
	}

	/**
	 * Find every directory under the root that holds a `block.json`.
	 *
	 * @return array<string, string> Absolute directory paths keyed by directory name.
	 */
	private function get_discovered_directories(): array {
		$root_dir = $this->with( Path::class )->get_plugin_path( self::BLOCKS_ROOT );

		if ( ! $this->with( Path::class )->is_plugin_dir( self::BLOCKS_ROOT ) ) {
			// Absent: this plugin has none of these yet, which is not an error.
			return array();
		}

		$directories = array();

		/*
		 * The walker yields files, and a block is a directory, so `block.json`
		 * is what is matched and its parent is what is wanted. Depth 2 reaches
		 * one level below the root, which is where a built block sits.
		 */
		foreach ( $this->walk_folder( $root_dir, array( 'json' ), 2 ) as $file ) {
			if ( 'block.json' !== \basename( $file ) ) {
				continue;
			}

			$name = \dirname( $file );

			if ( '.' === $name ) {
				// A block.json directly in the root: the root is the block.
				$name = \basename( $root_dir );
			}

			$directories[ $name ] = $root_dir . '/' . \dirname( $file );
		}

		return $directories;
	}

	/**
	 * The class a render file returns, requiring the file once to find out.
	 *
	 * @param string $file Absolute path to a render file.
	 * @return class-string<Block>
	 * @throws DiscoveryException When the render file does not return a Block instance.
	 */
	private function get_renderer_class( string $file ): string {
		if ( ! isset( $this->renderer_classes[ $file ] ) ) {
			$this->load_renderer( $file );
		}

		return $this->renderer_classes[ $file ];
	}

	/**
	 * The absolute path of a block's render file.
	 *
	 * Built on demand from the two strings recorded at registration, and kept once
	 * built. The filesystem is not consulted, because `require` reports a missing
	 * file where it matters.
	 *
	 * @param string $name The block's namespaced name.
	 * @return string The render file's absolute path.
	 */
	private function get_render_file( string $name ): string {
		[ $metadata_file, $render, $resolved ] = $this->render_files[ $name ];

		if ( $resolved ) {
			return $render;
		}

		/*
		 * A third element rather than testing for a `file:` prefix: core's own
		 * remove_block_asset_path_prefix() treats the prefix as optional, so a
		 * bare "block.php" is valid and would otherwise look like a path that
		 * had already been resolved.
		 */
		$file = \wp_normalize_path(
			\dirname( $metadata_file ) . '/' . \preg_replace( '/^file:\.?\/?/', '', $render )
		);

		$this->render_files[ $name ] = array( $metadata_file, $file, true );

		return $file;
	}

	/**
	 * Whether a block belongs to this plugin, by its namespace.
	 *
	 * A block's name is `{namespace}/{name}`, and `wp zt make block` writes your slug
	 * as the namespace. The check is one prefix comparison, which matters on a filter
	 * that every registered block on the site reaches.
	 *
	 * The namespace is compared, not the file path. The result is independent of
	 * the install location, of a symlink in the path and of the blocks root.
	 *
	 * A block with a different namespace in its `block.json` opts out of this
	 * module's rendering.
	 *
	 * @param string $block_name The block's namespaced name.
	 * @return bool True when the block is this plugin's.
	 */
	private function owns( string $block_name ): bool {
		return \str_starts_with( $block_name, $this->get_block_namespace() . '/' );
	}

	/**
	 * This plugin's slug as a block namespace.
	 *
	 * Your slug unchanged. `Plugin` accepts only a slug that satisfies the namespace
	 * half of WordPress's block name pattern `/^[a-z0-9-]+\/[a-z0-9-]+$/`, so
	 * nothing needs converting.
	 *
	 * @return string
	 */
	private function get_block_namespace(): string {
		return $this->get_plugin()->get_slug();
	}

	/**
	 * Build a wired Block instance for one occurrence of a block.
	 *
	 * The render file is required once and its class name kept. An anonymous class
	 * still has a real name, so every later occurrence is a `new` on that name.
	 *
	 * The instance is built, not cloned. A clone is shallow and would share any
	 * object the block holds with every other occurrence.
	 *
	 * @param string $file Absolute path to a render file.
	 * @return Block A freshly wired instance.
	 * @throws DiscoveryException When the render file does not return a Block instance.
	 */
	private function load_renderer( string $file ): Block {
		if ( isset( $this->renderer_classes[ $file ] ) ) {
			$instance = new $this->renderer_classes[ $file ]();
			$this->get_plugin()->wire( $instance );

			return $instance;
		}

		// Buffered so a file that echoes instead of returning cannot print at
		// load time; it is reported as a wrong-typed discovery below either way.
		\ob_start();
		$instance = require $file;
		\ob_end_clean();

		// `require` yields int(1) for a file that returns nothing at all.
		if ( 1 === $instance ) {
			$instance = null;
		}

		if ( ! $instance instanceof Block ) {
			throw new DiscoveryException(
				\sprintf(
					'The file "%s" must return an instance of %s. Got: %s',
					\esc_html( $file ),
					Block::class,
					\esc_html( \is_object( $instance ) ? $instance::class : \gettype( $instance ) )
				)
			);
		}

		// Kept so every later occurrence skips the require entirely.
		$this->renderer_classes[ $file ] = $instance::class;

		$this->get_plugin()->wire( $instance );

		return $instance;
	}
}
