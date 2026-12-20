---
url: https://zestry-dev.github.io/wp-toolkit/v0.7/layers.md
---
# Layers

A layer is a folder that adds to, replaces or removes parts of a plugin. Its folder mirrors the plugin's own layout: a `bootstrap.php`, a `lib/`, a `resources/`, and a `src/` when it builds scripts.

The plugin's own folder is the first layer, named `base`. Every other layer is a folder inside the plugin, such as `extras/`, which the entry file adds. Each applies on top of the ones before it.

Each module reads its folder in every layer. A page in `extras/resources/admin-pages/` is a page of the plugin. A module declared in `extras/bootstrap.php` is built like any other.

## Set one up

```bash
wp zt make layer extras
cd extras && composer install
```

[`wp zt make layer`](../commands/make-layer.md) writes `extras/bootstrap.php` and `extras/composer.json`. The layer's classes live in `extras/lib/`, under your namespace and the layer's name, such as `Acme\Plugin\Extras`. A plugin that builds scripts also gets a build for the layer: see [Scripts in a layer](javascript.md).

Then add the layer in your entry file, before `run()`:

```php
$plugin = ( new Plugin( __FILE__ ) )
    ->add_layer( 'extras', __DIR__ . '/extras' )
    ->bootstrap();

$plugin->run();
```

A layer whose folder is missing is ignored, so a build of the plugin without `extras/` runs without it.

## Ship it

A release installs and builds each layer as well as the plugin:

```bash
npm run build && npm run build:extras
composer install --no-dev
( cd extras && composer install --no-dev )
wp dist-archive .
```

`vendor/` is gitignored in every folder, so a fresh clone has no `extras/vendor/`. A layer folder without `vendor/autoload.php` throws a `RuntimeException` on every request. To ship the plugin without the layer, leave the whole `extras/` folder out.

## Put files in it

Every `make` type that writes into a module's folder takes `--layer`:

```bash
wp zt make page reports --layer=extras        # extras/resources/admin-pages/reports.php
wp zt make module Reports --layer=extras      # extras/lib/Modules/Reports.php, declared in extras/bootstrap.php
wp zt add queue --layer=extras                # lib/Core/Modules/Queue/, declared in extras/bootstrap.php
```

`wp zt add` copies the module into `lib/Core/` as always, since the plugin keeps one copy of the toolkit. The declaration goes into the layer, so only the layer builds the module. A module the plugin declares already stays the plugin's.

`add queue --layer=extras` also writes the queue table's migration into `extras/resources/migrations/`. A module the file needs, such as `rest-api` for a route, is declared in the layer too.

A layer's file adds to the plugin's. A layer with a file at a path the plugin also has throws. To replace the plugin's file, list its path under `paths.override`.

## Replace or remove a part

The third argument of `add_layer()` returns what the layer replaces or removes:

```php
->add_layer(
    'extras',
    __DIR__ . '/extras',
    static fn (): array => array(
        'paths'   => array(
            'override' => array( 'resources/admin-pages/settings.php' ),
            'remove'   => array( 'resources/admin-pages/welcome.php' ),
        ),
        'modules' => array(
            'override' => array( CssCompiler::class => CustomCssCompiler::class ),
            'remove'   => array( WelcomeNotices::class ),
        ),
    )
)
```

* **`paths.override`** uses the layer's file in place of the plugin's. A folder listed there replaces the whole folder.
* **`paths.remove`** hides the plugin's file or folder.
* **`modules.override`** builds the layer's class whenever the plugin's is asked for. To write one:
  1. Run `wp zt make module CustomCssCompiler --layer=extras`.
  2. Change `extends Module` to `extends CssCompiler`.
  3. In `extras/bootstrap.php`, list `CustomCssCompiler` under the hook key `CssCompiler` has in the plugin's `bootstrap.php`.
* **`modules.remove`** drops a module, so nothing builds it.

A `modules` entry that names no declared class throws when the plugin starts. A `paths` entry that matches nothing throws when a module reads that folder. For `resources/admin-pages/`, that is the first admin request. Run `wp zt doctor --overrides` before a release to see every entry and what it replaces. [`Layer`](../kernel/layer.md) has the rules for each list.

Only the class that is built is configured. When a layer replaces a module, configure the layer's class in the layer's `bootstrap.php`. In plugin debug mode, a configurator left unused raises a notice.

Plugin debug mode is on when `ACME_PLUGIN_DEBUG` is `true`. Without that constant, it is on for a site whose environment type is `local` or `development`. [`wp zt debug`](../commands/debug.md) shows it and sets it.

## Order

Layers apply in priority order, lower first, and the order they were added in breaks a tie. The fifth argument of `add_layer()` is the priority, 10 by default. A later layer can replace an earlier layer's file or class.

The constant `{SLUG}_SKIP_LAYERS` switches layers off by name, which helps when you look for the layer behind a problem:

```php
define( 'ACME_PLUGIN_SKIP_LAYERS', 'extras,reports' );
```

## Migrations

Each layer keeps its own migrations. A layer's `resources/migrations/` runs in its own order, with its own record of what ran and its own baseline. `run_pending()` runs the plugin's first, then each layer's.

Nothing runs migrations by itself, and a plugin update fires no activation hook. So run `wp acme-plugin migrations run` as a deploy step, or call `run_pending()` from an `UpdateHandler`. On a site that already has the plugin, the first run after adding a layer runs that layer's baseline.

A layer's record is kept under its name, so renaming a layer runs its migrations again. Squash a layer with [`wp zt migrations squash`](../commands/migrations-squash.md) `--layer=extras --tables=...`, naming the tables its migrations create.

## Keep a layer working as the plugin changes

A layer builds on names the plugin owns: its hooks, its classes' methods, and the keys of its script hooks. When the plugin renames one, the layer's code stops running, with no error.

* Mark each method that replaces one of the plugin's with `#[\Override]`.
* Use the plugin's own hook names, or the `HOOKS` constants of its scripts.
* Run [`wp zt doctor`](../commands/doctor.md) in CI with the plugin active. It reports each of these in a layer:
  * a listener on a hook the plugin no longer names;
  * an `#[\Override]` method with nothing to override;
  * a `HOOKS` key the plugin dropped.

A hook counts as named when code holds its name, or the part after the slug, or when a file under `resources/` is named for it. A hook built any other way is reported, so fire it by a name written in full. On PHP 8.3 and later, PHP checks `#[\Override]` itself, and doctor reads only the classes already loaded.

`wp zt doctor --overrides` shows what each layer replaces and which copy is in effect. [`wp zt describe layers`](../commands/describe.md) lists the layers, and `describe registrations` names the layer each route, page or schedule came from.
