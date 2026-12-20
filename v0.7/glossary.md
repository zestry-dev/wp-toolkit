---
url: https://zestry-dev.github.io/wp-toolkit/v0.7/glossary.md
---
# Glossary

The terms this documentation uses, each with a short meaning and a link to where it is explained in full.

## Module

A class that is part of your plugin: `Path`, `Views`, `Ajax`, `PostTypes`, or one you write yourself. Every module extends one base class, and `bootstrap.php` lists each one. See [Modules](modules/) and [`Module`](modules/module.md).

## Kernel

The small core every plugin gets from `wp zt init`: `Plugin`, `Module`, `Bootable` and the exceptions. It is copied to `lib/Core/Kernel/`. See [Kernel reference](kernel/).

## `lib/Core/`

The directory where the copied toolkit source lives: the kernel and every module you added. Everything else under `lib/` is yours. See [Getting started](getting-started.md#what-is-yours-and-what-came-from-the-toolkit).

## Upstream

The toolkit's own source, as released. A copied file in `lib/Core/` is upstream's code that now lives in your plugin. `wp zt update` re-copies it and keeps your edits. See [`wp zt update`](commands/update.md).

## Copied file

A file `wp zt init` or `wp zt add` wrote into `lib/Core/` from the toolkit, with your namespace and text domain. It is yours to edit, and `zestry.lock.json` records what was written so an update can tell your edit from an upstream change. See [Shipping](shipping.md).

## `bootstrap.php`

The file that lists every module the plugin is made of. Listing a module is what builds it. See [the annotated sample](getting-started.md#a-complete-bootstrapphp).

## Top level

The part of `bootstrap.php`'s array outside any hook key. It holds modules that are not `Bootable`, built as `run()` reaches them. A `Bootable` module left there throws. See [`Bootable`](kernel/bootable.md).

## Hook key

A string key in the `bootstrap.php` array that names a WordPress hook, such as `'init' => array( CLI::class )`. Every module under it is built when that hook fires. See [the annotated sample](getting-started.md#a-complete-bootstrapphp).

## The loaded hook

`{slug}_loaded`, for example `acme-plugin_loaded`: your plugin's own action, fired on `plugins_loaded` once every module exists. It is the default hook key for a `Bootable` module that needs nothing from WordPress's `init`. See [`Plugin`](plugin.md).

## Priority (`:20`)

A suffix on a hook key, such as `'init:20'`. It sets the priority the hook is bound at, so the modules under it are built behind those at the default 10.

## Several hooks (`|`)

A hook key may name several hooks joined by `|`, such as `'admin_init|cli_init'`. Whichever fires first builds the module. Each part may carry its own `:priority`.

## Bootable

An interface for a module that does something without being called, such as binding a hook or registering a post type. Its `on_boot()` runs once, when the module is built. See [`Bootable`](kernel/bootable.md).

## Configurator

A function keyed to a module class in `bootstrap.php`. It runs after the module is built and before `on_boot()`, and it is how you configure the module. See [`Plugin::configure()`](plugin.md).

## Declared

A module is declared when `bootstrap.php` (or `Plugin::declare()`) lists it. Asking for a module that was never declared throws. See [`Plugin`](plugin.md).

## Built

A module is built when the plugin has constructed it, at the point `run()` reaches its entry or its hook fires. It is built once, and `with()` returns that instance afterwards.

## Wired

An object is wired when it has been given the plugin, which is what lets it call `with()`. The plugin wires every module and every discovered file for you. See [`WithPlugin`](kernel/with-plugin.md).

## `with()`

`$this->with( X::class )` returns the shared instance of a declared module. It works inside a module and in every file a module discovers. See [`WithPlugin`](kernel/with-plugin.md).

## `get()`

`$plugin->get( X::class )` returns the shared instance, from code outside the module system. It throws for a class that was never declared. See [`Plugin`](plugin.md).

## `make()`

`$plugin->make( X::class )` builds a fresh instance each call and never caches it. Use it for a second copy of a module, such as another `Options` group. See [`Plugin`](plugin.md).

## `wire()`

`$plugin->wire( $object )` gives the plugin to an object you built yourself, so it can use `with()`. The object has to implement `PluginAware`. See [`PluginAware`](kernel/plugin-aware.md).

## Discovered file

A PHP file a module finds by walking its directory, such as `resources/commands/greet.php`. The file returns an object of the module's base class, and that object is the feature. See [Getting started](getting-started.md#what-just-happened).

## Local name and namespaced name

The local name is the filename without `.php`, such as `send_welcome`. The namespaced name is what the toolkit registers: your slug, a separator and the local name, such as `acme-plugin_send_welcome`. See [which names get your plugin slug](cheat-sheet.md#which-names-get-your-plugin-slug).

## Slug and text domain

The slug is the plugin's directory name by default, in lowercase letters, digits and dashes. Every name the toolkit registers starts with it. The text domain is the `Text Domain:` header your translations load under, and the slug if there is none. See [`Plugin`](plugin.md).

## Drain

To process the jobs waiting in a queue. `wp {slug} queue work` or `process()` drains one queue or all of them. Nothing drains on its own. See [`queue`](modules/queue/).

## Claim

A worker's reservation of one job before it runs it. Only one worker can claim a given job, so two workers split the queue. See [`queue`](modules/queue/).

## Orphan

A stored record whose file is gone, such as a scheduled event, a recorded migration or a queued job with no handler file. Each module reports its orphans and leaves them alone. See [`cron`](modules/cron/), [`migrations`](modules/migrations/) and [`queue`](modules/queue/).

## Layer

A folder inside the plugin that adds to, replaces or removes parts of it. The plugin's own folder is the layer `base`. See [Layers](layers/README.md).

## Plugin debug mode

The mode in which the toolkit runs its slower checks, and throws where it would otherwise warn. It is on when `{SLUG}_DEBUG` is `true`, or, without that constant, on a `local` or `development` site. See [`is_plugin_debug()`](plugin.md#is_plugin_debug) and [`wp zt debug`](commands/debug.md).
