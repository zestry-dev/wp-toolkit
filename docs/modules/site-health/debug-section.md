<!--
    Generated from src/Modules/SiteHealth/DebugSection.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# DebugSection

[A section](#a-section) &nbsp;·&nbsp; [Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

One panel on the Site Health *Info* tab.

A file in `resources/debug-sections/` returns one of these. Its filename is the section's identifier: for plugin `acme-plugin`, `status.php` becomes `acme-plugin_status`. This page calls a section a panel.

A `HealthCheck` has a verdict (good, recommended or critical). A panel has none. It lists your plugin's current state.

The tab's "Copy site info to clipboard" button copies every panel. The user pastes the result into a support ticket.

## A section

`fields()` is keyed by field id, any string you choose. Each field needs a translated `label` and a `value`. The `debug` key is what the copied text says instead of the value.

Reach any module with `$this->with( … )`, so the section reports real state.

```php
use Acme\Plugin\Core\Modules\Options;
use Acme\Plugin\Core\Modules\SiteHealth\DebugSection;

return new class extends DebugSection {

    public function label(): string {
        return __( 'Acme', 'acme-plugin' );
    }

    public function fields(): array {
        $options = $this->with( Options::class );
        $has_key = '' !== (string) $options->get( 'api_key', '' );

        return array(
            'api_key' => array(
                'label' => __( 'API key', 'acme-plugin' ),
                'value' => $has_key ? __( 'Set', 'acme-plugin' ) : __( 'Missing', 'acme-plugin' ),
                'debug' => $has_key ? 'set' : 'missing',
            ),
            'last_sync' => array(
                'label' => __( 'Last sync', 'acme-plugin' ),
                'value' => (string) $options->get( 'last_sync', __( 'Never', 'acme-plugin' ) ),
            ),
        );
    }
};
```

## Generated starting point

[`wp zt make debug-section <name>`](../../commands/make-debug-section.md) writes this file:

```php
<?php
/**
 * example debug section.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\SiteHealth\DebugSection;

return new class() extends DebugSection {

	// The section id is this file's name: {plugin-slug}_example. Users do not
	// see it, but any code that filters `debug_information` by that key does.

	// The heading shown above this panel on Site Health -> Info.
	public function label(): string {
		return \__( 'Example', 'acme-plugin' );
	}

	// The values the panel lists, keyed by field id. Each needs a translated
	// label and a value. Add 'debug' for a short, untranslated version, which
	// goes into the text a user copies into a support ticket.
	//
	// Reach any declared module with `$this->with( Options::class )`.
	public function fields(): array {
		return array(
			'version' => array(
				'label' => \__( 'Version', 'acme-plugin' ),
				'value' => $this->get_plugin()->get_version(),
			),
		);
	}

	// A sentence under the heading, for when the labels need explaining.
	//
	// public function description(): string {
	//     return \__( 'What this plugin is currently doing.', 'acme-plugin' );
	// }

	// Keep one field out of the copied text with 'private' => true in the field
	// above, or the whole panel with this method. The screen still shows the
	// value either way, so never put a credential in a panel.
	//
	// public function is_private(): bool {
	//     return true;
	// }
};
```

## You must implement

These 2 methods are abstract: a subclass that does not declare all of them will not load.

### `label()`

The heading shown above this panel.

```php
abstract public function label(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | A short, translated label — usually your plugin's name |
| **Throws** | — |

<br>

### `fields()`

The values this panel lists.

```php
abstract public function fields(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

Keyed by field id, in the shape WordPress reads:

```php
return array(
    'api_key' => array(
        'label'   => __( 'API key', 'acme-plugin' ),
        'value'   => __( 'Set', 'acme-plugin' ),
        'debug'   => 'set',  // optional: what the copied text says
        'private' => false,  // optional: true keeps it out of the copy
    ),
);
```

- `label` and `value` are required. A `value` may be an array of `name => value` pairs, which is rendered as a list of pairs.
- `debug` replaces the value in the copied text. Use a short English value, because support reads the pasted text and the user may use another language.

> [!CAUTION]
> **`private` does not hide a value.** The administrator still sees it on screen, and `private` only leaves it out of the copied text. Never put a credential in a field.

To keep a whole panel out of the copy, see `is_private()`.

## Methods you can use

### `get_id()`

The identifier this section is registered under.

```php
final public function get_id(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

Your filename with the plugin slug prefixed, as in the class description. Code that filters WordPress's `debug_information` can find the panel by this key. Users do not see it.

<br>

### `description()`

A sentence under the heading, explaining what the panel is.

```php
public function description(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

Rendered inside a paragraph, so inline HTML only. Empty by default.

<br>

### `show_count()`

Whether to show the number of fields beside the heading. Default false.

```php
public function show_count(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

<br>

### `is_private()`

Whether to leave the whole panel out of the copied text.

```php
public function is_private(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

The panel stays on screen. Default false.

<br>

### `site_health()`

The module that discovered this section.

```php
final protected function site_health(): SiteHealth
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `SiteHealth` |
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
