<!--
    Generated from src/Kernel/Layer.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Layer

A folder that adds to the plugin, replaces parts of it, or removes them.

`Plugin::add_layer()` creates it, and `Layers::get_applied()` returns the layers the plugin applied. A layer's folder mirrors the plugin's own layout: its `bootstrap.php` declares more modules, and its `resources/` holds more files.

Your config closure, given to `add_layer()`, returns the paths and modules the layer replaces or removes:

```php
array(
    'paths'   => array(
        'override' => array( 'resources/admin-pages/settings.php' ),
        'remove'   => array( 'resources/admin-pages/welcome.php' ),
    ),
    'modules' => array(
        'override' => array( CssCompiler::class => CustomCssCompiler::class ),
        'remove'   => array( WelcomeNotices::class ),
    ),
)
```

## What each list needs

- **`paths.override`** needs a file at the path in an earlier layer and in this one. A folder entry replaces the whole folder with this layer's.
- **`paths.remove`** needs a file at the path in an earlier layer, and none in this one. To replace a file, list it under `paths.override`.
- **`modules.override`** needs both classes declared under one hook key. The second class extends the first.
- **`modules.remove`** needs the class declared, and not built yet.

A `modules` entry that breaks its rule throws when the plugin starts. A `paths` entry throws when a module reads that folder.

## Constants

### `CONFIG_KEYS`

```php
const CONFIG_KEYS = array( 'paths' => array( 'override', 'remove' ), 'modules' => array( 'override', 'remove' ), );
```

The keys a config may hold: the two groups, and the two lists in each.

## Methods

### `get_name()`

Returns the layer's name.

```php
public function get_name(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

<br>

### `get_dir()`

Returns the layer's folder, absolute, without a trailing slash.

```php
public function get_dir(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

<br>

### `get_requires()`

Returns the oldest version of the plugin this layer works with, or null for any.

```php
public function get_requires(): ?string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `?string` |
| **Throws** | — |

<br>

### `get_priority()`

Returns the layer's priority. Lower comes first.

```php
public function get_priority(): int
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `int` |
| **Throws** | — |

<br>

### `get_order()`

Returns when the layer was added, counted from 0.

```php
public function get_order(): int
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `int` |
| **Throws** | — |

<br>

### `is_inside()`

Returns whether the layer's folder is inside the plugin's own folder.

```php
public function is_inside(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

A layer inside the plugin ships with it, such as `extras/`. A layer outside it belongs to another plugin, an add-on.

<br>

### `get_bootstrap_file()`

Returns the path of the layer's own `bootstrap.php`, which may not exist.

```php
public function get_bootstrap_file(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

<br>

### `get_overridden_paths()`

Returns the plugin-relative paths this layer supplies its own file for.

```php
public function get_overridden_paths(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

<br>

### `get_removed_paths()`

Returns the plugin-relative paths this layer removes.

```php
public function get_removed_paths(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

<br>

### `get_overridden_modules()`

Returns the module classes this layer redirects, each to the class replacing it.

```php
public function get_overridden_modules(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

<br>

### `get_removed_modules()`

Returns the module classes this layer removes.

```php
public function get_removed_modules(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |
