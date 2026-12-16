<!--
    Generated from src/Modules/SiteHealth/SiteHealth.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# SiteHealth

Discovers `resources/health-checks/`, `resources/debug-sections/` &nbsp;·&nbsp; Each file returns [`HealthCheck`](health-check.md), [`DebugSection`](debug-section.md) &nbsp;·&nbsp; Dependencies [`path`](../path/)

Puts your plugin on WordPress's Site Health screen.

Two directories, one per tab. A file in `resources/health-checks/` returns a `HealthCheck` and appears on **Status** with a verdict; a file in `resources/debug-sections/` returns a `DebugSection` and appears on **Info** as a panel of values, with no verdict. In both, the filename is the identifier: `api-key.php` becomes `{plugin-slug}_api-key`.

This is the supported way to see a site you cannot log into. A user copies the report into a support ticket, so a check that reports "the API key is missing" — or a panel listing which of your settings are set — answers the first question you were going to ask anyway.

Checks run on the Site Health screen and on the weekly cron behind it, so keep them quick and free of side effects.

[Adding it](#adding-it) &nbsp;·&nbsp; [A health check](#a-health-check) &nbsp;·&nbsp; [A debug section](#a-debug-section) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Writing a HealthCheck](#writing-a-healthcheck) &nbsp;·&nbsp; [Writing a DebugSection](#writing-a-debugsection) &nbsp;·&nbsp; [Related classes](#related-classes) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add site-health
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the heading says when.** `SiteHealth` acts the moment it is built, so it goes under the hook it acts on — which `wp zt add` writes for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'acme_plugin_loaded' => array(
        SiteHealth::class,
    ),
);
```

`acme_plugin_loaded` is your plugin's own action, fired at the end of `run()` once every module is built — `{slug}_loaded`, so a plugin slugged `acme-crm` spells it `acme_crm_loaded`. It is the earliest heading that still has the whole plugin behind it.

## A health check

```php
// resources/health-checks/api-key.php
return new class extends HealthCheck {

    public function label(): string {
        return __( 'Acme API key', 'acme-plugin' );
    }

    public function run(): array {
        return $this->good( __( 'Your API key is set.', 'acme-plugin' ) );
    }
};
```

## A debug section

```php
// resources/debug-sections/status.php
return new class extends DebugSection {

    public function label(): string {
        return __( 'Acme', 'acme-plugin' );
    }

    public function fields(): array {
        return array(
            'mode' => array(
                'label' => __( 'Mode', 'acme-plugin' ),
                'value' => __( 'Live', 'acme-plugin' ),
                'debug' => 'live',
            ),
        );
    }
};
```

## Changing the defaults

`SiteHealth` takes no configuration. The entry above is all it needs — reach it with `$this->with( SiteHealth::class )` from any module or discovered file, or `$plugin->get( SiteHealth::class )` from your entry file.

## Writing a HealthCheck

A file in `resources/health-checks/` returns a [`HealthCheck`](health-check.md) instance, which [`wp zt make health-check <name>`](../../commands/make-health-check.md) generates.

## Writing a DebugSection

A file in `resources/debug-sections/` returns a [`DebugSection`](debug-section.md) instance, which [`wp zt make debug-section <name>`](../../commands/make-debug-section.md) generates.

## Related classes

Shipped with this module, and written against directly:

- [`BadgeColor`](badge-color.md) — enum, the colour of the category badge beside a check's label

## Constants

### `CHECKS_ROOT`

```php
const CHECKS_ROOT = 'resources/health-checks';
```

Where checks are discovered, relative to the plugin root.

### `SECTIONS_ROOT`

```php
const SECTIONS_ROOT = 'resources/debug-sections';
```

Where debug sections are discovered, relative to the plugin root.

## Methods

### `get_discovered_checks()`

Every discovered check, keyed by the identifier it registers under.

```php
public function get_discovered_checks(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Wired instances keyed by identifier |
| **Throws** | `DiscoveryException` — When a file returns the wrong value |

<br>

### `get_discovered_sections()`

Every discovered debug section, keyed by the identifier it registers under.

```php
public function get_discovered_sections(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Wired instances keyed by identifier |
| **Throws** | `DiscoveryException` — When a file returns the wrong value |

<br>

### `get_id_of( $item )`

A check's or section's identifier, from the file it was discovered in.

```php
public function get_id_of( HealthCheck|DebugSection $item ): string
```

|  | Details |
|---|---|
| **Parameters** | `$item` — The instance to look up |
| **Return** | `string` |
| **Throws** | `InvalidArgumentException` — When the instance was not discovered by this module |

<br>

### `get_check_id( $name )`

The identifier a check file registers under.

```php
public function get_check_id( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The check's local name — its filename without `.php` |
| **Return** | `string` |
| **Throws** | — |

Namespaced to the plugin, since `site_status_tests` is one array shared by every plugin on the site. Your slug and the filename are joined with an underscore, both as written, so `api-key.php` gives `{plugin-slug}_api-key`.

<br>

### `get_section_id( $name )`

The identifier a debug section file registers under.

```php
public function get_section_id( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The section's local name — its filename without `.php` |
| **Return** | `string` |
| **Throws** | — |

Namespaced the same way, and for the same reason: `debug_information` is one array shared by every plugin. `status.php` gives `{plugin-slug}_status`.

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

- [`HealthCheck`](health-check.md) — what a file in `resources/health-checks/` returns
- [`DebugSection`](debug-section.md) — what a file in `resources/debug-sections/` returns
- [`path`](../path/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add site-health`](../../commands/add.md) — the command that copies it
