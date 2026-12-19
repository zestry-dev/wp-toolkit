# Layers

A layer is a folder that adds to, replaces or removes parts of a plugin. Its folder mirrors the plugin's own layout: a `bootstrap.php`, a `lib/`, a `resources/`, and a `src/` when it builds scripts.

The plugin's own folder is the first layer, named `base`. Every other layer applies on top of it, in order:

- **A layer inside the plugin** is a folder such as `extras/`, which the entry file adds.
- **An add-on** is another plugin that adds a layer from its own folder.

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

A layer whose folder is missing is skipped. A build of the plugin that leaves the folder out runs without it.

## Put files in it

Every `make` type that writes into a module's folder takes `--layer`:

```bash
wp zt make page reports --layer=extras        # extras/resources/admin-pages/reports.php
wp zt make module Reports --layer=extras      # extras/lib/Modules/Reports.php, declared in extras/bootstrap.php
wp zt add queue --layer=extras                # lib/Core/Modules/Queue/, declared in extras/bootstrap.php
```

`wp zt add` copies the module into `lib/Core/` as always, since the plugin keeps one copy of the toolkit. Only the declaration goes into the layer, so only the layer builds the module.

A layer's file adds to the plugin's. A layer with a file at a path the plugin also has throws. The layer has to say it replaces the file.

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

- **`paths.override`** uses the layer's file in place of the plugin's. A folder listed there replaces the whole folder.
- **`paths.remove`** hides the plugin's file or folder.
- **`modules.override`** builds the layer's class whenever the plugin's is asked for. The layer's class extends the plugin's, and its `bootstrap.php` declares it under the same hook key.
- **`modules.remove`** drops a module, so nothing builds it.

An entry that matches nothing throws, so a renamed file in the plugin cannot leave a layer's entry quietly unused. [`Layer`](../kernel/layer.md) has the full rules.

Only the class that is built is configured. When a layer replaces a module, configure the layer's class in the layer's `bootstrap.php`. In plugin debug mode, a configurator left unused raises a notice.

## Add a layer from another plugin

An add-on adds its layer on the plugin's before-run action, which every plugin's file has loaded by:

```php
add_action(
    'acme-plugin_before_run',
    static function ( $plugin ): void {
        $plugin->add_layer( 'reports', __DIR__, null, '2.3' );
    }
);
```

The fourth argument is the oldest version of the plugin the add-on works with. On an older one, the add-on is skipped with an admin notice.

An add-on's mistakes never take a site down. Outside plugin debug mode:

- An add-on that cannot apply is skipped with an admin notice.
- A part that conflicts with the plugin or an earlier layer is left out, also with a notice. The rest of the add-on loads.

In plugin debug mode, both throw, so the add-on's author sees them first. [`Layers`](../kernel/layers.md) lists every case.

## Order

Layers apply in priority order, lower first, and the order they were added in breaks a tie. The fifth argument of `add_layer()` is the priority, 10 by default. A later layer can replace an earlier layer's file or class.

The constant `{SLUG}_SKIP_LAYERS` switches layers off by name, which helps when you look for the layer behind a problem:

```php
define( 'ACME_PLUGIN_SKIP_LAYERS', 'extras,reports' );
```

## Migrations

Each layer keeps its own migrations. A layer's `resources/migrations/` runs in its own order, with its own record of what ran and its own baseline. `run_pending()` runs the plugin's first, then each layer's.

A layer added to a site that already has the plugin starts from nothing, so its baseline runs there. Squash a layer with `wp zt migrations squash --layer=extras --tables=...`, naming the tables its migrations create.

## Keep a layer working as the plugin changes

A layer builds on names the plugin owns: its hooks, its classes' methods, and the keys of its script hooks. When the plugin renames one, the layer's code stops running, and nothing fails.

- Mark each method that replaces one of the plugin's with `#[\Override]`.
- Use the plugin's own hook names, or the `HOOKS` constants of its scripts.
- Run [`wp zt doctor`](../commands/doctor.md) in CI with the plugin active. It reports each of these in a layer:
  - a listener on a hook the plugin no longer names;
  - an `#[\Override]` method with nothing to override;
  - a `HOOKS` key the plugin dropped.

`wp zt doctor --overrides` shows what each layer replaces and which copy is in effect. [`wp zt describe layers`](../commands/describe.md) lists the layers, and `describe registrations` names the layer each route, page or schedule came from.
