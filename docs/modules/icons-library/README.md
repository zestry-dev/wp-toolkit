<!--
    Generated from src/Modules/IconsLibrary/IconsLibrary.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# IconsLibrary

Discovers `resources/svg-icons/` &nbsp;·&nbsp; Dependencies [`path`](../path/)

Publishes your plugin's SVG icons, for the Icon block and for your own markup.

An icon is a file in `resources/svg-icons/`. `arrow-right.php` registers as `{plugin-slug}/arrow-right`. Requires WordPress 7.1 or newer.

A registered icon is available in three places:

- The editor's icon picker, under a collection named after your plugin.
- The REST API, at `wp/v2/icons`.
- PHP, through `$icons->get( 'arrow-right' )`.

WordPress cleans every icon through `wp_kses()`, which keeps a few SVG elements and removes the rest:

- WordPress 7.1 keeps `<svg>`, `<path>` and `<polygon>`, and drops `stroke`. An icon drawn as outlines renders empty.
- WordPress 7.2 adds `<rect>`, `<circle>` and the stroke attributes.
- On both versions, `<g>`, `<use>`, `<ellipse>` and any attribute outside a short list are removed.

Export icons as filled paths if the plugin supports 7.1.

> [!IMPORTANT]
> **An icon registers even when WordPress removes parts of it.** It then renders as a fragment or as nothing. In your plugin's debug mode (`wp zt debug on`), a lossy icon throws a `DiscoveryException` naming the file and the loss.

[Adding it](#adding-it) &nbsp;·&nbsp; [An icon](#an-icon) &nbsp;·&nbsp; [A plain `.svg`, when that is all you need](#a-plain-svg-when-that-is-all-you-need) &nbsp;·&nbsp; [Using one](#using-one) &nbsp;·&nbsp; [Naming one something other than its file](#naming-one-something-other-than-its-file) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add icons-library
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the hook key says when.** `IconsLibrary` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'init' => array(
        IconsLibrary::class,
    ),
);
```

## An icon

**Write icons as `.php`.** The template echoes the SVG and returns the icon's label.

This is the only shape that lets the label be translated. A label from a filename is not translated. A label kept in a second file has to be kept in step with the first.

```php
<!-- resources/svg-icons/arrow-right.php -->
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
    <path d="M5 12h14" />
</svg>
<?php
return array(
    'label' => __( 'Arrow, pointing right', 'acme-plugin' ),
);
```

The label is what the picker shows and what a screen reader announces. Return nothing and the label is built from the filename: `arrow-right.php` becomes "Arrow Right", which is not translated.

## A plain `.svg`, when that is all you need

A bare `.svg` in the same directory is registered too, straight from the file a designer exported. You write nothing, and WordPress reads the file only when it renders the icon.

```php
resources/svg-icons/
  arrow-right.php    a template: translated label, run on every request
  logo.svg           a file: label built from the filename, read on demand
```

The label is the only difference. `logo.svg` is announced as "Logo" in every language. Use `.svg` where nobody reads the name, and rename the file to `.php` when somebody does.

`arrow.php` and `arrow.svg` are one icon. Two files with one name throw a DiscoveryException.

## Using one

Ask for the module where you need it, not in a property, because building a module boots it.

```php
public function render(): string {
    $icons = $this->with( IconsLibrary::class );

    return $icons->get( 'arrow-right', array( 'size' => 32 ) );
}
```

## Naming one something other than its file

`name` replaces the name taken from the filename, so an icon can have a name a filename cannot carry:

```php
<!-- resources/svg-icons/logo-2024.php -->
<svg …>…</svg>
<?php
return array(
    'name'  => 'brand_mark',
    'label' => __( 'Acme logo', 'acme-plugin' ),
);
```

**Do not put your plugin slug in `name`.** WordPress names an icon `collection/icon-name`, and the collection is your plugin. The `name` is the half after the slash, so `{plugin-slug}/brand_mark` is what registers.

A name you prefix yourself registers as `{plugin-slug}/{plugin-slug}-brand_mark`.

Declare a name only when the file cannot be called what the icon is.

## Changing the defaults

Group them

```php
// bootstrap.php
return array(
    'init' => array(
        IconsLibrary::class => static function ( IconsLibrary $icons ): void {
            $icons->set_default_collection_details(
                __( 'Acme icons', 'acme-plugin' ),
                __( 'Everything Acme draws.', 'acme-plugin' )
            );

            $icons->add_collections(
                array( 'acme-brand' => __( 'Acme brand', 'acme-plugin' ) )
            );
        },
    ),
);
```

You have one collection already, slugged with your plugin slug and labelled `{slug} icons` until you say otherwise. The callback runs on `init`, right before the module registers anything. That is what makes the `__()` calls safe, and why this module is listed under a hook.

An icon may name a collection another plugin registers, and this module refuses one it cannot find. If yours does, list it under `'init:20'` so that plugin gets its turn first.

## Constants

### `SVG_ICONS_ROOT`

```php
const SVG_ICONS_ROOT = 'resources/svg-icons';
```

Where icons are discovered, relative to the plugin root.

## Methods

### `add_collections( $collections )`

Declare icon collections of your own.

```php
public function add_collections( array $collections ): void
```

|  | Details |
|---|---|
| **Parameters** | `$collections` — Labels or configuration, keyed by slug |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When an entry is an array without a label |

Every icon belongs to one collection, and the editor's picker groups icons by collection. Your plugin already has a collection named after it. Declare more to split a large set into groups, or to share a collection with another plugin of yours.

Pass an array keyed by slug. A plain string is the label, and an array carries a description alongside it:

```php
// bootstrap.php
return array(
    'init' => array(
        IconsLibrary::class => static function ( IconsLibrary $icons ): void {
            $icons->add_collections(
                array(
                    'acme-brand' => __( 'Acme brand', 'acme-plugin' ),
                    'acme-ui'    => array(
                        'label'       => __( 'Acme interface', 'acme-plugin' ),
                        'description' => __( 'Arrows, spinners and toggles.', 'acme-plugin' ),
                    ),
                )
            );
        },
    ),
);

