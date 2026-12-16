<!--
    Generated from src/Modules/Assets/Assets.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Assets

Reads from `assets/`, `build/` &nbsp;·&nbsp; Dependencies [`path`](../path/)

Registers what the JavaScript build produced, and composes plugin asset URLs.

On `init`, this module registers each entry and shared package in the build manifest. It uses the handle the build composed for each one.

`enqueue_entry( 'settings' )` therefore works from anywhere, with no registration call first.

For an asset the build did not produce, `register_script()` and `register_style()` resolve a URL under the plugin's `assets/` directory. They prefix the handle with the plugin slug, so `'app'` becomes `'{plugin-slug}_app'`. The prefix keeps it from colliding with core, a theme or another plugin.

**Every method that returns a handle returns a real one**, ready to pass to WordPress. Call WordPress's own functions with that handle to:

- attach inline code or data;
- add registration metadata;
- enqueue something registered by hand.

```php
$handle = $assets->enqueue_entry( 'dashboard' );

wp_add_inline_script(
    $handle,
    sprintf( 'acmeDashboard.initialize( %s );', wp_json_encode( $data ) ),
    'after'
);
```

**Pass data to the script by calling a function the bundle defines, not by setting a global.** Printed `after`, the call throws `initialize is not a function` when the bundle did not load.

A global would be left unread, and the screen would show nothing. Core uses the same shape: `wp.editWidgets.initialize( ... )`.

`after` is safe because an entry registers blocking, in the footer. If you give a script a `defer` strategy of your own, the inline code also needs core's `wp_add_inline_script( $handle, 'wp.domReady( ... )' )` wrapper.

Encode the data with `wp_json_encode()`, not `wp_localize_script()`, which casts every scalar to a string: `bindable: false` arrives as `""`.

`wp zt add assets` brings the build with it: a `webpack.config.js` that compiles three directories, each with a different owner.

| Source | Built to | Registered by |
| --- | --- | --- |
| `src/blocks/{name}/` | `{build}/blocks/{name}/` | WordPress, from `block.json` |
| `src/entries/{name}/` | `{build}/entries/{name}` | this module, as `{plugin-slug}_{name}` |
| `src/shared/{name}/` | `{build}/shared/{name}` | this module, as `{plugin-slug}_shared-{name}` |

That merge is why the config exists: a stock `@wordpress/scripts` setup builds one of the three and drops the rest. The [JavaScript](../../javascript.md) guide covers why.

The build composes every handle, and this module reads them. An entry and a shared package can therefore share a name, such as `src/entries/collections` and `src/shared/collections`.

A script that imports `@wordpress/i18n` gets its translations pointed at your plugin's text domain and languages folder. A script module does not yet.

WordPress ships no `@wordpress/i18n` module, and the build refuses a module that imports the script. Translate a module's strings in PHP and pass them with `wp_interactivity_state()` or the data the module receives.

```php
// Only for a package nothing imports, or one a hand-registered script needs.
$assets->enqueue_shared( 'formatting' );
$assets->register_script( 'legacy', 'legacy.js', array( $assets->get_shared_handle( 'formatting' ) ) );
```

[Adding it](#adding-it) &nbsp;·&nbsp; [Your own script, built and registered](#your-own-script-built-and-registered) &nbsp;·&nbsp; [An asset the build did not produce](#an-asset-the-build-did-not-produce) &nbsp;·&nbsp; [Sharing code between entries](#sharing-code-between-entries) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add assets
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the heading says when.** `Assets` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'init' => array(
        Assets::class,
    ),
);
```

## Your own script, built and registered

`wp zt make script settings` writes `src/entries/settings/`. The build compiles it and this module registers it on `init`. Using it takes one call, from an admin page, a shortcode or anywhere:

```php
$assets->enqueue_entry( 'settings' );
```

The stylesheet the entry imports is registered under the same handle, so it comes along. Nothing derives its filename: `@wordpress/scripts` writes a source file called `style.scss` as `style-{entry}.css` and any other name as `{entry}.css`. The build records what it emitted, including the RTL variant, which WordPress swaps in as it does for block styles.

## An asset the build did not produce

`$src` is relative to the plugin's `assets/` directory. The `path` module resolves it through `get_asset_url()` into a full URL, so you never build asset URLs by hand.

```php
$app = $assets->register_script( 'app', 'app.js' );
$assets->register_script( 'widgets', 'widgets.js', array( $app ) );
wp_enqueue_script( $app );
```

## Sharing code between entries

A directory under `src/shared/` is an npm workspace imported by name. The build compiles it once into `{build}/shared/` instead of copying it into every entry that imports it.

- There is usually nothing to call. An importer declares the package in its own

```php
`.asset.php`, so loading the importer loads the package.
- A shared package's stylesheet loads with whatever imports it. It is a
  dependency of the importer's own stylesheet, or is enqueued directly when the
  importer has none.
