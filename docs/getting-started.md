# Getting started

Build a WordPress plugin whose features are files in a directory: drop a file in `resources/commands/` and it is a WP-CLI command, drop one in `resources/admin-pages/` and it is a menu page. No registration calls, no hook names to spell correctly.

You need PHP 8.1+, WordPress 6.9+, Composer and WP-CLI, and a plugin directory to work in.

## 1. Require the toolkit

```bash
composer require zestry-dev/wp-toolkit --dev
```

`wp zt init` **copies** the toolkit into your plugin rather than loading it from `vendor/`, so once that has run nothing from `vendor/zestry-dev/` is needed at runtime — only to run the `wp zt` commands themselves. Hence `--dev`.

## 2. Activate the plugin

`wp zt init` runs through WP-CLI, and WP-CLI only sees the command once WordPress has loaded your plugin's `vendor/autoload.php` — which happens only for an **active** plugin. If you do not have a plugin file yet, this is enough to activate:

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
wp plugin activate acme-plugin
```

**Declare both version headers now.** WordPress checks them before it will activate the plugin anywhere, and `wp zt add` reads `Requires at least:` to decide whether a module is safe to give you — see step 4.

> [!IMPORTANT]
> **`wp zt` — short for *zestry toolkit* — only exists inside a plugin that requires this package, and only while that plugin is active.** Run it from inside the plugin's own directory, or from anywhere on the site when it is the only active plugin with the toolkit, which is how `studio wp zt` works in WordPress Studio. Anything else reports `'zt' is not a registered wp command`; add `--debug` to a `zt` command (`wp --debug zt`) to see which condition failed.

## 3. Initialize

```bash
wp zt init
```

It asks two questions, then confirms:

- **Namespace** — e.g. `Acme\Plugin`. Defaults to a PSR-4 namespace your `composer.json` already declares, if it has one.
- **Text domain** — for the translatable strings in the copied source. Defaults to the `Text Domain:` your entry file declares, since that is the domain WordPress loads your translations under and the copied source has to match it.

It does not ask where anything goes. The layout is fixed: **`lib/`** holds your classes, **`resources/`** holds the files that *are* features, and **`src/`** is left to `@wordpress/scripts` for [JavaScript](javascript.md).

Answer those two and it writes, in order:

- `lib/Core/Kernel/` — the toolkit's kernel copied, with every `Zestry\WPToolkit\` namespace and text-domain literal rewritten to yours;
- `zestry.json` — both answers, read by every later `wp zt` command;
- `zestry.lock.json` — a hash per copied file, so a later `wp zt update` can tell your edits from upstream's changes. Commit it;
- an `"Acme\\Plugin\\": "lib/"` PSR-4 entry in your `composer.json`, followed by a `composer dump-autoload` so it is live immediately;
- `bootstrap.php` — where modules get declared;
- `.gitignore` — covering what is built rather than authored;
- `phpcs.xml`, `eslint.config.mjs`, `.prettierrc.js` and `.prettierignore`, with their dev dependencies added to `composer.json`/`package.json` and `composer lint`, `npm run lint:js` and `npm run format` to run them;
- `AGENTS.md`, the invariants an AI agent working in your plugin needs, and a `.claude/CLAUDE.md` pointing at it;
- the test suites — PHPUnit, Jest and Playwright under `tests/`, and a `.wp-env.test.json` to run them against (the [testing guide](testing.md) covers them);
- `.distignore` — what `wp dist-archive` leaves out of your release zip, `src/` included, so link your public repository from `readme.txt`.

Nothing is ever overwritten — an existing config file, dependency or script is left exactly as it is, so running `init` in a configured plugin changes nothing. Skip any of them with `--no-phpcs`, `--no-eslint`, `--no-prettier`, `--no-agents`, `--no-php-tests`, `--no-js-tests`, `--no-e2e-tests` or `--no-wp-env-test`; [`wp zt init`](commands/init.md) documents what each one writes, and `--yes` runs the whole thing unattended — with one prerequisite on a brand-new plugin: it infers the namespace from a PSR-4 entry in `composer.json`, and `init` is what writes one, so declare that entry yourself first or the unattended run stops rather than guessing. [`wp zt init`](commands/init.md) has the exact message.

## 4. Add the modules you want

`init` copies only the kernel. Each feature is opt-in, and lands beside it under `lib/Core/`:

```bash
wp zt add cli admin-pages
```

Dependencies come along automatically — nearly everything needs `path`, so it arrives too, and `migrations` also pulls in `db`, `options` and `cli`.

> [!IMPORTANT]
> **Two modules need a newer WordPress than the rest**, and `add` checks your header rather than your site: `abilities` and `icons-library` both need 7.1. Both are measured against the `Requires at least:` your entry file declares — the number your *users'* sites are held to — not against the WordPress you happen to be developing on. A header that promises less refuses the whole batch and copies nothing, naming the version to set. Raise the header first.

Everything you can add is a **[module](modules/)**:

<!-- zestry:include generator="module-names" -->
`abilities`, `admin-pages`, `ajax`, `assets`, `blocks`, `cli`, `cookie`, `cron`, `db`, `fields`, `file-transients`, `globals`, `icons-library`, `log`, `meta-boxes`, `migrations`, `options`, `path`, `post-types`, `queue`, `request`, `rest-api`, `site-health`, `transients`, `validation`, `views`
<!-- /zestry:include -->

Some act on their own — `ajax` binds hooks, `post-types` walks a directory — and some only work when you call them, like `path` and `views`. Both are added, declared and reached the same way; what differs is whether the class implements [`Bootable`](kernel/bootable.md).

## 5. Wire the plugin up

`lib/Core/Kernel/` now exists, so the entry file can build a `Plugin`:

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

use Acme\Plugin\Core\Kernel\Plugin;

require_once __DIR__ . '/vendor/autoload.php';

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

That is the whole file, and it stays this size however many modules you add. The slug defaults to the entry file's directory name — `acme-plugin` — and every hook, option and handle the modules register is namespaced with it. `bootstrap()` reads `bootstrap.php`; `run()` builds and boots what it found, synchronously, so you control the timing.

`wp zt add` already appended to `bootstrap.php` in step 4 — every module it copied, dependencies included, under the hook key each one needs — so it now reads:

```php
<?php
// bootstrap.php

