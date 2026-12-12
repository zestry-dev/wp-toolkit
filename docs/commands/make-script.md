<!--
    Generated from resources/commands/make/script.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make script

Generate a script of this plugin's own, or a package its scripts share.

Without `--shared`, writes an entry under `src/entries/<name>/`, which the build compiles to `build/entries/<name>` and the `assets` module registers on `init`. Using it is then one call, from an admin page, a shortcode, anywhere:

```php
$this->with( Assets::class )->enqueue_entry( 'settings' );
```

The stylesheet beside `index.ts` is imported by it, which is what gets it built; it is registered under the same handle, so enqueuing the script brings it along.

With `--shared`, writes an npm workspace under `src/shared/<name>/`, imported by name from anywhere in the plugin — an entry, a block, another shared package:

```js
import { greet } from '@acme-plugin/formatting';
```

Nothing that imports it bundles a copy: the build compiles it once into `build/shared/` and makes every importer declare it as a dependency instead, the same treatment `@wordpress/element` already gets. The scope is your plugin slug. A package name is an npm one and takes no capitals or spaces, so a name holding either is written as the one npm accepts and the command says what it wrote. Run `npm install` afterwards: npm is what links the new directory into `node_modules/`, and until it has, the import resolves to nothing.

Either one is built by the `webpack.config.js` that `wp zt add assets` writes, which is what lets one build produce blocks, entries and shared packages together. A stock `@wordpress/scripts` setup cannot; the JavaScript guide covers why.

## Options

- **`<name>`**  
  The name, in kebab-case, e.g. `settings` or `formatting`.

- **`[--shared]`**  
  Write a package other scripts import, rather than an entry you enqueue.

- **`[--kind=<kind>]`**  
  How WordPress loads it. `script` registers a classic handle and works everywhere. `module` registers an ES module, which needs WordPress 6.5 or newer: for an entry, that is Interactivity API code outside a block; for a shared package, its importers must be modules themselves. An entry defaults to `script`; a shared package asks when omitted.  
  Accepts `script`, `module`.

- **`[--yes]`**  
  Overwrite an existing file without asking, and take `script` for an omitted `--kind` rather than asking.

> [!NOTE]
> **This generator asks for anything you leave out.** Give every option above and it never stops.
>
> `--yes` answers every prompt with the documented default, without reading input — which is what an unattended run wants. Without it, and with nothing on standard input, the command waits.

## Examples

```bash
# A script for an admin screen.
$ wp zt make script settings
Success: Created src/entries/settings (2 files)

# An ES module, for Interactivity API code outside a block.
$ wp zt make script cart --kind=module
Success: Created src/entries/cart (3 files)

# A package other scripts depend on by handle.
$ wp zt make script formatting --shared --kind=script
Success: Created src/shared/formatting (2 files)

# A shared ES module, imported by name at run time.
$ wp zt make script runtime --shared --kind=module
Success: Created src/shared/runtime (2 files)
```
