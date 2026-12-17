---
url: https://zestry-dev.github.io/wp-toolkit/v0.6/troubleshooting.md
---
# Troubleshooting

This page starts from what you see. Each symptom has a short fix, or a link to the page that owns the detail: [Errors](errors.md) for exception messages, and the [command pages](commands/) for what each `wp zt` command does. Find your symptom.

| You see | Jump to |
|---|---|
| `'zt' is not a registered wp command` | [below](#zt-is-not-a-registered-wp-command) |
| A module is there, and nothing it does happens | [below](#a-module-does-nothing-and-nothing-errors) |
| A scheduled event never runs | [below](#a-scheduled-event-never-runs) |
| `Class "Acme\Plugin\..." not found` | [below](#class-not-found) |
| `... is not declared, so nothing built it` | [Errors](errors.md#a-module-nothing-declared) |
| A post type's permalinks 404 | [below](#a-post-type-404s) |
| `DiscoveryException` from a file you wrote | [Errors](errors.md#discoveryexception) |
| A script or style you registered never loads | [below](#a-script-or-style-never-loads) |
| `wp zt update` is about to replace files you edited | [below](#wp-zt-update-and-your-edits) |
| `wp zt init` says the plugin is already initialized | [below](#wp-zt-init-refuses-to-run) |

Run this first, whatever the symptom. It is read-only and takes a second:

```bash
wp zt doctor
```

***

## `'zt' is not a registered wp command`

Three conditions have to hold at once, and failing any one of them produces this same line.

1. **The plugin is active.** WordPress loads a plugin's `vendor/autoload.php` only for an active plugin, and that autoload is what registers `wp zt`.
2. **The plugin requires this package.** `composer require zestry-dev/wp-toolkit --dev`, in that plugin, so that `vendor/zestry-dev/wp-toolkit/devtool.php` exists on disk. The `--dev` flag is right: the commands are for development, and a release zip does not need the package ([Shipping](shipping.md)).
3. **You run `wp zt` from inside that plugin's folder.** If you run it elsewhere, such as from the site's root, and exactly one active plugin uses the toolkit, it picks that one. With two or more, run it from inside the one you want.

```bash
cd wp-content/plugins/acme-plugin
wp plugin activate acme-plugin
composer require zestry-dev/wp-toolkit --dev
wp zt init
```

To find out which one failed, ask:

```bash
wp --debug zt
```

`--debug` prints the toolkit's messages only for `wp zt ...` commands. Each failed condition shows up as a `zt:`-prefixed line: the wrong directory, the missing `vendor/zestry-dev/wp-toolkit/devtool.php`, the unreadable package name.

If the plugin is inactive, or `vendor/` is a broken symlink, `--debug` prints nothing, because none of the toolkit's code runs. Activate the plugin, and make `vendor/` reachable from where WordPress runs.

***

## A module does nothing, and nothing errors

**It is not listed in `bootstrap.php`.**

A module is built only when `bootstrap.php` lists it. Leave it out and the class is never constructed, no hook is bound, no directory is walked, and nothing says so. The feature is simply absent, which reads as the module being broken.

```php
// bootstrap.php
use Acme\Plugin\Core\Modules\Cron\Cron;
use Acme\Plugin\Modules\Shortcode;

return array(
    'acme-plugin_loaded' => array(
        Shortcode::class,
    ),

    'init' => array(
        Cron::class,
    ),
);
```

Each key is a [hook key](glossary.md#hook-key): the WordPress action on which the modules under it are booted. Modules that act on their own go under one. `wp zt add <name>` and `wp zt make module` write the entry for you. A module added by hand, or one whose declaration was lost in a merge, is the case to check.

[`wp zt doctor`](commands/doctor.md) finds an undeclared module. It reads only the modules it copied in, so one you wrote under `lib/Modules/` is not flagged. It also reads `bootstrap.php` as written, so a plugin that declares modules from its entry file has nothing there for it to read.

If the declaration is there, rule out three other causes:

* **`run()` never happens.** `bootstrap()` only queues the modules and `run()` builds them. `doctor` reports a plugin whose entry file never reached `->bootstrap()->run()`.
* **`run()` happens too late.** Call `run()` while the plugin file loads. A module under a hook that has already fired never boots. [`ActivationHandler`](modules/activation-handler.md) is the sharp case.
* **The module is not `Bootable`.** The plugin calls `on_boot()` only if the class says `implements Bootable`. Check that line, and that `on_boot()` is `public`.

***

## A scheduled event never runs

`wp cron event list` says whether it is scheduled at all, under the hook name your filename produces — `resources/schedules/sync.php` is `{plugin-slug}_sync`.

**It is listed, and its time is in the past.** WP-Cron fires an event only when a page load notices it is due, so on a low-traffic site it can be very late, or never. Drive it from a real crontab instead, as the WordPress handbook describes for `DISABLE_WP_CRON`.

**It is not listed.** The module was never built — see [above](#a-module-does-nothing-and-nothing-errors). `cron` implements `Bootable`, so it goes under a hook key in `bootstrap.php`, and `init` is the one `wp zt add` writes.

**Something is listed under a name you do not recognize.** The hook is the filename, so renaming `resources/schedules/sync.php` schedules a new event and abandons the old one, which WordPress keeps firing with nothing listening. `Cron::get_orphaned_events()` reports those and `Cron::unschedule_orphaned()` clears them; see [`cron`](modules/cron/).

**It runs, and throws.** A `Schedule::run()` exception is caught and logged rather than propagating, so a failed occurrence leaves no trace on screen. Check `debug.log`, or add the [`log`](modules/log/) module, which Cron writes failures to.

***

## Class not found

`Class "Acme\Plugin\Modules\Ajax\Ajax" not found` and its variants mean the namespace does not match where the file is. Copied source carries a `Core` segment; your own code does not.

| What it is | On disk | Class |
|---|---|---|
| The kernel (`wp zt init`) | `lib/Core/Kernel/Plugin.php` | `Acme\Plugin\Core\Kernel\Plugin` |
| A module you added (`wp zt add ajax`) | `lib/Core/Modules/Ajax/Ajax.php` | `Acme\Plugin\Core\Modules\Ajax\Ajax` |
| One with no directory of its own (`wp zt add path`) | `lib/Core/Modules/Path.php` | `Acme\Plugin\Core\Modules\Path` |
| A module you wrote (`wp zt make module`) | `lib/Modules/Shortcode.php` | `Acme\Plugin\Modules\Shortcode` |

The base classes and exceptions follow the same rule, since they are copied in too.

`Acme\Plugin` here is whatever you answered `init`'s namespace prompt with. The folder is always `lib/`. Both are recorded in `zestry.json`, and `wp zt doctor` prints them on its first line.

If the namespace is right and the class still is not found:

```bash
composer dump-autoload
```

`init` adds one PSR-4 entry, `"Acme\\Plugin\\": "lib/"`, and runs `dump-autoload` for you. It covers every file under `lib/`, so `add` and `make` need no further dumping. Run it again when:

* the entry is missing (`init` warned that it left your `composer.json` alone, or you have no `composer.json`);
* you build with `--optimize-autoloader` or `--classmap-authoritative`, which pin the class map to the files that existed at dump time.

***

## A post type 404s

The post type registers (it appears in the admin), but its single or archive URLs return a 404. That is WordPress's rewrite rules, not the module: rules are cached in the database, and adding a post type or changing its `rewrite()` does not rebuild them.

Flush once, on activation, never on every request. Run [`wp zt make activation Activation`](commands/make-activation.md) and call `flush_rewrite_rules()` in both its `activate()` and `deactivate()`. The entry file must call `run()` as it loads; [`ActivationHandler`](modules/activation-handler.md) has the timing rule.

For a post type you have already added to a live site, visiting **Settings → Permalinks** once flushes the rules by hand.

***

## A script or style never loads

`register_script()` returns the **namespaced** handle — `acme-plugin_main`, not `main` — and `$deps` is passed to WordPress untouched. Give a dependency the local name and you have named a handle nothing registered; WordPress then drops the dependent script silently, with no notice and no console error.

```php
$assets = $this->with( Assets::class );

$main = $assets->register_script( 'main', 'js/main.js', array( 'jquery' ) );

// Right: the returned handle.
$assets->register_script( 'panel', 'js/panel.js', array( $main, 'wp-element' ) );

// Wrong: 'main' is not a registered handle. The panel script never loads.
$assets->register_script( 'panel', 'js/panel.js', array( 'main' ) );
```

The rule reads the same in both directions. In `$deps`, use:

* the **return value** of a previous `register_script()`/`register_style()` call for one of your own assets;
* the **plain handle** for anything registered outside the module — `jquery`, `wp-element`, `wp-components`. Those pass through as-is, which is exactly what you want; namespacing `jquery` would yield `acme-plugin_jquery`, which nothing registered.

***

## `wp zt update` and your edits

Nothing is replaced without being reported first, and your edits are kept by default, as long as `zestry.lock.json` is there. Run the dry run before every update:

```bash
wp zt update --dry-run
```

[`wp zt update`](commands/update.md) lists the states a file can be in and what the command does with each.

**If every file reports as `upstream`,** you have no `zestry.lock.json`, most often because it was not committed. With nothing to tell your edit from upstream's change, the command treats every difference as upstream's: **an update without the lock replaces your edits.** Run `--dry-run`, keep what you changed somewhere first, and commit `zestry.lock.json` the way you commit `composer.lock`.

***

## `wp zt init` refuses to run

```
Error: zestry.json already exists at /…/acme-plugin -- already initialized.
```

`init` is one-time: running it again would re-copy the kernel over whatever you have since edited. What you want instead is one of:

* **A later release of the toolkit** — [`wp zt update`](commands/update.md).
* **More modules** — [`wp zt add <name>`](commands/add.md).
* **A copied module back to its original state** — [`wp zt add <name> --force`](commands/add.md), which asks before replacing anything. To take a newer release while keeping your edits, [`wp zt update`](commands/update.md).
* **A genuinely fresh start** — delete `zestry.json`, `zestry.lock.json` and `lib/Core/`, then run `init` again. Keep the rest of `lib/`, which holds your own classes.

***

## Still stuck

* [Errors](errors.md) — every exception this toolkit throws, and what each one means.
* [`wp zt doctor`](commands/doctor.md) — the full list of what it checks, and its machine-readable formats.
* [Getting started](getting-started.md) — the whole setup path, in order.
