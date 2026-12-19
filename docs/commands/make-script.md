<!--
    Generated from src/DevTools/Make/MakeScript.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make script

[Entries](#entries) &nbsp;·&nbsp; [Shared packages](#shared-packages) &nbsp;·&nbsp; [Both kinds](#both-kinds) &nbsp;·&nbsp; [Options](#options) &nbsp;·&nbsp; [Examples](#examples)

Generate a script of this plugin's own, or a package its scripts share.

The command writes one of two things. An entry is a script you enqueue. A shared package is code that your other scripts import.

## Entries

Without `--shared`, the command writes an entry under `src/entries/<name>/`. The build compiles it to `build/entries/<name>`, and the `assets` module registers it on `init`. One call enqueues it, from an admin page, a shortcode or anywhere else:

```php
$this->with( Assets::class )->enqueue_entry( 'settings' );
```

The stylesheet beside `index.ts` is imported by it, which gets it built. It is registered under the same handle, so enqueuing the script brings it along.

## Shared packages

With `--shared`, the command writes an npm workspace under `src/shared/<name>/`. You import it by name from anywhere in the plugin: an entry, a block or another shared package:

```js
import { greet } from '@acme-plugin/formatting';
```

Nothing that imports it bundles a copy. The build compiles it once into `build/shared/`, and every importer lists it as a dependency, as it does `@wordpress/element`.

- The scope is your plugin slug.
- A package name is an npm name, so it takes no capitals or spaces. The command writes any other name as the one npm accepts and says what it wrote.
- Run `npm install` afterwards. npm links the new directory into `node_modules/`, and until then the import resolves to nothing.

## Both kinds

The `webpack.config.js` that `wp zt add assets` writes builds both kinds, so one build produces blocks, entries and shared packages together. A stock `@wordpress/scripts` setup cannot do that. The [JavaScript guide](../javascript.md) says why.

`--kind=module` registers an ES module:

- For an entry, it holds Interactivity API code outside a block.
- For a shared package, its importers must be modules themselves.

An entry defaults to `script`. A shared package asks when you omit the flag.

## Options

- **`<name>`**  
  The name, in kebab-case, e.g. `settings` or `formatting`.

- **`[--shared]`**  
  Write a package other scripts import, rather than an entry you enqueue.

- **`[--kind=<kind>]`**  
  How WordPress loads it. `script` registers a classic handle. `module` registers an ES module and needs WordPress 6.5 or newer.  
  Accepts `script`, `module`.

- **`[--yes]`**  
  Overwrite an existing file without asking, and take `script` for an omitted `--kind` rather than asking.

- **`[--layer=<name>]`**  
  Write the script into a layer's `src/` instead, which the layer's own build compiles. `wp zt make layer` sets the layer up.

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

# A package your other scripts import by name.
$ wp zt make script formatting --shared --kind=script
Success: Created src/shared/formatting (2 files)

# A shared ES module, imported by name at run time.
$ wp zt make script runtime --shared --kind=module
Success: Created src/shared/runtime (2 files)
```
