<!--
    Generated from src/Modules/AdminPages/ModernAdminPage.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# ModernAdminPage

[Taking the full canvas](#taking-the-full-canvas) &nbsp;·&nbsp; [Adding the page's own assets](#adding-the-pages-own-assets) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

An AdminPage that gives a custom UI the whole admin canvas.

Extend this instead of `AdminPage` when a page renders its own full-width application shell — a JS-driven interface, a custom dashboard — rather than the usual WordPress `.wrap` layout. Everything `AdminPage` offers is unchanged: title, capability, menu placement, nonce-verified POST handling, wiring, and discovery from the same `resources/admin-pages/` directory. Adopting it is a one-word edit to an existing page's `extends` clause.

The difference is a CSS reset, inlined before first paint so the page never renders in the default layout and then jumps. It applies only while one of this plugin's own pages is displayed, and no other screen in wp-admin is touched. What it changes:

- `#wpcontent` and `#wpbody-content` lose their padding, so the page starts
at the viewport edge and gets the full width, collapsed sidebar included.
- The background is white, and a short page still fills the screen rather
than ending in grey.
- `.wrap` and the content wrapper lose their margins, and everything inside
them is `border-box`.
- `#wpfooter` is hidden.
- `#wpwrap` scrolls on its own below 782px, which stops a mobile layout
trapping content.

Write no wrapper markup of your own: `AdminPages` already wraps whatever `render()` echoes in a `.{plugin-slug}-admin-page-content` div, which is the one element the reset spares.

> [!IMPORTANT]
> **Admin notices are hidden where WordPress prints them.** Everything `#wpbody-content` holds except your content and `#screen-meta` is hidden, and that is where `add_settings_error()` and anything hooked to `admin_notices` print. WordPress's own script moves a notice into the page, after `<hr class="wp-header-end">` or the first `h1` or `h2` in a `.wrap`, so one shows only if your markup has such an element. A page that reports success or failure should render that itself, in `render()`.

## Taking the full canvas

`wp zt make page <name>` generates a file extending `AdminPage`. Changing that one word is the entire migration — every other method behaves exactly as it did.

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

The label of this page's own entry at the top of its submenu. Defaults to the menu label.

```php
public function submenu_title(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

WordPress lists a top-level page again as the first item of its own submenu, under the menu's label — so a menu called "Acme" opens onto an "Acme" item above "Settings". Return what that item should say instead:

```php
public function submenu_title(): string {
    return __( 'Dashboard', 'acme' );
}
```

Read only for a top-level page, and shown only once something is nested under it: a page of yours, a post type whose `show_in_menu` names this page, or another plugin's.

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

Return a ParentMenu case to nest under a core WordPress menu; a fully-qualified page slug — build a sibling's with `$this->get_page_slug( 'dashboard' )` rather than writing the prefix — or an existing WordPress menu slug such as `edit.php`, to nest under that; or null to use the folder-based placement (a nested file nests under its top-level folder's page — WordPress admin menus are only two levels deep, so `dashboard/adv/tuning.php` still lands under `dashboard`) or a top-level menu at the root.

A page nested by its folder needs the folder's own page to exist: an `index.php` inside the folder, or `<folder>.php` beside it. Without one, discovery throws, unless the page returns a `parent()` of its own.

An explicit non-null return here always overrides the folder-based placement.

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

For a screen nobody browses to: a confirmation step, a per-item editor reached from a row action, the far side of a redirect. Return true and the page registers exactly as any other — `get_page_url()` still builds its address, `capability()` is still enforced, `handle_submit()` still runs — but nothing lists it.

```php
public function is_hidden(): bool {
    return true;
}
```

`parent()` and `position()` stop meaning anything, since there is no menu to sit in, and no other page may nest under this one.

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

The default is the ordinary per-site admin. Return `AdminMenu::Network` for a page that belongs to the network administrator on a multisite install — settings that apply to every site, and are not a single site's to change:

```php
public function menu(): AdminMenu {
    return AdminMenu::Network;
}

public function capability(): string {
    return 'manage_network_options';
}
```

Pick the capability to match — `manage_options` is a site administrator's, and every site has one. A network page is inert on a single-site install.

The two menus hold different sections, so a network page's `parent()` is limited to those the network menu has.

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

This is the mechanism for controlling where this page sits in the admin menu: the value is passed straight through as WordPress's own `$position` argument to `add_menu_page()`/`add_submenu_page()`. The module registers on `admin_menu` at WordPress's default priority and exposes no hook-priority knob, because shifting *when* registration runs is a far blunter and less predictable way to reach the same goal than declaring the position outright, per page, here.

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

Runs on `load-{$hook}`, before WordPress has emitted anything, so a redirect from here works — which is what it is for. Falling through to `render()` instead leaves the browser's current request a POST, so a refresh resubmits.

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

The markup belongs in `resources/views/`, not in a PHP string. An admin page is mostly a form — tables, fields, notices, a second form further down — and markup assembled by concatenation stops being reviewable long before it stops growing. `wp zt make page` writes the template alongside the class, so there is one to render from the start.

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

The template gets what this call passes and nothing else — it cannot reach the page for anything the call left out. So this call *is* the list of the template's inputs, and you can read it without opening the template.

`Views` puts one thing of its own in scope: `$this`, the module itself, so a subview is `$this->render( 'admin-pages/-fields', array( ... ) )`.

<br>

### `set_flash( $value )`

Keep something for the page you are about to redirect to.

```php
final public function set_flash( mixed $value ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$value` — What the next request should be told |
| **Return** | Whether it was stored; false once output has begun |
| **Throws** | — |

`handle_submit()` redirects, because the browser's current request is still the POST and a refresh would resubmit it — and the redirect throws away everything the handler knew. This is what survives it, without going in the URL where a bookmark would replay it:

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

An array or object comes back as itself, so one carries a notice and a count together. Anything else comes back as text: `5` as `'5'`, `true` as `'1'`, and `null` or `false` as `''`. Encrypted on the way out by `Cookie`, so nothing of it is readable in the browser.

<br>

### `get_flash( $fallback )`

Take what the request before this one left, which reads only once.

```php
final public function get_flash( mixed $fallback = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$fallback` — Returned when nothing was flashed |
| **Return** | `mixed` |
| **Throws** | — |

A refresh shows no notice for a save that already happened — the thing `?updated=1` in the URL gets wrong. The value is gone from the next request on; within this one it can be read again.

Safe to call from `render()`, which is where a page wants it: the module took the value on `load-{$hook}`, while a cookie could still be sent to clear it.

<br>

### `get_nonce_action()`

The nonce action string scoping this page's forms.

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
| **Return** | `{slug}_page_nonce` |
| **Throws** | — |

Not WordPress's `_wpnonce`: a list table on the page posts its own nonce under that name, and the two would refuse each other. A form you write yourself passes it as `wp_nonce_field()`'s second argument.

<br>

### `nonce_field()`

Output a hidden nonce field for this page's forms.

```php
final public function nonce_field(): void
```

<br>

### `get_page_slug( $page )`

Full, plugin-prefixed slug for a page identified by its short name.

```php
final public function get_page_slug( ?string $page = null ): string
```

|  | Details |
|---|---|
| **Parameters** | `$page` — A page's own short slug (e.g. `settings`), or null for this page |
| **Return** | The `{plugin-slug}` or `{plugin-slug}_{page-slug}` identifier |
| **Throws** | — |

Delegates to the AdminPages module so a page never writes the plugin prefix. Pass no argument for this page's own (already-prefixed) slug, which the module resolves from its registry by deriving it from the page's path within the pages directory — `dashboard/settings.php` becomes `{plugin}-dashboard-settings` and `dashboard/index.php` becomes `{plugin}-dashboard`. The page itself stores no slug state.

This is the single spelling for a page's own identity, matching `PostType::get_post_type()` and `Taxonomy::get_taxonomy()` for the same concept.

<br>

### `get_page_url( $page, $args )`

Admin URL for a page identified by its short name.

```php
final public function get_page_url( ?string $page = null, array $args = array() ): string
```

|  | Details |
|---|---|
| **Parameters** | `$page` — A page's own short slug, or null for this page<br>`$args` — Optional query arguments |
| **Return** | The page URL |
| **Throws** | — |

Delegates to the AdminPages module. Pass no page for this page's own URL.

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

An accessor rather than a public property, matching `admin_pages()`: a property would put it on every page's own surface, which is not where it belongs when `view()` is the thing to call.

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

A BEM modifier class scoping a rule to one page: the class the module adds to `<body>` on that page.

```php
final protected function get_page_css_classname( ?string $page = null ): string
```

|  | Details |
|---|---|
| **Parameters** | `$page` — A page's own short slug (e.g. `settings`), or null for this page |
| **Return** | The `{base}--{plugin-slug}_{page-slug}` class name |
| **Throws** | — |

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

Whether this should be registered at all.

```php
public function is_enabled(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |
