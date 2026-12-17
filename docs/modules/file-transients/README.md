<!--
    Generated from src/Modules/FileTransients.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# FileTransients

Dependencies [`path`](../path/)

Stores values in PHP files that OPcache holds in memory.

It has the same four methods as `Transients`: `get`, `set`, `has` and `delete`. Each value is a PHP file that returns an array:

- With OPcache, the array already sits in shared memory.
- A transient of the same size is read from the database and unserialized every time.
- An example is an index of a remote catalog: large, and read often.

**Files or nothing.** Without OPcache, each file is compiled again on every request. That is slower than the transient it replaces.

The files are used only when OPcache is on and the folder is writable. Otherwise nothing is stored:

- `set()` does nothing.
- `get()` returns your fallback.
- `has()` is false.

Rebuild the value, as for any cache miss.

`is_available()` says which case you are in. `get_unavailable_reason()` says why, in a sentence you can show an administrator.

The `{slug}_file_transients_enabled` filter receives that answer and can change it. The slug keeps its dashes, as in `acme-plugin_file_transients_enabled`:

- `false` turns the files off.
- `true` uses them even without OPcache, which is slower than a transient.

The module asks once per request.

**Values:** arrays, strings, numbers, booleans and null, nested.

- They come back exactly as stored, `false` and `null` included. `has()` tells a stored `null` from a missing key.
- An object, a closure or a resource is not stored, because a file can only hold what `var_export()` writes. `_doing_it_wrong()` reports it.
- An empty key throws, as it does for `Transients`.

**No transient hooks.** `Transients` calls `set_transient()`. WordPress's own `pre_transient_{$key}`, `set_transient_{$key}` and the other hooks fire, and an object-cache plugin sees every call.

This module never calls that API. None of those hooks fire, and no object cache is involved.

**Where:** the files are in a `cache` folder inside `Path::get_plugin_protected_dir()`, which is `wp-content/<slug>/protected`. Each site of a multisite network has its own folder. A direct request for a file gets nothing, because each file exits before its value unless WordPress loaded it.

> [!CAUTION]
> **Keep secrets out of the FileTransients cache folder.** The values are not encrypted, so anyone who can read the server's files can read them. Anything that can write to the folder can run code through it, so never let another tool write there.

**A write from another process may not be seen at once.** It may come from WP-CLI, another server, or a host whose `opcache.restrict_api` blocks invalidation. PHP-FPM then keeps its cached copy until OPcache revalidates (`opcache.validate_timestamps`, `opcache.revalidate_freq`) or restarts.

> [!IMPORTANT]
> **wordpress.org accepts writes to wp-content outside uploads only from plugins that need them.** Caching, backup and migration plugins qualify, and its review may refuse any other plugin that uses this module.

**Keys come from a set you control**, such as a catalog name or a locale. Never build a key from what a request sent.

A site keeps at most `FileTransients::MAX_FILES` values. A new key past that is not stored, and with `WP_DEBUG` on, `_doing_it_wrong()` reports it.

**Treat every value as optional**, as with any transient: `flush()` or a deploy can remove it. `prune()` deletes expired files, and runs with WordPress's daily cleanup of expired transients.

[Adding it](#adding-it) &nbsp;·&nbsp; [Caching a large index](#caching-a-large-index) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add file-transients
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the hook key says when.** `FileTransients` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'acme-plugin_loaded' => array(
        FileTransients::class,
    ),
);
```

`acme-plugin_loaded` is your plugin's own action, fired at the end of `run()` once every module is built. It is `{slug}_loaded`, so a plugin slugged `acme-crm` spells it `acme-crm_loaded`. It is the earliest hook key that still has the whole plugin behind it.

## Caching a large index

```php
// Built on a miss and kept for a day. Where the files are off it is built every time.
$index = $this->with( FileTransients::class )->remember(
    'catalog',
    fn () => $this->build_index(),
    DAY_IN_SECONDS
);
```

## Changing the defaults

`FileTransients` takes no configuration. The entry above is all it needs — reach it with `$this->with( FileTransients::class )` from any module or discovered file, or `$plugin->get( FileTransients::class )` from your entry file.

## Constants

### `CACHE_FOLDER`

```php
const CACHE_FOLDER = 'cache';
```

The folder inside the plugin's protected folder that holds the files.

### `MAX_FILES`

```php
const MAX_FILES = 1000;
```

The most values one site keeps. A new key past it is not stored.

## Methods

### `on_boot()`

Delete expired files with WordPress's daily cleanup of expired transients.

```php
public function on_boot(): void
```

<br>

### `get( $key, $fallback )`

Read a stored value.

```php
public function get( string $key, mixed $fallback = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$key` — Your own key. Anything goes; it is hashed into the file name<br>`$fallback` — Returned when nothing is stored, it expired, or the files are off |
| **Return** | The stored value, or `$fallback` |
| **Throws** | `InvalidArgumentException` — When the key is empty |

<br>

### `set( $key, $value, $ttl )`

Store a value.

```php
public function set( string $key, mixed $value, int $ttl ): void
```

|  | Details |
|---|---|
| **Parameters** | `$key` — Your own key<br>`$value` — Arrays, strings, numbers, booleans and null, nested<br>`$ttl` — Seconds to keep it. 0 means no expiry; a negative number is already expired |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When the key is empty |

Nothing is stored where the files are off (`is_available()`). When the file system refuses a write, PHP raises its own warning.

<br>

### `has( $key )`

Whether a value is stored under this key.

```php
public function has( string $key ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$key` — Your own key |
| **Return** | True when something is stored and has not expired, whatever its value |
| **Throws** | `InvalidArgumentException` — When the key is empty |

Unlike `null !== get()`, it tells a stored `null` from a missing key.

<br>

### `delete( $key )`

Delete a stored value. Deleting what was never there is not an error.

```php
public function delete( string $key ): void
```

|  | Details |
|---|---|
| **Parameters** | `$key` — Your own key |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When the key is empty |

<br>

### `remember( $key, $callback, $ttl )`

Read a value, or work it out, store it and return it.

```php
public function remember( string $key, callable $callback, int $ttl ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$key` — Your own key<br>`$callback` — Works the value out. Called with no arguments<br>`$ttl` — Seconds to keep it. 0 means no expiry |
| **Return** | The stored value, or what the callback returned |
| **Throws** | `InvalidArgumentException` — When the key is empty |

The callback runs only on a miss. Whatever it returns is stored, `null` and `false` included, so "there was nothing" is remembered too.

Where the files are off, the callback runs every time and nothing is stored. The returned value is still correct.

A value the files cannot hold, a `WP_Error` among them, is returned and not stored. `set()` gives its `_doing_it_wrong()` notice. To skip storing on failure, throw from the callback.

<br>

### `flush()`

Delete every value of the current site.

```php
public function flush(): void
```

Unlike `Transients`, this class can delete everything. Its files are in a folder of their own that holds no other plugin's data.

<br>

### `prune()`

Delete the expired values of the current site.

```php
public function prune(): int
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | How many files were deleted |
| **Throws** | — |

It also deletes any other `.php` file in the folder whose first line holds no expiry. `index.php` is kept. A `.tmp-` file that an interrupted write left behind is deleted once it is an hour old.

It reads only the first line of each file, where the expiry is. A large value is never loaded to find out that it can be deleted.

<br>

### `is_available()`

Whether the files are used on this request.

```php
public function is_available(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | True when values can be stored |
| **Throws** | — |

True when OPcache is on and the folder is writable. The `{slug}_file_transients_enabled` filter can change the answer by turning the files off or forcing them on. The first call decides.

<br>

### `get_unavailable_reason()`

Why the files are off, as a sentence for an administrator.

```php
public function get_unavailable_reason(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The reason, or an empty string |
| **Throws** | — |

The string is empty when the files are on.

<br>

### `get_folder()`

The folder of the current site's files.

```php
public function get_folder(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Absolute path, without a trailing slash |
| **Throws** | `RuntimeException` — When the plugin's cache folder cannot be created |

<br>

### `get_file( $key )`

The file a key is stored in, named by the MD5 of the key.

```php
public function get_file( string $key ): string
```

|  | Details |
|---|---|
| **Parameters** | `$key` — Your own key |
| **Return** | Absolute path |
| **Throws** | `InvalidArgumentException` — When the key is empty<br>`RuntimeException` — When the plugin's cache folder cannot be created |

The hash makes any key a safe file name.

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

- [`path`](../path/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add file-transients`](../../commands/add.md) — the command that copies it
