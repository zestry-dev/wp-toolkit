---
url: https://zestry-dev.github.io/wp-toolkit/v0.7/getting-started.md
---
# Getting started

Build a WordPress plugin whose features are files in a directory: drop a file in `resources/commands/` and it is a WP-CLI command, drop one in `resources/admin-pages/` and it is a menu page. No registration calls, no hook names to spell correctly.

You need PHP 8.1+, WordPress 6.9+, Composer and WP-CLI, and a plugin directory to work in. Terms like *module* and *hook key* are explained in the [glossary](glossary.md).

## 1. Require the toolkit

Run `composer init` first if the plugin has no `composer.json`.

```bash
composer require zestry-dev/wp-toolkit --dev
```

`wp zt init` **copies** the toolkit into your plugin instead of loading it from `vendor/`. Your own dependencies still load through `vendor/autoload.php`. Only this package is dev-only, because only the `wp zt` commands need it.

## 2. Write the entry file and activate it

`wp zt` exists only while an **active** plugin has loaded its `vendor/autoload.php`. This is the entry file, and it is enough to activate:

```php
<?php
/**
 * Plugin Name:       Acme Plugin
 * Text Domain:       acme-plugin
 * Version:           1.0.0
 * Requires at least: 6.9
 * Requires PHP:      8.1
 */

declare( strict_types=1 );

require_once __DIR__ . '/vendor/autoload.php';
```

```bash
composer install
wp plugin activate acme-plugin
```

**Declare both version headers now.** WordPress checks them before it activates the plugin, and `wp zt add` reads `Requires at least:` (see step 4). You add to this same file in step 5.

> \[!IMPORTANT]
> **`wp zt` only exists inside a plugin that requires this package, and only while that plugin is active.** Run it from inside the plugin's directory. Anything else reports `'zt' is not a registered wp command`. Add `--debug` (`wp --debug zt`) to see which condition failed. [Troubleshooting](troubleshooting.md) covers the rest, including WordPress Studio.

## 3. Initialize

```bash
wp zt init
```

It asks two questions, then confirms:

* **Namespace**, e.g. `Acme\Plugin`. Defaults to a PSR-4 namespace your `composer.json` already declares.
* **Text domain**, for the translatable strings in the copied source. Defaults to the `Text Domain:` of your entry file.

It does not ask where anything goes. The layout is fixed: **`lib/`** holds your classes, **`resources/`** holds the files that *are* features, and **`src/`** holds [JavaScript](javascript.md).

The files you need to know about:

* `lib/Core/Kernel/`, the toolkit's kernel with every namespace and text domain rewritten to yours;
* `zestry.json`, your two answers, read by every later `wp zt` command;
* `zestry.lock.json`, a hash per copied file, so `wp zt update` can tell your edits from upstream's. Commit it;
* a PSR-4 entry in your `composer.json` (`"Acme\\Plugin\\": "lib/"`), followed by `composer dump-autoload`;
* `bootstrap.php`, where modules are declared.

It also writes lint configs, test suites, an `AGENTS.md` and a `.distignore`. Nothing is ever overwritten, so running `init` again in a configured plugin changes nothing. [`wp zt init`](commands/init.md) lists every file, every `--no-*` flag, and how `--yes` runs it unattended.

## 4. Add the modules you want

Everything a plugin is made of is a **[module](modules/)**. `init` copies only the kernel, so each feature is opt-in and lands beside it under `lib/Core/`:

```bash
wp zt add cli admin-pages
```

Dependencies come along automatically. Nearly everything needs `path`, for example.

`abilities`, `admin-pages`, `ajax`, `assets`, `blocks`, `cli`, `cookie`, `cron`, `db`, `fields`, `file-transients`, `globals`, `icons-library`, `log`, `meta-boxes`, `migrations`, `options`, `path`, `post-types`, `queue`, `request`, `rest-api`, `site-health`, `transients`, `validation`, `views`

Some modules act on their own, like `ajax` and `post-types`. Others only work when you call them, like `path` and `views`. Both are added and reached the same way. The difference is whether the class implements [`Bootable`](kernel/bootable.md).

> \[!NOTE]
> `abilities` and `icons-library` need WordPress 7.1. `add` checks the `Requires at least:` header of your entry file and refuses the batch if it promises less. Raise the header first.

## 5. Wire the plugin up

`lib/Core/Kernel/` now exists, so the entry file can build a `Plugin`. Add this below the `require_once` line of step 2:

```php
use Acme\Plugin\Core\Kernel\Plugin;

function acme_plugin(): Plugin {
    static $plugin = null;

    if ( null === $plugin ) {
        // Stored first, so a call during run() gets this same plugin.
        $plugin = ( new Plugin( __FILE__ ) )->bootstrap();
        $plugin->run();
    }

    return $plugin;
}

acme_plugin();
```

That is the whole entry file, and it stays this size however many modules you add. The slug defaults to the entry file's directory name, `acme-plugin`, and every hook, option and handle the modules register is namespaced with it. `bootstrap()` reads `bootstrap.php`. `run()` builds and boots what it found, so you control the timing.

### A complete `bootstrap.php`

`wp zt add` already appended every module it copied, dependencies included, to `bootstrap.php` in step 4. Yours starts shorter than the sample below, which uses every shape. **Everything the plugin is made of is listed here, and listing a module is what builds it.** The array key says *when* it is built. This sample uses every shape:

