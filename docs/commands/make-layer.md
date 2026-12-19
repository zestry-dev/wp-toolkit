<!--
    Generated from src/DevTools/Make/MakeLayer.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make layer

Set up a layer folder, which adds to, replaces or removes plugin parts.

The folder mirrors the plugin's layout. The command writes what a layer needs before its first file:

- `bootstrap.php`, which declares the layer's modules and loads its autoloader.
- `composer.json`, which maps the layer's namespace to its own `lib/`. The plugin's `composer.json` is left alone.

When the plugin builds JavaScript, which `wp zt add assets` sets up, the layer gets a build of its own:

- `webpack.config.js` and `package.json` in the layer's folder. The plugin's shared packages stay external to it, so a page loads one copy.
- The `build:<name>` and `start:<name>` npm scripts.
- The `<name>/src/shared/*` npm workspace.
- `/<name>/src` in `.distignore`, when there is one.

A file that exists is left alone, so running the command twice changes nothing. The command prints the `add_layer()` line for your entry file, and does not edit that file.

## Options

- **`<name>`**  
  The layer's name and folder. Lowercase letters and digits, starting with a letter, with single dashes, such as `extras`.

- **`[--yes]`**  
  Answer yes to every prompt.

## Examples

```bash
$ wp zt make layer extras
Wrote extras/webpack.config.js
Declared the extras/src/shared/* npm workspace in package.json
Added npm scripts: build:extras, start:extras
Added /extras/src to .distignore.
Next:
  1. Run `composer install` in extras/.
  2. Add the layer in your entry file, before run():
     ->add_layer( 'extras', __DIR__ . '/extras' )
  3. Stop the plugin's scripts importing from the layer, in eslint.config.mjs:
     { files: [ 'src/**' ], rules: { 'no-restricted-imports': [ ... ] } }
Success: Created extras (3 files)
```
