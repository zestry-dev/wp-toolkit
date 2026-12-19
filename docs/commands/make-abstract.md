<!--
    Generated from src/DevTools/Make/MakeAbstract.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make abstract

[What to extend](#what-to-extend) &nbsp;·&nbsp; [Options](#options) &nbsp;·&nbsp; [Examples](#examples)

Generate an intermediate abstract of your own.

Requires `wp zt init` to have already run in this plugin. The file lands in `lib/Abstracts/`, the first place `--extends=` looks. Afterwards `make field acme-rating --extends=EntityField` finds the abstract by its bare name.

## What to extend

`--for=<type>` extends the base class of that `make` type. An abstract for fields is `--for=field`.

`--extends=<class>` extends one of your own classes, which layers a second abstract onto the first.

With neither flag, the abstract extends nothing and is a plain abstract class. It can hold something shared that is not a discovered file.

## Options

- **`<name>`**  
  The class name, e.g. 'EntityField'. It becomes the filename (`{name}.php`) and the class name, so give it exactly as it should appear after `abstract class`. Qualify it to group: `Fields/EntityField` writes `Abstracts/Fields/EntityField.php`.

- **`[--for=<type>]`**  
  Extend the base class files of this `make` type return, e.g. `field`, `post-type`, `ability`.

- **`[--extends=<class>]`**  
  Extend one of your own abstracts instead. A bare name is looked for in your `Abstracts` namespace.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

- **`[--layer=<name>]`**  
  Write the class into a layer's `lib/Abstracts/`, under the layer's namespace, such as `Acme\Plugin\Extras\Abstracts`. `wp zt make layer` sets the layer up.

## Examples

```bash
# An abstract every post type file will extend.
$ wp zt make abstract EntityPostType --for=post-type
Success: Created lib/Abstracts/EntityPostType.php

# Layered onto that one.
$ wp zt make abstract CuratedPostType --extends=EntityPostType
Success: Created lib/Abstracts/CuratedPostType.php

# Shared by something that is not a discovered file.
$ wp zt make abstract Importer
Success: Created lib/Abstracts/Importer.php
```
