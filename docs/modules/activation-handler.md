<!--
    Generated from src/Kernel/Abstracts/ActivationHandler.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# ActivationHandler

[Writing one](#writing-one) &nbsp;·&nbsp; [Getting the timing right](#getting-the-timing-right) &nbsp;·&nbsp; [Deactivation must not drop data](#deactivation-must-not-drop-data) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

Base class for plugin activation and deactivation lifecycle callbacks.

Extend this for installation or cleanup work — creating tables, seeding options, flushing rewrite rules on activation, and their teardown on deactivation — rather than for ordinary per-request bootstrapping. It is a `Module`, so it is declared in `bootstrap.php` like any other, and `on_boot()` is already written: it registers your `activate()` and `deactivate()` with WordPress.

**The timing constraint is about `run()`, not about how you declare it.** WordPress fires `activate_{plugin}` during the activation request, right after the plugin file loads. `register_activation_hook()` has to have been called by then, and WordPress does not re-fire a past action for a late subscriber — so a plugin whose entry file defers `run()` to `plugins_loaded` or `init` has already missed the window, and `activate()` can never run for that request.

There is no error to notice, so `on_boot()` detects the late boot and emits `_doing_it_wrong()` rather than binding a hook that will silently never fire. Deactivation is still registered, since that hook fires on a later request.

The fix is always the same: call `run()` as the entry file loads.

**On a network, activation sets up the site it runs on, and every other site sets itself up on its first request afterwards.** There is no loop over the sites, so a network of any size activates without a timeout and none is skipped. The consequence for your code: `activate()` can run on a front-end request, so it must not redirect, and must not assume wp-admin is loaded.

Deactivation has no such form, since the plugin no longer loads. A network deactivation runs `deactivate()` for every site, except on a network large enough for `wp_is_large_network()` (more than 10,000 sites), where it runs for none. Do not rely on it to clean up there.

## Writing one

`activate()` and `deactivate()` are both abstract, so neither can be forgotten. Declare it like any other module.

```php
namespace Acme\Plugin\Modules;

use Acme\Plugin\Core\Kernel\Abstracts\ActivationHandler;
use Acme\Plugin\Core\Modules\Migrations\Migrations;

class Activation extends ActivationHandler {

    public function activate( bool $network_wide ): void {
        $this->with( Migrations::class )->run_pending();
        flush_rewrite_rules();
    }

    public function deactivate( bool $network_wide ): void {
        wp_clear_scheduled_hook( 'acme-plugin-daily' );
        flush_rewrite_rules();
    }
}

// bootstrap.php
return array(
    Activation::class,
);
```

## Getting the timing right

The entry file has to run the plugin as it loads. This is the shape `wp zt init` documents, and the only one that works for activation:

```php
// acme-plugin.php
function acme_plugin(): Plugin {
    static $plugin = null;

    if ( null === $plugin ) {
        // Stored first, so a call during run() gets this same plugin.
        $plugin = ( new Plugin( __FILE__ ) )->bootstrap();
        $plugin->run();
    }

    return $plugin;
}

acme_plugin();   // <- runs now, ahead of activate_{plugin}

// Deferring that call is what breaks it. By `plugins_loaded` the
// activate_{plugin} action has already fired, so activate() never runs and
// on_boot() reports it with _doing_it_wrong():
//
//     add_action( 'plugins_loaded', 'acme_plugin' );
```

## Deactivation must not drop data

Deactivation runs whenever someone switches the plugin off, so anything it removes is removed from a site that may carry on running without it. (An update does not count: WordPress deactivates the plugin silently while it replaces the files, and no deactivation hook fires.) Undo what costs nothing to rebuild; leave anything a user would miss. Deleting a plugin for good is a separate WordPress lifecycle, and not this class's.

```php
public function deactivate( bool $network_wide ): void {
    wp_clear_scheduled_hook( 'acme-plugin-daily' );   // yes
    // $wpdb->query( 'DROP TABLE ...' );              // no -- that is uninstall's job
}
```

## You must implement

These 2 methods are abstract: a subclass that does not declare all of them will not load.

### `activate( $network_wide )`

Run plugin activation tasks for one site.

```php
abstract public function activate( bool $network_wide ): void
```

|  | Details |
|---|---|
| **Parameters** | `$network_wide` — Whether the plugin was activated network-wide |
| **Return** | — |
| **Throws** | — |

Always called with one site active, so it never has to think about networks: create your tables, seed your options, and this toolkit sees that it happens everywhere it should. On a network activation it runs for the site the activation happens on; every other site is set up on its first request after the activation, and a site created later when it is created. So it can run on a front-end request: no redirects, and nothing that assumes wp-admin is loaded. If it throws on a site's first request, the page still loads: the failure is reported as a PHP warning under `WP_DEBUG` and the site is tried again about ten minutes later.

`$network_wide` is context, not instruction: it says the plugin was activated for the whole network. Use it to seed something once rather than per site. The per-site work is the same either way.

<br>

### `deactivate( $network_wide )`

Run plugin deactivation tasks for one site.

```php
abstract public function deactivate( bool $network_wide ): void
```

|  | Details |
|---|---|
| **Parameters** | `$network_wide` — Whether the plugin was deactivated network-wide |
| **Return** | — |
| **Throws** | — |

Called with one site active, once per site on a network deactivation. A network too large for `wp_is_large_network()` is skipped: the request would time out part-way, and a site cannot do this later, since the plugin no longer loads there.

## Methods you can use

### `activate_site( $site_id )`

Run activation for one site by ID.

```php
public function activate_site( int $site_id ): void
```

|  | Details |
|---|---|
| **Parameters** | `$site_id` — The site to set up |
| **Return** | — |
| **Throws** | — |

What a WP-CLI command would call to set a site up by hand. Switches into the site, runs `activate()`, records that the site is set up for the current network activation, and switches back.

<br>

### `mark_site()`

Record that the current site is set up for the network's generation.

```php
protected function mark_site(): void
```

Writes nothing when the plugin was never network-activated.

<br>

### `is_network_active()`

Whether this plugin is active across the whole network.

```php
protected function is_network_active(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](module.md).*

Run a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, honoured only while `init` is still ahead |
| **Return** | — |
| **Throws** | — |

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
