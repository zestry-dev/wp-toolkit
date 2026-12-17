<!--
    Generated from src/Modules/AdminPages/ModernAdminPage.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# ModernAdminPage

[Taking the full canvas](#taking-the-full-canvas) &nbsp;·&nbsp; [Adding the page's own assets](#adding-the-pages-own-assets) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

An AdminPage that gives a custom UI the whole admin canvas.

Extend this instead of `AdminPage` for a page that renders its own full-width application shell. Such a page does not use the usual WordPress `.wrap` layout.

Everything `AdminPage` offers is unchanged: title, capability, menu placement, nonce-verified POST handling, wiring, and discovery from the same `resources/admin-pages/` directory. To move an existing page here, change its `extends` clause and the `use` line that imports the class.

The difference is a CSS reset, inlined before first paint. The page never renders in the default layout and then jumps.

The reset applies only on this plugin's own pages. No other wp-admin screen is touched. It changes:

- `#wpcontent` and `#wpbody-content` lose their padding. The page starts at the viewport edge and gets the full width, collapsed sidebar included.
- The background is white, and a short page still fills the screen rather than ending in grey.
- `.wrap` and the content wrapper lose their margins, and everything inside them is `border-box`.
- `#wpfooter` is hidden.
- `#wpwrap` scrolls on its own below 782px, so a mobile layout does not trap content.

Write no wrapper markup of your own. `AdminPages` wraps whatever `render()` echoes in a `.{plugin-slug}-admin-page-content` div, the one element the reset spares.

> [!IMPORTANT]
> **Admin notices are hidden, so render your own success and failure messages.** The reset hides everything in `#wpbody-content` except your content and `#screen-meta`, and `add_settings_error()` and `admin_notices` print there. WordPress's own script moves a notice after `<hr class="wp-header-end">` or the
first `h1` or `h2` in a `.wrap`. A notice shows only if your markup has one of these elements.

## Taking the full canvas

`wp zt make page <name>` generates a file extending `AdminPage`. Changing that one word is the entire migration. Every other method behaves exactly as it did.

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
        // No .wrap and no wrapper div: the module supplies the container,
        // and a .wrap here would only have its margins reset anyway.
        echo '<div id="acme-plugin-app"></div>';
    }
};
```

## Adding the page's own assets

Override `enqueue_assets()`, which runs only while this page is being displayed. The reset is not in it, so there is no `parent::` call to make.

```php
public function enqueue_assets(): void {
    wp_enqueue_script( 'acme-plugin-dashboard' );
}
```

## You must implement

These 3 methods are abstract: a subclass that does not declare all of them will not load.

### `title()`

The page title, used for the browser tab and as the default menu label.

```php
abstract public function title(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

The module prints no heading of its own: show it in your markup, as the generated template does.

<br>

### `capability()`

The capability a user must have to see and open the page.

```php
abstract public function capability(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

<br>

### `render()`

Render the page markup. Output is echoed inside the admin wrapper.

```php
abstract public function render(): void
```

## Methods you can use

### `menu_title()`

The menu label. Defaults to the page title.

```php
public function menu_title(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

<br>

### `submenu_title()`

The label of this page's own first entry in its submenu.

```php
public function submenu_title(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

Defaults to the menu label. WordPress lists a top-level page again as the first item of its own submenu, under the menu's label. A menu called "Acme" opens onto an "Acme" item above "Settings".

Return what that item should say instead:

```php
public function submenu_title(): string {
    return __( 'Dashboard', 'acme' );
}
```

Only a top-level page reads this label. It shows once something is nested under the page. A page of yours, another plugin's page or a post type whose `show_in_menu` names this page can nest there.

<br>

### `parent()`

Where the page is placed in the admin menu.

```php
public function parent(): ParentMenu|string|null
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `ParentMenu\|string\|null` |
| **Throws** | — |

Return one of these:

- A ParentMenu case, to nest the page under a core WordPress menu.
- A fully-qualified page slug, or an existing WordPress menu slug such as `edit.php`, to nest the page under that. Build a sibling's slug with `$this->get_page_slug( 'dashboard' )`.
- Null, to use the folder-based placement. A nested file nests under the page of its top-level folder. A file at the root becomes a top-level menu.

Admin menus are two levels deep, so `dashboard/adv/tuning.php` lands under `dashboard`.

A page nested by its folder needs the folder's own page: an `index.php` inside the folder, or `<folder>.php` beside it.

- Without one, discovery throws, unless the page returns a `parent()` of its own.
- A non-null return here always overrides the folder-based placement.

<br>

### `is_hidden()`

Whether this page is reachable by URL but absent from every menu.

```php
public function is_hidden(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

Return true and the page registers like any other. `get_page_url()` builds its address, `capability()` is enforced and `handle_submit()` runs. Only the menu listing is missing.

A confirmation step, a per-item editor reached from a row action, and the far side of a redirect are examples.

```php
public function is_hidden(): bool {
    return true;
}
```

`parent()` and `position()` have no effect, and no other page may nest under this one.

<br>

### `menu()`

Which admin menu the page appears in.

```php
public function menu(): AdminMenu
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `AdminMenu` |
| **Throws** | — |

The default is the ordinary per-site admin. Return `AdminMenu::Network` for a page of the network administrator on a multisite install. A setting that applies to every site is an example:

```php
public function menu(): AdminMenu {
    return AdminMenu::Network;
}

public function capability(): string {
    return 'manage_network_options';
}
```

Pick a matching capability. `manage_options` belongs to a site administrator, and every site has one. A network page does nothing on a single-site install.

The `parent()` of a network page is limited to the sections the network menu has.

<br>

### `position()`

The menu position, or null for the default ordering.

```php
public function position(): ?int
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `?int` |
| **Throws** | — |

The module passes this value unchanged as the `$position` argument of `add_menu_page()` and `add_submenu_page()`. It registers on `admin_menu` at WordPress's default priority and offers no hook priority setting.

<br>

### `icon()`

The top-level menu icon (a dashicon class or image URL). Ignored for submenus.

```php
public function icon(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

<br>

### `enqueue_assets()`

Enqueue CSS/JS for this page. Called only when the page is being displayed.

```php
public function enqueue_assets(): void
```

<br>

### `handle_submit()`

Handle a POST submission, once its nonce and capability have passed.

```php
public function handle_submit(): void
```

Runs on `load-{$hook}`, before WordPress outputs anything, so a redirect works here. Redirect after saving.

If the handler falls through to `render()`, the current request is still the POST. A refresh then submits the form again.

<br>

### `view( $view, $data )`

Render one of this plugin's templates as this page's markup.

```php
public function view( string $view, array $data = array() ): void
```

|  | Details |
|---|---|
| **Parameters** | `$view` — A view name, relative to the views root<br>`$data` — Variables for the template |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When the views root or the view is missing |

Put the markup in `resources/views/`, not in a PHP string. Markup built by concatenation becomes hard to review long before it stops growing. `wp zt make page` writes the template next to the class.

```php
public function render(): void {
    $this->view(
        'admin-pages/settings',
        array(
            'title'      => $this->title(),
            'action'     => $this->get_page_url(),
            'nonce'      => $this->get_nonce_action(),
            'nonce_name' => $this->get_nonce_field_name(),
            'items'      => $this->items,
        )
    );
}
```

The template gets what this call passes and nothing else, so the call is the list of the template's inputs. `Views` adds one variable: `$this`, the module itself. A subview is `$this->render( 'admin-pages/-fields', array( ... ) )`.

<br>

### `set_flash( $value )`

Keep a value for the page you are about to redirect to.

```php
final public function set_flash( mixed $value ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$value` — What the next request should be told |
| **Return** | Whether it was stored; false once output has begun |
| **Throws** | — |

`handle_submit()` redirects, because a refresh of the POST would submit it again, and the redirect discards what the handler knew. A flash value survives it without going in the URL, where a bookmark would replay it:

```php
public function handle_submit(): void {
    $this->with( Options::class )->set( 'threshold', $this->threshold );
    $this->set_flash( __( 'Settings saved.', 'acme-plugin' ) );

    wp_safe_redirect( $this->get_page_url() );
    exit;
}

public function render(): void {
    $this->view( 'admin-pages/settings', array( 'notice' => $this->get_flash( '' ) ) );
}
```

An array or object comes back as itself. Anything else comes back as text: `5` as `'5'`, `true` as `'1'`, and `null` or `false` as `''`. `Cookie` encrypts the value, so the browser cannot read it.

<br>

### `get_flash( $fallback )`

Return the value the previous request flashed.

```php
final public function get_flash( mixed $fallback = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$fallback` — Returned when nothing was flashed |
| **Return** | `mixed` |
| **Throws** | — |

The value is gone from the next request on, and can be read again within this one. A refresh shows no notice for a save that already happened. `?updated=1` in the URL cannot do that.

Call it from `render()`. The module took the value on `load-{$hook}`, while a cookie could still be sent to clear it.

<br>

### `get_nonce_action()`

The nonce action string for this page's forms.

```php
final public function get_nonce_action(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

<br>

### `get_nonce_field_name()`

The name of the field this page's nonce travels in.

```php
final public function get_nonce_field_name(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `{plugin-slug}_page_nonce`, the same for every page of the plugin |
| **Throws** | — |

This is not WordPress's `_wpnonce`. A list table on the page posts its own nonce under that name. The two nonces would refuse each other.

In a form you write yourself, pass the name as the second argument of `wp_nonce_field()`.

<br>

### `nonce_field()`

Output a hidden nonce field for this page's forms.

```php
final public function nonce_field(): void
```

<br>

### `get_page_slug( $page )`

The slug, with the plugin prefix, of a page identified by its short name.

```php
final public function get_page_slug( ?string $page = null ): string
```

|  | Details |
|---|---|
| **Parameters** | `$page` — A page's own short slug (e.g. `settings`), or null for this page |
| **Return** | The `{plugin-slug}` or `{plugin-slug}_{page-slug}` identifier |
| **Throws** | — |

The AdminPages module adds the prefix, so a page never writes it. Pass no argument for this page's own slug. It comes from the page's path in the pages directory: `dashboard/settings.php` becomes `{plugin-slug}_dashboard-settings` and `dashboard/index.php` becomes `{plugin-slug}_dashboard`.

<br>

### `get_page_url( $page, $args )`

The admin URL of a page identified by its short name.

```php
final public function get_page_url( ?string $page = null, array $args = array() ): string
```

|  | Details |
|---|---|
| **Parameters** | `$page` — A page's own short slug, or null for this page<br>`$args` — Optional query arguments |
| **Return** | The page URL |
| **Throws** | — |

Pass no page for this page's own URL.

<br>

### `admin_pages()`

The AdminPages module that manages this page.

```php
final protected function admin_pages(): AdminPages
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `AdminPages` |
| **Throws** | — |

<br>

### `views()`

The `views` module this page renders through.

```php
final protected function views(): Views
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `Views` |
| **Throws** | — |

This is an accessor and not a public property, like `admin_pages()`. A public property would be part of every page's own interface, and `view()` is the method to call.

<br>

### `cookies()`

The `cookie` module this page's flash values travel in.

```php
final protected function cookies(): Cookie
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `Cookie` |
| **Throws** | — |

<br>

### `get_page_css_classname( $page )`

The BEM modifier class that scopes a rule to one page.

```php
final protected function get_page_css_classname( ?string $page = null ): string
```

|  | Details |
|---|---|
| **Parameters** | `$page` — A page's own short slug (e.g. `settings`), or null for this page |
| **Return** | The `{base}--{plugin-slug}_{page-slug}` class name |
| **Throws** | — |

The module adds this class to `<body>` on that page.

<br>

### `get_base_css_classname()`

The BEM block class shared by every page of this plugin.

```php
final protected function get_base_css_classname(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The `{plugin-slug}-admin-page` class name |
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
