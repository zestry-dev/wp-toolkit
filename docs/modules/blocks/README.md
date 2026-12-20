<!--
    Generated from src/Modules/Blocks/Blocks.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Blocks

Discovers `build/blocks/` &nbsp;·&nbsp; A PHP file, when you write one, returns [`Block`](block.md) &nbsp;·&nbsp; Dependencies [`path`](../path/)

Discovers plugin editor blocks and registers them with WordPress.

You write blocks in `src/blocks/`. The module reads the built blocks in `build/blocks/`, one subdirectory per block, each with the `block.json` that `@wordpress/scripts` compiled there. It registers every one it finds, so adding a block means building it, not writing another `register_block_type()` call.

> [!NOTE]
> **This module registers blocks; it does not help you write one.** It covers the PHP half: discovery, registration, wiring and rendering. For the editor half, see the WordPress Block Editor handbook.

A block is dynamic when it declares PHP, and static when it does not. A static block's markup is saved into the post content.

A block's optional `block.php` returns a `Block` instance. `wp zt make block --dynamic` writes it, and asks when you leave the flag out.

This custom `supports` key in `block.json` tells the module where the PHP file is:

```json
"supports": { "acme-plugin-php": "file:./block.php" }
```

- The module loads the file the first time the block renders.
- It wires the instance, so its PHP reaches the plugin's modules with `with()`.
- A file returning anything else throws a `DiscoveryException`.

**A block's namespace must be exactly your plugin slug.** The module skips the PHP of any other block. That block still registers and works in the editor, but its render never runs.

`wp zt make block` writes the right namespace for you.

| The block declares | The module |
| --- | --- |
| `supports.{plugin-slug}-php` | loads that file and renders with it |
| WordPress's own `render` field | leaves the render alone |
| neither | registers a static block |

[Adding it](#adding-it) &nbsp;·&nbsp; [Your own block editor screen](#your-own-block-editor-screen) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Writing a Block](#writing-a-block) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add blocks
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the hook key says when.** `Blocks` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'init' => array(
        Blocks::class,
    ),
);
```

## Your own block editor screen

Your entry's JavaScript renders a `BlockEditorProvider` on your admin page. The page's PHP gives it the blocks, their scripts and the settings:

```php
// resources/admin-pages/report.php
public function enqueue_assets(): void {
    $blocks  = $this->with( Blocks::class );
    $assets  = $this->with( Assets::class );
    $context = new WP_Block_Editor_Context( array( 'name' => 'acme-plugin/report' ) );

    $settings = get_block_editor_settings(
        array( 'allowedBlockTypes' => $blocks->get_block_names() ),
        $context
    );

    // The canvas is an iframe: it gets CSS as text, not as a handle.
    $settings['styles'][] = array( 'css' => $assets->get_entry_css( 'report-canvas' ) );

    wp_add_inline_script(
        'wp-blocks',
        sprintf( 'wp.blocks.setCategories( %s );', wp_json_encode( get_block_categories( $context ) ) ),
        'after'
    );

    $blocks->enqueue_editor_assets();
    wp_enqueue_style( 'wp-edit-blocks' );

    $handle = $assets->enqueue_entry( 'report-editor' );
    wp_add_inline_script( $handle, 'acmeReportEditor.initialize( ' . wp_json_encode( $settings ) . ' );', 'after' );
}
```

To keep these blocks out of the post editor, see `limit_to_editor()`.

## Changing the defaults

Group them in the inserter

Block categories group blocks in the inserter. To add yours:

```php
// bootstrap.php
return array(
    'init' => array(
        Blocks::class => static function ( Blocks $blocks ): void {
            $blocks->add_categories(
                array(
                    'reports' => __( 'Reports', 'acme-plugin' ),
                    'charts'  => array(
                        'title' => __( 'Charts', 'acme-plugin' ),
                        'icon'  => 'chart-bar',
                    ),
                )
            );
        },
    ),
);
```

The callback runs on `init`, right before the module registers anything, so `__()` is safe there. Use a category's slug as the `category` in `block.json`.

## Writing a Block

A block's optional `block.php` returns a [`Block`](block.md) instance, which [`wp zt make block <name>`](../../commands/make-block.md) generates.

You write it in `src/blocks/` — that is what `wp zt make block <name>` creates and what you edit. `build/blocks/` holds the compiled output `npm run build` produces, and is the directory this module reads.

## Constants

### `BLOCKS_ROOT`

```php
const BLOCKS_ROOT = 'build/blocks';
```

The plugin-relative directory of built block directories.

### `MANIFEST_FILENAME`

```php
const MANIFEST_FILENAME = 'blocks-manifest.php';
```

Filename `wp-scripts build --blocks-manifest` writes into the build root.

## Methods

### `add_categories( $categories )`

Declare the block categories this plugin's blocks sit in.

```php
public function add_categories( array $categories ): void
```

|  | Details |
|---|---|
| **Parameters** | `$categories` — Titles or configuration, keyed by slug |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When an entry is an array without a title |

Call this from the module's entry in `bootstrap.php`, as its callback. Add a category here, and use its slug in the `category` field of `block.json`.

Pass an array keyed by slug. A plain string is the title, and an array carries an `icon` alongside it:

```php
// bootstrap.php
return array(
    'init' => array(
        Blocks::class => static function ( Blocks $blocks ): void {
            $blocks->add_categories(
                array(
                    'reports' => __( 'Reports', 'acme-plugin' ),
                    'charts'  => array(
                        'title' => __( 'Charts', 'acme-plugin' ),
                        'icon'  => 'chart-bar',
                    ),
                )
            );
        },
    ),
);

