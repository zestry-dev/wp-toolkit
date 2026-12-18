<!--
    Generated from src/Modules/AdminPages/AdminPages.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# AdminPages

Discovers `resources/admin-pages/` &nbsp;·&nbsp; Each file returns [`AdminPage`](admin-page.md) &nbsp;·&nbsp; Dependencies [`cookie`](../cookie/), [`path`](../path/), [`views`](../views/)

Discovers plugin admin pages and registers them in the WordPress admin menu.

The pages directory holds PHP files named after the page, such as `resources/admin-pages/settings.php`. Each file returns an AdminPage instance. On an admin request the module wires each page and registers it with the WordPress menu function that fits:

- top-level,
- a core submenu, when the page's `parent()` returns a ParentMenu case, or
- a custom parent, when `parent()` returns a page slug or a menu slug.

When the page is viewed, the module checks the page capability and then calls the page's render(). `handle_submit()` runs before any output, so a page can still redirect after saving.

[Adding it](#adding-it) &nbsp;·&nbsp; [A minimal page file](#a-minimal-page-file) &nbsp;·&nbsp; [Where the markup goes](#where-the-markup-goes) &nbsp;·&nbsp; [A form on another screen that posts to your page](#a-form-on-another-screen-that-posts-to-your-page) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Writing an AdminPage](#writing-an-adminpage) &nbsp;·&nbsp; [Related classes](#related-classes) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add admin-pages
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the hook key says when.** `AdminPages` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'acme-plugin_loaded' => array(
        AdminPages::class,
    ),
);
```

`acme-plugin_loaded` is your plugin's own action, fired at the end of `run()` once every module is built. It is `{slug}_loaded`, so a plugin slugged `acme-crm` spells it `acme-crm_loaded`. It is the earliest hook key that still has the whole plugin behind it.

## A minimal page file

You mostly write the page files this module discovers, not this class. A page such as `resources/admin-pages/settings.php` only has to return an AdminPage subclass instance. The module then:

- assigns the plugin, so `with()` reaches every module,
- derives the slug from the file path (`settings.php` becomes `acme-plugin_settings`), and
- wires up the menu entry.

```php
<?php
use Acme\Plugin\Core\Modules\AdminPages\AdminPage;

return new class() extends AdminPage {
    public function title(): string {
        return __( 'Settings', 'acme-plugin' );
    }
    public function capability(): string {
        return 'manage_options';
    }
    public function render(): void {
        $this->view(
            'admin-pages/settings',
            array(
                'title'      => $this->title(),
                'action'     => $this->get_page_url(),            // the form's target
                'nonce'      => $this->get_nonce_action(),        // the nonce's action
                'nonce_name' => $this->get_nonce_field_name(),    // the nonce field's name
                'notice'     => $this->get_flash( '' ),           // a message saved by the last request
            )
        );
    }
};
```

## Where the markup goes

Put a page's markup in a template. `wp zt make page` writes one next to the class. `AdminPage::view()` renders it through the `Views` module.

Only the keys you pass in the `render()` call are available in the template.

```php
<?php // resources/views/admin-pages/settings.php
?>
<div class="wrap">
    <h1><?php echo esc_html( $title ); ?></h1>
    <?php if ( '' !== $notice ) : ?>
        <div class="notice notice-success"><p><?php echo esc_html( $notice ); ?></p></div>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url( $action ); ?>">
        <?php wp_nonce_field( $nonce, $nonce_name ); ?>
        <?php $this->render( 'admin-pages/-fields' ); // views/admin-pages/-fields.php ?>
        <?php submit_button(); ?>
    </form>
</div>
```

To use a new name in the template, add a key to the `render()` call above. Inside a template, `$this->render()` renders another template.

## A form on another screen that posts to your page

The form's POST runs the page's `handle_submit()`, after the module checks the nonce and the capability. `get_form_target()` gives the form what it needs:

```php
$report = $this->with( AdminPages::class )->get_page( 'report' );

