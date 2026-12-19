# Zestry WP Toolkit

[![CI](https://github.com/zestry-dev/wp-toolkit/actions/workflows/ci.yml/badge.svg)](https://github.com/zestry-dev/wp-toolkit/actions/workflows/ci.yml)
[![Packagist version](https://img.shields.io/packagist/v/zestry-dev/wp-toolkit)](https://packagist.org/packages/zestry-dev/wp-toolkit)
[![PHP](https://img.shields.io/packagist/dependency-v/zestry-dev/wp-toolkit/php)](https://github.com/zestry-dev/wp-toolkit/blob/main/composer.json)
[![License](https://img.shields.io/packagist/l/zestry-dev/wp-toolkit)](https://github.com/zestry-dev/wp-toolkit/blob/main/LICENSE)

A toolkit for building WordPress plugins where a file in a directory *is* a feature — drop one in `resources/commands/` and it is a WP-CLI command, one in `resources/admin-pages/` and it is a menu page — copied into your plugin under your own namespace, so it becomes your code rather than a dependency.

## Quickstart

```bash
composer require zestry-dev/wp-toolkit --dev

# Write the entry file (see below) with a Plugin Name header and the
# require of vendor/autoload.php, then activate it. `wp zt` does not exist
# until WordPress has loaded an active plugin's vendor/autoload.php.
wp plugin activate acme-plugin

wp zt init
wp zt add cli
wp zt make command greet
```

Run these from inside your own plugin's directory. `zt` is short for *zestry toolkit*.

`init` asks for a namespace and a text domain, then copies the kernel into `lib/Core/Kernel/` under your namespace. `wp zt add` copies each feature module you want beside it and lists it in `bootstrap.php`. `wp zt make` writes one file of a feature.

The three files below are what the commands leave you. The one the commands do not write is the entry file: once `init` has run, you add the `Plugin` lines to it, and that wiring is what makes `greet` work. [Getting started](getting-started.md) walks through it step by step.

## What it looks like

Three files, and `wp acme-plugin greet Alice` works. First, the entry file:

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

Then `bootstrap.php`, which `wp zt add cli` filled in:

```php
<?php
// bootstrap.php

declare( strict_types=1 );

\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\CLI\CLI;
use Acme\Plugin\Core\Modules\Path;

return array(
    Path::class,
    'init' => array(
        CLI::class,
    ),
);
```

Then the command, which `wp zt make command greet` wrote and you finished:

```php
<?php
// resources/commands/greet.php

declare( strict_types=1 );

\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\CLI\Command;

return new class extends Command {

    public function handle( array $args, array $assoc_args ): void {
        $this->success( 'Hello, ' . ( $args[0] ?? 'world' ) . '.' );
    }
};
```

```bash
$ wp acme-plugin greet Alice
Success: Hello, Alice.
```

No `WP_CLI::add_command()`, no hook names. The module walks `resources/commands/`, wires each returned object, and registers it under your plugin slug.

## What do you want to do?

Run `add` once per feature, then `make` once per file.

| I want to… | Run | Reference |
|---|---|---|
| Add a `wp` command | `wp zt add cli`<br>then `wp zt make command greet` | [`cli`](modules/cli/) |
| Add an admin screen | `wp zt add admin-pages`<br>then `wp zt make page settings` | [`admin-pages`](modules/admin-pages/) |
| Expose an HTTP endpoint | `wp zt add rest-api`<br>then `wp zt make route widgets` | [`rest-api`](modules/rest-api/) |
| Register a post type | `wp zt add post-types`<br>then `wp zt make post-type book` | [`post-types`](modules/post-types/) |
| Add a field to the editor | `wp zt add fields`<br>then `wp zt make field acme_rating` | [`fields`](modules/fields/) |
| Run something on a schedule | `wp zt add cron`<br>then `wp zt make schedule sync` | [`cron`](modules/cron/) |
| Run work in the background | `wp zt add queue`<br>then `wp zt make job send-receipt` | [`queue`](modules/queue/) |
| Create or change a table | `wp zt add migrations`<br>then `wp zt make migration create-books-table` | [`migrations`](modules/migrations/) |
| Build a block | `wp zt add blocks`<br>then `wp zt make block card --dynamic --view=none`<br>then `npm run build` | [`blocks`](modules/blocks/) |
| Give an AI agent a tool (WordPress 7.1+) | `wp zt add abilities`<br>then `wp zt make ability publish-post` | [`abilities`](modules/abilities/) |
| Store settings | `wp zt add options` | [`options`](modules/options/) |
| Render markup from a template | `wp zt add views`<br>then `wp zt make view emails/receipt` | [`views`](modules/views/) |
| Share JavaScript between screens | `wp zt add assets`<br>then `wp zt make script formatting --shared` | [JavaScript](javascript.md) |

Three that are not that shape:

| I want to… | Run | Reference |
|---|---|---|
| See what this plugin already has | `wp zt describe --installed` | [`wp zt describe`](commands/describe.md) |
| Find out why nothing happened | `wp zt doctor` | [Troubleshooting](troubleshooting.md) |
| Take a toolkit release | `wp zt update --dry-run` | [`wp zt update`](commands/update.md) |

Nothing needs adding up front. Reach for one when you need it. The full list is under [Reference](#documentation) below.

## What a plugin is made of

Everything a plugin is made of is a **[module](glossary.md#module)**, and `bootstrap.php` lists every one of them. Nothing is built that is not listed, so reading that file tells you what the plugin has. The array key says when each one starts. [Getting started](getting-started.md#a-complete-bootstrapphp) has a complete annotated sample.

A module that does something on its own implements [`Bootable`](kernel/bootable.md), and its `on_boot()` runs when its hook fires. `Path` only resolves a path when you ask. `CLI` is `Bootable`, so it sits under the `init` hook key and `Path` does not.

`$this->with( Options::class )` returns the shared instance of a module. It works inside a module and in every file a module discovers:

```php
use Acme\Plugin\Core\Modules\CLI\Command;
use Acme\Plugin\Core\Modules\Options;

return new class extends Command {

    public function handle( array $args, array $assoc_args ): void {
        $this->success( $this->with( Options::class )->get( 'greeting', 'hi' ) );
    }
};
```

The instance is the same every time, so two callers asking for `Options` share its state.

## Documentation

**Read once**

- [Getting started](getting-started.md) — install, initialize, and get a command running.
- [Your first plugin](first-plugin.md) — build something real, end to end.

**Keep open**

- [Cheat sheet](cheat-sheet.md) — every command, directory and base class on one page.
- [Rules](rules.md) — every absolute on one page. The page to reread.
- [Glossary](glossary.md) — what *module*, *hook key* and the other terms mean.

**Guides**

- [`validation`](modules/validation/) — how a route, an ability or an action declares what it accepts with `#[Property]` and rules, and what a caller is told.
- [JavaScript](javascript.md) — sharing code between screens without shipping it twice.
- [Testing](testing.md) — how to test a plugin built this way.
- [Layers](layers/README.md) — folders that add to, replace or remove parts of the plugin, from inside it or from another plugin.
- [Tooling for your own modules](devtools.md) — teach `describe`, `doctor` and `make` about a module you wrote.
- [Troubleshooting](troubleshooting.md) — including [`wp zt doctor`](commands/doctor.md), which finds the wiring mistakes that fail silently.
- [Shipping](shipping.md) — what to commit, what to build, what to leave out of the zip.
- [For AI agents](for-agents.md) — a brief an agent reads to judge whether the toolkit fits a plugin.
- [Upgrading](upgrading.md) — what to change by hand when you take a new release.

**Reference**

Every name below is what you pass to `wp zt add`, for example `wp zt add meta-boxes`. Some are not in the table above because other modules pull them in, such as `request`.

- [Modules](modules/) — everything a plugin can be made of:
  <!-- zestry:include generator="module-names" -->
  `abilities`, `admin-pages`, `ajax`, `assets`, `blocks`, `cli`, `cookie`, `cron`, `db`, `fields`, `file-transients`, `globals`, `icons-library`, `log`, `meta-boxes`, `migrations`, `options`, `path`, `post-types`, `queue`, `request`, `rest-api`, `site-health`, `transients`, `validation`, `views`
  <!-- /zestry:include -->
- [`Plugin`](plugin.md) — the class your entry file builds, and everything it can be told to do.
- [Command reference](commands/) — every `wp zt` command.
- [Errors](errors.md) — every exception this toolkit throws, the message it carries, and what to do about it.
- [Kernel reference](kernel/) — the exceptions you catch, the contracts you implement, the traits every module shares.

## Requirements

- **PHP 8.1 or later.**
- **WordPress 6.9 or later** — the version this toolkit is developed and tested against.
- **Composer**, and a working WordPress install with **WP-CLI**. `wp zt` runs against your plugin once it is active, so the environment comes first and the toolkit goes into it.

Your plugin's copy never changes on its own. You take a newer release when you choose, and `wp zt update` lists anything it asks you to change by hand.

## Updates

Copying is one-way: a later release of the toolkit does not reach a plugin that has already run `init`. Updates are manual, with [`wp zt update`](commands/update.md):

- it re-copies everything under `lib/Core/`, the kernel and every module you added;
- it names the files where your edit and an upstream change collide before it writes anything;
- it keeps files you changed unless you pass `--force`;
- `--dry-run` reports and stops.

Everything outside `lib/Core/` is yours and is never touched. [Upgrading](upgrading.md) lists what each release asks you to change yourself.

## License

The toolkit is licensed GPL-2.0-or-later, the same license as WordPress. Every file copied into `lib/Core/` keeps an `SPDX-License-Identifier: GPL-2.0-or-later` line in its file docblock. "Or later" means your plugin can be GPLv2 only, GPLv2 or later, or GPLv3. Files `wp zt make` generates are your own code and carry no header.
