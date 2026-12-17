<!--
    Generated from src/Modules/Path.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Path

Resolves paths and URLs for your plugin's files and directories.

Every location derives from the plugin's entry file.

Resource paths are contained in the plugin root:

- A leading separator is trimmed.
- A parent-directory (`..`) segment or a NUL byte is refused.
- For a file that exists, the real target, after symlinks are resolved, must
still sit inside the plugin.

So a path cannot resolve outside the plugin, even through a symlink. A refused path throws and does not return a falsy value. On the methods that offer it, pass `$allow_escape = true` to waive containment for a deliberate case.

[Adding it](#adding-it) &nbsp;·&nbsp; [Resolving paths and URLs](#resolving-paths-and-urls) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add path
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it.** `Path` is not `Bootable`, so it runs only when your code calls it and goes at the top level. `wp zt add` writes that for you. Left out, the first `with( Path::class )` throws rather than building it, which [`wp zt doctor`](../../commands/doctor.md) catches before a request does.

```php
// bootstrap.php
return array(
    Path::class,
);
```

## Resolving paths and URLs

```php
$path = $plugin->get( Path::class );

// Absolute filesystem path to a file inside the plugin:
require $path->get_plugin_path( 'resources/views/email.php' );

// Browser URL for the same plugin:
wp_enqueue_script( 'app', $path->get_plugin_url( 'assets/app.js' ) );

// The plugin's own directory inside wp-content/uploads:
$dir = $path->get_plugin_uploads_dir();

// A value kept as a PHP file OPcache holds in memory, in wp-content/<slug>/protected:
$path->put_protected_file( 'catalog', $catalog );
$catalog = $path->get_protected_file( 'catalog', array() );
```

## Changing the defaults

`Path` takes no configuration. The entry above is all it needs — reach it with `$this->with( Path::class )` from any module or discovered file, or `$plugin->get( Path::class )` from your entry file.

## Methods

### `get_plugin_url( $path, $query_args, $allow_escape )`

Get a plugin resource URL.

```php
public function get_plugin_url( string $path = '', array $query_args = array(), bool $allow_escape = false ): string
```

|  | Details |
|---|---|
| **Parameters** | `$path` — The resource path relative to the plugin directory<br>`$query_args` — Optional query arguments to append to the URL<br>`$allow_escape` — When true, skip the containment checks |
| **Return** | The full resource URL |
| **Throws** | `InvalidArgumentException` — When the path escapes the plugin root and escape is not allowed |

Builds the URL of a plugin resource, with optional query arguments:

- Each path segment is URL-encoded.
- The path must stay inside the plugin root unless you pass
`$allow_escape`.

Pass the returned URL through `esc_url()` or `esc_url_raw()` at output time.

<br>

### `get_plugin_path( $path, $allow_escape )`

Get a plugin resource file path.

```php
public function get_plugin_path( string $path = '', bool $allow_escape = false ): string
```

|  | Details |
|---|---|
| **Parameters** | `$path` — The resource path relative to the plugin directory<br>`$allow_escape` — When true, skip the containment checks |
| **Return** | The full file system path |
| **Throws** | `InvalidArgumentException` — When the path escapes the plugin root and escape is not allowed |

Builds the full file system path of a plugin resource. The path must stay inside the plugin root unless you pass `$allow_escape`.

<br>

### `plugin_file_exists( $path )`

Check if a plugin resource exists.

```php
public function plugin_file_exists( string $path = '' ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$path` — The resource path relative to the plugin directory |
| **Return** | True if the resource exists, false otherwise |
| **Throws** | `InvalidArgumentException` — When the path escapes the plugin root |

A path that escapes the plugin root throws and does not return false. This method has no `$allow_escape` option. Validate anything that came from request input before you pass it in.

<br>

### `is_plugin_dir( $path )`

Check if a plugin resource is a directory.

```php
public function is_plugin_dir( string $path = '' ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$path` — The resource path relative to the plugin directory |
| **Return** | True if the resource exists and is a directory, false otherwise |
| **Throws** | `InvalidArgumentException` — When the path escapes the plugin root |

<br>

### `get_uploads_dir()`

Get the WordPress uploads directory.

```php
public function get_uploads_dir(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The uploads directory path without trailing slash |
| **Throws** | — |

<br>

### `get_plugin_uploads_dir()`

Get the plugin-specific uploads directory.

```php
public function get_plugin_uploads_dir(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The plugin uploads directory path |
| **Throws** | `RuntimeException` — When the directory cannot be created |

Creates the directory if it does not exist.

<br>

### `get_plugin_upload_url( $path, $query_args, $allow_escape )`

Get a plugin-specific upload URL.

```php
public function get_plugin_upload_url( string $path = '', array $query_args = array(), bool $allow_escape = false ): string
```

|  | Details |
|---|---|
| **Parameters** | `$path` — The resource path relative to the plugin uploads directory<br>`$query_args` — Optional query arguments to append to the URL<br>`$allow_escape` — When true, skip the containment checks |
| **Return** | The full upload resource URL |
| **Throws** | `InvalidArgumentException` — When the path escapes the uploads directory and escape is not allowed |

Builds the URL of a resource in the plugin uploads directory:

- Each path segment is URL-encoded, as in get_plugin_url().
- The path must stay inside that directory unless you pass
`$allow_escape`.

Pass the returned URL through `esc_url()` or `esc_url_raw()` at output time.

<br>

### `get_plugin_protected_dir()`

Get the directory for files WordPress includes and no browser should load.

```php
public function get_plugin_protected_dir(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The plugin protected directory path |
| **Throws** | `RuntimeException` — When the directory cannot be created |

The path is `wp-content/<slug>/protected`, without a trailing slash. On multisite it adds a folder per site (`protected/<blog id>`), because every site of a network shares wp-content. The method creates the directory if it does not exist, with two guards:

- An `.htaccess` in `protected` that refuses every request. Apache obeys
it.
- An `index.php` holding only a comment, in each folder down to the
site's own. A server that lists directories then lists nothing.

nginx ignores `.htaccess`. There, each file exits unless WordPress loaded it, and that keeps its value from a visitor. `put_protected_file()` writes every file that way.

> [!IMPORTANT]
> **wordpress.org accepts writes to wp-content outside uploads only from plugins that need them.** Caching, backup and migration plugins qualify, and its review may refuse any other plugin. Use the protected directory only if you accept that.

<br>

### `put_protected_file( $name, $value )`

Store a value in a protected file.

```php
public function put_protected_file( string $name, mixed $value ): void
```

|  | Details |
|---|---|
| **Parameters** | `$name` — Your own name for the value. Anything goes; it is hashed<br>`$value` — Arrays, strings, numbers, booleans and null, nested |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When the name is empty, or the value holds an object, a closure or a resource<br>`RuntimeException` — When the directory or the file cannot be written |

The file is PHP that returns the value:

- OPcache keeps it in memory, and `get_protected_file()` reads it
back without unserializing.
- Arrays, strings, numbers, booleans and null, nested, come back exactly
as stored.
- A value reaches the file only through `var_export()`, so it is always
data.
- The file is written to a temporary name and renamed into place. A reader
never sees half of it.
- Where OPcache is off, each read compiles the file again. For a large
value that costs more than an option would.

The name is hashed into the file name, so it can hold anything. Every new name is a new file, so build names from a set you control.

Each read loads the whole value, so bound its size. Store what your plugin built, and not what a request sent as it arrived.

The values are not encrypted, so keep secrets such as API keys elsewhere.

> [!CAUTION]
> **Treat the protected directory as code.** Anything that can write there can run PHP on the site, so never let another tool write files there.

**A write from another process may not be seen at once.** It may come from WP-CLI, another server, or a host whose `opcache.restrict_api` blocks invalidation. PHP-FPM then keeps its cached copy until OPcache revalidates (`opcache.validate_timestamps`, `opcache.revalidate_freq`) or restarts.

<br>

### `get_protected_file( $name, $fallback )`

Read a value written by `put_protected_file()`.

```php
public function get_protected_file( string $name, mixed $fallback = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The name the value was stored under<br>`$fallback` — Returned when there is no value |
| **Return** | The stored value, or `$fallback` |
| **Throws** | `InvalidArgumentException` — When the name is empty |

Returns `$fallback` when the file is missing, does not parse, or does not hold a value written by this module.

<br>

### `has_protected_file( $name )`

Whether a value is stored under this name.

```php
public function has_protected_file( string $name ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The name the value was stored under |
| **Return** | True when a readable value is stored, whatever it is |
| **Throws** | `InvalidArgumentException` — When the name is empty |

Unlike `null !== get_protected_file()`, it tells a stored `null` from a missing file.

<br>

### `delete_protected_file( $name )`

Delete a protected file. Deleting what was never there is not an error.

```php
public function delete_protected_file( string $name ): void
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The name the value was stored under |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When the name is empty |

<br>

### `get_plugin_content_dir( $folder )`

Get the plugin-specific directory inside wp-content.

```php
public function get_plugin_content_dir( string $folder = '' ): string
```

|  | Details |
|---|---|
| **Parameters** | `$folder` — Optional folder inside wp-content to nest the plugin folder in, such as `cache` |
| **Return** | The plugin content directory path |
| **Throws** | `InvalidArgumentException` — When the parent is absolute or escapes wp-content<br>`RuntimeException` — When the directory cannot be created |

Returns `WP_CONTENT_DIR[/<parent>]/<slug>` without a trailing slash, e.g. `get_plugin_content_dir( 'cache' )` is `wp-content/cache/<slug>`. Creates the directory if it does not exist.

On multisite, unlike the uploads directory, this folder is shared by every site. If you need one per site, add a blog-id folder yourself.

> [!IMPORTANT]
> **wordpress.org accepts writes to wp-content outside uploads only from plugins that need them.** Caching, backup and migration plugins qualify. Any other plugin should write files to `get_plugin_uploads_dir()`.

**Without a `$folder`, this is the directory that holds `protected/`.** It is `wp-content/<slug>`. Pass a subfolder name, such as `cache`, for your own files, so they stay clear of `protected/`.

`$folder` must stay inside wp-content. The method throws for these, and there is no `$allow_escape` option:

- An absolute path (a leading separator or a drive letter).
- A parent-directory (`..`) segment.
- A NUL byte.

<br>

### `get_plugin_content_url( $folder, $path, $query_args, $allow_escape )`

Get a plugin-specific wp-content URL.

```php
public function get_plugin_content_url( string $folder = '', string $path = '', array $query_args = array(), bool $allow_escape = false ): string
```

|  | Details |
|---|---|
| **Parameters** | `$folder` — Optional folder inside wp-content the plugin folder sits in, such as `cache`<br>`$path` — The resource path relative to the plugin content directory<br>`$query_args` — Optional query arguments to append to the URL<br>`$allow_escape` — When true, skip the containment checks on `$path` (never on `$folder`) |
| **Return** | The full content resource URL |
| **Throws** | `InvalidArgumentException` — When the parent is absolute or escapes wp-content, or the path escapes the plugin content directory and escape is not allowed |

Builds the URL of a resource in the plugin's wp-content directory (see get_plugin_content_dir()), from `content_url()`:

- Each path segment is URL-encoded.
- The path must stay inside that directory unless you pass
`$allow_escape`.
- `$folder` must always stay inside wp-content.
- The method does not create the directory.

Pass the returned URL through `esc_url()` or `esc_url_raw()` at output time.

<br>

### `read_file_header( $file, $header )`

Read one header from a file's opening comment.

```php
public function read_file_header( string $file, string $header ): ?string
```

|  | Details |
|---|---|
| **Parameters** | `$file` — Absolute path to the file<br>`$header` — The header's name, e.g. `Version` |
| **Return** | The header's value, trimmed; null when the file does not exist or does not declare it |
| **Throws** | — |

A header is a `Name: value` line near the top of the file. It can sit in a PHP file's opening comment (`<?php // Expires: 1763380000`), a docblock, or a stylesheet's first comment.

This method calls `get_file_data()`, the function WordPress uses for `Version:` in your entry file and `Theme Name:` in a `style.css`. It reads only the first 8 KB and never runs the file.

The name match ignores case, and the first line naming it wins.

```php
$version = $path->read_file_header( $path->get_plugin_path( 'blocks/hero/style.css' ), 'Version' );
```

The path is used as given and is not resolved against the plugin root, like `include_file()`.

<br>

### `include_file( $file, $data, $scope )`

Include a PHP file, keeping both its return value and its output.

```php
public function include_file( string $file, array $data = array(), ?object $scope = null ): array
```

|  | Details |
|---|---|
| **Parameters** | `$file` — Absolute path to an existing PHP file<br>`$data` — Variables to make available to it<br>`$scope` — What `$this` is inside the file. Defaults to this module |
| **Return** | What it returned, and what it printed |
| **Throws** | — |

A PHP file that is data and not a class produces two things. PHP discards one of them, depending on how you call it:

- `include` returns what the file returned and lets its output escape to
the page.
- Output buffering keeps the output and discards the return value.

This method keeps both. `returned` is the value, and `buffer` is the output, exactly as written and not trimmed.

So one file can be a template and also say what it is called. It echoes its markup and returns `array( 'label' => __( … ) )`, a label that is translated in the file it describes.

`returned` is exactly what PHP reports. A file that returns nothing gives the integer `1`, so check the type before you read it.

Inside the file, `$this` is `$scope`, or this module when you pass none. `Views` passes itself, which makes `$this->render( … )` a subview call from inside a template.

Each key in `$data` becomes a local variable. The scope holds two names, both beginning `__include_`. Every other key arrives, `file` and `data` included.

The path is used as given and is not resolved against the plugin root. If the name came from anything but your own source, resolve and contain it first, as `Views` does.

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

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
- [`wp zt add path`](../../commands/add.md) — the command that copies it
