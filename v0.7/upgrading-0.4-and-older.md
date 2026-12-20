---
url: https://zestry-dev.github.io/wp-toolkit/v0.7/upgrading-0.4-and-older.md
---
# Upgrading from 0.4 and older

This page holds the changes of releases before 0.5.0, which need a hand-made change only if your plugin was copied from one of them. Newer releases are on [Upgrading](upgrading.md).

The page lists releases newest first. Find the first release after yours, then work up the page to 0.5.0, then continue on [Upgrading](upgrading.md). Skip none.

## 0.4.0

| Change | Affects you if | Do |
| --- | --- | --- |
| [Debug mode is on by default on a local site](#debug-mode-is-on-by-default-on-a-local-site) | always | Without its `{SLUG}_DEBUG` constant, your plugin's debug mode is now on for a local site (wp-env, Local, `localhost`, `*.test`); `wp zt debug off` turns it off. |

### Debug mode is on by default on a local site

Without its `{SLUG}_DEBUG` constant, your plugin's debug mode is now on for a local site (wp-env, Local, `localhost`, `*.test`); `wp zt debug off` turns it off.

A constant you define in `wp-config.php` still decides, either way. Without one, `$plugin->is_plugin_debug()` follows the site: on where WordPress's environment type is `local` or `development`, or the address is `localhost`, `127.0.0.1`, `::1` or a name under `.localhost` or `.test`. A real domain never counts, so `.local` and `.dev` sites stay off.

* **What changes on your development site:** anything gated on `is_plugin_debug()` now runs there, yours and the toolkit's: the [`icons-library`](modules/icons-library/) module checks every SVG against WordPress's sanitizer, and every module that loads files from a folder refuses a folder whose name ends like one of those files (`reports.php/`), naming it.
* **To keep it off locally,** run [`wp zt debug off`](commands/debug.md), which now writes the constant as `false` on such a site rather than removing it.
* **To see what decided it,** run [`wp zt doctor`](commands/doctor.md): its summary names the constant, the environment type or the address.

## 0.3.0

| Change | Affects you if | Do |
| --- | --- | --- |
| [Cookies set before the update read as absent](#cookies-set-before-the-update-read-as-absent) | you have the `cookie` module | Every cookie is now encrypted, so one your plugin set with 0.2 reads as absent until the next `set()` replaces it. |
| [Renamed and removed commands](#renamed-and-removed-commands) | always | `wp zt overwrite` is now `add --force`, `make update` is `make update-handler`, `make entry` and `make shared` are `make script`, and `wp zt tests` is part of `init`. |
| [Files an earlier release generated need a fix](#files-an-earlier-release-generated-need-a-fix) | always | A `tests/phpunit.xml.dist` written by `wp zt tests`, and blocks written by `make block --js`, need fixing by hand. |

### Cookies set before the update read as absent

Every cookie is now encrypted, so one your plugin set with 0.2 reads as absent until the next `set()` replaces it.

In [`Cookie`](modules/cookie/), `set()`, `get()` and `has()` now work the way `set_encrypted()` and `get_encrypted()` always did. What to check:

* **Long-lived cookies reset once.** A `seen_tour` flag, a dismissed notice or a saved preference comes back for every visitor after the update. If that matters, rewrite them while people still have the old value, or accept the one reset.
* **JavaScript can't read them.** It couldn't before either, since every cookie was already `HttpOnly`. If a script needs a value, put it in the page with `wp_add_inline_script()`.
* **`set()` refuses a value over `Cookie::MAX_COOKIE_BYTES`.** Encryption makes a value about a third longer, so a string close to the old limit may no longer fit.

### Renamed and removed commands

`wp zt overwrite` is now `add --force`, `make update` is `make update-handler`, `make entry` and `make shared` are `make script`, and `wp zt tests` is part of `init`.

| 0.2 | 0.3 |
| --- | --- |
| `wp zt overwrite <module>` | [`wp zt add <module> --force`](commands/add.md) |
| `wp zt make update <name>` | [`wp zt make update-handler <name>`](commands/make-update-handler.md) |
| `wp zt make entry <name>` | [`wp zt make script <name>`](commands/make-script.md) |
| `wp zt make shared <name>` | [`wp zt make script <name> --shared`](commands/make-script.md) |
| `wp zt tests` | Part of [`wp zt init`](commands/init.md) |

Update any script, CI step or notes that call the old names. Generated files land where they did before, and `enqueue_entry()` and `enqueue_shared()` are unchanged.

### Files an earlier release generated need a fix

A `tests/phpunit.xml.dist` written by `wp zt tests`, and blocks written by `make block --js`, need fixing by hand.

* **`tests/phpunit.xml.dist`, if `wp zt tests` wrote it.** PHPUnit refuses to load it, because an XML comment can't contain `--`. In the comment near the top, change `tests/php/bootstrap.php -- the` to `tests/php/bootstrap.php: the`.
* **Blocks written by `wp zt make block --js`.** Their `.js` files contain TypeScript (`import type`, `interface`, type annotations), so the build fails on them. Remove the types by hand, or delete the block and generate it again.
