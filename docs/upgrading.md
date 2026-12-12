# Upgrading

A new release of the toolkit never reaches your plugin on its own. [Updating the toolkit](shipping.md#updating-the-toolkit-in-a-shipped-plugin) covers how you take one: `composer update`, then [`wp zt update`](commands/update.md) to re-copy `lib/Core/`. This page lists what that doesn't do for you: the changes you have to make yourself.

Sections are newest first. If you are skipping releases, work through every section between your version and the new one, oldest first.

## From 0.2 to 0.3

```bash
composer update zestry-dev/wp-toolkit
wp zt update --dry-run
wp zt update
```

`wp zt update` keeps every copied file you have edited. If it reports one as `edited` or `conflict`, the change below doesn't reach that file until you merge it by hand or pass `--force`.

### Cookies set before the update read as absent

[`Cookie`](modules/cookie/) now encrypts every cookie: `set()`, `get()` and `has()` work the way `set_encrypted()` and `get_encrypted()` always did. A cookie your plugin wrote with 0.2 doesn't decrypt, so it reads as absent, like an expired one, until the next `set()` replaces it.

What to check:

- **Long-lived cookies reset once.** A `seen_tour` flag, a dismissed notice or a saved preference comes back for every visitor after the update. If that matters, rewrite them while people still have the old value, or accept the one reset.
- **JavaScript can't read them.** It couldn't before either, since every cookie was already `HttpOnly`. If a script needs a value, put it in the page with `wp_add_inline_script()`.
- **`set()` refuses a value over `Cookie::MAX_COOKIE_BYTES`.** Encryption makes a value about a third longer, so a string close to the old limit may no longer fit.

### Renamed and removed commands

| 0.2 | 0.3 |
| --- | --- |
| `wp zt overwrite <module>` | [`wp zt add <module> --force`](commands/add.md) |
| `wp zt make update <name>` | [`wp zt make update-handler <name>`](commands/make-update-handler.md) |
| `wp zt make entry <name>` | [`wp zt make script <name>`](commands/make-script.md) |
| `wp zt make shared <name>` | [`wp zt make script <name> --shared`](commands/make-script.md) |
| `wp zt tests` | Part of [`wp zt init`](commands/init.md) |

Update any script, CI step or notes that call the old names. Generated files land where they did before, and `enqueue_entry()` and `enqueue_shared()` are unchanged.

### Files 0.2 generated that need a fix

- **`tests/phpunit.xml.dist`, if `wp zt tests` wrote it.** PHPUnit refuses to load it, because an XML comment can't contain `--`. In the comment near the top, change `tests/php/bootstrap.php -- the` to `tests/php/bootstrap.php: the`.
- **Blocks written by `wp zt make block --js`.** Their `.js` files contain TypeScript (`import type`, `interface`, type annotations), so the build fails on them. Remove the types by hand, or delete the block and generate it again.