declare( strict_types=1 );

\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\AdminPages\AdminPages;
use Acme\Plugin\Core\Modules\CLI\CLI;
use Acme\Plugin\Core\Modules\Cookie;
use Acme\Plugin\Core\Modules\Path;
use Acme\Plugin\Core\Modules\Transients;
use Acme\Plugin\Core\Modules\Views;

return array(
    Path::class,
    Transients::class,
    Cookie::class,
    Views::class,

    'acme-plugin_loaded' => array(
        AdminPages::class,
    ),

    'init' => array(
        CLI::class,
    ),
);
```

Six entries for the two modules you asked for: `admin-pages` needs `views` to render and `cookie` for the notice it carries across a redirect, `cookie` needs `transients`, and almost everything needs `path`. They are modules like the rest, and leaving one out breaks the module that reaches for it.

**Everything the plugin is made of is here, and listing one is what builds it.** The key says when.

- **The top level** is for modules without `Bootable`, such as `Path`, `Views` and `DB`. They are built as `run()` reaches them and run only when your code calls them.
- **A hook key** names a hook, and every module listed under it is built when that hook fires. `acme-plugin_loaded` is your own plugin's action, fired at the end of `run()` once every module exists; `init` is WordPress's, and is where anything WordPress will not accept earlier belongs — a post type, a block, a meta key.

A `Bootable` module has to be under a hook key. Left at the top level it throws, naming the two above.

A class entry's value is the callback that configures it, run when the module is built and before it boots:

```php
use Acme\Plugin\Core\Modules\DB;

return array(
    DB::class => static function ( DB $db ): void {
        $db->set_table_prefix( 'acme' );
    },

    'init' => array(
        Cron::class => static function ( Cron $cron ): void {
            $cron->add_custom_interval( 'every_15_minutes', 900, 'Every 15 Minutes' );
        },
    ),
);
```

A hook key takes the same two shapes, so a module needing a hook *and* configuration is one entry rather than a third shape. Add `:priority` to order a hook key against everything else on that hook — `'init:20'` runs behind the default 10.

The one mistake left is leaving a module out: nothing builds it, so a `Bootable` one never runs its `on_boot()` and any other throws the moment something reaches for it. [`wp zt doctor`](commands/doctor.md) catches the first, which is the silent one.

```bash
wp zt doctor
```

`bootstrap.php` is not the only way — [`Plugin`](plugin.md) documents declaring modules from the entry file instead, and every method the class offers.

## 6. Generate a feature

Every module that discovers files has a `make` command:

```bash
wp zt make command greet
```

That writes `resources/commands/greet.php` with your namespace already filled in, and it is live immediately. Its `handle()` throws `greet: handle() is not written yet.` until you replace that line — a generated method that runs only when something calls it does, so an unfinished file says so instead of quietly doing nothing:

```php
public function handle( array $args, array $assoc_args ): void {
    $this->success( sprintf( __( 'Hello, %s.', 'acme-plugin' ), $args[0] ) );
}
```

```bash
$ wp acme-plugin greet Alice
Success: Hello, Alice.
```

Keep the docblock above `handle()` up to date — WP-CLI reads the `## OPTIONS` and `## EXAMPLES` sections for `wp acme-plugin greet --help`, and the argument lines in `## OPTIONS` (`<name>`, `[--flag]`) are the synopsis it enforces, so it is not just a comment. A command that lists none accepts none.