// src/blocks/sales/block.json
{ "name": "acme-plugin/sales", "category": "reports" }
```

The category and the block that claims it live in two files, and nothing checks that they match. A block that names an undeclared category is filed under Uncategorized, with no error. Keep the two in step by hand.

- A slug is registered as given, without your plugin slug in front.
- Choose a distinctive slug. Reusing a WordPress slug adds a second entry and does not rename the first. Those slugs are `text`, `media`, `design`, `widgets`, `theme` and `embed`.

Categories appear in the inserter after WordPress's own, in the order declared. A later call appends to an earlier one.

> [!IMPORTANT]
> **Call `add_categories()` from the entry's callback, as the example does.** The callback runs as the module is built, on `init` for an entry under `'init'`, where `__()` works. A call while the plugin file loads logs `_load_textdomain_just_in_time` on every request.

<br>

### `get_block_names()`

The names of this plugin's registered blocks: every block in your slug's namespace.

```php
public function get_block_names(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Block names, such as `acme-plugin/sales` |
| **Throws** | — |

Call it on `init` or later. Before `init`, the list is empty.

<br>

### `enqueue_editor_assets()`

Enqueue the editor scripts and styles of every block of this plugin.

```php
public function enqueue_editor_assets(): void
```

The post editor does this by itself. A block editor on your own admin page calls it from `enqueue_assets()`. A block's `viewScript` is left out.

<br>

### `limit_to_editor( $context_name )`

Offer this plugin's blocks only in the editor whose context has this name.

```php
public function limit_to_editor( string $context_name ): void
```

|  | Details |
|---|---|
| **Parameters** | `$context_name` — The editor context's name |
| **Return** | — |
| **Throws** | — |

Every other editor, the post editor included, leaves them out of its inserter. Call it from the module's entry in `bootstrap.php`:

```php
Blocks::class => static function ( Blocks $blocks ): void {
    $blocks->limit_to_editor( 'acme-plugin/report' );
},
```

Pass the same name to `new WP_Block_Editor_Context()` on your editor screen.

<br>

### `get_editor_context()`

The editor context set by `limit_to_editor()`.

```php
public function get_editor_context(): ?string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The context's name, or null when every editor offers the blocks |
| **Throws** | — |

<br>

### `get_discovered_blocks()`

Every discovered block directory, keyed by its own directory name.

```php
public function get_discovered_blocks(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Absolute directory paths keyed by directory name |
| **Throws** | — |

<br>

### `render( $attributes, $content, $block )`

Prints nothing.

```php
public function render( array $attributes, string $content, WP_Block $block ): string
```

|  | Details |
|---|---|
| **Parameters** | `$attributes` — The block's attributes<br>`$content` — The block's inner content<br>`$block` — The block |
| **Return** | `string` |
| **Throws** | — |

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, applies only if `init` has not run yet |
| **Return** | — |
| **Throws** | — |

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

## See also

- [`Block`](block.md) — what a block's optional `block.php` returns
- [`path`](../path/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add blocks`](../../commands/add.md) — the command that copies it
