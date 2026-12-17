---
url: https://zestry-dev.github.io/wp-toolkit/v0.6/commands/make-rule.md
---
# wp zt make rule

Generate a validation rule of your own.

Requires `wp zt init` to have run in this plugin, and the `validation` module (`wp zt add validation`). The file lands in `lib/Rules/`.

Put the rule's name on a property as an attribute, such as `#[Slug]`, and it applies there. A rule is not a module, so nothing is declared in `bootstrap.php`.

`check()` throws until you write it.

## Options

* **`<name>`**\
  The class name, e.g. 'Slug'. It becomes the filename (`{name}.php`) and the attribute's name, so give it exactly as it should read after `#[`. Qualify it to group: `Posts/PublishedPost` writes `Rules/Posts/PublishedPost.php`.

* **`[--yes]`**\
  Overwrite an existing rule without asking, for an unattended run.

## Examples

```bash
$ wp zt make rule Slug
Success: Created lib/Rules/Slug.php

$ wp zt make rule Posts/PublishedPost
Success: Created lib/Rules/Posts/PublishedPost.php
```
