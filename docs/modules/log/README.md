<!--
    Generated from src/Modules/Log.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Log

Writes namespaced, levelled messages to wherever WordPress sends errors.

Records go to `error_log()`, which WordPress already routes for the site. Where it ends up depends on `WP_DEBUG_LOG`.

Every line carries the plugin slug and the level. One plugin's records stay greppable in a log that other plugins also write to.

Level names follow the PSR-3 standard: `debug` up to `emergency`.

[Adding it](#adding-it) &nbsp;·&nbsp; [Recording something](#recording-something) &nbsp;·&nbsp; [Sending records somewhere else](#sending-records-somewhere-else) &nbsp;·&nbsp; [Writing records to a file](#writing-records-to-a-file) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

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
$log = $this->with( Log::class );

$log->error( 'Payment capture failed', array( 'order' => 42 ) );
// acme-plugin.ERROR: Payment capture failed {"order":42}

$log->debug( 'Raw gateway response', array( 'body' => $body ) );
```

## Sending records somewhere else

Add a writer in the module's entry in `bootstrap.php`. Every record that passes the level check reaches each writer, after it is written to `error_log()`.

```php
// bootstrap.php
Log::class => static function ( Log $log ): void {
    $log->add_writer(
        static function ( string $level, string $message, array $context ): void {
            if ( Log::LEVEL_ERROR === $level ) {
                Sentry::captureMessage( $message, $context );
            }
        }
    );
},
```

## Writing records to a file

A writer also receives the `Log` module, so it can reach other modules with `with()`. This one adds each record to a file per day in the protected directory, creating the folder when missing.

When the file cannot be written, `append_file()` throws, and `Log` writes the exception's message to `error_log()`.

```php
// bootstrap.php
Log::class => static function ( Log $log ): void {
    $log->add_writer(
        static function ( string $level, string $message, array $context, Log $log ): void {
            $path = $log->with( Path::class );

            $path->append_file(
                Str::join_path(
                    $path->get_plugin_protected_dir( 'logs' ),
                    gmdate( 'd-m-Y' ) . '-' . substr( wp_hash( 'log' ), 0, 16 ) . '.log'
                ),
                '[' . gmdate( 'H:i:s' ) . '] ' . $log->format_line( $level, $message, $context ) . "\n"
            );
        }
    );
},
```

> [!CAUTION]
> **Keep the hash in the log file's name.** Without it, anyone who guesses the URL can read the log on nginx, which ignores `.htaccess`. The hash comes from the site's salts, and a salt change starts a new file.

Other modules, such as `Cron`, report failures through the `{plugin-slug}_log` action. They work for a plugin that never added this module. When nothing listens, `Cron` falls back to `error_log()`.

You can fire the action too: `do_action( $log->get_hook(), ... )`.

## Changing the defaults

Add a callback to change what gets through, or to send records somewhere else too. By default `info` and higher are logged, and `debug` too when `WP_DEBUG` is on.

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

### `add_writer( $writer )`

Send every accepted record to a callback as well.

```php
public function add_writer( callable $writer ): void
```

|  | Details |
|---|---|
| **Parameters** | `$writer` — The callback |
| **Return** | — |
| **Throws** | — |

Call this from the module's entry in `bootstrap.php`, as its callback. The writer receives the level, the message, the context and this module: `function ( string $level, string $message, array $context, Log $log )`. It may declare only the first parameters it needs.

- Each record is written to `error_log()` first, then sent to each writer in the order they were added.
- A record below the minimum level reaches no writer.
- A record made inside a writer goes to `error_log()` only. A writer that logs cannot call itself again.
- A writer that throws does not stop the request or the other writers. The exception's message is written to `error_log()`.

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

### `format_line( $level, $message, $context )`

Build the line this module writes for a record, without a timestamp.

```php
public function format_line( string $level, string $message, array $context = array() ): string
```

|  | Details |
|---|---|
| **Parameters** | `$level` — The record's level<br>`$message` — What happened<br>`$context` — Values that make the message worth reading |
| **Return** | The line, without a line break at the end |
| **Throws** | — |

The line is the plugin slug, the level, the message and the context as JSON: `acme-plugin.ERROR: Payment failed {"order":42}`. Control characters in the message are escaped, so a line break a visitor sent cannot start a second record.

Call it from a writer that stores lines of its own. Its file then reads like the rest of the log.

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, applies only if `init` has not run yet |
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
