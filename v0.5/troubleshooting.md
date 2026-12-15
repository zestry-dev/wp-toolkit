---
url: https://zestry-dev.github.io/wp-toolkit/v0.5/troubleshooting.md
---
# Troubleshooting

Most of what goes wrong here goes wrong *loudly* — a `DiscoveryException` naming the exact file, a `ModuleNotFoundException` naming the exact class. Those are covered in [Errors](errors.md).

This page is for the rest: the failures with no message attached. Find your symptom.

| You see | Jump to |
|---|---|
| `'zt' is not a registered wp command` | [below](#zt-is-not-a-registered-wp-command) |
| A module is there, and nothing it does happens | [below](#a-module-does-nothing-and-nothing-errors) |
| A scheduled event never runs | [below](#a-scheduled-event-never-runs) |
| `Class "Acme\Plugin\..." not found` | [below](#class-not-found) |
| `... is not declared, so nothing built it` | [below](#is-not-declared-so-nothing-built-it) |
| A post type's permalinks 404 | [below](#a-post-type-404s) |
| `DiscoveryException` from a file you wrote | [below](#discoveryexception-from-a-file-you-wrote) |
| A script or style you registered never loads | [below](#a-script-or-style-never-loads) |
| `wp zt update` is about to replace files you edited | [below](#wp-zt-update-and-your-edits) |
| `wp zt init` says the plugin is already initialized | [below](#wp-zt-init-refuses-to-run) |

Run this first, whatever the symptom — it is read-only and takes a second:

```bash
wp zt doctor
```

***

## `'zt' is not a registered wp command`

Three conditions have to hold at once, and failing any one of them produces this same line.

1. **The plugin is active.** WordPress loads a plugin's `vendor/autoload.php` only for an active plugin, and that autoload is what registers `wp zt`.
2. **The plugin requires this package.** `composer require zestry-dev/wp-toolkit --dev`, in that plugin, so that `vendor/zestry-dev/wp-toolkit/devtool.php` exists on disk.
3. **Your working directory is inside that plugin, or it is the only active one with the toolkit.** `wp zt` resolves which plugin to operate on from the current directory: the nearest ancestor sitting directly under `WP_PLUGIN_DIR`. Run from anywhere outside every plugin (WordPress Studio's `studio wp` always runs from the site's root), it uses the one active plugin that requires the toolkit. With two or more, it cannot tell which you mean, so run it from inside the one you want.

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

The hook only loads for `wp zt …`, so the flag has to ride on a `zt` command. Each condition explains itself through a `zt:`-prefixed debug line — the wrong directory, the missing `vendor/zestry-dev/wp-toolkit/devtool.php`, the unreadable package name.

> \[!NOTE]
> One case cannot report itself. If the plugin is **inactive**, or the package is installed through a Composer path repository whose symlink does not resolve — inside a container whose mounts do not include the target, say — none of this toolkit's code runs at all, so there is nothing to log with and `--debug` stays silent. Both are fixed by making the plugin's `vendor/` genuinely reachable from where WordPress is running.

***

## A module does nothing, and nothing errors

**It is not listed in `bootstrap.php`.**

A module has to be *built* for anything to happen, and being listed is what builds it. Leave it out and the class is never constructed, `on_boot()` never runs, no hook is bound, no directory is walked — and nothing anywhere says so. The feature is simply absent, which reads as the module being broken.

```php
// bootstrap.php
use Acme\Plugin\Core\Modules\Cron\Cron;
use Acme\Plugin\Modules\Shortcode;

return array(
    'acme_plugin_loaded' => array(
        Shortcode::class,
    ),

    'init' => array(
        Cron::class,
    ),
);
```

Both act on their own, so both go under a heading — and the heading is what decides when. `wp zt add <name>` writes the entry for you, and so does `wp zt make module`. A module added by hand, or one whose declaration was lost in a merge, is the case to check.

`wp zt doctor` finds it:

```bash
$ wp zt doctor
zestry.json    Acme\Plugin -> lib/
debug mode     on (ACME_PLUGIN_DEBUG is not set, and the environment type is "local")
bootstrap.php  6 classes declared

! The "cron" module is copied in but never declared.
  A module is built because bootstrap.php lists it, so one that is not
  listed is never built: it discovers no files and binds no hooks.
  lib/Core/Modules/Cron/Cron.php

Error: 1 problem found.
```

When another declared module reaches the missing one with `with()`, the problem names it instead (`The "cookie" module is used by "admin-pages", and never declared`), because that one throws the first time the code runs.

Two limits on that check, so you know when to look yourself:

* It knows the modules **it** copied in, under `lib/Core/Modules/`. A module *you* wrote under `lib/Modules/` is not in its registry, so an undeclared one is not flagged.
* It reads `bootstrap.php` as written. A plugin that declares its modules from the entry file with `declare_multiple()` instead has nothing there for `doctor` to read.

Three other causes worth ruling out once the declaration is there:

* **`run()` never happens.** `bootstrap()` only queues; `run()` builds. `doctor` reports this one too — `bootstrap.php declares 6 classes, and nothing in this plugin built any of them` means the entry file never reached `->bootstrap()->run()`.
* **`run()` happens too late for the hook.** `run()` resolves and boots synchronously, so a module deferred to `plugins_loaded` has already missed anything that fired before it. ActivationHandler is the sharp case — see [`ActivationHandler`](modules/activation-handler.md).
* **The module is declared but not `Bootable`.** A module only acts on its own if its class says `implements Bootable`; without it the plugin builds the class and it sits there. Check that line, and that `on_boot()` is `public`.

***

## A scheduled event never runs

`wp cron event list` says whether it is scheduled at all, under the hook name your filename produces — `resources/schedules/sync.php` is `{plugin-slug}-sync`.

**It is listed, and its time is in the past.** WP-Cron has no background process: an event fires only when some page load notices it is due. On a low-traffic site that can be very late, or never. Disable the pseudo-cron and drive it from a real crontab:

```php
// wp-config.php
define( 'DISABLE_WP_CRON', true );
```

```bash
*/5 * * * * cd /path/to/wp && wp cron event run --due-now
```

**It is not listed.** The module was never built — see [above](#a-module-does-nothing-and-nothing-errors). `cron` acts the moment it is built, so it goes under a heading in `bootstrap.php`, and `init` is the one `wp zt add` writes.

**Something is listed under a name you do not recognise.** The hook is the filename, so renaming `resources/schedules/sync.php` schedules a new event and abandons the old one — WordPress keeps firing it, on time, forever, with nothing listening. `get_orphaned_events()` reports those and `unschedule_orphaned()` clears them; see [`cron`](modules/cron/).

**It runs, and throws.** A `Schedule::run()` exception is caught and logged rather than propagating, so a failed occurrence leaves no trace on screen. Check `debug.log`, or add the [`log`](modules/log/) module, which `Cron` announces failures to.

***

## Class not found

`Class "Acme\Plugin\Modules\Ajax\Ajax" not found` and its variants mean the namespace does not match where the file is. Copied source carries a `Core` segment; your own code does not.

| What it is | On disk | Class |
|---|---|---|
| The kernel (`wp zt init`) | `lib/Core/Kernel/Plugin.php` | `Acme\Plugin\Core\Kernel\Plugin` |
| A module you added (`wp zt add ajax`) | `lib/Core/Modules/Ajax/Ajax.php` | `Acme\Plugin\Core\Modules\Ajax\Ajax` |
| One with no directory of its own (`wp zt add path`) | `lib/Core/Modules/Path.php` | `Acme\Plugin\Core\Modules\Path` |
| A module you wrote (`wp zt make module`) | `lib/Modules/Shortcode.php` | `Acme\Plugin\Modules\Shortcode` |

The base classes and exceptions follow the same rule, since they are copied in:

```php
use Acme\Plugin\Core\Kernel\Abstracts\Module;
use Acme\Plugin\Core\Kernel\Contracts\Bootable;
use Acme\Plugin\Core\Kernel\Exceptions\ModuleException;
use Acme\Plugin\Core\Modules\CLI\Command;
```

`Acme\Plugin` here is whatever you answered `init`'s namespace prompt with; `lib` is fixed. Both are recorded in `zestry.json`; `wp zt doctor` prints them on its first line.

If the namespace is right and the class still is not found:

```bash
composer dump-autoload
```

`init` adds one PSR-4 entry — `"Acme\\Plugin\\": "lib/"` — and runs `dump-autoload` for you. Every file under `lib/` is covered by that single entry, so `add` and `make` need no further dumping. You do need to re-dump when the entry itself is missing (`init` warned that it left your `composer.json` alone, or you have no `composer.json`), or when you build with `--optimize-autoloader` or `--classmap-authoritative`, which pin the class map to the files that existed at dump time.

***

## `is not declared, so nothing built it`

`bootstrap.php` is the whole inventory: nothing is built that it does not list, and `with()` refuses an undeclared class rather than constructing one on the spot.

```php
// bootstrap.php
use Acme\Plugin\Core\Modules\Options;

return array(
    Options::class,
);
```

The other shape is a module you *did* declare, listed under a heading:

```
Acme\Plugin\Core\Modules\Blocks\Blocks boots on `init`, which has not fired yet.
```

That one is a timing problem, not a missing declaration: move the call to that hook or later. See [Errors](errors.md#a-module-asked-for-before-its-hook).

***

## A post type 404s

The post type registers (it appears in the admin), but its single or archive URLs return a 404. That is WordPress's rewrite rules, not the module: rules are cached in the database, and adding a post type or changing its `rewrite()` does not rebuild them.

Flush once, on activation — never on every request, which is expensive enough to matter on a busy site:

```php
namespace Acme\Plugin\Modules;

use Acme\Plugin\Core\Kernel\Abstracts\ActivationHandler;

class Activation extends ActivationHandler {

    public function activate( bool $network_wide ): void {
        flush_rewrite_rules();
    }

    public function deactivate( bool $network_wide ): void {
        flush_rewrite_rules();
    }
}
```

Declare it in `bootstrap.php` like any other module, and make sure your entry file calls `run()` **as it loads** — WordPress fires `activate_{plugin}` immediately after the plugin file loads, so a `run()` deferred to `plugins_loaded` has already missed it. See [`ActivationHandler`](modules/activation-handler.md) for the full timing rule; it emits a `_doing_it_wrong()` when it detects a late boot.

For a post type you have already added to a live site, visiting **Settings → Permalinks** once flushes the rules by hand.

***

## `DiscoveryException` from a file you wrote

Two causes, and the message says which.

**The file returned the wrong thing.**

```
The file "/…/acme-plugin/resources/actions/save.php" must return an instance of
Acme\Plugin\Core\Modules\Ajax\AjaxAction. Got: integer
```

`Got: integer` is the missing `return` — a `require` of a file that returns nothing yields `1`. Every discovered file is `require`d and must *return* an instance:

```php
// resources/actions/save.php
use Acme\Plugin\Core\Modules\Ajax\AjaxAction;

return new class extends AjaxAction {
    // …
};
```

`Got: SomeClass` means the class does not extend the base class that module expects. [Modules](modules/) lists the directory and base class for each.

> \[!NOTE]
> **A missing directory is not an error.** Every module reads one fixed
> directory, so adding `cron` before you have written your first schedule is
> fine: the module discovers nothing and says nothing. [Modules](modules/) lists
> the directory each one reads.

This failure is already loud, which is why it is on this page and not in `doctor`'s output.

***

## A script or style never loads

`register_script()` returns the **namespaced** handle — `acme-plugin-main`, not `main` — and `$deps` is passed to WordPress untouched. Give a dependency the local name and you have named a handle nothing registered; WordPress then drops the dependent script silently, with no notice and no console error.

```php
$main = $assets->register_script( 'main', 'js/main.js', array( 'jquery' ) );

// Right: the returned handle.
$assets->register_script( 'panel', 'js/panel.js', array( $main, 'wp-element' ) );

// Wrong: 'main' is not a registered handle. The panel script never loads.
$assets->register_script( 'panel', 'js/panel.js', array( 'main' ) );
```

The rule reads the same in both directions. In `$deps`, use:

* the **return value** of a previous `register_script()`/`register_style()` call for one of your own assets;
* the **plain handle** for anything registered outside the module — `jquery`, `wp-element`, `wp-components`. Those pass through as-is, which is exactly what you want; namespacing `jquery` would yield `acme-plugin-jquery`, which nothing registered.

`$deps` is the one place that takes a handle you did not get back from somewhere, because it is the one place the value might not be yours. Everything else here already speaks in real handles: `register_script()`/`register_style()` return one, `enqueue_entry()`/`enqueue_shared()` return one, and WordPress's own `wp_add_inline_script()`/`wp_localize_script()` take it from there.

***

## `wp zt update` and your edits

Nothing is replaced without being reported first, and your edits are kept by default — as long as `zestry.lock.json` is there (see below). Every recorded file lands in one of five states, and a file the toolkit no longer ships is a sixth:

| State | What it means | What `update` does |
|---|---|---|
| `unchanged` | Matches what was copied; upstream has not moved. | Nothing. |
| `upstream` | Upstream changed it; you did not. | Replaced. This is the update. |
| `missing` | Recorded as copied, no longer on disk. | Written back. |
| `edited` | You changed it; upstream did not. | **Kept**, and counted in the summary. |
| `conflict` | Both. | **Kept**, and named in the summary. |
| no longer shipped | A later release dropped or renamed the file, inside a module you still have, and you did not edit it. | **Deleted**, and removed from `zestry.lock.json`. An edited one is kept and named on every run. |

```bash
wp zt update --dry-run
```

`--dry-run` reports and stops, writing nothing and exiting zero whatever it finds. Run it before every update. Only `conflict` files are named individually, since those are the ones where a fix from upstream is waiting behind something of yours; `upstream`, `missing` and `edited` are only counted. `--force` also names the edited ones, being the run that would discard them.

`--force` replaces the `edited` and `conflict` files too, discarding those changes. Reach for it only after you have looked at the named files and decided you do not want them.

Nothing outside `lib/Core/` is ever touched — your own `lib/Modules/` and anything else you wrote are invisible to this command. If you want a copied module to stop being upstream's altogether, move it out of `lib/Core/` and rename its namespace to match; `update` then has nothing to say about it.

**If every file reports as `upstream`,** you have no `zestry.lock.json` — most often because it was not committed. The command warns, and with nothing to tell your edit from upstream's change, it treats every difference as upstream's: **an update without the lock replaces your edits.** Run `--dry-run`, keep what you changed somewhere first, and commit `zestry.lock.json` the way you commit `composer.lock`.

***

## `wp zt init` refuses to run

```
Error: zestry.json already exists at /…/acme-plugin -- already initialized.
```

`init` is one-time: running it again would re-copy the kernel over whatever you have since edited. What you want instead is one of:

* **A later release of the toolkit** — [`wp zt update`](commands/update.md).
* **More modules** — [`wp zt add <name>`](commands/add.md).
* **A copied module back to its original state** — [`wp zt add <name> --force`](commands/add.md), which asks before replacing anything. To take a newer release while keeping your edits, [`wp zt update`](commands/update.md).
* **A genuinely fresh start** — delete `zestry.json`, `zestry.lock.json` and your root directory, then run `init` again.

***

## Still stuck

* [Errors](errors.md) — every exception this toolkit throws, and what each one means.
* [`wp zt doctor`](commands/doctor.md) — the full list of what it checks, and its machine-readable formats.
* [Getting started](getting-started.md) — the whole setup path, in order.
