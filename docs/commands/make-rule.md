<!--
    Generated from resources/commands/make/rule.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make rule

Generate a validation rule of your own.

Requires `wp zt init` to have run in this plugin, and the `validation` module (`wp zt add validation`). The file lands in `{zestry.json root}/Rules/`.

Put `#[Slug]` on a property and the rule applies there. Nothing is declared in `bootstrap.php`.

The rule's `check()` throws "check() is not written yet", naming the class, until you write it. A placeholder that returned `null` would accept every value, so a forgotten rule would look like one that works.

## Options

- **`<name>`**  
  The class name, e.g. 'Slug'. It becomes the filename (`{name}.php`) and the attribute's name, so give it exactly as it should read after `#[`. Qualify it to group: `Posts/PublishedPost` writes `Rules/Posts/PublishedPost.php`.

- **`[--yes]`**  
  Overwrite an existing rule without asking, for an unattended run.

## Examples

```bash
$ wp zt make rule Slug
Success: Created lib/Rules/Slug.php

$ wp zt make rule Posts/PublishedPost
Success: Created lib/Rules/Posts/PublishedPost.php
```
