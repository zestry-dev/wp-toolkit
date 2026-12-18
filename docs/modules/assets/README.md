<!--
    Generated from src/Modules/Assets/Assets.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Assets

Reads from `assets/`, `build/` &nbsp;·&nbsp; Dependencies [`path`](../path/)

Registers what the JavaScript build produced, and composes plugin asset URLs.

Your JavaScript is built into `build/`. On `init`, this module registers each built script, so `enqueue_entry( 'settings' )` works from anywhere, with no registration call first.

`wp zt add assets` brings the build with it: a `webpack.config.js` that builds three kinds of source.

| Source | Built to | Registered by |
| --- | --- | --- |
| `src/blocks/{name}/` | `build/blocks/{name}/` | WordPress, from `block.json` |
| `src/entries/{name}/` | `build/entries/{name}` | this module, as `{plugin-slug}_{name}` |
| `src/shared/{name}/` | `build/shared/{name}` | this module, as `{plugin-slug}_shared-{name}` |

An entry and a shared package may share a name. Their handles differ, as in `{plugin-slug}_collections` and `{plugin-slug}_shared-collections`. The [JavaScript](../../javascript.md) guide covers the build.

An entry is a classic script. A `package.json` beside it with `kind` set to `module` makes it an ES module, registered with `wp_register_script_module()`.

Prefer `enqueue_entry()` to `wp_enqueue_script()`.

Every method that returns a handle returns the WordPress handle, so you can pass it to `wp_add_inline_script()` and the like.

[Adding it](#adding-it) &nbsp;·&nbsp; [Your own script, built and registered](#your-own-script-built-and-registered) &nbsp;·&nbsp; [An asset the build did not produce](#an-asset-the-build-did-not-produce) &nbsp;·&nbsp; [Adding data to a script](#adding-data-to-a-script) &nbsp;·&nbsp; [Sharing code between entries](#sharing-code-between-entries) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add assets
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the hook key says when.** `Assets` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'init' => array(
        Assets::class,
    ),
);
```

## Your own script, built and registered

`wp zt make script settings` writes `src/entries/settings/`. The build compiles it and this module registers it on `init`. Using it takes one call, from an admin page, a shortcode or anywhere.

Inside one of your modules, reach `$assets` with `$this->with( Assets::class )`:

```php
$assets = $this->with( Assets::class );
$assets->enqueue_entry( 'settings' );
```

The stylesheet the entry imports is registered under the same handle, so it comes along, including the RTL version.

## An asset the build did not produce

`register_script()` and `register_style()` resolve a URL under the plugin's `assets/` directory. They prefix the handle with the plugin slug, so `'app'` becomes `'{plugin-slug}_app'`. The prefix keeps it from colliding with core, a theme or another plugin.

`$src` is relative to `assets/`, so you never build asset URLs by hand.

```php
$app = $assets->register_script( 'app', 'app.js' );
$assets->register_script( 'widgets', 'widgets.js', array( $app ) );
wp_enqueue_script( $app );
```

## Adding data to a script

Call WordPress's own functions with the handle to attach inline code or data.

```php
$handle = $assets->enqueue_entry( 'dashboard' );

wp_add_inline_script(
    $handle,
    sprintf( 'acmeDashboard.initialize( %s );', wp_json_encode( $data ) ),
    'after'
);
```

**Pass data to the script by calling a function the bundle defines, not by setting a global.** If the bundle did not load, the call throws `initialize is not a function`. A global would be left unread, and the screen would show nothing.

Core uses the same shape: `wp.editWidgets.initialize( ... )`.

An entry registers in the footer and blocks, so `after` is safe. Do not give the script a `defer` strategy unless you know how inline scripts then run.

Encode the data with `wp_json_encode()`. `wp_localize_script()` turns every scalar into a string, so `false` arrives as `""`.

## Sharing code between entries

Code used by several entries goes in `src/shared/{name}/`, an npm workspace imported by name. The build compiles it once into `build/shared/`.

- WordPress loads the shared code when you load an entry that imports it. There is usually nothing to call.
- A shared package's stylesheet loads with whatever imports it.

ES-module entries cannot use `@wordpress/i18n`, because WordPress ships no module for it. The build refuses it. Translate the strings in PHP and pass them with `wp_interactivity_state()` or the data the module receives.

Classic scripts that import `@wordpress/i18n` get your plugin's text domain.

```php
// Only for a package nothing imports, or one a hand-registered script needs.
$assets->enqueue_shared( 'formatting' );
$assets->register_script( 'legacy', 'legacy.js', array( $assets->get_shared_handle( 'formatting' ) ) );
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

You rarely need this. Use `enqueue_entry()`.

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
| **Throws** | `DiscoveryException` — When a manifest is present but does not describe entries, or two layers build one entry, or one shared package without an override |

It reads the build of every layer, and each row's `layer` names the one it came from. A layer replaces a shared package when its `paths.override` lists `build/shared/{name}`. An entry cannot be replaced, so two layers building one entry throw.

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

Use the returned string as a dependency. Do not build it yourself. It is `{plugin-slug}_shared-{name}` for a script, and the package's own npm name for a module.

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

Scripts and script modules are separate registries that cannot depend on each other. This tells you which registry a package is in.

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

Call it only for a package that no entry imports. An entry that imports a package already depends on it.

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

### `get_entry_css_path( $name )`

The absolute path of the stylesheet an entry built.

```php
public function get_entry_css_path( string $name ): ?string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The entry's local name, e.g. `form` |
| **Return** | The path, or null when the entry built no stylesheet |
| **Throws** | `InvalidArgumentException` — When no entry of that name was built |

On a right-to-left site it is the `-rtl` file, when the build wrote one. The stylesheets of shared packages the entry imports are not included.

<br>

### `get_entry_css_url( $name )`

The URL of the file `get_entry_css_path()` returns, unversioned.

```php
public function get_entry_css_url( string $name ): ?string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The entry's local name, e.g. `form` |
| **Return** | The URL, or null when the entry built no stylesheet |
| **Throws** | `InvalidArgumentException` — When no entry of that name was built |

To load the stylesheet on a page, use `enqueue_entry()`.

<br>

### `get_entry_css( $name )`

The CSS of the file `get_entry_css_path()` returns, read from disk.

```php
public function get_entry_css( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The entry's local name, e.g. `form` |
| **Return** | The CSS, or an empty string when the entry built no stylesheet |
| **Throws** | `InvalidArgumentException` — When no entry of that name was built<br>`RuntimeException` — When the manifest names a stylesheet that cannot be read |

Use it where WordPress takes CSS as text, such as a block editor's `styles` setting. Enqueued stylesheets do not reach the editor's canvas iframe.

```php
$settings['styles'][] = array( 'css' => $assets->get_entry_css( 'form' ) );
```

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

- [`path`](../path/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add assets`](../../commands/add.md) — the command that copies it
