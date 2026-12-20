<!--
    Generated from src/Kernel/Layers.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Layers

[Finding files in every layer](#finding-files-in-every-layer) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods)

Holds the layers of one plugin, and finds files across them.

`Plugin::get_layers()` returns it, and `Plugin::add_layer()` adds to it. The plugin's own folder is the first layer, named `BASE`.

A module that reads a folder of files asks for them here, with `find_files()`. Each layer's files then add to the plugin's own. A layer replaces or hides one of them only when its config lists the path under `paths.override` or `paths.remove`.

## The order the layers apply in

The layers apply when the plugin starts, in priority order, lower first:

- Layers with the same priority keep the order they were added in.
- A layer whose folder does not exist is ignored, such as one not deployed. `get_skipped()` does not list it.
- A name is added once. A second layer with that name is skipped.
- The constant `{SLUG}_SKIP_LAYERS` switches layers off by name, such as `define( 'ACME_PLUGIN_SKIP_LAYERS', 'extras' );`.

## A layer that cannot apply

A layer inside the plugin's folder throws a `ModuleException`. An add-on is skipped with an admin notice, and throws in plugin debug mode. So is an add-on whose config or `bootstrap.php` throws.

An add-on is also skipped whole when a later layer of the plugin contradicts one of its entries. One example is a module the add-on replaces and that layer removes.

## A part of an add-on that conflicts

Outside plugin debug mode, a part of an add-on that conflicts is left out with an admin notice. The rest of the add-on loads. These parts can be left out:

- a file the plugin or an earlier layer also has;
- a name, such as a block or a command, that an earlier layer registers;
- a `paths.override` or `paths.remove` entry that names a path it cannot act on;
- a name another plugin registered, such as a block's;
- a file this version of the plugin cannot read or place, such as an old build manifest;
- its migrations, when one throws.

Some conflicts show only when a module reads its folder. In plugin debug mode a conflict throws, and in a layer inside the plugin it always throws. `get_conflicts()` lists what was left out.

## Finding files in every layer

```php
$layers = $this->get_plugin()->get_layers();

// Every report file, from the plugin and each layer:
foreach ( $layers->find_files( 'resources/reports' ) as $name => $file ) {
    $reports[ $name ] = require $file;
}

// One template, from whichever layer has it:
$template = $layers->locate( 'resources/emails/receipt.php' );
```

## Constants

### `BASE`

```php
const BASE = 'base';
```

The name of the layer that is the plugin's own folder.

### `NAME_PATTERN`

```php
const NAME_PATTERN = '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/';
```

What a layer name may be: lowercase letters and digits, with single dashes.

## Methods

### `has( $name )`

Returns whether a layer is applied.

```php
public function has( string $name ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The layer's name |
| **Return** | `bool` |
| **Throws** | — |

Inside a layer's config closure, it is true for every layer about to be applied.

<br>

### `get_applied()`

Returns the applied layers by name, in layer order, the base layer first.

```php
public function get_applied(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

<br>

### `get_skipped()`

Returns the layers that were not applied, with the reason for each.

```php
public function get_skipped(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

<br>

### `get_conflicts()`

Returns what each applied add-on lost to a conflict, by layer name.

```php
public function get_conflicts(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The reasons, by layer name |
| **Throws** | — |

Outside plugin debug mode, a part of an add-on that conflicts is left out. The class description lists those parts. The rest of the add-on still loads.

In plugin debug mode, the conflict throws.

The reasons are translated, so ask on `init` or later.

<br>

### `get_paths( $path )`

Returns where a path sits in each layer, keyed by layer name.

```php
public function get_paths( string $path = '' ): array
```

|  | Details |
|---|---|
| **Parameters** | `$path` — A path relative to the plugin, or empty for each layer's folder |
| **Return** | Absolute paths, by layer name |
| **Throws** | `InvalidArgumentException` — When the path leaves the plugin's folder<br>`LogicException` — When layers were added and have not applied yet |

The plugin's own folder comes first, then each layer in the order they apply. A returned path may not exist.

<br>

### `get_url( $layer, $path )`

Returns the URL of a path in one layer.

```php
public function get_url( string $layer, string $path = '' ): string
```

|  | Details |
|---|---|
| **Parameters** | `$layer` — The layer's name<br>`$path` — A path relative to the layer's folder, or empty for the folder |
| **Return** | The URL, each path segment encoded |
| **Throws** | `InvalidArgumentException` — When the layer is not applied, or the path leaves its folder |

The plugin's own layer gives the plugin's URL. Another layer's URL comes from its own folder, so an add-on's files are served from the add-on.

A folder outside the plugins and must-use plugins folders gets a wrong URL. `plugins_url()` cannot point at it.

<br>

### `find_files( $dir, $extensions, $depth )`

Returns the files below a folder, combined across every layer.

```php
public function find_files( string $dir, array $extensions = array( 'php' ), int $depth = 0 ): array
```

|  | Details |
|---|---|
| **Parameters** | `$dir` — The folder, relative to the plugin<br>`$extensions` — The extensions to find, without the dot<br>`$depth` — How many folder levels to read: `1` reads `$dir` only, and `0` reads every level |
| **Return** | Absolute paths, by path relative to `$dir` |
| **Throws** | `InvalidArgumentException` — When the folder leaves the plugin's folder<br>`DiscoveryException` — When two layers have a file that no override lists, or a layer lists a path it cannot override or remove. An add-on outside plugin debug mode does not throw: its part is left out<br>`LogicException` — When layers were added and have not applied yet<br>`UnexpectedValueException` — When a folder cannot be read |

Each key is the file's path relative to `$dir`, and each value is the absolute path to load. The keys are sorted, so a leaf comes before its own folder (`a.php` before `a/b.php`).

Files and folders whose names start with `.` or `-` are private and skipped. A folder that no layer has gives an empty array.

<br>

### `locate( $path )`

Returns the file a path names, from whichever layer has it.

```php
public function locate( string $path ): ?string
```

|  | Details |
|---|---|
| **Parameters** | `$path` — A file, relative to the plugin |
| **Return** | The absolute path, or null when no layer has the file |
| **Throws** | `InvalidArgumentException` — When the path leaves the plugin's folder<br>`DiscoveryException` — When two layers have the file and no override lists it, or a layer lists it but cannot override or remove it. An add-on outside plugin debug mode does not throw: its part is left out |

A layer that lists the path under `paths.override` replaces an earlier layer's file. One that lists it under `paths.remove` hides it, and this method returns null.

<br>

### `locate_all( $path )`

Returns every layer's copy of a file, in layer order, keyed by layer name.

```php
public function locate_all( string $path ): array
```

|  | Details |
|---|---|
| **Parameters** | `$path` — A file, relative to the plugin |
| **Return** | Absolute paths, by layer name |
| **Throws** | `InvalidArgumentException` — When the path leaves the plugin's folder<br>`DiscoveryException` — When a layer lists the path but cannot override or remove it. An add-on outside plugin debug mode does not throw: its entry is left out |

The copies of one file of many entries, such as defaults, can be merged. Merge them in the returned order, so a later layer's values win. `Arr::replace_recursive()` does that.

Two layers may have the file without `paths.override`. A layer that lists it under `paths.override` drops the earlier copies. One that lists it under `paths.remove` drops them and adds none.

<br>

### `choose_layer( $path, $copies )`

Returns which layer's copy of a path is used, given the layers that have one.

```php
public function choose_layer( string $path, array $copies ): ?string
```

|  | Details |
|---|---|
| **Parameters** | `$path` — A file or folder, relative to the plugin<br>`$copies` — What each layer has there, by layer name. The value names it in an error message |
| **Return** | The layer whose copy is used, or null when one removed it |
| **Throws** | `DiscoveryException` — When two layers have it and no override lists it, or a layer lists it but cannot override or remove it |

The path can name a thing that is not a file, such as a row of a build manifest. `Assets` asks it about `build/shared/{name}`, once for each package that two layers build.

<br>

### `settle_name_clash( $kept, $other, $name )`

Picks the file to keep when two files of different layers reach one name.

```php
public function settle_name_clash( string $kept, string $other, string $name ): ?string
```

|  | Details |
|---|---|
| **Parameters** | `$kept` — The file found first, absolute<br>`$other` — The file reaching the same name, absolute<br>`$name` — The name both reach, for the warning |
| **Return** | The file to keep, or null when the module should throw |
| **Throws** | — |

A module asks this before it throws for two files with one name. One example is `reports.php` and `reports/index.php` for one admin page.

Outside plugin debug mode, an add-on's file is left out for the plugin's. A later add-on's is left out for an earlier one's. The add-on's other files still load.

<br>

### `give_way( $file )`

Returns whether an add-on's file is left out, and records it.

```php
public function give_way( string $file ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$file` — The file, absolute |
| **Return** | True when the module should leave the file out and carry on |
| **Throws** | — |

A module asks this before it throws for a file it cannot use, such as a build manifest. Only an add-on outside plugin debug mode is left out.

<br>

### `give_way_layer( $name, $reason )`

Returns whether an add-on's failed step is passed over, and records it.

```php
public function give_way_layer( string $name, string $reason ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The layer's name<br>`$reason` — What failed, for the add-on's developer |
| **Return** | True when the module should carry on without that layer's step |
| **Throws** | — |

A module asks this before it throws for work a whole layer does, such as running its migrations. Only an add-on outside plugin debug mode is passed over.