if ( null !== $report && current_user_can( $report->capability() ) ) {
    $target = $report->get_form_target();

    printf(
        '<form method="post" action="%s"><input type="hidden" name="%s" value="%s"><button>%s</button></form>',
        esc_url( $target['action'] ),
        esc_attr( $target['nonce_name'] ),
        esc_attr( $target['nonce_value'] ),
        esc_html__( 'New report', 'acme-plugin' )
    );
}
```

Print the form on `admin_notices` or later: before `admin_menu`, `get_page()` returns null.

## Changing the defaults

`AdminPages` takes no configuration. The entry above is all it needs — reach it with `$this->with( AdminPages::class )` from any module or discovered file, or `$plugin->get( AdminPages::class )` from your entry file.

## Writing an AdminPage

A file in `resources/admin-pages/` returns an [`AdminPage`](admin-page.md) instance, which [`wp zt make page <name>`](../../commands/make-page.md) generates.

You can also extend this specialised base in place of `AdminPage`:

- [`ModernAdminPage`](modern-admin-page.md) — an AdminPage that gives a custom UI the whole admin canvas

## Related classes

Related classes:

- [`AdminMenu`](admin-menu.md) — enum, which of WordPress's admin menus a page belongs to
- [`ParentMenu`](parent-menu.md) — enum, the built-in WordPress menus an AdminPage can be nested under
- [`RendersCriticalStyles`](renders-critical-styles.md) — interface, a page with styles that have to be inlined before first paint

## Constants

### `PAGES_ROOT`

```php
const PAGES_ROOT = 'resources/admin-pages';
```

The plugin-relative directory of page files.

## Methods

### `get_page_slug( $name )`

Build the full slug of a page, with the plugin prefix.

```php
public function get_page_slug( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The page's own name |
| **Return** | The `{plugin-slug}` or `{plugin-slug}_{page-slug}` identifier |
| **Throws** | — |

The name in the URL is the name you gave the file, joined to the plugin slug. An empty name (the root index page) gives the bare plugin slug.

Inside a page, `$this->get_page_url()` is shorter. Use these methods from another module.

Discovery throws a `DiscoveryException` for a slug that a URL could not carry, and this method does not repair it.

<br>

### `get_page_url( $name, $args )`

Build the admin URL for a page identified by its short slug.

```php
public function get_page_url( string $name, array $args = array() ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The page's own name<br>`$args` — Optional query arguments |
| **Return** | The page URL |
| **Throws** | — |

<br>

### `get_page_url_for( $full_slug, $args )`

Build the admin URL for a page identified by its full, plugin-prefixed slug.

```php
public function get_page_url_for( string $full_slug, array $args = array() ): string
```

|  | Details |
|---|---|
| **Parameters** | `$full_slug` — The full `{plugin-slug}_{page-slug}` slug<br>`$args` — Optional query arguments |
| **Return** | The page URL |
| **Throws** | — |

<br>

### `get_pages()`

All discovered pages, indexed by full plugin page slug.

```php
public function get_pages(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

<br>

### `get_page( $name )`

One of this plugin's pages, by the name of its file.

```php
public function get_page( string $name ): ?AdminPage
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The page's own name |
| **Return** | The page, or null when no page of that name was discovered |
| **Throws** | — |

`settings` for `settings.php`, `dashboard-settings` for `dashboard/settings.php`, `''` for the root `index.php`.

Pages are discovered on `admin_menu`, on admin requests only. Before that, and on other requests, it returns null.

<br>

### `get_slug_of( $page )`

The full plugin slug of a given page.

```php
public function get_slug_of( AdminPage $page ): string
```

|  | Details |
|---|---|
| **Parameters** | `$page` — The page to identify |
| **Return** | The `{plugin-slug}` or `{plugin-slug}_{page-slug}` identifier |
| **Throws** | — |

A page that is not discovered, such as one built in a test, uses its file's own name.

<br>

### `get_nonce_field_name()`

The name of the field every page's nonce travels in.

```php
public function get_nonce_field_name(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `{plugin-slug}_page_nonce` |
| **Throws** | — |

This is not WordPress's `_wpnonce`, because a `WP_List_Table` on the page posts its own nonce under that name.

<br>

### `get_discovered_pages()`

Every enabled page, keyed by its full slug, without touching the menu.

```php
public function get_discovered_pages(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | `DiscoveryException` — When a file returns the wrong value |

The pages folder of every layer is read the first time a request needs it. On an admin screen that is when the menu is built. Anywhere else, such as WP-CLI, it is the first call to this method.

<br>

### `get_flash( $fallback )`

What the request before this one flashed.

```php
public function get_flash( mixed $fallback = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$fallback` — Returned when nothing was flashed |
| **Return** | `mixed` |
| **Throws** | — |

<br>

### `get_base_css_classname()`

The BEM block class shared by every page of this plugin.

```php
final public function get_base_css_classname(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The `{plugin-slug}-admin-page` class name |
| **Throws** | — |

<br>

### `get_page_css_classname( $slug )`

A BEM modifier class scoping a rule to one page.

```php
final public function get_page_css_classname( AdminPage|string $slug ): string
```

|  | Details |
|---|---|
| **Parameters** | `$slug` — A page instance, or a slug to use verbatim |
| **Return** | The `{base}--{slug}` class name |
| **Throws** | — |

An AdminPage instance is identified by its full slug. A plain string is used as given. It is sanitized and not plugin-prefixed.

A caller may pass any identifier, even one that is not a registered page of this plugin.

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

- [`AdminPage`](admin-page.md) — what a file in `resources/admin-pages/` returns
- [`cookie`](../cookie/) — copied in alongside this one
- [`path`](../path/) — copied in alongside this one
- [`views`](../views/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add admin-pages`](../../commands/add.md) — the command that copies it