```

## Changing the defaults

`Assets` takes no configuration. The entry above is all it needs — reach it with `$this->with( Assets::class )` from any module or discovered file, or `$plugin->get( Assets::class )` from your entry file.

## Constants

### `ASSETS_ROOT`

```php
const ASSETS_ROOT = 'assets';
```

The plugin-relative directory of asset files.

### `BUILD_ROOT`

```php
const BUILD_ROOT = 'build';
```

The plugin-relative directory of `@wordpress/scripts` build output.

### `MANIFEST_FILENAMES`

```php
const MANIFEST_FILENAMES = array( 'assets-manifest.php', 'assets-module-manifest.php' );
```

The build manifests the generated `webpack.config.js` writes.

## Methods

### `get_build_root()`

The plugin-relative directory `@wordpress/scripts` builds into.

```php
public function get_build_root(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

Returns the `BUILD_ROOT` constant, `build`, where the generated `webpack.config.js` writes. To build elsewhere, change the constant and the output path in `webpack.config.js` together. `wp zt update` keeps your edit and reports the file as edited.

<br>

### `get_asset_slug( $name )`

Build the globally namespaced asset handle.

```php
public function get_asset_slug( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local asset name |
| **Return** | The namespaced asset handle |
| **Throws** | — |

<br>

### `get_asset_url( $path, $query_args )`

Get the URL of a file in the plugin's `assets/` directory.

```php
public function get_asset_url( string $path, array $query_args = array() ): string
```

|  | Details |
|---|---|
| **Parameters** | `$path` — The resource path relative to the assets directory<br>`$query_args` — Optional query arguments to append to the URL |
| **Return** | The full asset URL |
| **Throws** | `InvalidArgumentException` — When the path escapes the plugin root |

<br>

### `get_build_url( $path, $query_args )`

Get the URL of a file in the `@wordpress/scripts` build directory (`build/`).

```php
public function get_build_url( string $path, array $query_args = array() ): string
```

|  | Details |
|---|---|
| **Parameters** | `$path` — The resource path relative to the build directory<br>`$query_args` — Optional query arguments to append to the URL |
| **Return** | The full build asset URL |
| **Throws** | `InvalidArgumentException` — When the path escapes the plugin root |

<br>

### `register_script( $handle, $src, $deps, $version, $args )`

Register a script without enqueueing it.

```php
public function register_script( string $handle, string $src, array $deps = array(), $version = false, $args = array() ): string
```

|  | Details |
|---|---|
| **Parameters** | `$handle` — The local script handle<br>`$src` — The script path, relative to the `assets/` directory, resolved via get_asset_url()<br>`$deps` — Handles this script depends on, as WordPress knows them — the return value of a previous register_script()/register_script_from_manifest() call for one of your own, or the plain handle ('jquery', 'wp-element') for anything registered outside this module. An external handle is passed straight through; running it through get_asset_slug() would namespace it to your plugin and leave the dependency unregistered<br>`$version` — Script version, false for the plugin's own, or null for none<br>`$args` — Extra registration args, or a bool for the legacy in-footer flag |
| **Return** | The namespaced handle, for use in a dependent asset's $deps |
| **Throws** | `InvalidArgumentException` — When $src escapes the plugin root |

<br>

### `register_style( $handle, $src, $deps, $version, $media )`

Register a style without enqueueing it.

```php
public function register_style( string $handle, string $src, array $deps = array(), $version = false, string $media = 'all' ): string
```

|  | Details |
|---|---|
| **Parameters** | `$handle` — The local style handle<br>`$src` — The style path, relative to the `assets/` directory, resolved via get_asset_url()<br>`$deps` — Handles this style depends on, as WordPress knows them — the return value of a previous register_style() call for one of your own, or the plain handle ('wp-components') for anything registered outside this module. An external handle is passed straight through; running it through get_asset_slug() would namespace it to your plugin and leave the dependency unregistered<br>`$version` — Style version, false for the plugin's own, or null for none<br>`$media` — The media type the style applies to |
| **Return** | The namespaced handle, for use in a dependent asset's $deps |
| **Throws** | `InvalidArgumentException` — When $src escapes the plugin root |

<br>

### `register_script_from_manifest( $handle, $entry, $deps, $args )`

Register a built script and its stylesheet without enqueueing either.

```php
public function register_script_from_manifest( string $handle, string $entry, array $deps = array(), $args = null ): string
```

|  | Details |
|---|---|
| **Parameters** | `$handle` — The local script handle<br>`$entry` — The build entry name, e.g. 'app' for 'app.js' + 'app.asset.php'<br>`$deps` — Extra handles to depend on, as WordPress knows them, merged after the manifest's dependencies<br>`$args` — Extra registration args, or a bool for the legacy in-footer flag; defaults to array( 'in_footer' => true ) |
| **Return** | The namespaced handle, for use in a dependent asset's $deps |
| **Throws** | `InvalidArgumentException` — When the entry's manifest file does not exist or is malformed |

Reads `{entry}.asset.php` next to `{entry}.js` in the build directory. It takes the script's WordPress dependencies and content-hash version from that file, so you do not maintain them by hand. Any `$deps` you pass are merged after the manifest's own dependencies.

The build may also produce `{entry}.css`, for an entry that imports a stylesheet. That file is registered under the same handle. It is versioned from the same manifest, because `@wordpress/scripts` writes no separate one for the stylesheet.

Scripts and styles are separate registries, so the handle cannot collide.

The script defaults to `in_footer`, so it runs after the DOM and after dependencies such as `wp-element` and `wp-api-fetch`. Pass an explicit `$args` to opt out.

<br>

### `get_shared_packages()`

Every built shared package, keyed by its local name.

```php
public function get_shared_packages(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Each package's build manifest, keyed by local name |
| **Throws** | `DiscoveryException` — When a manifest is present but does not describe entries |

The local name is the package directory's name: `src/shared/formatting` is `formatting`, not the npm name the package publishes itself under.

<br>

### `get_entries()`

This plugin's own script entries, keyed by their local name.

```php
public function get_entries(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Each entry's manifest fields, keyed by local name |
| **Throws** | `DiscoveryException` — When a manifest is present but does not describe entries |

An entry is a directory under `src/entries/`: `src/entries/settings/index.ts` is `settings`. Each is registered on `init` under the handle `get_asset_slug()` returns, so using one takes a single call:

```php
$assets->enqueue_entry( 'settings' );
```

An entry is a classic script unless a `package.json` beside it declares `kind` as `module`. A module entry is built as an ES module and registered with `wp_register_script_module()`, a separate registry. Prefer `enqueue_entry()` to `wp_enqueue_script()`.

Blocks are not listed here: WordPress registers them from their own `block.json`. Registering a block's script again under a second handle would load it twice.

<br>

### `get_build_manifest()`

Everything the build produced, keyed by the handle it registers under.

```php
public function get_build_manifest(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | `DiscoveryException` — When a manifest is present but does not describe entries |

It lists every entry and every shared package, and no blocks. WordPress registers blocks from their own `block.json`, so a row here would describe a block a second time.

Empty when the plugin has never been built, or when the build configuration writes no manifest.

<br>

### `get_shared_handle( $name )`

What WordPress knows a package as: a script's handle or a module's id.

```php
public function get_shared_handle( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The package's local name, e.g. `formatting` |
| **Return** | The registered handle or module id |
| **Throws** | `InvalidArgumentException` — When no package of that name was built |

Pass it as a dependency of a script registered by hand, as you would `'wp-element'`.

The build decides it:

- For a script it is `{plugin-slug}_shared-{name}`.
- For a module it is the package's own npm name, because that is the
specifier its importers import.

Either way it is the string in every importer's `.asset.php`.

<br>

### `is_shared_module( $name )`

Whether a package is loaded as an ES module instead of a classic script.

```php
public function is_shared_module( string $name ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The package's local name |
| **Return** | `bool` |
| **Throws** | `InvalidArgumentException` — When no package of that name was built |

The two are separate registries that cannot depend on each other. This tells you which registry a package is in.

<br>

### `enqueue_shared( $name )`

Enqueue a package, and its stylesheet when the build produced one.

```php
public function enqueue_shared( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The package's local name |
| **Return** | The handle or module id that was enqueued |
| **Throws** | `InvalidArgumentException` — When no package of that name was built |

Rarely needed: an entry that imports a package already declares it as a dependency. For example, call it for a package nothing imports.

<br>

### `enqueue_entry( $name )`

Enqueue one of this plugin's entries, whichever kind it is.

```php
public function enqueue_entry( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The entry's local name, e.g. `settings` |
| **Return** | The handle or module id that was enqueued |
| **Throws** | `InvalidArgumentException` — When no entry of that name was built |

A classic script and an ES module are separate WordPress registries with separate enqueue functions. This method picks the right one, so changing an entry's kind is a one-line change in its own `package.json`.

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

- [`path`](../path/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add assets`](../../commands/add.md) — the command that copies it
