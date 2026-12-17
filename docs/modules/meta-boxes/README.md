<!--
    Generated from src/Modules/MetaBoxes/MetaBoxes.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# MetaBoxes

Discovers `resources/meta-boxes/` &nbsp;·&nbsp; Each file returns [`MetaBox`](meta-box.md) &nbsp;·&nbsp; Dependencies [`path`](../path/), [`fields`](../fields/)

Puts panels on the post and comment edit screens, and owns the save.

A file in `resources/meta-boxes/` returns a `MetaBox`. Its filename is the box's identifier, prefixed with your plugin slug: `resources/meta-boxes/details.php` becomes `{plugin-slug}_details`.

## What this module does

This module does not touch the markup. It owns the save, because `save_post` fires far more often than a user pressing Update. Each of these guards is a bug when you omit it:

- **An autosave carries none of your fields.** Reading them anyway stores empty values over what was there.
- **A revision is saved as its own post.** Writing meta then attaches it to the revision and not the post.
- **Without a nonce, any page can submit that form on a user's behalf.**
- **Without a capability check, anyone who can reach the screen can write.**

The module checks all four before your `save()` runs, and prints the nonce field before your `render()` runs.

## The two screens that have boxes

A box declares an `MetaBoxType`, `Post` or `Comment`. WordPress offers boxes on those two screens only.

Terms and users take custom fields through action hooks that print table rows. Register their meta with `Fields` and render it on the term or profile form yourself.

The comment screen has no autosaves and no revisions, so the nonce and the capability guard a comment box.

## The block editor

The block editor still shows classic boxes, and a post type without `editor` support has nothing else. With the block editor, the modern equivalent is a JavaScript sidebar panel on registered meta.

A meta box is the option that needs no build step.

[Adding it](#adding-it) &nbsp;·&nbsp; [A box](#a-box) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Writing a MetaBox](#writing-a-metabox) &nbsp;·&nbsp; [Related classes](#related-classes) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add meta-boxes
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the hook key says when.** `MetaBoxes` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'acme-plugin_loaded' => array(
        MetaBoxes::class,
    ),
);
```

`acme-plugin_loaded` is your plugin's own action, fired at the end of `run()` once every module is built. It is `{slug}_loaded`, so a plugin slugged `acme-crm` spells it `acme-crm_loaded`. It is the earliest hook key that still has the whole plugin behind it.

## A box

```php
// resources/meta-boxes/details.php
return new class extends MetaBox {

    public function title(): string {
        return __( 'Book details', 'acme-plugin' );
    }

    public function screens(): array {
        return array( 'book' );
    }

    public function render( object $post ): void {
        // your markup
    }

    public function save( object $post ): void {
        // reached only on a real save, by a user allowed to make it
    }
};
```

## Changing the defaults

`MetaBoxes` takes no configuration. The entry above is all it needs — reach it with `$this->with( MetaBoxes::class )` from any module or discovered file, or `$plugin->get( MetaBoxes::class )` from your entry file.

## Writing a MetaBox

A file in `resources/meta-boxes/` returns a [`MetaBox`](meta-box.md) instance, which [`wp zt make meta-box <name>`](../../commands/make-meta-box.md) generates.

## Related classes

Shipped with this module, and written against directly:

- [`Context`](context.md) — enum, where on the edit screen a box appears
- [`MetaBoxType`](meta-box-type.md) — enum, what kind of screen a box appears on
- [`Priority`](priority.md) — enum, where a box sits among the others sharing its context

## Constants

### `BOXES_ROOT`

```php
const BOXES_ROOT = 'resources/meta-boxes';
```

Where boxes are discovered, relative to the plugin root.

## Methods

### `get_discovered_boxes()`

Every discovered box, by screen type and then by identifier.

```php
public function get_discovered_boxes(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Screen type => identifier => instance |
| **Throws** | `DiscoveryException` — When a file returns the wrong value |

<br>

### `get_boxes_of( $type )`

Every box belonging to one kind of screen, by identifier.

```php
public function get_boxes_of( MetaBoxType $type ): array
```

|  | Details |
|---|---|
| **Parameters** | `$type` — The screen type |
| **Return** | `array` |
| **Throws** | `DiscoveryException` — When discovery fails |

<br>

### `get_box_id( $name )`

The identifier a box file registers under.

```php
public function get_box_id( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The box's local name, its filename without `.php` |
| **Return** | `string` |
| **Throws** | — |

The plugin slug is the prefix. A box's id becomes an element id on a screen that every plugin can add panels to.

<br>

### `get_id_of( $box )`

The identifier of a box, from the file it was discovered in.

```php
public function get_id_of( MetaBox $box ): string
```

|  | Details |
|---|---|
| **Parameters** | `$box` — The instance to look up |
| **Return** | `string` |
| **Throws** | `InvalidArgumentException` — When the instance was not discovered by this module |

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, honored only while `init` is still ahead |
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

- [`MetaBox`](meta-box.md) — what a file in `resources/meta-boxes/` returns
- [`path`](../path/) — copied in alongside this one
- [`fields`](../fields/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add meta-boxes`](../../commands/add.md) — the command that copies it
