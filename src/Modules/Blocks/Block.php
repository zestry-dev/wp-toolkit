<?php

/**
 * Blocks API: Block base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Blocks;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;
use WP_Block;

/**
 * Base class for the server-side render of a dynamic block.
 *
 * A block's `block.php` returns a subclass instance. The Blocks module wires it,
 * so `with()` reaches every module, and calls `render()` whenever WordPress
 * renders the block.
 *
 * Only a dynamic block has one of these. A static block has markup that the editor
 * saves into the post content, and it has no `block.php`.
 *
 * Put the block's name, title and attributes in `block.json`. This class only
 * renders. The namespace of the block's name must be your plugin slug, as the
 * Blocks module describes.
 *
 * **The module builds a new instance each time the block renders.** The file
 * returns an anonymous class, and the module keeps it:
 *
 * - Anything stored on `$this` during a render belongs to that occurrence alone.
 * - Anything shared across occurrences belongs on a module.
 * - Do not use a `static` property here. A `static` method or constant is fine.
 *
 * Other PHP files in your block folder are copied to `build/` automatically.
 * Only `block.php` needs naming in `block.json`.
 *
 * **Children arrive rendered.** WordPress renders a block's inner blocks into its
 * saved markup before it calls `render()`, so `$content` holds the rendered
 * children. To render them yourself, override {@see skips_inner_blocks()}.
 *
 * ## Getting data to your `viewScript`
 *
 * Do not use `enqueue_assets()` or `wp_localize_script()` for it. A block's
 * `viewScript` is the script that runs in the visitor's browser. Put the data in the
 * markup {@see render()} returns, as `data-` attributes, and read it back in the
 * browser:
 *
 * ```
 * // render()
 * return sprintf(
 *     '<form %s data-endpoint="%s" data-nonce="%s"></form>',
 *     get_block_wrapper_attributes(),
 *     esc_url( rest_url( 'acme-plugin/v1/submit' ) ),
 *     esc_attr( wp_create_nonce( 'wp_rest' ) )
 * );
 * ```
 *
 * ```js
 * const form = document.querySelector( '[data-endpoint]' );
 * fetch( form.dataset.endpoint, { headers: { 'X-WP-Nonce': form.dataset.nonce } } );
 * ```
 *
 * The reasons:
 *
 * - A block appears any number of times on a page, each with its own attributes.
 * - A localized script object is one global for the whole page. The second
 *   occurrence overwrites the first or reads its data.
 * - An attribute belongs to its element, so per-occurrence data lives there.
 * - An attribute survives full-page caching. A localized `<script>` written at
 *   render time does not.
 *
 * A nonce is the exception. A full-page cache serves a stale one. Verify the
 * nonce when you have it, and fall back to a capability check when you do not.
 *
 * > [!CAUTION]
 * > **Do not rely on a nonce on a block that logged-out visitors see.**
 * > Visitors share one nonce, so it proves nothing about the sender. Make the
 * > route's `permission_check()` decide from the request's content, and add the
 * > rate or plausibility limit the operation needs.
 *
 * If you need a page-wide value, WordPress registers a `viewScript` under a
 * generated handle, `{namespace}-{name}-view-script`. For example, `acme-plugin/card`
 * gives `acme-plugin-card-view-script`. Pass that handle to
 * `wp_add_inline_script()`, as for any other handle.
 *
 * For an Interactivity API block, use `wp_interactivity_state()`. None of the
 * above applies.
 *
 *
 * @stub block/block.json.stub  The metadata
 * WordPress reads everything it knows about the block from here: its name, the
 * attributes it parses before `render()` sees them, and which editor features
 * it supports. Every other file is reached from this one, by a `file:` path.
 *
 * Those paths name the source files. `@wordpress/scripts` rewrites them when
 * it copies this into the build, so the shipped file names `index.js` where
 * this one names `index.tsx`.
 *
 * > [!IMPORTANT]
 * > **`render` wins over `supports.{plugin-slug}-php` when a block declares both.**
 * > `render` is WordPress's own field, and a block using it is rendered by
 * > WordPress -- this module leaves that block alone entirely, including its
 * > `supports.{plugin-slug}-php` field if one is there. Declare `supports.{plugin-slug}-php`
 * > alone to render through the class its file returns. Declare neither and
 * > the block is static. All four cases register normally, since WordPress
 * > ignores a field that is not one of its own.
 *
 * @stub block/block.php.stub  The server-side render
 * Written only with `--dynamic`, and named by the `supports.{plugin-slug}-php` entry
 * above. A block without one is static: the editor saves its markup into the
 * post content, and nothing runs at render time.
 *
 * @stub block/index.tsx.stub  The editor registration
 * Runs in the editor, not on the front end. It imports `block.json` rather than
 * repeating the block's name, so the two cannot drift apart.
 *
 * @stub block/edit.tsx.stub  The editor component
 * What the block looks like while it is being edited, which is often not what
 * it looks like on the front end -- a dynamic block renders in PHP there, and
 * this component never runs outside the editor.
 */
abstract class Block implements PluginAware {

	use WithPlugin;

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * @return void
	 */
	final public function __construct() {}

