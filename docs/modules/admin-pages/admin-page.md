<!--
    Generated from src/Modules/AdminPages/AdminPage.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# AdminPage

[Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

Base class for a file-based WordPress admin page.

A page describes itself (title, capability, placement) and renders its markup. A page file returns an AdminPage subclass instance. The AdminPages module assigns the plugin to it, so `with()` reaches every module.

The module registers the page in the admin menu and calls render() when the page is viewed. The slug comes from the page's path in the pages directory. It joins the plugin slug and the file name with `_`:

- `resources/admin-pages/settings.php` becomes `{plugin-slug}_settings`.
- `resources/admin-pages/reports/index.php` becomes `{plugin-slug}_reports`.
- The root `resources/admin-pages/index.php` becomes the bare `{plugin-slug}`.

The module checks authorization before render(). The current user needs the capability() the page returns, and a POST needs a valid nonce.

**A page reads `$_POST` and `$_FILES` itself.** A route, an ability and an AJAX action declare what they accept with `#[Property]`. A page does not:

- A page is reached by two requests, the GET that draws the form and the POST that submits it.
- One declaration cannot describe both.
- A field required on the POST is absent on the GET.

With the `validation` module, you can check a submission against a class of your own, here called `Form`: `$this->with( Validation::class )->parse( Form::class, wp_unslash( $_POST ) )`.

Return a ParentMenu case from `parent()` to nest a page under a core WordPress menu, such as `ParentMenu::Settings`. Reach any declared module with `$this->with( Path::class )`.

A page also has `views()`, `cookies()` and `admin_pages()`, which return the `Views`, `Cookie` and `AdminPages` modules. `wp zt make page <name>` generates a starting point.

For a React or custom UI that fills the screen, extend `ModernAdminPage`. It is this class plus a CSS reset of wp-admin's default layout.

## Generated starting point

[`wp zt make page <name>`](../../commands/make-page.md) writes this file:

```php
<?php
/**
 * example admin page.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\AdminPages\AdminPage;
use Acme\Plugin\Core\Modules\AdminPages\ParentMenu;

// For a full-width UI instead of the usual WordPress "wrap" layout, use
// ModernAdminPage in place of AdminPage above and below. It adds a critical-CSS
// reset of wp-admin's padding and legacy chrome. A custom shell then fills the
// screen without a layout shift while its stylesheet loads.
return new class() extends AdminPage {

	// The page slug is this file's name: ?page={plugin-slug}_example. If you
	// rename the file, the URL changes, and every bookmark, link and redirect to
	// the old URL stops working.

	// The page title, shown in the browser tab and as the <h1> if render() uses it.
	public function title(): string {
		return \__( 'Example', 'acme-plugin' );
	}

	// The WordPress capability needed to see and open this page. The AdminPages
	// module enforces it before render() and handle_submit() run.
	//
	// It covers the page, not what the page acts on. A page that edits one item
	// named in the URL (?id=12) must check that item itself, in both render()
	// and handle_submit(). Otherwise anyone who can open the page can edit any
	// row by changing the id:
	//
	// if ( ! \current_user_can( 'edit_post', $id ) ) {
	//     \wp_die( \esc_html__( 'You cannot edit this item.', 'acme-plugin' ), 403 );
	// }
	public function capability(): string {
		return 'manage_options';
	}

	// Null (default): the folder structure places the page.
	//
	// - A file inside a folder nests under that folder's page. That page must
	//   exist as index.php in the folder or <folder>.php beside it, or
	//   discovery throws.
	// - A file at the root is a top-level page.
	// - A ParentMenu case, such as ParentMenu::Settings, nests the page under a
	//   core WordPress menu.
	// - A page slug nests the page under that page. Build a sibling's slug with
	//   $this->get_page_slug( 'other-file' ).
	public function parent(): ParentMenu|string|null {
		return null;
	}

	// Null (default): WordPress orders the page among its sibling menu items.
	public function position(): ?int {
		return null;
	}

	// The icon of a top-level menu: a dashicon class name or an image URL.
	// WordPress ignores it when parent() nests the page under another menu.
	public function icon(): string {
		return 'dashicons-admin-generic';
	}

	// Enqueue this page's own CSS and JS here. It runs only when this page is
	// displayed, not on every admin request.
	public function enqueue_assets(): void {}

	// Runs after the module has verified the POST request's nonce and
	// capability(), and before render() in the same request.
	//
	// Redirect after you save, instead of falling through to render(). Otherwise
	// the browser's current request is still the POST, and a refresh resubmits
	// the form and saves a second time.
	//
	// The redirect discards everything this method knew. Pass what the next
	// request should say through set_flash(). A flash is read once, so the notice
	// does not return on a refresh or a bookmark, as `?updated=1` would.
	public function handle_submit(): void {
		// The module has checked the nonce and capability. You read and clean the
		// input. An upload is in $_FILES, and WordPress's own mover handles it:
		//
		// $name = isset( $_POST['name'] ) ? \sanitize_text_field( \wp_unslash( $_POST['name'] ) ) : '';
		//
		// require_once ABSPATH . 'wp-admin/includes/file.php';
		// $upload = isset( $_FILES['import'] )
		//     ? \wp_handle_upload( $_FILES['import'], array( 'test_form' => false ) )
		//     : null;
		//
		// Then redirect, with what the next request should say:
		//
		// $this->set_flash( \__( 'Saved.', 'acme-plugin' ) );
		// \wp_safe_redirect( $this->get_page_url() );
		// exit;
		throw new \LogicException( 'example: handle_submit() is not written yet.' );
	}

	// Outputs the page's markup inside the admin container. It runs on every GET,
	// and again after handle_submit() unless that method redirected.
	//
	// The markup lives in resources/views/admin-pages/example.php, generated alongside
	// this file. The template gets exactly what is named here and nothing else
	// of this page, so its inputs are readable without opening it. Add your own
	// alongside these.
	//
	// Echoing markup from here works for something tiny, and stops working
	// sooner than it looks: an admin page grows a table, then a notice, then a
	// second form.
	public function render(): void {
		$this->view(
			'admin-pages/example',
			array(
				'title'      => $this->title(),
				'action'     => $this->get_page_url(),
				'nonce'      => $this->get_nonce_action(),
				'nonce_name' => $this->get_nonce_field_name(),
				// Left by handle_submit() before it redirected. Reads once,
				// so a refresh shows no notice for a save that already
				// happened.
				'notice'     => $this->get_flash( '' ),
			)
		);
	}
};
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

Only a top-level page reads this label. It shows only when other pages are nested under this one.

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

### `get_form_target()`

What a form on another screen needs to post to this page.

```php
final public function get_form_target(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

`action` is the page's URL; `nonce_name` and `nonce_value` are the hidden nonce field, for the current user. The AdminPages page has an example.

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
