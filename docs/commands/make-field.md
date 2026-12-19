<!--
    Generated from src/DevTools/Make/MakeField.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make field

Generate a meta field: post, term, user or comment meta.

Writes a file into the plugin's `resources/fields/` directory, where the Fields module discovers it. The name becomes the meta key. For a post type you do not own, prefix the name with your plugin's prefix, such as `acme_`.

The command files the file under `{object-type}/{subtype}/`, so `resources/fields/` reads as an index of what is stored where. Folders are organization only, and the module never reads the path. It reads the filename and the field's `subtypes()` method, which names what it attaches to.

Move a file whenever the grouping stops helping.

## Options

- **`<name>`**  
  The meta key, e.g. `acme-rating`, written exactly as given. A meta key is the `meta_key` column and appears in your REST responses, so nothing respells it.

  To protect the field whatever its name, uncomment `is_protected()` in the generated file and return true.

- **`[--object-type=<object-type>]`**  
  Which meta table the key lives in: post, term, user or comment. Prompted for when not given. Post meta is the common case and the default.

- **`[--subtypes=<subtypes>]`**  
  What the field attaches to within that table, comma-separated. Prompted for when not given.

  - Post meta takes post type names. An empty answer means `post`.
  - Term meta takes taxonomy names. An empty answer attaches the field to every taxonomy.
  - User and comment meta have no subtypes, because WordPress answers `user` and `comment` for all of them. The command refuses `--subtypes` there instead of registering meta that nothing can match.

  Naming subtypes makes the field own its key. `Fields::set()` refuses the key on any other subtype.

- **`[--extends=<class>]`**  
  Base the file on a class from `wp zt make abstract`, such as `EntityField`. A bare name is looked for in your `Abstracts` namespace. The file stubs only the methods that class leaves abstract.

- **`[--yes]`**  
  Skip every prompt. Use the default object type and subtypes, overwrite an existing file, and add the `fields` module if it is missing.

- **`[--layer=<name>]`**  
  Write the field into a layer's folder instead, such as `extras/resources/fields/`. `wp zt make layer` sets the layer up.

> [!NOTE]
> **This generator asks for anything you leave out.** Give every option above and it never stops.
>
> `--yes` answers every prompt with the documented default, without reading input — which is what an unattended run wants. Without it, and with nothing on standard input, the command waits.

## Examples

```bash
# Generate a rating on the book post type, prompting for both.
$ wp zt make field acme-rating
Which meta table (post, term, user, comment): (default: post)
Post type(s) this field attaches to, comma-separated: (default: post) book
Success: Created resources/fields/post/book/acme-rating.php

# The same, given explicitly.
$ wp zt make field acme-rating --object-type=post --subtypes=book
Success: Created resources/fields/post/book/acme-rating.php

# Two post types, so no single folder is right: filed under the table.
$ wp zt make field acme-rating --subtypes=book,film
Success: Created resources/fields/post/acme-rating.php

# User meta, which has no subtypes.
$ wp zt make field acme-tier --object-type=user
Success: Created resources/fields/user/acme-tier.php
```
