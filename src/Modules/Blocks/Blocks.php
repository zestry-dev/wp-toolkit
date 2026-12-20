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
use WP_Block;
use WP_Block_Type_Registry;

/**
 * Discovers plugin editor blocks and registers them with WordPress.
 *
 * You write blocks in `src/blocks/`. The module reads the built blocks in
 * `build/blocks/`, one subdirectory per block, each with the `block.json` that
 * `@wordpress/scripts` compiled there. It registers every one it finds, so adding
 * a block means building it, not writing another `register_block_type()` call.
 *
 * > [!NOTE]
 * > **This module registers blocks; it does not help you write one.** It covers
 * > the PHP half: discovery, registration, wiring and rendering. For the editor
 * > half, see the WordPress Block Editor handbook.
 *
 * A block is dynamic when it declares PHP, and static when it does not. A static
 * block's markup is saved into the post content.
 *
 * A block's optional `block.php` returns a {@see Block} instance.
 * `wp zt make block --dynamic` writes it, and asks when you leave the flag out.
 *
 * This custom `supports` key in `block.json` tells the module where the PHP file
 * is:
 *
 * ```json
 * "supports": { "acme-plugin-php": "file:./block.php" }
 * ```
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
 * `wp zt make block` writes the right namespace for you.
 *
 * | The block declares | The module |
 * | --- | --- |
 * | `supports.{plugin-slug}-php` | loads that file and renders with it |
 * | WordPress's own `render` field | leaves the render alone |
 * | neither | registers a static block |
 *
 * @example Your own block editor screen
 * Your entry's JavaScript renders a `BlockEditorProvider` on your admin page.
 * The page's PHP gives it the blocks, their scripts and the settings:
 *
 * ```
 * // resources/admin-pages/report.php
 * public function enqueue_assets(): void {
 *     $blocks  = $this->with( Blocks::class );
 *     $assets  = $this->with( Assets::class );
 *     $context = new WP_Block_Editor_Context( array( 'name' => 'acme-plugin/report' ) );
 *
 *     $settings = get_block_editor_settings(
 *         array( 'allowedBlockTypes' => $blocks->get_block_names() ),
 *         $context
 *     );
 *
 *     // The canvas is an iframe: it gets CSS as text, not as a handle.
 *     $settings['styles'][] = array( 'css' => $assets->get_entry_css( 'report-canvas' ) );
 *
 *     wp_add_inline_script(
 *         'wp-blocks',
 *         sprintf( 'wp.blocks.setCategories( %s );', wp_json_encode( get_block_categories( $context ) ) ),
 *         'after'
 *     );
 *
 *     $blocks->enqueue_editor_assets();
 *     wp_enqueue_style( 'wp-edit-blocks' );
 *
 *     $handle = $assets->enqueue_entry( 'report-editor' );
 *     wp_add_inline_script( $handle, 'acmeReportEditor.initialize( ' . wp_json_encode( $settings ) . ' );', 'after' );
 * }
 * ```
 *
 * To keep these blocks out of the post editor, see `limit_to_editor()`.
 *
 * @optional-files
 * @setup-hook init
 * @setup Group them in the inserter
 * Block categories group blocks in the inserter. To add yours:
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
 * ```
 *
 * The callback runs on `init`, right before the module registers anything, so
 * `__()` is safe there. Use a category's slug as the `category` in `block.json`.
 */
class Blocks extends Module implements Bootable {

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
	 * The editor context this plugin's blocks are limited to, or null for every editor.
	 *
	 * @var string|null
	 */
	private ?string $editor_context = null;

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
	 * Call this from the module's entry in `bootstrap.php`, as its callback. Add a
	 * category here, and use its slug in the `category` field of `block.json`.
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
	 * - A slug is registered as given, without your plugin slug in front.
	 * - Choose a distinctive slug. Reusing a WordPress slug adds a second entry and
	 *   does not rename the first. Those slugs are `text`, `media`, `design`,
	 *   `widgets`, `theme` and `embed`.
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
	 * The names of this plugin's registered blocks: every block in your slug's namespace.
	 *
	 * Call it on `init` or later. Before `init`, the list is empty.
	 *
	 * @return string[] Block names, such as `acme-plugin/sales`.
	 */
	public function get_block_names(): array {
		$names = \array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() );

