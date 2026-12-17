---
url: https://zestry-dev.github.io/wp-toolkit/v0.6/javascript.md
---
# JavaScript

Everything JavaScript lives under `src/`, in three directories. They differ in who registers the built result with WordPress.

```
src/
  blocks/toggle/         a block          → WordPress registers it, from block.json
  entries/settings/      your own script  → the assets module, as {plugin-slug}_settings
  entries/cart/          …or an ES module  → the assets module, via wp_register_script_module()
  shared/formatting/     shared code      → the assets module, under the build's own handle
```

One command sets all of it up:

```bash
wp zt add assets
```

which copies the [`assets`](modules/assets/) module and writes `webpack.config.js`, the npm workspace declaration and the `build` and `start` scripts. Adding `blocks` also writes the scripts, and the second `add` skips them. `webpack.config.js` is yours to edit: `wp zt update` never touches it, and only `wp zt add assets --force` replaces it.

> \[!IMPORTANT]
> **A plugin with only blocks needs no config.** A plugin with blocks *and* scripts needs the generated `webpack.config.js`, which merges both into one build. It comes with `assets`.

## Your own scripts

```bash
wp zt make script settings
npm install
npm run build
```

That writes `src/entries/settings/index.ts` and `style.scss` beside it. Enqueue it from any PHP class that reaches `assets` with `with()`, for example in an admin page's `enqueue_assets()`:

```php
public function enqueue_assets(): void {
    $this->with( Assets::class )->enqueue_entry( 'settings' );
}
```

There is no registration call. The module registers every built entry on `init` under the handle `{plugin-slug}_settings`, so you pass only the local name. The stylesheet is registered under the same handle. It is built because `index.ts` imports it.

Two cases the stylesheet does not follow you into. It comes along through `enqueue_entry()` and `enqueue_shared()`. For a block's script, a handle from `register_script_from_manifest()` or a plain `wp_enqueue_script()`, enqueue the stylesheet yourself under the same handle.

Translations need no call. A script that imports `@wordpress/i18n` gets your text domain. An ES module cannot import it yet, so translate its strings in PHP and pass them in.

An entry can also be only a stylesheet: leave out `index.ts` and keep `style.scss` alone in the directory.

### Getting PHP data into it

Export an `initialize()` from the entry, and call it with the data:

```php
$handle = $this->with( Assets::class )->enqueue_entry( 'settings' );

wp_add_inline_script(
    $handle,
    sprintf( 'acmeSettings.initialize( %s );', wp_json_encode( $data ) ),
    'after'
);
```

`enqueue_entry()` returns the real handle, so pass it to `wp_add_inline_script()`. Hand the data to a function the bundle defines, rather than leaving it on a global. A bundle that failed to load then throws `initialize is not a function` instead of leaving a blank screen.

The global `acmeSettings` comes from your entry, which assigns it, for example `window.acmeSettings = { initialize }`.

* **Print it `after`.** An entry registers blocking, in the footer, so `initialize` exists by then.
* **Use `wp_json_encode()`, not `wp_localize_script()`.** The latter casts every scalar to a string, so `false` arrives as `""`, which is truthy.

### An entry can be a module

```bash
wp zt make script cart --kind=module
```

That adds a `package.json` saying so. The entry is built as an ES module and registered with `wp_register_script_module()`. Use it for Interactivity API code outside a block, and stay on the default `script` otherwise. `enqueue_entry()` works either way.

## Shared code

When two entries need the same code, webpack copies it into each entry that imports it. A shared package is built once instead.

The default `--kind` is `script`.

```bash
wp zt make script formatting --shared
npm install
npm run build
```

Now import it by name, from anywhere:

```js
import { formatMoney } from '@acme-plugin/formatting';
```

It is built once into `build/shared/`, and every importer declares it as a dependency, as `@wordpress/element` already is. The scope, `@acme-plugin`, is your plugin's slug.

Its `package.json` says only how WordPress should load it:

```json
"wordpress": { "kind": "script" }
```

The build computes the handle, `acme-plugin_shared-formatting`, and the global it publishes, `window.acmePlugin.formatting`. You never write either.

> \[!IMPORTANT]
> **`npm install` after making one.** npm is what links `src/shared/formatting` into `node_modules/`. Until it has, the import resolves to nothing and the build fails with "module not found".

### The two kinds

`--kind=script` registers a classic script handle. It works everywhere, in every context. Reach for it unless you have a reason not to.

`--kind=module` registers an ES module under the package's npm name. Modules are how the Interactivity API and the block editor's newer front-end code load.

You can have both in one plugin; each package picks its own.

## The manifest

A shipped plugin need not contain `src/`, so the build writes everything PHP needs to `build/assets-manifest.php`. It is build output: gitignored, regenerated every build, never edited. Each row is keyed by the handle WordPress registers:

| Kind | Handle |
| --- | --- |
| An entry | `{plugin-slug}_{name}` |
| A script package | `{plugin-slug}_shared-{name}` |
| A module package | its own npm name |

A row also holds `source`, `name`, `kind`, the `js` and `css` paths, `dependencies` and `version`. Read it with `$assets->get_build_manifest()`. Blocks are not in it, because WordPress registers them from their own `block.json`.

## Nothing empty is registered

The build deletes a stylesheet that compiles to nothing, and the JavaScript webpack generates for a style-only entry. It also drops a `file:` field from a block's `block.json` when the file compiled away. So a freshly generated entry with an empty `style.scss` costs no request on any page.

## Using another plugin's shared packages

Your build only knows the packages under your own `src/shared/`, so a package another plugin built is bundled into your script unless you say otherwise, and nothing else does it for you. Three things are by hand:

* **Map it in `webpack.config.js`.** In the `DependencyExtractionWebpackPlugin` options, make `requestToExternal` return the package's global and `requestToHandle` its handle for that import, the way they do for yours. The owner's handle is `{their-slug}_shared-{name}` and its global is whatever its `package.json` and slug derive (`window.theirSlug.name`).
* **The owner has to register it.** Your script lists the handle as a dependency, but only the other plugin registers it, so it must be active and have registered the package before yours is enqueued.
* **Enqueue its stylesheet yourself.** `Assets` follows only the packages in *your* manifest, so a stylesheet that belongs to the other plugin's package is left alone: `wp_enqueue_style( 'their-slug_shared-name' )`.

## Tips

* **A directory under `src/shared/` with no `wordpress` block is an ordinary dependency**, bundled into whatever imports it.
* **The generated build scripts pass three flags** that `wp-scripts` does not use by default: `--webpack-copy-php`, `--experimental-modules` and `--blocks-manifest`. `wp zt add blocks` and `wp zt add assets` write them.
* **A plugin shipped without `npm run build` has no JavaScript.** `build/` is gitignored.

## See also

* [`assets`](modules/assets/) — the module reference: asset URLs, script and style registration, entries and shared packages.
* [`blocks`](modules/blocks/) — the third directory, which WordPress registers itself.
* [`wp zt make script`](commands/make-script.md)  ·  [`wp zt make block`](commands/make-block.md)
* [Shipping](shipping.md) — what belongs in the zip.