There is no `WP_CLI::add_command()` to write: the module walks `resources/commands/`, wires the returned object, and registers it under your plugin slug. The same holds for every other module — see [`wp zt make`](commands/) for each type, and each module's page for what its files look like.

## What just happened

Three conventions do the work, and they are the same in every module:

1. **A directory is a feature set.** `resources/commands/` holds WP-CLI commands, `resources/admin-pages/` holds pages, `resources/routes/` holds REST routes. The [module index](modules/) maps every one.
2. **A file returns an object.** The module requires the file and expects an instance of that module's base class. Anything else throws a `DiscoveryException` naming the file and what was expected.
3. **Dependencies are reached, not built.** `$this->with( Path::class )` hands you the module the plugin already made — the same instance every time, in a discovered file as readily as in a module of your own.

## JavaScript, if you need it

Nothing so far touched the front end. When you want it:

```bash
wp zt add assets
wp zt make script settings
npm install && npm run build
```

That copies the [`assets`](modules/assets/) module, writes a `webpack.config.js`, and gives you `src/entries/settings/` with a script and a stylesheet. Loading it is one call, with no registration first:

```php
$this->with( Assets::class )->enqueue_entry( 'settings' );
```

Everything JavaScript lives under `src/`, in three directories that differ only in who registers the result: `src/blocks/` (WordPress does, from `block.json`), `src/entries/` (your own scripts), and `src/shared/` (code two of them import by name, built once rather than copied into each).

The `webpack.config.js` that came with the module is what lets one build produce all three, which a stock `@wordpress/scripts` setup cannot. Full detail: **[JavaScript](javascript.md)**.

## What is yours, and what came from the toolkit

Your plugin has two directories of its own, and they hold different kinds of thing. **`lib/` is classes**, reached by namespace. **`resources/` is the files that *are* features**, reached by being there — every module discovers its own directory under it.

```
acme-plugin/
├── acme-plugin.php        ← your entry file
├── bootstrap.php          ← what the plugin is made of
├── lib/                   ← classes, autoloaded by namespace
│   ├── Core/              ← copied in; `update` may replace it
│   │   ├── Kernel/        ← wp zt init
│   │   ├── Modules/Ajax/  ← wp zt add ajax
│   │   └── Modules/Path.php
│   ├── Modules/Shortcode.php  ← wp zt make module Shortcode — yours
│   └── Data/LineItem.php      ← no generator, no command — just yours
├── resources/             ← files that are features, discovered by directory
│   ├── commands/greet.php     ← wp zt make command greet
│   ├── admin-pages/settings.php
│   └── views/admin-pages/settings.php
└── src/                   ← JavaScript, built to build/
```

`lib/Core/` is the copied source; the rest of `lib/` is code you wrote. That one directory is the whole boundary, and it decides one thing: [`wp zt update`](commands/update.md) and `wp zt add --force` may replace anything inside it, and can never touch anything outside it.

It is all your code, under one namespace and one PSR-4 entry — which is why the last line needs no command: that entry maps the whole of `lib/`, so a plain class autoloads from wherever you put it. `Modules/` is where `make module` writes, not a list of what may exist. The `Core` segment appears in the namespace too — `Acme\Plugin\Core\Modules\Ajax\Ajax` against your own `Acme\Plugin\Modules\Shortcode` — so which is which shows in every `use` statement.

Edit anything under `lib/Core/` freely. `wp zt update` keeps the files you changed unless you pass `--force`, and counts them in its summary — it names only a *conflict*, a file you edited that upstream has changed too. `--dry-run` shows what it would do first. If you want a module to stop being upstream's altogether, move it out of `lib/Core/` and rename its namespace; `update` then has nothing to say about it.

## Next

- [Your first plugin](first-plugin.md) — the same pieces, used to build something real.
- [Modules](modules/) — what each one discovers, and what its files return.
- [JavaScript](javascript.md) — entries, shared code, and what the build hands to PHP.
- [Command reference](commands/) — every `wp zt` command, including `make module` for your own.
