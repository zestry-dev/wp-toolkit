<!--
    Generated from src/DevTools/Make/MakePostType.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make post-type

Generate a new custom post type.

The PostTypes module discovers it. On `init` it walks your `resources/post-types/` directory and requires every file in it. Writing the file is the whole registration.

The module hands the `PostType` each file returns to `register_post_type()`. It builds a full `labels` array from the singular and plural names below.

Needs the `post-types` module. If the plugin has none, the command offers to add it.

## Options

- **`<name>`**  
  The local name, e.g. 'book', which becomes the filename (`{name}.php`) under `resources/post-types/` and the registered post type itself. The name is NOT namespaced to the plugin slug, because WordPress caps a post type name at 20 characters. Pick a short, globally unique one.

- **`[--singular=<singular>]`**  
  The singular display name, e.g. 'Book'.  
  Defaults to the title-cased name without prompting.

- **`[--plural=<plural>]`**  
  The plural display name, e.g. 'Books'. Prompted for when not given, since pluralization cannot be guessed reliably from the singular name.

- **`[--yes]`**  
  Overwrite an existing file without asking and take each prompt's default, for an unattended run.

- **`[--extends=<class>]`**  
  Base the file on a class from `wp zt make abstract`, such as `EntityField`. A bare name is looked for in your `Abstracts` namespace. The file stubs only the methods that class leaves abstract.

- **`[--layer=<name>]`**  
  Write the post type into a layer's folder instead, such as `extras/resources/post-types/`. `wp zt make layer` sets the layer up.

## Examples

```bash
# Generate a post type, prompting only for the plural name.
$ wp zt make post-type book
Plural name: (default: Books)
Success: Created resources/post-types/book.php

# Generate one with both names given explicitly.
$ wp zt make post-type book --singular=Book --plural=Books
Success: Created resources/post-types/book.php
```
