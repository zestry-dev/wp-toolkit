<!--
    Generated from src/Modules/Log.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Log

Writes namespaced, levelled messages to wherever WordPress sends errors.

Records go to `error_log()`, which WordPress already routes for the site. `WP_DEBUG_LOG` decides whether that is `wp-content/debug.log`, a path of the site's choosing, or the server's own error log.

Every line carries the plugin slug and the level. One plugin's records stay greppable in a log that other plugins also write to.

The levels are PSR-3's names. The PSR-3 interface is not implemented.

[Adding it](#adding-it) &nbsp;·&nbsp; [Recording something](#recording-something) &nbsp;·&nbsp; [Sending records somewhere else](#sending-records-somewhere-else) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add log
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the hook key says when.** `Log` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'acme-plugin_loaded' => array(
        Log::class,
    ),
);
```

`acme-plugin_loaded` is your plugin's own action, fired at the end of `run()` once every module is built. It is `{slug}_loaded`, so a plugin slugged `acme-crm` spells it `acme-crm_loaded`. It is the earliest hook key that still has the whole plugin behind it.

## Recording something

The context array holds the values that make a message worth reading. It is JSON-encoded onto the line, so it lands in the log with the message.

```php
$log = $plugin->get( Log::class );

$log->error( 'Payment capture failed', array( 'order' => 42 ) );
// acme-plugin.ERROR: Payment capture failed {"order":42}

$log->debug( 'Raw gateway response', array( 'body' => $body ) );
```

## Sending records somewhere else

There is no hook to attach to, because this file belongs to your plugin. Edit `write()`, and every record goes wherever it says. Add to the method and do not replace it, or the records you did not name are no longer written.

```php
private function write( string $level, string $message, array $context = array() ): void {
    if ( self::LEVEL_ERROR === $level ) {
        Sentry::captureMessage( $message, $context );
    }

    // Leave the rest of the method as it is, so every record still
    // reaches error_log() as well.
}
```

The one hook this module binds is for its siblings, not for extension:

- `Cron` announces a failed event on a `{plugin-slug}_log` action.
- `Cron` names a hook and not a class, so it works for a plugin that never added this module.
- When nothing listens, `Cron` falls back to `error_log()`.

## Changing the defaults

Add a callback only to change what gets through. Everything at `info` and above is logged by default, plus `debug` when `WP_DEBUG` is on.

```php
// bootstrap.php
return array(
    'acme-plugin_loaded' => array(
        Log::class => static function ( Log $log ): void {
            $log->set_min_level( Log::LEVEL_WARNING );
        },
    ),
);
```

## Constants

### `LEVEL_EMERGENCY`

```php
const LEVEL_EMERGENCY = 'emergency';
```

The system is unusable.

### `LEVEL_ALERT`

```php
const LEVEL_ALERT = 'alert';
```

Action must be taken immediately.

### `LEVEL_CRITICAL`

```php
const LEVEL_CRITICAL = 'critical';
```

Critical conditions.

### `LEVEL_ERROR`

```php
const LEVEL_ERROR = 'error';
```

A runtime error that does not need immediate action.

### `LEVEL_WARNING`

```php
const LEVEL_WARNING = 'warning';
```

An exceptional occurrence that is not an error.

### `LEVEL_NOTICE`

```php
const LEVEL_NOTICE = 'notice';
```

A normal but significant event.

### `LEVEL_INFO`

```php
const LEVEL_INFO = 'info';
```

An interesting event.

### `LEVEL_DEBUG`

```php
const LEVEL_DEBUG = 'debug';
```

Detailed debugging information.

### `HOOK`

```php
const HOOK = 'log';
```

The action name sibling modules announce their failures on, without the plugin slug. A record made through this module's own methods does not use it: `log()` writes directly.

## Methods

### `set_min_level( $level )`

Set the least severe level that gets written.

```php
public function set_min_level( string $level ): void
```

|  | Details |
|---|---|
| **Parameters** | `$level` — One of this class's `LEVEL_*` constants |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When the level is not one this module knows |

Call this from the module's entry in `bootstrap.php`, as its callback. A record below the given level is dropped before it is written, so it costs nothing.

<br>

### `emergency( $message, $context )`

The system is unusable.

```php
public function emergency( string $message, array $context = array() ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — What happened<br>`$context` — Values that make the message worth reading |
| **Return** | — |
| **Throws** | — |

<br>

### `alert( $message, $context )`

Action must be taken immediately.

```php
public function alert( string $message, array $context = array() ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — What happened<br>`$context` — Values that make the message worth reading |
| **Return** | — |
| **Throws** | — |

<br>

### `critical( $message, $context )`

A critical condition.

```php
public function critical( string $message, array $context = array() ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — What happened<br>`$context` — Values that make the message worth reading |
| **Return** | — |
| **Throws** | — |

<br>

### `error( $message, $context )`

A runtime error that does not need immediate action.

```php
public function error( string $message, array $context = array() ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — What happened<br>`$context` — Values that make the message worth reading |
| **Return** | — |
| **Throws** | — |

<br>

### `warning( $message, $context )`

An exceptional occurrence that is not an error.

```php
public function warning( string $message, array $context = array() ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — What happened<br>`$context` — Values that make the message worth reading |
| **Return** | — |
| **Throws** | — |

<br>

### `notice( $message, $context )`

A normal but significant event.

```php
public function notice( string $message, array $context = array() ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — What happened<br>`$context` — Values that make the message worth reading |
| **Return** | — |
| **Throws** | — |

<br>

### `info( $message, $context )`

An interesting event.

```php
public function info( string $message, array $context = array() ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — What happened<br>`$context` — Values that make the message worth reading |
| **Return** | — |
| **Throws** | — |

<br>

### `debug( $message, $context )`

Detailed debugging information.

```php
public function debug( string $message, array $context = array() ): void
```

|  | Details |
|---|---|
| **Parameters** | `$message` — What happened<br>`$context` — Values that make the message worth reading |
| **Return** | — |
| **Throws** | — |

Written only when `WP_DEBUG` is on, unless `set_min_level()` sets a level.

<br>

### `log( $level, $message, $context )`

Record something at a level decided at runtime.

```php
public function log( string $level, string $message, array $context = array() ): void
```

|  | Details |
|---|---|
| **Parameters** | `$level` — One of this class's `LEVEL_*` constants<br>`$message` — What happened<br>`$context` — Values that make the message worth reading |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When the level is not one this module knows |

The level-named methods all call this. Call it directly when the level is computed at runtime, for example from an exception's severity.

<br>

### `get_hook()`

The action name sibling modules announce their failures on, namespaced to the plugin.

```php
public function get_hook(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The action name, e.g. `acme-plugin_log` |
| **Throws** | — |

The name is your slug, an underscore and `log`: the plugin `acme-plugin` gets `acme-plugin_log`. Call this method to get the hook this module listens to, and do not compose the name yourself: `do_action( $log->get_hook(), ... )`.

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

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

*Inherited from [`WithPlugin`](../../kernel/with-plugin.md).*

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

*Inherited from [`WithPlugin`](../../kernel/with-plugin.md).*

Reach another module.

```php
final public function with( string $name ): object
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The module class to reach |
| **Return** | The shared instance |
| **Throws** | `ModuleException` — If it is not declared, or has not booted yet |

## See also

- [`Module`](../module.md) — what every module inherits
- [`wp zt add log`](../../commands/add.md) — the command that copies it