// resources/svg-icons/logo.php
return array(
    'collection' => 'acme-brand',
    'label'      => __( 'Acme logo', 'acme-plugin' ),
);
```

A slug is registered as given and is not prefixed with your plugin slug, like WordPress's own `core`. Choose slugs distinctive enough not to collide. A collection that another plugin already registered is left as it is, and an icon may file itself under it.

> [!IMPORTANT]
> **Call `add_collections()` from the entry's callback, as the example does.** The callback runs right before the module registers collections, on `init` for an entry under `'init'`. A call at plugin load logs `_load_textdomain_just_in_time` every request, and one after boot registers nothing.

<br>

### `set_default_collection_details( $label, $description )`

Name the collection your plugin gets by default.

```php
public function set_default_collection_details( string $label, string $description = '' ): void
```

|  | Details |
|---|---|
| **Parameters** | `$label` — What the picker calls this collection<br>`$description` — One sentence under it, or '' for none |
| **Return** | — |
| **Throws** | — |

Its slug stays your plugin slug. This sets the label the picker shows and the description under it.

- Without a label, the label is `{slug} icons`.
- An empty description is left out of the registration.

Call this from the entry's callback, for the reason `add_collections()` gives. A call after the module boots registers nothing.

<br>

### `get_discovered_icons()`

Every discovered icon, as local name => absolute path.

```php
public function get_discovered_icons(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | `DiscoveryException` — When a name cannot be registered |

<br>

### `get_icon_name( $name, $collection )`

The full name an icon registers under.

```php
public function get_icon_name( string $name, ?string $collection = null ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The icon's local name<br>`$collection` — The collection it belongs to, or null for the plugin's own |
| **Return** | `string` |
| **Throws** | — |

Prefixed with your plugin slug and joined with the `/` the registry expects. Neither half is rewritten, so `arrow-right` in a plugin slugged `acme-plugin` registers as `acme-plugin/arrow-right`.

An icon in a collection of its own is named for that collection instead. The collection is the half before the slash.

<br>

### `get_collection_slug()`

The slug of the icon collection registered for this plugin.

```php
public function get_collection_slug(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

Your plugin slug, which WordPress accepts as a collection slug. It is registered only when you have an icon to put in it.

<br>

### `get( $name, $args, $collection )`

The markup for one of this plugin's icons.

```php
public function get( string $name, array $args = array(), ?string $collection = null ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The icon's local name<br>`$args` — `size`, `class` and `label`, as `wp_get_icon()` takes them<br>`$collection` — Which collection to read it from |
| **Return** | The SVG markup, or an empty string if there is no such icon |
| **Throws** | — |

Takes the local name and adds your namespace, so `get( 'arrow-right' )` renders `{plugin-slug}/arrow-right`. The markup comes back sanitized and ready to echo. `$args` takes these keys:

- `size`: width and height in pixels, 24 by default. Pass `null` to keep the SVG's own dimensions.
- `class`: class names to add.
- `label`: the text a screen reader announces. Without one, the icon is marked `aria-hidden`. That suits an icon beside its own label and not one standing alone.

An icon filed under one of your collections is still reached by its local name. Pass a collection only to tell two icons of the same name apart.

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

- [`path`](../path/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add icons-library`](../../commands/add.md) — the command that copies it
