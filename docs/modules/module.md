<!--
    Generated from src/Kernel/Abstracts/Module.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Module

[One that only works when called](#one-that-only-works-when-called) &nbsp;·&nbsp; [One that runs on a hook](#one-that-runs-on-a-hook) &nbsp;·&nbsp; [One that takes configuration](#one-that-takes-configuration) &nbsp;·&nbsp; [Doing something on `init`](#doing-something-on-init) &nbsp;·&nbsp; [Methods](#methods)

Base class for everything a plugin is made of.

`Path` resolves paths, `Options` stores settings and `Ajax` binds hooks. All three extend this class, are listed in `bootstrap.php`, are built by the plugin and are reached the same way.

**List a module in `bootstrap.php` to create it.** Nothing else builds a module, and asking for a module that is not listed throws.

```php
$path = $this->with( Path::class );
```

`WithPlugin::with()` reaches another module.

**Implement `Bootable` to have `on_boot()` run when a hook fires.** List the module under that hook in `bootstrap.php`, not at the top level. A module without it runs only when your code calls it.

**Your class may not declare a constructor.** `__construct()` is `final` and takes no arguments, so the plugin builds every module as `new YourModule()`.

- Configuration comes from the callback that the `bootstrap.php` entry names.
- Dependencies come from `with()`.
- A class with constructor arguments is a value object, not a module. Write a
plain class, add `use WithPlugin` if it needs the plugin, and pass it to `$plugin->wire( $object )`.

`on_wp_init()` works under either heading. It runs the callback on `init`, or at once when `init` has fired. A plain `add_action( 'init', ... )` never runs once `init` has passed.

It also avoids `_load_textdomain_just_in_time`: a `__()` before `init` asks WordPress for translations before it can give them.

```php
public function on_boot(): void {
    $this->on_wp_init( function ( self $module ): void {
        register_post_type( 'acme_report', array(
            'label' => __( 'Reports', 'acme-plugin' ),
        ) );
    } );
}
```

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

A class entry's value is the callback that configures the module. It runs after the plugin builds the module and before `on_boot()`, so `on_boot()` can rely on what the callback set. A module that needs no configuration stays bare, as `CLI::class` does here.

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

WordPress registers a post type, a block or a taxonomy on `init`. The build time of a module depends on its heading:

- Under the plugin's loaded hook, it is built as the plugin file loads, before

```php
`init`. This holds if your entry file calls `run()` there.
- Under `init`, the plugin builds it on `init`.
```

## Methods

### `on_wp_init( $callback, $priority )`

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, honoured only while `init` is still ahead |
| **Return** | — |
| **Throws** | — |

Use it where you would write `add_action( 'init', ... )`. That callback never runs once `init` has passed, and the plugin can build a module before or after `init`.

The callback receives the module, so a closure declared elsewhere needs no `use` to reach it:

```php
public function on_boot(): void {
    $this->on_wp_init( function ( self $module ): void {
        $module->register_widgets();
    } );
}
```

`$priority` is the WordPress hook priority. Use it to order your callback against another registration on `init`. Examples are another plugin's registration and the post type that one of your taxonomies attaches to.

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
