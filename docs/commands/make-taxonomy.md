<!--
    Generated from src/DevTools/Make/MakeTaxonomy.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make taxonomy

Generate a new custom taxonomy.

The PostTypes module discovers it. On `init` it walks your `resources/taxonomies/` directory and requires every file in it. Writing the file is the whole registration.

The module hands the `Taxonomy` each file returns to `register_taxonomy()`, attached to the post types the file names.

Needs the `post-types` module. If the plugin has none, the command offers to add it.

## Options

- **`<name>`**  
  The local name, e.g. 'genre', which becomes the filename (`{name}.php`) under `resources/taxonomies/` and the registered taxonomy itself. The name is NOT namespaced to the plugin slug, because WordPress caps a taxonomy name at 32 characters. Pick a short, globally unique one.

- **`[--singular=<singular>]`**  
  The singular display name, e.g. 'Genre'.  
  Defaults to the title-cased name without prompting.

- **`[--plural=<plural>]`**  
  The plural display name, e.g. 'Genres'. Prompted for when not given, since pluralization cannot be guessed reliably from the singular name.

- **`[--object-type=<object_type>]`**  
  The post type this taxonomy attaches to, e.g. 'book' (or WordPress's own built-in 'post'). Prompted for when not given.

- **`[--yes]`**  
  Overwrite an existing file without asking and take each prompt's default, for an unattended run.

- **`[--extends=<class>]`**  
  Base the file on a class from `wp zt make abstract`, such as `EntityField`. A bare name is looked for in your `Abstracts` namespace. The file stubs only the methods that class leaves abstract.

- **`[--layer=<name>]`**  
  Write the taxonomy into a layer's folder instead, such as `extras/resources/taxonomies/`. `wp zt make layer` sets the layer up.

## Examples

```bash
# Generate a taxonomy, prompting for the plural name and object type.
$ wp zt make taxonomy genre
Plural name: (default: Genres)
Post type this taxonomy attaches to: (default: post)
Success: Created resources/taxonomies/genre.php

# Generate one with every value given explicitly.
$ wp zt make taxonomy genre --singular=Genre --plural=Genres --object-type=book
Success: Created resources/taxonomies/genre.php
```