```php
<?php
// bootstrap.php

declare( strict_types=1 );

\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\AdminPages\AdminPages;
use Acme\Plugin\Core\Modules\CLI\CLI;
use Acme\Plugin\Core\Modules\DB;
use Acme\Plugin\Core\Modules\Path;
use Acme\Plugin\Core\Modules\Views;
use Acme\Plugin\Modules\Dashboard;
use Acme\Plugin\Modules\Updates;

return array(
    // The top level: modules without Bootable. Each is built as run()
    // reaches it, and does nothing until your code calls it.
    Path::class,
    Views::class,

    // A class keyed to a function: the function configures the module
    // after it is built and before it boots.
    DB::class => static function ( DB $db ): void {
        $db->set_table_prefix( 'acme' );
    },

    // A hook key: everything under it is built when that hook fires.
    // acme-plugin_loaded is your plugin's own action, fired once every module is built.
    'acme-plugin_loaded' => array(
        AdminPages::class,
    ),

    // init is WordPress's. A post type, a block or a meta key belongs here.
    'init' => array(
        CLI::class,
    ),

    // :20 puts this behind everything on init at the default priority 10.
    'init:20' => array(
        Dashboard::class,
    ),

    // Several hooks joined by |: whichever fires first builds the module.
    // WP-CLI never fires admin_init, so a CLI-reachable module needs both.
    'admin_init|cli_init' => array(
        Updates::class,
    ),
);
```

Three rules cover the file:

* **The top level** is for modules without `Bootable`. A `Bootable` module left there throws when `run()` reaches it, because it has to say which hook starts it.
* **A hook key** can hold the same two shapes, a bare class or a class keyed to its configuration function.
* **A module you forget to list** is never built. A `Bootable` one then never runs its `on_boot()`, and any other throws when something reaches for it.

```bash
wp zt doctor
```

`doctor` finds a `Bootable` module you forgot to list, which fails silently. [`Plugin`](plugin.md) documents declaring modules from the entry file, and every method the class offers.

## 6. Generate a feature

Every module that discovers files has a `make` command:

```bash
wp zt make command greet
```

That writes `resources/commands/greet.php` with your namespace filled in, and it is live immediately. Its `handle()` throws `greet: handle() is not written yet.` until you replace that line, so you cannot forget it. Replace it with:

```php
public function handle( array $args, array $assoc_args ): void {
    $this->success( sprintf( __( 'Hello, %s.', 'acme-plugin' ), $args[0] ?? 'world' ) );
}
```

```bash
$ wp acme-plugin greet Alice
Success: Hello, Alice.
```

Keep the docblock above `handle()` up to date. WP-CLI reads its `## OPTIONS` and `## EXAMPLES` for `--help`, and the `<name>` and `[--flag]` lines in `## OPTIONS` are the synopsis it enforces. A command that lists none accepts none.

There is no `WP_CLI::add_command()` to write. The module walks `resources/commands/`, wires the returned object, and registers it under your plugin slug. The same holds for every other module: see [`wp zt make`](commands/) for each type.

## What just happened

Three conventions do the work, and they are the same in every module:

1. **A directory is a feature set.** `resources/commands/` holds WP-CLI commands, `resources/admin-pages/` holds pages, `resources/routes/` holds REST routes. The [module index](modules/) maps every one.
2. **A file returns an object.** The module requires the file and expects an instance of that module's base class. Anything else throws a `DiscoveryException` naming the file.
3. **Dependencies are reached, not built.** `$this->with( Path::class )` hands you the module the plugin already made, the same instance every time.

## JavaScript, if you need it

Nothing so far touched the front end. When you want it:

```bash
wp zt add assets
wp zt make script settings
npm install && npm run build
```

That gives you `src/entries/settings/` with a script and a stylesheet. Loading it is one call:

```php
$this->with( Assets::class )->enqueue_entry( 'settings' );
```

See [JavaScript](javascript.md) for blocks, shared code and the build.

## What is yours, and what came from the toolkit

**`lib/` is classes**, reached by namespace. **`resources/` is the files that *are* features**, reached by being there.

```
acme-plugin/
├── acme-plugin.php        ← your entry file
├── bootstrap.php          ← what the plugin is made of
├── lib/                   ← classes, autoloaded by namespace
│   ├── Core/              ← copied in; `update` may replace it
│   │   ├── Kernel/        ← wp zt init
│   │   ├── Modules/Ajax/  ← wp zt add ajax
│   │   └── Modules/Path.php
│   ├── Modules/Shortcode.php  ← wp zt make module Shortcode: yours
│   └── Data/LineItem.php      ← a plain class: no command, just yours
├── resources/             ← files that are features, discovered by directory
│   ├── commands/greet.php     ← wp zt make command greet
│   ├── admin-pages/settings.php
│   └── views/admin-pages/settings.php
└── src/                   ← JavaScript, built to build/
```

`lib/Core/` is the copied source. The rest of `lib/` is code you wrote. That one directory is the whole boundary: [`wp zt update`](commands/update.md) and `wp zt add --force` may replace anything inside it, and never touch anything outside it.

The PSR-4 entry maps all of `lib/`, so a plain class like `Data/LineItem.php` autoloads from wherever you put it. The `Core` segment shows in the namespace too: `Acme\Plugin\Core\Modules\Ajax\Ajax` is copied, `Acme\Plugin\Modules\Shortcode` is yours.

Edit anything under `lib/Core/` freely. `wp zt update` keeps the files you changed unless you pass `--force`, and `--dry-run` shows what it would do first.

## Next

* [Your first plugin](first-plugin.md) is the same pieces, used to build something real.
* [Modules](modules/) shows what each one discovers, and what its files return.
* [JavaScript](javascript.md) covers entries, shared code, and what the build hands to PHP.
* [Command reference](commands/) lists every `wp zt` command, including `make module` for your own.
