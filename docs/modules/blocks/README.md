<!--
    Generated from src/Modules/Blocks/Blocks.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Blocks

Discovers `build/blocks/` &nbsp;·&nbsp; Each file returns [`Block`](block.md) &nbsp;·&nbsp; Dependencies [`path`](../path/)

Discovers plugin editor blocks and registers them with WordPress.

> [!NOTE]
> **This module registers blocks; it does not help you write one.** It covers the PHP half: discovery, registration, wiring and rendering. The editor half is React against `@wordpress/block-editor`, and `wp zt make block` writes a working `edit.tsx` and stops there.

A blocks directory holds one subdirectory per block, each with the `block.json` that `@wordpress/scripts` compiled there. The module registers every one it finds, so adding a block means building it, not writing another `register_block_type()` call.

The root is the built directory (`build/blocks`), not the source directory. The `file:` paths in `block.json` are relative to the file, so they resolve from the build output without rewriting.

A block declares its PHP with `"supports": { "{plugin-slug}-php": "file:./block.php" }`. That file returns a `Block` instance.

- The module loads the file the first time the block renders.
- It wires the instance, so its PHP reaches the plugin's modules with
`with()`.
- A file returning anything else throws a `DiscoveryException`.

**A block's namespace must be exactly your plugin slug.** The module skips the PHP of any other block. That block still registers and works in the editor, but its render never runs.

`wp zt make block` writes the right namespace into `block.json`, and the toolkit renames nothing.

A block that declares WordPress's own `render` field is left alone. A block that declares neither is static. Both still register.

A block is dynamic when it declares PHP. `wp zt make block --dynamic` writes the `block.php`, and asks when you leave the flag out. `Block` covers what that file returns.

Registration reads `blocks-manifest.php` when one is present (see `wp-scripts build --blocks-manifest`), which saves WordPress one `block.json` read and decode per block. Without a manifest, the module walks the blocks directory.

[Adding it](#adding-it) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Writing a Block](#writing-a-block) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add blocks
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the heading says when.** `Blocks` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'init' => array(
        Blocks::class,
    ),
);
```

## Changing the defaults

Group them in the inserter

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

The callback runs on that hook, right before the module registers anything, so `__()` is safe there. A callback that runs at plugin load is before `init`. A text domain used there logs `_load_textdomain_just_in_time` on every request.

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

Call this from the module's entry in `bootstrap.php`, as its callback. A block claims a category with the `category` field in its own `block.json`. Declaring the category here makes the inserter show it as a group with its own title.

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

A slug is registered as given. It is not prefixed with your plugin slug, because it must match what a hand-written `block.json` says. Prefixing would register `{plugin-slug}_reports` while every block still asked for `reports`.

Choose a distinctive slug. Reusing a WordPress slug adds a second entry and does not rename the first. Those slugs are `text`, `media`, `design`, `widgets`, `theme` and `embed`.

Categories appear in the inserter after WordPress's own, in the order declared. A later call appends to an earlier one.

> [!IMPORTANT]
> **Call `add_categories()` from the entry's callback, as the example does.** The callback runs as the module is built, on `init` for an entry under `'init'`, where `__()` works. A call while the plugin file loads logs `_load_textdomain_just_in_time` on every request.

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

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, honoured only while `init` is still ahead |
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
