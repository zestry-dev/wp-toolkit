<!--
    Generated from src/Modules/Blocks/Block.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Block

[Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

Base class for the server-side render of a dynamic block.

A block's `block.php` returns a subclass instance. The Blocks module wires it, so `with()` reaches every module, and calls `render()` whenever WordPress renders the block. The block's markup therefore has the plugin's modules available without a constructor or a `get()` call.

Only a dynamic block has one of these. A static block has markup that the editor saves into the post content. The module registers it the same way, but it has no `block.php` and no class.

**The namespace in a block's name in `block.json` must be exactly your plugin slug.** The namespace is the part before the slash.

The module runs the PHP of only the blocks it owns. A block under any other namespace still registers and works in the editor, but this class's `render()` is never called.

A block's metadata stays in `block.json`, which the editor build also reads. A name, title, category or attribute is therefore declared once. This class covers only what `block.json` cannot express: the PHP that runs at render time.

**One instance per occurrence.** The module requires the block file once and keeps the class it returned. Every occurrence of the block gets its own instance:

- Anything stored on `$this` during a render belongs to that occurrence alone.
- Anything shared across occurrences belongs on a module.
- A `static` property here would break the guarantee. A `static` method or
constant is fine.

The block file is required once. A helper function or second class declared beside the block is declared once, however many times the block appears. WordPress's own `render.php` loads again for each occurrence.

You can `require` extra PHP files next to the block. `--webpack-copy-php` copies every `.php` under `src/` into the build, and only `block.php` needs naming in `block.json`.

**Children arrive rendered.** WordPress renders a block's inner blocks into its saved markup before it calls `render()`, so `$content` holds them. To render the children yourself, for example once per item in a loop, override `skips_inner_blocks()` and call `render_inner_blocks()`.

## Generated starting point

[`wp zt make block <name>`](../../commands/make-block.md) writes these files:

### The metadata

WordPress reads everything it knows about the block from here: its name, the attributes it parses before `render()` sees them, and which editor features it supports. Every other file is reached from this one, by a `file:` path.

Those paths name the source files. `@wordpress/scripts` rewrites them when it copies this into the build, so the shipped file names `index.js` where this one names `index.tsx`.

> [!IMPORTANT]
> **`render` wins over `supports.{plugin-slug}-php` when a block declares both.** `render` is WordPress's own field, and a block using it is rendered by WordPress — this module leaves that block alone entirely, including its `supports.{plugin-slug}-php` field if one is there. Declare `supports.{plugin-slug}-php` alone to render through the class its file returns. Declare neither and the block is static. All four cases register normally, since WordPress ignores a field that is not one of its own.

```json
{
	"$schema": "https://schemas.wp.org/trunk/block.json",
	"apiVersion": 3,
	"name": "acme-plugin/example",
	"title": "Example",
	"category": "widgets",
	"icon": "block-default",
	"description": "",
	"textdomain": "acme-plugin",
	"attributes": {
		"title": {
			"type": "string",
			"default": ""
		}
	},
	"supports": {
		"html": false,
		"acme-plugin-php": "file:./block.php"
	},
	"editorScript": "file:./index.tsx",
	"editorStyle": "file:./index.css",
	"style": "file:./style-index.css"
}
```

### The server-side render

Written only with `--dynamic`, and named by the `supports.{plugin-slug}-php` entry above. A block without one is static: the editor saves its markup into the post content, and nothing runs at render time.

```php
<?php
/**
 * Example block: server-side render.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\Blocks\Block;

return new class() extends Block {

	// Reach any declared module with `$this->with( Views::class )`, and render
	// through it. Add `use Acme\Plugin\Core\Modules\Views;` above, as for
	// any class:
	//
	// return $this->with( Views::class )->get( 'blocks/example', array( 'title' => $attributes['title'] ?? '' ) );

	/**
	 * Return this block's front-end markup.
	 *
	 * Return the markup, do not echo it. Anything echoed here lands ahead of the
	 * block, outside its own output.
	 *
	 * @param array     $attributes Parsed and defaulted against block.json, so a
	 *                              declared attribute is always present.
	 * @param string    $content    This block's children, already rendered. Return
	 *                              it inside a wrapper, or ignore it to render
	 *                              without the children.
	 * @param \WP_Block $block      ->context holds values an ancestor passes down,
	 *                              and ->inner_blocks reaches the children directly.
	 * @return string The markup, which WordPress outputs unchanged.
	 */
	public function render( array $attributes, string $content, \WP_Block $block ): string {
		return sprintf(
			'<div %s>%s</div>',
			get_block_wrapper_attributes(),
			esc_html( $attributes['title'] ?? '' )
		);
	}

	// Override to render this block's children yourself, for example once per item
	// in a loop. WordPress then leaves $content empty, and
	// $this->render_inner_blocks( $block ) renders the children on demand.
	public static function skips_inner_blocks(): bool {
		return false;
	}

	/**
	 * Enqueue a third-party dependency this block needs.
	 *
	 * Optional. It runs once, the first time the block renders on a page. A
	 * library such as a slider then loads only where the block is used.
	 *
	 * Register the handle before this method runs. The plugin registers a built
	 * entry on `init`. Register anything else with Assets::register_script() on
	 * `init`.
	 *
	 * Enqueue the handle by name here. Rendering is too late to declare
	 * dependencies and versions.
	 *
	 * Put this block's own scripts and styles in block.json. WordPress registers
	 * and enqueues them wherever the block appears.
	 *
	 * @param \Acme\Plugin\Core\Kernel\Plugin $plugin
	 * @return void
	 */
	public static function enqueue_assets( \Acme\Plugin\Core\Kernel\Plugin $plugin ): void {
		// $plugin->get( \Acme\Plugin\Core\Modules\Assets\Assets::class )->enqueue_entry( 'slider' );
	}
};
```

### The editor registration

Runs in the editor, not on the front end. It imports `block.json` rather than repeating the block's name, so the two cannot drift apart.

```tsx
import { registerBlockType } from '@wordpress/blocks';
import { InnerBlocks } from '@wordpress/block-editor';

import metadata from './block.json';
import Edit from './edit';
import './style.css';
import './editor.css';

export interface ExampleAttributes {
	title: string;
	// `BlockEditProps< T >` requires T to be a `Record< string, unknown >`. An
	// interface satisfies that only with an index signature.
	[ key: string ]: unknown;
}

// The name comes from block.json, so the two cannot disagree. `...metadata`
// carries the rest. `@types/wordpress__blocks` asks for `title`, `category` and
// `attributes` in this object, and the spread supplies them from block.json.
registerBlockType< ExampleAttributes >( metadata.name, {
	...metadata,
	edit: Edit,
	// Rendered in PHP by block.php. Only the inner blocks are saved,
	// and they arrive there as the render() method's $content.
	save: () => <InnerBlocks.Content />,
} );
```

### The editor component

What the block looks like while it is being edited, which is often not what it looks like on the front end — a dynamic block renders in PHP there, and this component never runs outside the editor.

```tsx
import { useBlockProps } from '@wordpress/block-editor';
import type { BlockEditProps } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';

import type { ExampleAttributes } from './index';

// WordPress's own props type, so `setAttributes` and every other prop have the
// types the editor passes. `registerBlockType()` refuses a hand-written shape.
type EditProps = BlockEditProps< ExampleAttributes >;

export default function Edit( { attributes }: EditProps ) {
	return (
		<div { ...useBlockProps() }>
			{ attributes.title || __( 'Example', 'acme-plugin' ) }
		</div>
	);
}
```

## You must implement

This one method is abstract: a subclass that does not declare it will not load.

### `render( $attributes, $content, $block )`

Produce the block's front-end markup.

```php
abstract public function render( array $attributes, string $content, WP_Block $block ): string
```

|  | Details |
|---|---|
| **Parameters** | `$attributes` — Attributes parsed and defaulted against `block.json`<br>`$content` — This block's children, already rendered and ready to place — empty when `skips_inner_blocks()` is overridden, in which case `render_inner_blocks()` produces them<br>`$block` — For `$block->context` and `$block->inner_blocks` |
| **Return** | The block's markup |
| **Throws** | — |

Returns the markup instead of echoing it, so the module hands WordPress exactly what this returns. Anything echoed here lands outside the block's own output, ahead of it in the page.

## Methods you can use

### `render_inner_blocks( $block )`

Render a block's children into its own saved markup.

```php
final public function render_inner_blocks( WP_Block $block ): string
```

|  | Details |
|---|---|
| **Parameters** | `$block` — The block whose children to render |
| **Return** | Every child's rendered markup |
| **Throws** | — |

Only a block that overrides `skips_inner_blocks()` needs to call this. Otherwise WordPress has already rendered the children, and `$content` holds them.

The method calls `WP_Block::render()` with `dynamic` set to false, as core's `core/post-template` does. Core takes the same path for a block that does not skip its inner blocks. The result is what `$content` would have been:

- Each child is back where the editor put it.
- The markup saved around the children is kept.
- Every `render_block*` filter is applied.
- Each child's own scripts and styles are enqueued.

The children receive the context core gives them. That is everything the ancestors made available, plus what the block's `providesContext` names.

`dynamic => false` stops the call from re-entering this block's own render.

The block is rebuilt with no name. Nothing renders this block's own wrapper attributes or block supports a second time, because `render()` already produced them.

Calling it more than once is safe, and a loop block does. Each call builds the children afresh, so a `render_block_context` filter added around the call reaches them. Core's post-template block puts a different post into each pass this way.

<br>

### `enqueue_assets( $plugin )`

Enqueue a library handle before the block first renders on the page.

```php
public static function enqueue_assets( Plugin $plugin ): void
```

|  | Details |
|---|---|
| **Parameters** | `$plugin` — The plugin, for reaching a module without an instance |
| **Return** | — |
| **Throws** | — |

The Blocks module calls it once per request, from its `pre_render_block` filter. A render that another filter short-circuits still gets the call. A library then loads only on the pages that use the block.

The method is `static`, because it is a decision about the block, not about one occurrence. It runs once however many times the block appears, so no occurrence's attributes are available. Reach a module through the plugin, as the example shows.

It enqueues a handle that already exists. It does not register the block's own assets:

- The handle must exist before the block renders. `Assets` registers a built
entry on `init`, and you register anything else with `Assets::register_script()` on `init`.
- Enqueue the handle by name. This runs mid-render, too late to declare
dependencies and versions.
- A block's own scripts and styles go in `block.json`, which WordPress registers
and enqueues wherever the block appears.

## Getting data to your `viewScript`

Do not use this method or `wp_localize_script()` for it. Put the data in the markup `render()` returns, as `data-` attributes, and read it back in the browser:

```php
// render()
return sprintf(
    '<form %s data-endpoint="%s" data-nonce="%s"></form>',
    get_block_wrapper_attributes(),
    esc_url( rest_url( 'acme-plugin/v1/submit' ) ),
    esc_attr( wp_create_nonce( 'wp_rest' ) )
);
```

```js
const form = document.querySelector( '[data-endpoint]' );
fetch( form.dataset.endpoint, { headers: { 'X-WP-Nonce': form.dataset.nonce } } );
```

The reason is not style:

- A block appears any number of times on a page, each with its own attributes.
- A localized script object is one global for the whole page. The second
occurrence overwrites the first or reads its data.
- An attribute belongs to its element, so per-occurrence data lives there.
- An attribute survives full-page caching. A localized `<script>` written at
render time does not.

A nonce is the exception. It is tied to a user and a time window, so a full-page cache serves a stale one. Verify the nonce when you have it, and fall back to a capability check when you do not.

> [!CAUTION]
> **Do not rely on a nonce on a block that logged-out visitors see.** Anonymous visitors share one nonce per action within a 12-hour tick, so it proves nothing about the sender. Make the route's `permission_check()` decide from the request's content, and add the rate or plausibility limit the operation needs.

If you need a page-wide value, WordPress registers a `viewScript` under a generated handle, `{namespace}-{name}-view-script`. For example, `acme-plugin/card` gives `acme-plugin-card-view-script`. Pass that handle to `wp_add_inline_script()`, as for any other handle.

For an Interactivity API block, use `wp_interactivity_state()`. None of the above applies.

<br>

### `skips_inner_blocks()`

Whether the block renders its own children instead of WordPress.

```php
public static function skips_inner_blocks(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

False by default, which is WordPress's behaviour: it renders the children and passes them to `render()` as `$content`.

Return true when the block renders its children itself, for example a loop block that repeats one child per item. WordPress then skips that work. `render_inner_blocks()` produces the children on demand.

The Blocks module reads this on `pre_render_block`, before the block first renders, and writes it onto the registered block type. Overriding it costs nothing on `init`.

The method is `static`. The answer is settled once per request for the whole block type, before any occurrence exists to ask.

<br>

### `get_plugin()`

*Inherited from [`WithPlugin`](../../kernel/with-plugin.md).*

Get the plugin this class belongs to.

```php
final public function get_plugin(): Plugin
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The plugin instance |
| **Throws** | — |

<br>

### `with( $name )`

*Inherited from [`WithPlugin`](../../kernel/with-plugin.md).*

Reach another module.

```php
final public function with( string $name ): object
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The module class to reach |
| **Return** | The shared instance |
| **Throws** | `ModuleException` — If it is not declared, or has not booted yet |
