<!--
    Generated from src/Modules/Path.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Path

Provides utilities for accessing plugin files, directories, and URLs.

It derives all locations from the entry file held by the plugin.

Resource paths are contained within the plugin root: a leading separator is trimmed, any parent-directory (`..`) segment and any NUL byte is rejected, and for a file that exists the real (symlink-resolved) target must still sit inside the plugin — so you cannot resolve a path outside the plugin, even through a symlink. A rejected path throws rather than answering falsy; pass `$allow_escape = true` to opt out of containment for a deliberate case, on the methods that offer it.

[Adding it](#adding-it) &nbsp;·&nbsp; [Resolving paths and URLs](#resolving-paths-and-urls) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add path
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it.** `Path` does nothing until something asks, so it goes at the top level — which `wp zt add` writes for you. Left out, the first `with( Path::class )` throws rather than building it, which [`wp zt doctor`](../../commands/doctor.md) catches before a request does.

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

Constructs a full URL to a plugin resource with optional query arguments. Path components are automatically URL-encoded. The resource path is contained within the plugin root unless containment is explicitly waived. The returned URL must still pass through esc_url()/esc_url_raw() at output time.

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

Constructs a full file system path to a plugin resource. The resource path is contained within the plugin root unless containment is explicitly waived.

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

A path that escapes the plugin root throws rather than answering false, and there is no `$allow_escape` opt-out here — so validate anything that came from request input before passing it in.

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

Constructs a URL to a resource in the plugin uploads directory. Path components are URL-encoded, matching get_plugin_url(). The resource path is contained within that directory unless containment is explicitly waived. The returned URL must still pass through esc_url()/esc_url_raw() at output time.

<br>

### `get_plugin_protected_dir()`

Get the plugin's protected directory, for files WordPress includes and no browser should load.

```php
public function get_plugin_protected_dir(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The plugin protected directory path |
| **Throws** | `RuntimeException` — When the directory cannot be created |

`wp-content/<slug>/protected`, without a trailing slash, and on multisite one folder further down per site (`protected/<blog id>`), since wp-content is shared by every site of a network. Creates the directory if it does not exist, with an `.htaccess` refusing every request, which Apache obeys, and an `index.php` holding only a comment in each folder, so a server listing directories lists nothing. nginx ignores `.htaccess`; there, what keeps a file's value from a visitor is that each one exits unless WordPress loaded it, which is how `put_protected_file()` writes them.

> [!CAUTION]
> **wordpress.org accepts a plugin writing to wp-content outside uploads only when it needs to,** such as a caching, backup or migration plugin, and its review may refuse any other plugin that does. Use the protected directory only if you accept that.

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

The file is PHP returning the value, so OPcache keeps it in memory and `get_protected_file()` reads it back without unserializing anything. Arrays, strings, numbers, booleans and null, nested, come back exactly as stored. Where OPcache is off, each read compiles the file again, which for a large value costs more than an option would. The file is written to a temporary name and renamed into place, so a reader never sees half of it.

The values are not encrypted: anyone who can read the server's files can read them, so keep secrets such as API keys elsewhere. A direct web request for a file gets nothing, since each exits unless WordPress loaded it.

The name is hashed into the file name, so it may hold anything, but every new name is a new file: build names from a set you control. A value reaches the file only through `var_export()`, so it is always data. Store what your plugin built rather than what a request sent as it arrived: each read loads the whole value, so its size is yours to bound.

> [!WARNING]
> **Treat the protected directory as code.** Anything else that can write to it can run PHP on the site, so never let another tool write files there.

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

`$fallback` for a file that is missing, and equally for one that does not parse or does not hold a value written by this module.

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

Distinct from `null !== get_protected_file()`, which cannot tell a stored `null` from a missing file.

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

Unlike the uploads directory this is not per-site on multisite: every site gets the same folder, so a caller that needs one per site adds a blog-id folder itself.

> [!WARNING]
> **wordpress.org accepts this only from a plugin that needs it,** such as a caching, backup or migration plugin. Any other plugin there writes files to `get_plugin_uploads_dir()`.

`$folder` must stay inside wp-content: an absolute path (a leading separator or a drive letter), a parent-directory (`..`) segment and a NUL byte are rejected, there is no `$allow_escape` opt-out.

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

Constructs a URL to a resource in the plugin wp-content directory (see get_plugin_content_dir()), built from content_url(). Path components are URL-encoded, matching get_plugin_url(). The resource path is contained within that directory unless containment is explicitly waived; `$folder` is always contained in wp-content. Not per-site on multisite. Does not create the directory. The returned URL must still pass through esc_url()/esc_url_raw() at output time.

<br>

### `read_file_header( $file, $header )`

Read one header from a file's opening comment, the way WordPress reads a plugin's or a theme's.

```php
public function read_file_header( string $file, string $header ): ?string
```

|  | Details |
|---|---|
| **Parameters** | `$file` — Absolute path to the file<br>`$header` — The header's name, e.g. `Version` |
| **Return** | The header's value, trimmed; null when the file does not exist or does not declare it |
| **Throws** | — |

A header is a `Name: value` line near the top of the file: in a PHP file's opening comment (`<?php // Expires: 1763380000`), a docblock, or a stylesheet's first comment. This is `get_file_data()`, the function behind `Version:` in your entry file and `Theme Name:` in a `style.css`, so it reads only the first 8 KB and never runs the file.

The name is matched without regard to case, and the first line naming it wins.

```php
$version = $path->read_file_header( $path->get_plugin_path( 'blocks/hero/style.css' ), 'Version' );
```

The path is used as given and is not resolved against the plugin root, as for `include_file()`.

<br>

### `include_file( $file, $data, $scope )`

Include a PHP file, keeping both halves of what it produced.

```php
public function include_file( string $file, array $data = array(), ?object $scope = null ): array
```

|  | Details |
|---|---|
| **Parameters** | `$file` — Absolute path to an existing PHP file<br>`$data` — Variables to make available to it<br>`$scope` — What `$this` is inside the file. Defaults to this module |
| **Return** | What it returned, and what it printed |
| **Throws** | — |

A PHP file that is data rather than a class produces two things and PHP throws one of them away depending on how you call it: `include` hands back what the file returned and lets its output escape to the page, while output buffering keeps the output and discards the return. This keeps both — `returned` is the value, `buffer` is the output, exactly as written and not trimmed.

That pairing is what lets one file be a picture *and* say what it is called: a template echoes its markup and returns `array( 'label' => __( … ) )`, so the label is translated in the file it describes rather than derived from a filename, which cannot be translated at all.

`returned` is exactly what PHP reports, which for a file that returns nothing is the integer `1` — so check the type you expected before reading anything out of it.

Inside the file, `$this` is `$scope`, or this module when none is given. `Views` passes itself, which is what makes a subview `$this->render( … )` from inside a template.

Each key in `$data` becomes a local variable. Only names beginning `__include_` are reserved — the scope holds two of them and nothing else — so every ordinary key arrives, `file` and `data` included.

The path is used as given and is not resolved against the plugin root: a caller that took the name from anything but its own source should resolve and contain it first, the way `Views` does before calling here.

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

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