		return \array_values(
			\array_filter(
				$names,
				function ( string $name ): bool {
					return $this->owns( $name );
				}
			)
		);
	}

	/**
	 * Enqueue the editor scripts and styles of every block of this plugin.
	 *
	 * The post editor does this by itself. A block editor on your own admin page
	 * calls it from `enqueue_assets()`. A block's `viewScript` is left out.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		$registry = WP_Block_Type_Registry::get_instance();

		foreach ( $this->get_block_names() as $name ) {
			$type = $registry->get_registered( $name );

			if ( null === $type ) {
				continue;
			}

			foreach ( \array_merge( $type->editor_script_handles, $type->script_handles ) as $handle ) {
				\wp_enqueue_script( $handle );
			}

			foreach ( \array_merge( $type->editor_style_handles, $type->style_handles ) as $handle ) {
				\wp_enqueue_style( $handle );
			}
		}
	}

	/**
	 * Offer this plugin's blocks only in the editor whose context has this name.
	 *
	 * Every other editor, the post editor included, leaves them out of its
	 * inserter. Call it from the module's entry in `bootstrap.php`:
	 *
	 * ```
	 * Blocks::class => static function ( Blocks $blocks ): void {
	 *     $blocks->limit_to_editor( 'acme-plugin/report' );
	 * },
	 * ```
	 *
	 * Pass the same name to `new WP_Block_Editor_Context()` on your editor screen.
	 *
	 * @param string $context_name The editor context's name.
	 * @return void
	 */
	public function limit_to_editor( string $context_name ): void {
		$this->editor_context = $context_name;

		if ( false === \has_filter( 'allowed_block_types_all', array( $this, 'filter_allowed_block_types' ) ) ) {
			\add_filter( 'allowed_block_types_all', array( $this, 'filter_allowed_block_types' ), 10, 2 );
		}
	}

	/**
	 * The editor context set by {@see limit_to_editor()}.
	 *
	 * @return string|null The context's name, or null when every editor offers the blocks.
	 */
	public function get_editor_context(): ?string {
		return $this->editor_context;
	}

	/**
	 * Remove this plugin's blocks from every editor but the one they are limited to.
	 *
	 * @param bool|string[]                 $allowed The block names the editor allows, or a bool for all or none.
	 * @param \WP_Block_Editor_Context|null $context The editor asking.
	 * @return bool|string[]
	 *
	 * @internal
	 */
	public function filter_allowed_block_types( $allowed, $context ) {
		if ( null === $this->editor_context || false === $allowed ) {
			return $allowed;
		}

		if ( $context instanceof \WP_Block_Editor_Context && $this->editor_context === $context->name ) {
			return $allowed;
		}

		$names = true === $allowed
			? \array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() )
			: (array) $allowed;

		return \array_values(
			\array_filter(
				$names,
				function ( $name ): bool {
					return ! $this->owns( (string) $name );
				}
			)
		);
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
		$roots = \array_filter( $this->get_plugin()->get_layers()->get_paths( self::BLOCKS_ROOT ), 'is_dir' );

		if ( array() === $roots ) {
			// Absent: this plugin has none of these yet, which is not an error.
			return;
		}

		// Bound before any registration: it fires while a block registers, and
		// is what supplies each dynamic block's render callback.
		\add_filter( 'block_type_metadata_settings', array( $this, 'filter_block_settings' ), 10, 2 );
		\add_filter( 'pre_render_block', array( $this, 'filter_pre_render_block' ), 10, 2 );

		// The usual case: one layer has blocks and nothing replaces one. Its manifest registers them all in one call.
		if ( 1 === \count( $roots ) && ! $this->is_any_block_listed() ) {
			$root     = (string) \reset( $roots );
			$manifest = $this->get_manifest_beside( $root );

			if ( \is_file( $manifest ) ) {
				\wp_register_block_types_from_metadata_collection( $root, $manifest );
				return;
			}
		}

		foreach ( $this->settle_block_names( $this->get_layered_blocks( $roots ) ) as $set ) {
			// Every block of the layer is used, so its manifest registers them all, reading no block.json.
			if ( null !== $set['manifest'] && $set['whole'] ) {
				\wp_register_block_types_from_metadata_collection( $set['root'], $set['manifest'] );
				continue;
			}

			// Some are replaced or removed: the manifest still saves reading each block.json.
			if ( null !== $set['manifest'] ) {
				\wp_register_block_metadata_collection( $set['root'], $set['manifest'] );
			}

			foreach ( $set['blocks'] as $directory ) {
				// Returns false when the directory holds no readable `block.json`,
				// which would otherwise leave a built block simply absent from the
				// inserter.
				if ( false === \register_block_type( $directory ) ) {
					// An add-on's block WordPress refuses is left out, outside plugin debug mode.
					if ( $this->get_plugin()->get_layers()->give_way( \rtrim( $directory, '/' ) . '/block.json' ) ) {
						continue;
					}

					$name   = $this->read_block_name( $directory );
					$reason = '' !== $name && \WP_Block_Type_Registry::get_instance()->is_registered( $name )
						? \sprintf( 'Another plugin has registered a block named %s.', $name )
						: '';

					throw DiscoveryException::registration_refused( 'block', \esc_html( \basename( $directory ) ), \esc_html( $reason ) );
				}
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
	 * Find every block directory in every layer, after the layers' `paths` lists.
	 *
	 * @return array<string, string> Absolute directory paths keyed by directory name.
	 */
	private function get_discovered_directories(): array {
		$roots       = \array_filter( $this->get_plugin()->get_layers()->get_paths( self::BLOCKS_ROOT ), 'is_dir' );
		$directories = array();

		foreach ( $this->get_layered_blocks( $roots ) as $set ) {
			$directories += $set['blocks'];
		}

		\ksort( $directories );

		return $directories;
	}

	/**
	 * Keeps one block per block name when two layers' folders declare the same `name`.
	 *
	 * Two folders with different names can still declare one block name in their
	 * `block.json`. Outside plugin debug mode an add-on's block is left out, and
	 * otherwise the clash throws.
	 *
	 * @param array<string, array{root: string, manifest: string|null, blocks: array<string, string>, whole: bool}> $sets Each layer's blocks.
	 * @return array<string, array{root: string, manifest: string|null, blocks: array<string, string>, whole: bool}>
	 * @throws DiscoveryException When two layers declare one block name and neither is left out.
	 */
	private function settle_block_names( array $sets ): array {
		$owners = array();

		foreach ( $sets as $layer => $set ) {
			$listed = null === $set['manifest'] ? array() : (array) require $set['manifest'];

			foreach ( $set['blocks'] as $folder => $directory ) {
				$name = (string) ( $listed[ $folder ]['name'] ?? $this->read_block_name( $directory ) );

				if ( '' === $name ) {
					continue;
				}

				if ( isset( $owners[ $name ] ) ) {
					[ $owner_layer, $owner_folder, $owner_directory ] = $owners[ $name ];

					$keep = $this->get_plugin()->get_layers()->settle_name_clash( $owner_directory . '/block.json', $directory . '/block.json', $name );

					if ( null === $keep ) {
						throw DiscoveryException::name_collision( 'blocks', \esc_html( $name ), \esc_html( $owner_directory ), \esc_html( $directory ) );
					}

					$loser = $keep === $directory . '/block.json' ? array( $owner_layer, $owner_folder ) : array( $layer, $folder );

					unset( $sets[ $loser[0] ]['blocks'][ $loser[1] ] );
					$sets[ $loser[0] ]['whole'] = false;

					if ( $loser[0] === $layer && $loser[1] === $folder ) {
						continue;
					}
				}

				$owners[ $name ] = array( $layer, $folder, $directory );
			}
		}

		return $sets;
	}

	/**
	 * Reads the `name` of a block from its `block.json`.
	 *
	 * @param string $directory The block's folder.
	 * @return string The name, or empty when the file cannot be read.
	 */
	private function read_block_name( string $directory ): string {
		$metadata = \is_file( $directory . '/block.json' ) ? \json_decode( (string) \file_get_contents( $directory . '/block.json' ), true ) : null;

		return \is_array( $metadata ) && \is_string( $metadata['name'] ?? null ) ? $metadata['name'] : '';
	}

	/**
	 * Each layer's blocks that are used, with its manifest when every layer has one.
	 *
	 * With a manifest in every layer, its keys are the block folders, so nothing
	 * is walked. `build/blocks/{name}` in a layer's `paths` lists replaces or
	 * removes a block, and one name in two layers otherwise throws.
	 *
	 * @param array<string, string> $roots Each layer's blocks folder that exists, by layer name.
	 * @return array<string, array{root: string, manifest: string|null, blocks: array<string, string>, whole: bool}>
	 * @throws DiscoveryException When two layers have one block and no override lists it,
	 *      or a layer lists a block it cannot override or remove.
	 */
	private function get_layered_blocks( array $roots ): array {
		$layers    = $this->get_plugin()->get_layers();
		$manifests = array();

		foreach ( $roots as $layer => $root ) {
			$manifests[ $layer ] = $this->get_manifest_beside( $root );
		}

		// Without a manifest in every layer, the folders are walked.
		if ( \count( \array_filter( $manifests, 'is_file' ) ) !== \count( $manifests ) ) {
			return $this->get_walked_blocks( $roots );
		}

		$copies = array();
		$sets   = array();

		foreach ( $manifests as $layer => $manifest ) {
			$names = \array_keys( (array) require $manifest );

			$sets[ $layer ] = array(
				'root'     => $roots[ $layer ],
				'manifest' => $manifest,
				'blocks'   => array(),
				'whole'    => true,
				'count'    => \count( $names ),
			);

			foreach ( $names as $name ) {
				$copies[ (string) $name ][ $layer ] = $roots[ $layer ] . '/' . $name;
			}
		}

		// A listed block no layer built is asked about too, so a misspelt entry is reported.
		foreach ( $this->get_listed_block_names() as $name ) {
			$copies[ $name ] ??= array();
		}

		foreach ( $copies as $name => $found ) {
			$winner = $layers->choose_layer( self::BLOCKS_ROOT . '/' . $name, $found );

			if ( null !== $winner ) {
				$sets[ $winner ]['blocks'][ (string) $name ] = $found[ $winner ];
			}
		}

		foreach ( $sets as $layer => $set ) {
			$sets[ $layer ]['whole'] = \count( $set['blocks'] ) === $set['count'];
			unset( $sets[ $layer ]['count'] );
		}

		return $sets;
	}

	/**
	 * Each layer's blocks found by walking the folders, after the layers' `paths` lists.
	 *
	 * @param array<string, string> $roots Each layer's blocks folder that exists, by layer name.
	 * @return array<string, array{root: string, manifest: string|null, blocks: array<string, string>, whole: bool}>
	 * @throws DiscoveryException When two layers have one block and no override lists it,
	 *      or a layer lists a block it cannot override or remove.
	 */
	private function get_walked_blocks( array $roots ): array {
		$sets = array();

		foreach ( $roots as $layer => $root ) {
			$manifest = $this->get_manifest_beside( $root );

			$sets[ $layer ] = array(
				'root'     => $root,
				'manifest' => \is_file( $manifest ) ? $manifest : null,
				'blocks'   => array(),
				'whole'    => false,
			);
		}

		/*
		 * The walk yields files, and a block is a directory, so `block.json`
		 * is what is matched and its parent is what is wanted. Depth 2 reaches
		 * one level below the root, which is where a built block sits.
		 */
		foreach ( $this->get_plugin()->get_layers()->find_files( self::BLOCKS_ROOT, array( 'json' ), 2 ) as $file => $path ) {
			if ( 'block.json' !== \basename( (string) $file ) ) {
				continue;
			}

			foreach ( $roots as $layer => $root ) {
				if ( \str_starts_with( $path, $root . '/' ) ) {
					$name = \dirname( (string) $file );

					// A block.json directly in the root: the root is the block.
					$name = '.' === $name ? \basename( $root ) : $name;

					$sets[ $layer ]['blocks'][ $name ] = \dirname( $path );
					break;
				}
			}
		}

		return $sets;
	}

	/**
	 * Whether any layer lists a block, or a folder holding the blocks.
	 *
	 * @return bool
	 */
	private function is_any_block_listed(): bool {
		foreach ( $this->get_plugin()->get_layers()->get_applied() as $layer ) {
			foreach ( \array_merge( $layer->get_overridden_paths(), $layer->get_removed_paths() ) as $entry ) {
				if ( \str_starts_with( self::BLOCKS_ROOT . '/', $entry . '/' ) || \str_starts_with( $entry, self::BLOCKS_ROOT . '/' ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The block names the layers list as `build/blocks/{name}`.
	 *
	 * @return string[]
	 */
	private function get_listed_block_names(): array {
		$names = array();

		foreach ( $this->get_plugin()->get_layers()->get_applied() as $layer ) {
			foreach ( \array_merge( $layer->get_overridden_paths(), $layer->get_removed_paths() ) as $entry ) {
				$name = \substr( $entry, \strlen( self::BLOCKS_ROOT . '/' ) );

				if ( \str_starts_with( $entry, self::BLOCKS_ROOT . '/' ) && ! \str_contains( $name, '/' ) ) {
					$names[] = $name;
				}
			}
		}

		return $names;
	}

	/**
	 * The manifest `wp-scripts build --blocks-manifest` writes for a blocks folder.
	 *
	 * It sits beside the folder, not inside it: for `build/blocks` that is
	 * `build/blocks-manifest.php`. Core reads each manifest key as
	 * `{collection path}/{key}/block.json`. The collection path is the blocks
	 * folder, and the manifest sits one level above it.
	 *
	 * @param string $root A layer's blocks folder.
	 * @return string The manifest's path, which may not exist.
	 */
	private function get_manifest_beside( string $root ): string {
		return \dirname( $root ) . '/' . self::MANIFEST_FILENAME;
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
			// An add-on's broken file renders nothing, outside plugin debug mode.
			if ( $this->get_plugin()->get_layers()->give_way( $file ) ) {
				return $this->get_empty_renderer( $file );
			}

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

	/**
	 * A renderer that prints nothing, for an add-on's block file left out.
	 *
	 * @param string $file Absolute path to the render file.
	 * @return Block
	 */
	private function get_empty_renderer( string $file ): Block {
		$instance = new class() extends Block {
			/**
			 * Prints nothing.
			 *
			 * @param array<string, mixed> $attributes The block's attributes.
			 * @param string               $content    The block's inner content.
			 * @param WP_Block             $block      The block.
			 * @return string
			 */
			public function render( array $attributes, string $content, WP_Block $block ): string {
				unset( $attributes, $content, $block );

				return '';
			}
		};

		$this->renderer_classes[ $file ] = $instance::class;

		$this->get_plugin()->wire( $instance );

		return $instance;
	}
}
