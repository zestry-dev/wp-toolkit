---
url: https://zestry-dev.github.io/wp-toolkit/v0.7/javascript.md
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

Your build only knows the packages under your own `src/shared/`. A package another plugin built is bundled into your script unless you say otherwise. Three things are by hand:

* **Map it in `webpack.config.js`.** Use the `DependencyExtractionWebpackPlugin` options, as they do for your packages. Make `requestToExternal` return the package's global, and `requestToHandle` its handle. The owner's handle is `{their-slug}_shared-{name}`. Its global comes from its `package.json` and slug, such as `window.theirSlug.name`.
* **The owner has to register it.** Your script lists the handle as a dependency, and only the other plugin registers it. That plugin must be active, and register the package before yours is enqueued.
* **Enqueue its stylesheet yourself.** `Assets` follows only the packages in *your* manifest. It leaves the other plugin's stylesheet alone, so call `wp_enqueue_style( 'their-slug_shared-name' )`.

## Letting other scripts extend yours

Another script of yours, an add-on or another plugin can change what your scripts do. It does that through hooks you place in your scripts. WordPress already loads the two packages involved, `@wordpress/hooks` and `@wordpress/components`.

| The other script needs to | Your script | The other script |
| --- | --- | --- |
| change a value | calls `applyFilters( HOOKS.saveData, data )` | calls `addFilter( HOOKS.saveData, … )` |
| change or replace a component | wraps it in `withFilters( HOOKS.backgroundControl )` | calls `addFilter` and returns a component |
| add UI to a place | renders a `Slot` | renders a `Fill` |

### Name every hook once

Keep the hook names in a shared package, so both scripts import the same constants:

```bash
wp zt make script hooks --shared
```

```js
// src/shared/hooks/index.js
export const HOOKS = {
	saveData: 'acme-plugin.saveData',
	backgroundControl: 'acme-plugin.BackgroundControl',
	settingsExtra: 'acme-plugin.settingsExtra',
};
```

* **A hook name is your plugin slug, a dot and a name,** such as `acme-plugin.saveData`. `@wordpress/hooks` refuses a hook name that contains `/`.
* **The second argument of `addFilter()` is a namespace:** `{plugin-slug}/{part or plugin}/{what it does}`, such as `acme-plugin/video/background-control`. `removeFilter( hook, namespace )` removes every callback with that namespace, so give each callback its own.
* **A mistyped constant is `undefined`,** and `@wordpress/hooks` logs an error in the console. A mistyped string is a hook that nothing fires, and nothing reports it.

### Change a component

Wrap the component in `withFilters()` where you define it:

```js
// your script
import { withFilters } from '@wordpress/components';
import { HOOKS } from '@acme-plugin/hooks';

export const BackgroundControl = withFilters( HOOKS.backgroundControl )( BasicBackgroundControl );
```

The other script receives your component and returns the component to render:

```js
// the other script
import { addFilter } from '@wordpress/hooks';
import { HOOKS } from '@acme-plugin/hooks';

addFilter( HOOKS.backgroundControl, 'acme-plugin/video/background-control', ( Basic ) => ( props ) => (
	<>
		<Basic { ...props } />
		<VideoBackgroundOptions { ...props } />
	</>
) );
```

Choose the smallest change that does the job, in this order:

1. **Adjust:** render `Basic` with different props, such as `types={ [ ...props.types, 'video' ] }`.
2. **Extend:** render `Basic` and add your own UI, as above.
3. **Choose per use:** render your component for some props and `Basic` for the rest.
4. **Replace:** return your own component. Do this only when it shares nothing with `Basic`.

Several filters on one hook run in priority order. Each receives the component the previous one returned.

> \[!IMPORTANT]
> **Filter a component with `withFilters()`, never with `applyFilters()`.** At the top of a module, `applyFilters()` runs once. A script that loads later adds its filter too late. Inside a render, the filter creates a new component each time, so React remounts it and loses its state.

`withFilters()` applies the filters when the component mounts, and renders again when a filter for its hook is added or removed.

### Change a value

