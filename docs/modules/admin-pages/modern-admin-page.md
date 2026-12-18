<!--
    Generated from src/Modules/AdminPages/ModernAdminPage.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# ModernAdminPage

[Taking the full canvas](#taking-the-full-canvas) &nbsp;·&nbsp; [Adding the page's own assets](#adding-the-pages-own-assets) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [Inherited from AdminPage](#inherited-from-adminpage)

An AdminPage that gives a custom UI the whole admin canvas.

Extend this instead of `AdminPage` for a page where your own JavaScript app fills the screen. It implements `RendersCriticalStyles`, which is how the module knows to inline the reset.

Everything `AdminPage` offers is unchanged: title, capability, menu placement, nonce-verified POST handling, wiring, and discovery from the same `resources/admin-pages/` directory. To move an existing page here, change its `extends` clause and the `use` line that imports the class.

It adds a small inline CSS reset, so the page does not jump while it loads. The reset applies only on this plugin's own pages. It removes the padding and margins of wp-admin's content area and hides the footer.

The page starts at the viewport edge, with a white background.

Write no wrapper markup of your own. `AdminPages` wraps whatever `render()` echoes in a `.{plugin-slug}-admin-page-content` div, on every page, and the reset spares that div.

> [!IMPORTANT]
> **WordPress notices are hidden on this page, so render your own success and failure messages.** `add_settings_error()` and `admin_notices` print into the area that the reset hides. Use `set_flash()` for a message after saving.

## Taking the full canvas

`wp zt make page <name>` generates a file extending `AdminPage`. Change its `extends` and its `use` line. Every other method behaves as before.

```php
<?php
return new class() extends ModernAdminPage {
    public function title(): string {
        return __( 'Dashboard', 'acme-plugin' );
    }
    public function capability(): string {
        return 'manage_options';
    }
    public function render(): void {
        // Do not add .wrap or a wrapper div; the module provides the container.
        echo '<div id="acme-plugin-app"></div>';
    }
};
```

## Adding the page's own assets

Override `enqueue_assets()`, which runs only while this page is being displayed.

```php
public function enqueue_assets(): void {
    wp_enqueue_script( 'acme-plugin_dashboard' );
}
```

## Methods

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

## Inherited from AdminPage

Everything else works as on [`AdminPage`](admin-page.md). The methods are:

- `title()`
- `capability()`
- `render()`
- `menu_title()`
- `submenu_title()`
- `parent()`
- `is_hidden()`
- `menu()`
- `position()`
- `icon()`
- `enqueue_assets()`
- `handle_submit()`
- `view( $view, $data )`
- `set_flash( $value )`
- `get_flash( $fallback )`
- `get_nonce_action()`
- `get_nonce_field_name()`
- `get_form_target()`
- `nonce_field()`
- `get_page_slug( $page )`
- `get_page_url( $page, $args )`
- `admin_pages()`
- `views()`
- `cookies()`
- `get_page_css_classname( $page )`
- `get_base_css_classname()`
