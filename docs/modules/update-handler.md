<!--
    Generated from src/Kernel/Abstracts/UpdateHandler.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# UpdateHandler

[Writing one](#writing-one) &nbsp;·&nbsp; [Keeping the state with the rest of your settings](#keeping-the-state-with-the-rest-of-your-settings) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

Base class for work that must happen once after the plugin's code changes.

It is the counterpart to `ActivationHandler`, for the half of the lifecycle that has no WordPress hook. Extend it to run migrations, flush rewrite rules, clear a cache whose shape changed or re-add a capability.

**WordPress has no update hook.**

- `activate_{plugin}` does not fire on an update.
- `upgrader_process_complete` fires for wp.org, an uploaded zip and `wp plugin update`. The old code is still in memory then, so the work it runs belongs to the release that was replaced.
- Neither hook fires for an FTP upload.

This class compares versions instead, as WordPress does with `db_version`. It checks the `Version:` header of the loaded entry file against the version recorded when `update()` last completed. The two differ exactly when new code is running, whatever delivered it.

## When the check runs

The check runs when `bootstrap.php` builds the class, so the hook key the class is listed under is its timing.

- `wp zt make update-handler` writes `admin_init|cli_init`: the plugin builds the class on whichever of the two fires first.
- The check runs once `init` has finished, so anything registered on `init` is available to `update()`.
- An update through the WordPress updater ends in wp-admin, so the check runs on the next request.
- WP-CLI never fires `admin_init`, so `cli_init` builds the class there.
- The check runs only for a user who can `manage_options`, or under WP-CLI. `admin_init` also fires for a visitor's or a subscriber's request to `admin-ajax.php` and `admin-post.php`.

```php
// bootstrap.php
'admin_init|cli_init' => array( Update::class ),
```

An earlier hook key, such as `'plugins_loaded'`, runs the check on any request by an administrator, front end included.

The check waits in two cases:

- Under a hook key that fires before `wp_loaded`, the check waits for `wp_loaded`. Such hook keys are `cli_init`, which WP-CLI fires during `init`, and the plugin's loaded hook. By `wp_loaded`, WordPress knows the user and every `init` callback has run.
- While WordPress includes the plugin to activate it, the check waits for the next request. `update()` therefore never runs before `activate()`.

The check runs under a lock, so two requests never run the work together. A request that arrives during the update leaves without running it. The lock does not make the work faster.

## On multisite

**The check is per site and lazy.** Each site records its own version and updates itself the first time somebody opens its dashboard.

- `ActivationHandler` sets up sites the same lazy way.
- A loop over every site here would risk the timeout that `wp_is_large_network()` exists to avoid.

A site that nobody administers waits until somebody opens it. `update_site()` updates one site from a command or an action of your own. Under WP-CLI, the `cli_init` hook key has built the class before your command runs:

```php
foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
    $plugin->get( Update::class )->update_site( (int) $site_id );
}
```

> [!IMPORTANT]
> **No hook closes the gap between new code and its update work, whatever hook you choose.** Where you control deployment, run the work as a deploy step (`wp {slug} migrations run`) in maintenance mode. Elsewhere, tolerate the gap: add a column in one release and read it in the next.

## Writing one

`$previous` is null when the site has no recorded version: a fresh install, or a site that predates this handler. You cannot tell the two apart, so do work that brings a site up to date from any state.

`Migrations::run_pending()` does that. It runs the baseline on a new site and the pending migrations on an old one.

```php
namespace Acme\Plugin\Modules;

use Acme\Plugin\Core\Kernel\Abstracts\UpdateHandler;
use Acme\Plugin\Core\Modules\Migrations\Migrations;

class Update extends UpdateHandler {

    public function update( ?string $previous, string $current ): bool|\WP_Error|null {
        // False means another run holds the migration lock and nothing ran here.
        if ( ! $this->with( Migrations::class )->run_pending() ) {
            return null; // Another run is migrating; try again later.
        }

        // Version-specific work, for sites coming from before a change.
        if ( null !== $previous && version_compare( $previous, '2.0.0', '<' ) ) {
            delete_option( 'acme_plugin_legacy_cache' );
        }

        flush_rewrite_rules();

        return true;
    }
}

// bootstrap.php: `wp zt make update-handler` writes this line for you.
return array(
    'admin_init|cli_init' => array( Update::class ),
);
```

## Keeping the state with the rest of your settings

By default the class stores its state in two `wp_option` rows, written with `update_option()`. The class lives in the kernel, which every plugin gets from `wp zt init`. [`options`](../modules/options/) is a module you add, so calling it here would break the kernel in a plugin without it.

Override the two readers, the two writers and `forget_recorded_version()` to keep the state with the rest of yours. This example uses one row in its own group:

```php
public function get_recorded_version(): ?string {
    return $this->with( Options::class )->group( '_update_' )->get( 'version' );
}

protected function forget_recorded_version(): void {
    $this->with( Options::class )->group( '_update_' )->reload();
}

protected function record_version( string $version ): void {
    $options = $this->with( Options::class )->group( '_update_' );
    $options->set( 'version', $version );
    $options->save();
}
```

`get_last_error()` and `record_error()` are the same pair for the failure message.

- A group keeps this state from colliding with a setting of yours.
- The group does not autoload unless you name it in `add_autoloaded_groups()`. Name it there, because the check reads it on every admin request.

## You must implement

This one method is abstract: a subclass that does not declare it will not load.

### `update( $previous, $current )`

Does the work this release needs once.

```php
abstract public function update( ?string $previous, string $current ): bool|\WP_Error|null
```

|  | Details |
|---|---|
| **Parameters** | `$previous` — The version recorded last time, or null when this site has none<br>`$current` — The version in the entry file that is running now |
| **Return** | True when the work is done; null to try again later; false or a WP_Error to be retried with a notice |
| **Throws** | — |

The first request that notices a changed version calls it. It is not called again until the version changes once more.

**Only `true` means done.** If it returns `false` or a `WP_Error`, or throws, the plugin does not record the version. The work is retried, and every admin screen tells an administrator what went wrong.

**Return `null` for "not now".** Nothing failed, so no notice shows.

- The plugin does not record the version, and tries again once the lock's time has passed.
- A failure recorded earlier stays on screen until an attempt returns `true`.
- For example, return it when a migration run already holds its lock.

The check catches anything this method throws, because an update that threw on every request would take the admin down. A failure is retried once the lock's time has passed, not on every admin request. A second request that arrives during the update leaves without running it.

## Methods you can use

### `maybe_update()`

Runs `update()` for the current site when the running code is newer.

```php
public function maybe_update(): void
```

`on_boot()` calls it. A command or a deploy step of your own can call it too. It does not check the user, because the caller decides who may run it.

It does nothing in these cases:

- The entry file has no `Version:` header. There is nothing to compare.
- An earlier attempt failed or returned null within `get_lock_duration()`.
- Another request holds the update lock.

<br>

### `get_last_error()`

Returns what went wrong the last time an update was attempted.

```php
public function get_last_error(): ?string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The failure message |
| **Throws** | — |

The first attempt that succeeds clears it. While it is set, the site still runs code whose update work has not completed.

<br>

### `get_error_option_name()`

Returns the name of the option that holds the failure message.

```php
public function get_error_option_name(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

The message is an option and not a transient. A failed update is not a cache, and the message should still show tomorrow if nobody has fixed the problem.

<br>

### `update_site( $site_id )`

Runs the check for one site, by ID.

```php
public function update_site( int $site_id ): void
```

|  | Details |
|---|---|
| **Parameters** | `$site_id` — The site to bring up to date |
| **Return** | — |
| **Throws** | — |

It is the counterpart of `ActivationHandler::activate_site()`. It switches into the site, runs `maybe_update()` and switches back. A WP-CLI command or a network-admin action can call it, so a site updates without somebody opening its dashboard.

<br>

### `get_recorded_version()`

Returns the version recorded the last time `update()` completed.

```php
public function get_recorded_version(): ?string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `?string` |
| **Throws** | — |

It is null on a site that never recorded one. That is a fresh install, or a plugin that added this handler later.

<br>

### `get_version_option_name()`

Returns the name of the option that holds the recorded version.

```php
public function get_version_option_name(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

The option autoloads, because the check reads it on every request the hook fires on. On multisite it is per site.

<br>

### `get_lock_duration()`

Returns how long an update may run before another request treats it as abandoned.

```php
protected function get_lock_duration(): int
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Seconds; five minutes unless a subclass overrides it |
| **Throws** | — |

It is also how long a failed update waits to be retried. Set it above your longest `update()`. A second request takes over an update that runs past it, and then runs `update()` beside the first.

<br>

### `should_update( $previous, $current )`

Returns whether there is anything to do.

```php
protected function should_update( ?string $previous, string $current ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$previous` — The version recorded last time, or null when this site has none<br>`$current` — The version running now |
| **Return** | `bool` |
| **Throws** | — |

It is true in two cases:

- `version_compare()` finds the running version newer than the recorded one.
- The site recorded nothing yet.

A rollback does not run the update. The recorded version stays ahead until a release passes it again.

<br>

### `record_version( $version )`

Writes the version this site is now up to date with.

```php
protected function record_version( string $version ): void
```

|  | Details |
|---|---|
| **Parameters** | `$version` — The version to record |
| **Return** | — |
| **Throws** | — |

It is one half of the storage seam, with `get_recorded_version()`. Override both to keep the version with the rest of your plugin's state. The class docblock shows how, with the `options` module.

<br>

### `record_error( $message )`

Writes or clears the last failure message.

```php
protected function record_error( ?string $message ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — The failure, or null to clear it |
| **Return** | — |
| **Throws** | — |

It is the other half of the seam, with `get_last_error()`. Null clears the message, which a successful update does.

<br>

### `forget_recorded_version()`

Makes the next `get_recorded_version()` read the database and not the option cache.

```php
protected function forget_recorded_version(): void
```

The check reads the version again under the lock, because another request may have finished the update meanwhile. It is the third part of the storage seam: override it with the readers.

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](module.md).*

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, honored only while `init` is still ahead |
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