Call `applyFilters()` where the value is used, inside a function or a render:

```js
import { applyFilters } from '@wordpress/hooks';

function save( data ) {
	return apiFetch( { path: '/acme-plugin/v1/settings', method: 'POST', data: applyFilters( HOOKS.saveData, data ) } );
}
```

Never call `applyFilters()` at the top of a module. That value is computed once, when your script loads, before later scripts add their filters.

### Add UI to a place

`createSlotFill()` returns a `Slot` and a `Fill` with one name. Your script renders the `Slot`. The other script renders the `Fill`, and the content of the `Fill` appears where the `Slot` is.

```js
// your script
import { createSlotFill, SlotFillProvider } from '@wordpress/components';
import { PluginArea } from '@wordpress/plugins';

const { Slot: SettingsExtraSlot } = createSlotFill( HOOKS.settingsExtra );

function App() {
	return (
		<SlotFillProvider>
			<Settings>
				<SettingsExtraSlot />
			</Settings>
			<PluginArea scope="acme-plugin" />
		</SlotFillProvider>
	);
}
```

```js
// the other script
import { createSlotFill } from '@wordpress/components';
import { registerPlugin } from '@wordpress/plugins';

const { Fill: SettingsExtra } = createSlotFill( HOOKS.settingsExtra );

registerPlugin( 'acme-plugin-video-settings', {
	scope: 'acme-plugin',
	render: () => <SettingsExtra><VideoSettings /></SettingsExtra>,
} );
```

* **A `Fill` from another script renders through `registerPlugin()`.** Your `PluginArea` renders every plugin registered with its `scope`. Each `Fill` it renders goes to the `Slot` with the same name.
* **A `Slot` and a `Fill` need a `SlotFillProvider` above them.** The block editor has one. On your own admin page, wrap your app in `<SlotFillProvider>`, as above.
* **A `registerPlugin()` name** contains only lowercase letters, digits and dashes, and starts with a letter.

### The order the scripts load in

Enqueue both scripts on the same screen. With the rules above, their order does not matter:

* `withFilters()` renders again when a filter is added after the component mounted.
* `applyFilters()` inside a function reads the filters that exist when it runs.
* `PluginArea` renders a plugin registered after it mounted.

### Your hooks are an API

The other script builds on your hook names, the arguments you pass and the props of a filtered component. Renaming a prop or a hook can break the other script without an error.

* **When the other script lives in your repository,** build and test with it and without it on every change.
* **When another plugin uses your hooks,** keep the old name working for one release before you remove it.

### Keep an optional folder out of the rest of your code

Code the rest of your scripts must not depend on goes in its own folder, such as `extras/`. Stop the rest of your code from importing it, and it compiles with the folder or without it. Add this to your `eslint.config.mjs`:

```js
{
	files: [ 'src/**' ],
	rules: {
		'no-restricted-imports': [ 'error', {
			patterns: [ { group: [ '**/extras/**', 'extras/**' ], message: 'Reach this code through a hook instead.' } ],
		} ],
	},
},
```

The rule matches relative paths, such as `../../extras/src/video`. It leaves a package such as `@acme-plugin/extras-utils` alone.

A folder made a [layer](layers/README.md) builds its scripts on its own. [Scripts in a layer](layers/javascript.md) covers that build.

## Tips

* **A directory under `src/shared/` with no `wordpress` block is an ordinary dependency**, bundled into whatever imports it.
* **The generated build scripts pass three flags** that `wp-scripts` does not use by default: `--webpack-copy-php`, `--experimental-modules` and `--blocks-manifest`. `wp zt add blocks` and `wp zt add assets` write them.
* **A plugin shipped without `npm run build` has no JavaScript.** `build/` is gitignored.

## See also

* [`assets`](modules/assets/) — the module reference: asset URLs, script and style registration, entries and shared packages.
* [`blocks`](modules/blocks/) — the third directory, which WordPress registers itself.
* [`wp zt make script`](commands/make-script.md)  ·  [`wp zt make block`](commands/make-block.md)
* [Shipping](shipping.md) — what belongs in the zip.
