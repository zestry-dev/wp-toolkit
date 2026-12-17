<!--
    Generated from src/Kernel/Abstracts/ActivationHandler.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# ActivationHandler

[Writing one](#writing-one) &nbsp;·&nbsp; [Getting the timing right](#getting-the-timing-right) &nbsp;·&nbsp; [Deactivation must not drop data](#deactivation-must-not-drop-data) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

Base class for plugin activation and deactivation callbacks.

Extend it for installation and cleanup work: creating tables, seeding options, flushing rewrite rules, and the teardown on deactivation. It is a `Module`, so you declare it in `bootstrap.php`. `on_boot()` is already written: it registers your `activate()` and `deactivate()` with WordPress.

**Call `run()` as the entry file loads.** To activate a plugin, WordPress includes its file and fires `activate_{plugin}` right after. That request has already passed `plugins_loaded` and `init`.

- If your entry file defers `run()` to `plugins_loaded` or `init`, `run()` never happens in that request. `activate()` never runs, and nothing warns you.
- Deactivation still works, because that hook fires on a later request.

**On a network, activation sets up the site it runs on. Every other site sets itself up on its first request afterwards.** No loop runs over the sites, so a network of any size activates without a timeout.

`activate()` can therefore run on a front-end request. It must not redirect or assume that wp-admin is loaded.

Activating the network again runs `activate()` again on every site, so make it safe to repeat.

A network deactivation runs `deactivate()` for every site. On a large network (`wp_is_large_network()`, more than 10,000 sites) it runs for none. Do not rely on it to clean up there.

## Writing one

`activate()` and `deactivate()` are both abstract, so you cannot forget either. Declare the class like any other module.

```php
namespace Acme\Plugin\Modules;

use Acme\Plugin\Core\Kernel\Abstracts\ActivationHandler;
use Acme\Plugin\Core\Modules\Migrations\Migrations;

class Activation extends ActivationHandler {

    public function activate( bool $network_wide ): void {
        $this->with( Migrations::class )->run_pending();
        $this->reset_rewrite_rules();
    }

    public function deactivate( bool $network_wide ): void {
        wp_clear_scheduled_hook( 'acme-plugin-daily' );
        $this->reset_rewrite_rules();
    }

    private function reset_rewrite_rules(): void {
        if ( ms_is_switched() ) {
            delete_option( 'rewrite_rules' );   // rebuilt on that site's next request
        } else {
            flush_rewrite_rules();
        }
    }
}
```

On a network, `activate()` and `deactivate()` can run inside `switch_to_blog()`. There `flush_rewrite_rules()` writes the current site's rules into the other site. Delete the `rewrite_rules` option instead, as `reset_rewrite_rules()` does.

`wp zt make activation` writes the declaration under the plugin's loaded hook:

```php
// bootstrap.php
return array(
    'acme-plugin_loaded' => array( Activation::class ),
);
```

## Getting the timing right

The entry file must run the plugin as it loads. `wp zt init` documents this shape, and it is the only one that works for activation:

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

// Deferring that call is what breaks it. WordPress includes the file to
// activate it after plugins_loaded has fired, so acme_plugin() never runs in
// that request. activate() never runs, and nothing reports it:
//
//     add_action( 'plugins_loaded', 'acme_plugin' );
```

## Deactivation must not drop data

Deactivation runs whenever someone switches the plugin off, so the site may carry on running without what you remove. Undo what costs nothing to rebuild, and leave anything a user would miss.

- An update is not a deactivation. WordPress deactivates the plugin silently while it replaces the files, and no deactivation hook fires.
- Deleting the plugin is a separate WordPress lifecycle that this class does not handle.

```php
public function deactivate( bool $network_wide ): void {
    wp_clear_scheduled_hook( 'acme-plugin-daily' );   // yes
    // $wpdb->query( 'DROP TABLE ...' );              // no -- that is uninstall's job
}
```

## You must implement

These 2 methods are abstract: a subclass that does not declare all of them will not load.

### `activate( $network_wide )`

Runs the plugin's activation tasks for one site.

```php
abstract public function activate( bool $network_wide ): void
```

|  | Details |
|---|---|
| **Parameters** | `$network_wide` — Whether the plugin was activated network-wide |
| **Return** | — |
| **Throws** | — |

One site is always active when it is called, so it never has to think about networks. On a network activation it runs for these sites:

- the site where the activation happens
- every other site, on its first request afterwards
- a site created later, when the site is created

It can run on a front-end request, so do not redirect and do not assume that wp-admin is loaded.

If it throws on a site's first request, the page still loads. The failure is reported as a PHP warning under `WP_DEBUG`, and the site is tried again about ten minutes later. If it throws for a new site, the site is still created and its first request tries again.

`$network_wide` says that the plugin was activated for the whole network. Use it to seed something once and not per site. The per-site work is the same either way.

<br>

### `deactivate( $network_wide )`

Runs the plugin's deactivation tasks for one site.

```php
abstract public function deactivate( bool $network_wide ): void
```

|  | Details |
|---|---|
| **Parameters** | `$network_wide` — Whether the plugin was deactivated network-wide |
| **Return** | — |
| **Throws** | — |

One site is active when it is called, and it is called once per site on a network deactivation. A network too large for `wp_is_large_network()` is skipped, because the request would time out part-way. A site cannot do the work later, because the plugin no longer loads there.

## Methods you can use

### `activate_site( $site_id )`

Runs activation for one site, by ID.

```php
public function activate_site( int $site_id ): void
```

|  | Details |
|---|---|
| **Parameters** | `$site_id` — The site to set up |
| **Return** | — |
| **Throws** | — |

A WP-CLI command calls it to set a site up by hand. It switches into the site, runs `activate()`, records the current network activation for the site, and switches back.

<br>

### `mark_site()`

Records that the current site is set up for the network's generation.

```php
protected function mark_site(): void
```

It writes nothing when the plugin was never network-activated.

<br>

### `is_network_active()`

Returns whether this plugin is active across the whole network.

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

Runs a callback on `init`, or immediately if `init` has already fired.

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
