<!--
    Generated from src/Modules/SiteHealth/HealthCheck.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# HealthCheck

[A check](#a-check) &nbsp;·&nbsp; [Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

One check on the Site Health screen.

A file in `resources/health-checks/` returns one of these. Its filename is the check's identifier. For plugin `acme-plugin`, `api-key.php` becomes `acme-plugin_api-key`.

If you rename the file, the id changes. Code that unhooked the old id stops working.

`run()` returns the result of one of three helpers:

| Helper | Meaning |
| --- | --- |
| `good()` | Everything is as it should be. |
| `recommended()` | Worth improving, but nothing is broken. |
| `critical()` | Something is broken and the user should act. |

## A check

Reach any module with `$this->with( … )`, so the check reads real state rather than guessing. This one reads a setting from [`Options`](../options/README.md).

`$description` and `$actions` are printed as HTML on the administrator's Site Health screen. Escape with `esc_html()` anything you did not write yourself: a stored setting, a remote response or an error message. Escape a link's address with `esc_url()`, as the example does.

```php
use Acme\Plugin\Core\Modules\SiteHealth\HealthCheck;
use Acme\Plugin\Core\Modules\Options;

return new class extends HealthCheck {

    public function label(): string {
        return __( 'Acme API key', 'acme-plugin' );
    }

    public function run(): array {
        $options = $this->with( Options::class );

        if ( '' !== (string) $options->get( 'api_key', '' ) ) {
            return $this->good( __( 'Your API key is set.', 'acme-plugin' ) );
        }

        return $this->critical(
            __( 'Acme cannot reach its API without a key, so nothing will sync.', 'acme-plugin' ),
            sprintf(
                '<a href="%s">%s</a>',
                esc_url( admin_url( 'admin.php?page=acme-settings' ) ),
                esc_html__( 'Add your API key', 'acme-plugin' )
            )
        );
    }
};
```

## Generated starting point

[`wp zt make health-check <name>`](../../commands/make-health-check.md) writes this file:

```php
<?php
/**
 * example health check.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\SiteHealth\HealthCheck;
// use Acme\Plugin\Core\Modules\SiteHealth\BadgeColor;

return new class() extends HealthCheck {

	// The test id is this file's name: {plugin-slug}_example. If you rename the
	// file, it registers a different test.
	//
	// A filter or mu-plugin that removed the old test no longer removes
	// anything.

	// The name shown for this check on the Site Health screen.
	public function label(): string {
		return \__( 'Example', 'acme-plugin' );
	}

	// The check itself. Return good(), recommended() or critical(). Each takes a
	// sentence that says what the check found. It can also take some HTML that
	// links to where the problem is fixed.
	//
	// Both are printed as HTML on the administrator's screen. Escape anything you
	// did not write with esc_html(), such as a stored setting, a remote response
	// or an error message. Escape a link's address with esc_url().
	//
	// This runs on the Site Health screen and on the weekly cron behind it. Keep
	// it fast and free of side effects. Reach any declared module with
	// `$this->with( Options::class )`.
	public function run(): array {
		return $this->good( \__( 'Everything looks fine.', 'acme-plugin' ) );
	}

	// The category this check is filed under, and the color beside it. The
	// default is your plugin's name, which groups your checks together. Return one
	// of WordPress's own categories instead, such as 'Performance'.
	//
	// public function badge_label(): string {
	//     return \__( 'Performance', 'acme-plugin' );
	// }
	//
	// public function badge_color(): BadgeColor {
	//     return BadgeColor::Purple;
	// }
};
```

## Constants

### `STATUS_GOOD`

```php
const STATUS_GOOD = 'good';
```

Everything is as it should be.

### `STATUS_RECOMMENDED`

```php
const STATUS_RECOMMENDED = 'recommended';
```

Worth improving, but nothing is broken.

### `STATUS_CRITICAL`

```php
const STATUS_CRITICAL = 'critical';
```

Something is broken and the user should act.

## You must implement

These 2 methods are abstract: a subclass that does not declare all of them will not load.

### `label()`

The name shown for this check on the Site Health screen.

```php
abstract public function label(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | A short, translated label |
| **Throws** | — |

<br>

### `run()`

Run the check.

```php
abstract public function run(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The result, as WordPress expects it |
| **Throws** | — |

Keep it fast and free of side effects. Return `good()`, `recommended()` or `critical()`.

## Methods you can use

### `get_id()`

The identifier this check is registered under.

```php
final public function get_id(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

Your filename with the plugin slug prefixed, as in the class description. Use it to unhook this check from the `site_status_tests` filter. The Site Health Info report shows this name.

<br>

### `badge_label()`

The label of the badge beside this check.

```php
public function badge_label(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | A short, translated badge label |
| **Throws** | — |

WordPress shows the badge as a colored pill on the Status tab, for a category such as `Performance`. The default is your plugin's name, which groups your checks and tells a reader whose check failed.

Override it to use a WordPress category such as `Security`.

<br>

### `badge_color()`

The color of the badge. See `badge_label()`.

```php
public function badge_color(): BadgeColor
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `BadgeColor` |
| **Throws** | — |

<br>

### `site_health()`

The module that discovered this check.

```php
final protected function site_health(): SiteHealth
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `SiteHealth` |
| **Throws** | — |

<br>

### `good( $description, $actions )`

Nothing to do. Returns the result array for `run()` to return.

```php
protected function good( string $description, string $actions = '' ): array
```

|  | Details |
|---|---|
| **Parameters** | `$description` — What is fine, in a sentence. Printed as HTML: escape what you did not write<br>`$actions` — Optional HTML, usually a link. Escaped by you |
| **Return** | `array` |
| **Throws** | — |

<br>

### `recommended( $description, $actions )`

Worth improving, but nothing is broken.

```php
protected function recommended( string $description, string $actions = '' ): array
```

|  | Details |
|---|---|
| **Parameters** | `$description` — What could be better, in a sentence. Printed as HTML: escape what you did not write<br>`$actions` — Optional HTML, usually a link to where to fix it. Escaped by you |
| **Return** | `array` |
| **Throws** | — |

<br>

### `critical( $description, $actions )`

Something is broken and the user should act.

```php
protected function critical( string $description, string $actions = '' ): array
```

|  | Details |
|---|---|
| **Parameters** | `$description` — What is wrong and what it costs, in a sentence. Printed as HTML: escape what you did not write<br>`$actions` — Optional HTML, usually a link to where to fix it. Escaped by you |
| **Return** | `array` |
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

<br>

### `is_enabled()`

*Inherited from [`WithEnablement`](../../kernel/with-enablement.md).*

Returns whether this file registers.

```php
public function is_enabled(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |
