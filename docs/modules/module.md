<!--
    Generated from src/Kernel/Abstracts/Module.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Module

[One that only works when called](#one-that-only-works-when-called) &nbsp;·&nbsp; [One that runs on a hook](#one-that-runs-on-a-hook) &nbsp;·&nbsp; [One that takes configuration](#one-that-takes-configuration) &nbsp;·&nbsp; [Doing something on `init`](#doing-something-on-init) &nbsp;·&nbsp; [Methods](#methods)

Base class for everything a plugin is made of.

`Path` and `Options` are modules. Each extends this class, is listed in `bootstrap.php` and is built by the plugin.

**List a module in `bootstrap.php` to create it.** Nothing else builds a module, and asking for a module that is not listed throws.

**Implement `Bootable` to have `on_boot()` run when a hook fires.** List the module under that hook key in `bootstrap.php`, not at the top level. A module without it runs only when your code calls it.

To reach another module from inside a module, call `WithPlugin::with()`:

```php
$path = $this->with( Path::class );
```

**A module has no constructor.** Get settings from the `bootstrap.php` configuration callback and other modules from `with()`.

A class with constructor arguments is a value object, not a module. Write a plain class, add `use WithPlugin` if it needs the plugin, and pass it to `$plugin->wire( $object )`.

## One that only works when called

No `Bootable`, so nothing happens until something calls it.

```php
namespace Acme\Plugin\Modules;

use Acme\Plugin\Core\Kernel\Abstracts\Module;
use Acme\Plugin\Core\Modules\Path;

class Cache extends Module {

    public function remember( string $key, callable $compute ): mixed {
        $file = $this->with( Path::class )->get_plugin_path( 'cache/' . $key );

        // ...
    }
}

// bootstrap.php
return array(
    Cache::class,
);
```

## One that runs on a hook

`on_boot()` runs once, when the hook the module is listed under fires. At the top level of the list, a `Bootable` module throws.

```php
use Acme\Plugin\Core\Kernel\Abstracts\Module;
use Acme\Plugin\Core\Kernel\Contracts\Bootable;

class Shortcode extends Module implements Bootable {

    public function on_boot(): void {
        add_shortcode( 'acme_form', array( $this, 'render' ) );
    }
}

// bootstrap.php
return array(
    'acme-plugin_loaded' => array(
        Shortcode::class,
    ),
);
```

## One that takes configuration

A bare entry is a list item. An entry with configuration is `Class::class => callback`. The callback runs after the plugin builds the module and before `on_boot()`.

`CLI::class` needs no configuration, so it stays bare.

```php
// bootstrap.php
return array(
    'init' => array(
        Cron::class => static function ( Cron $cron ): void {
            $cron->add_custom_interval( 'every_15_minutes', 900, 'Every 15 Minutes' );
        },
        CLI::class,
    ),
);
```

## Doing something on `init`

WordPress registers a post type, a block or a taxonomy on `init`. The build time of a module depends on the hook key it is listed under. The plugin fires `{slug}_loaded` when its entry file calls `run()`, so `acme-plugin_loaded` is the hook of a plugin slugged `acme-plugin`:

- Under `acme-plugin_loaded`, the module is built as the plugin file loads, before `init`.
- Under `init`, the plugin builds it on `init`.

`on_wp_init()` works under either hook key. It runs the callback on `init`, or at once when `init` has fired. A plain `add_action( 'init', ... )` would never run if the module is built after `init`.

Calling `__()` before `init` triggers a WordPress notice. `on_wp_init()` avoids it.

```php
public function on_boot(): void {
    $this->on_wp_init( function ( self $module ): void {
        register_post_type( 'acme_report', array(
            'label' => __( 'Reports', 'acme-plugin' ),
        ) );
    } );
}
```

## Methods

### `on_wp_init( $callback, $priority )`

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, applies only if `init` has not run yet |
| **Return** | — |
| **Throws** | — |

Use it where you would write `add_action( 'init', ... )`. That callback never runs when the module is built after `init`.

The callback receives the module, so a closure declared elsewhere needs no `use` to reach it:

```php
public function on_boot(): void {
    $this->on_wp_init( function ( self $module ): void {
        $module->register_widgets();
    } );
}
```

`$priority` is the WordPress hook priority. Use a higher number to run after another plugin, or after the post type your taxonomy attaches to.

**The priority applies only while `init` is still ahead.** A module built after `init` has fired runs its callback immediately, in registration order, whatever priority it asked for. Put ordering that must hold in both cases inside one callback.

<br>

### `get_plugin()`

*Inherited from [`WithPlugin`](../kernel/with-plugin.md).*

Get the plugin this class belongs to.

```php
final public function get_plugin(): Plugin
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The plugin instance |
| **Throws** | — |

<br>

### `with( $name )`

*Inherited from [`WithPlugin`](../kernel/with-plugin.md).*

Reach another module.

```php
final public function with( string $name ): object
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The module class to reach |
| **Return** | The shared instance |
| **Throws** | `ModuleException` — If it is not declared, or has not booted yet |
