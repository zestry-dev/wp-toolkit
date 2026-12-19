<!--
    Generated from src/DevTools/Make/MakeMetaBox.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make meta-box

Generate a meta box for the post or comment edit screen.

Writes a file into the plugin's `resources/meta-boxes/` directory, where the MetaBoxes module discovers it. The filename becomes the box's identifier, prefixed with your plugin slug.

The file's `title()` and `screens()` say what the box is called and where it shows. `render()` draws it and `save()` stores what it posts.

## Options

- **`<name>`**  
  The box's local name, in kebab-case, e.g. `book-details`.

- **`[--extends=<class>]`**  
  Base the file on a class from `wp zt make abstract`, such as `EntityField`. A bare name is looked for in your `Abstracts` namespace. The file stubs only the methods that class leaves abstract.

- **`[--yes]`**  
  Skip every prompt: overwrite an existing file, and add the `meta-boxes` module when the plugin has none.

- **`[--layer=<name>]`**  
  Write the meta box into a layer's folder instead, such as `extras/resources/meta-boxes/`. `wp zt make layer` sets the layer up.

## Examples

```bash
# Generate resources/meta-boxes/book-details.php.
$ wp zt make meta-box book-details
Success: Created resources/meta-boxes/book-details.php
```