	/**
	 * Produce the block's front-end markup.
	 *
	 * Returns the markup instead of echoing it, so the module hands WordPress exactly
	 * what this returns. Anything echoed here lands outside the block's own output,
	 * ahead of it in the page.
	 *
	 * @param array<string, mixed> $attributes Attributes parsed and defaulted against `block.json`.
	 * @param string               $content    This block's children, already rendered and ready to place
	 *                                         -- empty when {@see skips_inner_blocks()} is overridden, in
	 *                                         which case {@see render_inner_blocks()} produces them.
	 * @param WP_Block             $block      For `$block->context` and `$block->inner_blocks`.
	 * @return string The block's markup.
	 */
	abstract public function render( array $attributes, string $content, WP_Block $block ): string;

	/**
	 * Render a block's children into its own saved markup.
	 *
	 * Only a block that overrides {@see skips_inner_blocks()} needs to call this.
	 * Otherwise WordPress has already rendered the children, and `$content` holds them.
	 *
	 * The method calls `WP_Block::render()` with `dynamic` set to false, as core's
	 * `core/post-template` does. Core takes the same path for a block that does not
	 * skip its inner blocks. The result is what `$content` would have been:
	 *
	 * - Each child is back where the editor put it.
	 * - The markup saved around the children is kept.
	 * - Every `render_block*` filter is applied.
	 * - Each child's own scripts and styles are enqueued.
	 *
	 * The children receive the context core gives them. That is everything the
	 * ancestors made available, plus what the block's `providesContext` names.
	 *
	 * `dynamic => false` stops the call from re-entering this block's own render.
	 *
	 * The block is rebuilt with no name. Nothing renders this block's own wrapper
	 * attributes or block supports a second time, because `render()` already produced
	 * them.
	 *
	 * Calling it more than once is safe, and a loop block does. Each call builds the
	 * children afresh, so a `render_block_context` filter added around the call
	 * reaches them. Core's post-template block puts a different post into each pass
	 * this way.
	 *
	 * @example A block that renders its own children
	 * ```
	 * public static function skips_inner_blocks(): bool {
	 *     return true;
	 * }
	 *
	 * public function render( array $attributes, string $content, WP_Block $block ): string {
	 *     return sprintf(
	 *         '<section %s>%s</section>',
	 *         get_block_wrapper_attributes(),
	 *         $this->render_inner_blocks( $block )
	 *     );
	 * }
	 * ```
	 *
	 * @param WP_Block $block The block whose children to render.
	 * @return string Every child's rendered markup.
	 */
	final public function render_inner_blocks( WP_Block $block ): string {
		$parsed_block = $block->parsed_block;

		// Use a name no block type is registered under, so this renders as the
		// children alone. Core's post-template block does the same.
		$parsed_block['blockName'] = 'core/null';

		// The children get what core gives them: everything the ancestors made
		// available, plus what this block provides from its own attributes.
		// `$block->context` holds only the keys this block asked for.
		$context = \Closure::bind(
			function () {
				return $this->available_context;
			},
			$block,
			WP_Block::class
		)() + $block->context;

		foreach ( $block->block_type->provides_context ?? array() as $context_name => $attribute_name ) {
			if ( \array_key_exists( $attribute_name, $block->attributes ) ) {
				$context[ $context_name ] = $block->attributes[ $attribute_name ];
			}
		}

		return ( new WP_Block( $parsed_block, $context ) )->render( array( 'dynamic' => false ) );
	}

	/**
	 * Enqueue a library handle before the block first renders on the page.
	 *
	 * The Blocks module calls it once per request, from its `pre_render_block`
	 * filter. A render that another filter short-circuits still gets the call. A
	 * library then loads only on the pages that use the block.
	 *
	 * The method is `static`, because it is a decision about the block, not about one
	 * occurrence. It runs once however many times the block appears, so no
	 * occurrence's attributes are available. Reach a module through the plugin, as the
	 * example shows.
	 *
	 * It enqueues a handle that already exists. It does not register the block's own
	 * assets:
	 *
	 * - The handle must exist before the block renders. `Assets` registers a built
	 *   entry on `init`, and you register anything else with
	 *   `Assets::register_script()` on `init`.
	 * - Enqueue the handle by name. This runs mid-render, too late to declare
	 *   dependencies and versions.
	 * - A block's own scripts and styles go in `block.json`, which WordPress registers
	 *   and enqueues wherever the block appears.
	 *
	 * @example Enqueueing a library registered at boot
	 * ```
	 * public static function enqueue_assets( Plugin $plugin ): void {
	 *     $plugin->get( Assets::class )->enqueue_entry( 'slider' );
	 * }
	 * ```
	 *
	 * @param Plugin $plugin The plugin, for reaching a module without an instance.
	 * @return void
	 */
	public static function enqueue_assets( Plugin $plugin ): void {}

	/**
	 * Whether the block renders its own children instead of WordPress.
	 *
	 * False by default, which is WordPress's behavior: it renders the children and
	 * passes them to `render()` as `$content`.
	 *
	 * Return true when the block renders its children itself, for example a loop block
	 * that repeats one child per item. WordPress then skips that work.
	 * {@see render_inner_blocks()} produces the children on demand.
	 *
	 * The Blocks module reads this on `pre_render_block`, before the block first
	 * renders, and writes it onto the registered block type. Overriding it costs
	 * nothing on `init`.
	 *
	 * The method is `static`. The answer is settled once per request for the whole
	 * block type, before any occurrence exists to ask.
	 *
	 * @return bool
	 */
	public static function skips_inner_blocks(): bool {
		return false;
	}
}
