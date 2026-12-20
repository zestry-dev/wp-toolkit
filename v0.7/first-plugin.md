---
url: https://zestry-dev.github.io/wp-toolkit/v0.7/first-plugin.md
---
# Your first plugin

One plugin, built end to end. **Acme Books** registers a `book` post type, serves it over a REST route, saves a setting from an admin page, writes to a log, and flushes rewrite rules on activation. Every file it contains is on this page in full.

Eight files do the work (the entry file, `bootstrap.php`, a post type, a route, a settings page and its template, a script and an activation handler), and the two ideas behind them are the whole toolkit: **a file in the right directory is a feature**, and `$this->with( X::class )` reaches any module from anywhere.

Terms like *module*, *hook key* and *Bootable* are in the [glossary](glossary.md). [Getting started](getting-started.md) explains what `wp zt init` asks and why the code ends up in your namespace.

## 1. Set up

Start with an empty plugin directory, `wp-content/plugins/acme-books/`. Everything below runs from inside it.

```bash
composer require zestry-dev/wp-toolkit --dev
```

`wp zt` only exists once an **active** plugin has loaded its `vendor/autoload.php`, so the entry file and the activation come first. Section 2 completes this file:

```php
<?php
/**
 * Plugin Name:       Acme Books
 * Description:       A book library with a REST endpoint and a settings page.
 * Version:           1.0.0
 * Text Domain:       acme-books
 * Requires at least: 6.9
 * Requires PHP:      8.1
 */

declare( strict_types=1 );

require_once __DIR__ . '/vendor/autoload.php';
```

```bash
wp plugin activate acme-books
```

Now initialize. Answer `Acme\Books` for the namespace and take the default text domain.

```bash
$ wp zt init
Namespace (e.g. Vendor\MyPlugin): Acme\Books
Text domain: (default: acme-books) acme-books
Copy the kernel into lib/Core/Kernel/ under Acme\Books? [Y/n] y
...
Success: Initialized. Run `wp zt add <name>` to copy in feature modules.
```

That copied the kernel to `lib/Core/Kernel/`, added `"Acme\\Books\\": "lib/"` to your `composer.json`, and wrote an empty `bootstrap.php`. The `Plugin` class is now yours, at `Acme\Books\Core\Kernel\Plugin`.

`init` copies the kernel and nothing else. Add the five modules this plugin uses:

```bash
$ wp zt add post-types rest-api admin-pages options log
Also adding required dependencies: path, validation, request, transients, cookie, views
Added path
Added post-types
Added validation
Added request
Added rest-api
Added transients
Added cookie
Added views
Added admin-pages
Added options
Added log
Declared in bootstrap.php: path, post-types, validation, request, rest-api, transients, cookie, views, admin-pages, options, log
Success: Done.
```

Each module arrives after whatever it needs. The six extra ones are modules like the rest, and `add` declared each for you:

| Module | Why it came along |
|---|---|
| `path` | Resolves plugin-relative directories for three of the modules. |
| `validation` | A REST route declares what it accepts with it. |
| `request` | A route reads what was sent through it. |
| `views` | An admin page renders its markup with it. |
| `cookie` | A page carries a notice across the redirect after a save. |
| `transients` | `cookie` uses it for a payload too big for a cookie. |

## 2. The entry file

`lib/Core/Kernel/` exists now, so the entry file can build a `Plugin`:

```php
<?php
/**
 * Plugin Name:       Acme Books
 * Description:       A book library with a REST endpoint and a settings page.
 * Version:           1.0.0
 * Text Domain:       acme-books
 * Requires at least: 6.9
 * Requires PHP:      8.1
 */

declare( strict_types=1 );

require_once __DIR__ . '/vendor/autoload.php';

use Acme\Books\Core\Kernel\Plugin;

function acme_books(): Plugin {
    static $plugin = null;

    if ( null === $plugin ) {
        // Stored first, so a call during run() gets this same plugin.
        $plugin = ( new Plugin( __FILE__ ) )->bootstrap();
        $plugin->run();
    }

    return $plugin;
}

acme_books();
```

That is the entry file finished. It does not change as the plugin grows: `bootstrap()` reads `bootstrap.php`, and `run()` builds everything declared there. Two details:

* The slug defaults to the entry file's **directory** name, `acme-books`. Every name the modules register carries it — the REST namespace `acme-books/v1`, the admin page slug `acme-books-settings`, the option row, the log prefix.
* `acme_books()` holds the instance for code outside the module system — a template, a test, a hand-registered callback. The files you are about to write rarely need it, because they reach every module with `with()`.
* `acme_books();` on the last line runs the plugin **as the file loads**. Keep it there: section 8 explains why.

## 3. `bootstrap.php`

`wp zt add` appended an entry per module, under the hook key each one needs. With `Assets` and `Activation` added in sections 7 and 8, it reads as follows. [Getting started](getting-started.md#a-complete-bootstrapphp) has an annotated sample of every key shape.

```php
<?php

/**
 * What this plugin uses, and how each is configured.
 */

declare( strict_types=1 );

// Loaded by the plugin, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Books\Core\Modules\AdminPages\AdminPages;
use Acme\Books\Core\Modules\Assets\Assets;
use Acme\Books\Core\Modules\Cookie;
use Acme\Books\Core\Modules\Log;
use Acme\Books\Core\Modules\Options;
use Acme\Books\Core\Modules\Path;
use Acme\Books\Core\Modules\PostTypes\PostTypes;
use Acme\Books\Core\Modules\Request\Request;
use Acme\Books\Core\Modules\RestApi\RestApi;
use Acme\Books\Core\Modules\Transients;
use Acme\Books\Core\Modules\Validation\Validation;
use Acme\Books\Core\Modules\Views;
use Acme\Books\Modules\Activation;

return array(
    Path::class,
    Options::class,
    Views::class,
    Validation::class,
    Request::class,
    Cookie::class,
    Transients::class,

    'acme-books_loaded' => array(
        Log::class,
        AdminPages::class,
        Activation::class,
    ),

    'init' => array(
        PostTypes::class,
        RestApi::class,
        Assets::class,
    ),
);
```

The keys:

* **The top level** is for modules without `Bootable`: `Path`, `Options`, `Views`, `Validation`, `Request`, `Cookie` and `Transients`. They run only when your code calls them, and the modules below them reach them with `with()`.
* **`acme-books_loaded`** is this plugin's own action, fired on `plugins_loaded` once every module is built. On the request that activates the plugin, it fires inside `run()`. `Activation` goes here because WordPress fires the activation hook right after the plugin file loads.
* **`init`** is WordPress's, and is where the `book` post type, the REST routes and the script handles belong.

`Assets` and `Activation` are not there yet. `wp zt add assets` appends the first in section 7, and `wp zt make activation` the second in section 8.

Leaving a module out is not a saving. A module nothing lists is never built, and the first request that reaches for it throws `is not declared, so nothing built it`.

## 4. The post type

```bash
$ wp zt make post-type book --plural=Books
Success: Created resources/post-types/book.php
```

The generated file lists every overridable method as a commented-out default. Keep the two abstract methods, add the two you are changing, and delete the commented rest. Anything you do not override takes its default:

```php
<?php
/**
 * Book post type.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Books\Core\Modules\PostTypes\PostType;

return new class extends PostType {

    public function singular_name(): string {
        return 'Book';
    }

    public function plural_name(): string {
        return 'Books';
    }

    public function supports(): array {
        return array( 'title', 'editor', 'excerpt', 'thumbnail' );
    }

    public function menu_icon(): string {
        return 'dashicons-book-alt';
    }
};
```

That is the whole registration. `PostTypes` walks `resources/post-types/` on `init`, requires each file, and passes what it returns to `register_post_type()`. The registered name comes from the **filename** — `resources/post-types/book.php` registers `book` — so there is no name to spell twice.

`singular_name()` and `plural_name()` are the only abstract methods. From those two you get the full label set: *Add New Book*, *Edit Book*, *No Books found in Trash*, and the rest.

> \[!NOTE]
> The toolkit does **not** prefix a post type name with your plugin slug, because WordPress caps it at 20 characters. Prefix it yourself, for example `acme_book`.

## 5. The REST route

```bash
$ wp zt make route books --method=get --version=v1 --pattern=/books
Success: Created resources/routes/books.php
```

A route file returns a `Route`: the HTTP method, the namespace version, the URL pattern and the handler, so the file holds its own URL. The generated file wraps a `RestRoute` class in `Route::get( ... )`. Fill it in:

```php
<?php
/**
 * GET /books
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Books\Core\Modules\Log;
use Acme\Books\Core\Modules\Options;
use Acme\Books\Core\Modules\RestApi\RestRoute;
use Acme\Books\Core\Modules\RestApi\Route;
use Acme\Books\Core\Modules\Validation\Property;
use Acme\Books\Core\Modules\Validation\Rules\Length;
use Acme\Books\Core\Modules\Validation\Rules\Sanitize;

return Route::get( 'v1', '/books', new class extends RestRoute {

    #[Length( max: 100 ), Sanitize( 'sanitize_text_field' )]
    public string $search = '';

    public function permission_check( WP_REST_Request $request ): bool|WP_Error {
        return true;
    }

    public function handle( WP_REST_Request $request ): WP_REST_Response|WP_Error {
        $options = $this->with( Options::class );

        $books = get_posts(
            array(
                'post_type'      => 'book',
                'post_status'    => 'publish',
                'posts_per_page' => (int) $options->get( 'per_page', 10 ),
                's'              => $this->search,
            )
        );

        $this->with( Log::class )->info(
            'Books requested',
            array(
                'search' => $this->search,
                'found'  => count( $books ),
            )
        );

        return new WP_REST_Response(
            array_map(
                static function ( WP_Post $book ): array {
                    return array(
                        'id'    => $book->ID,
                        'title' => get_the_title( $book ),
                        'url'   => (string) get_permalink( $book ),
                    );
                },
                $books
            )
        );
    }

    public function schema(): ?array {
        return array(
            '$schema'    => 'http://json-schema.org/draft-04/schema#',
            'title'      => 'book',
            'type'       => 'object',
            'properties' => array(
                'id'    => array( 'type' => 'integer' ),
                'title' => array( 'type' => 'string' ),
                'url'   => array( 'type' => 'string' ),
            ),
        );
    }
} );
```

```bash
curl "$(wp option get siteurl)/wp-json/acme-books/v1/books?search=dune"
```

The namespace is `{plugin-slug}/{version}`, so the full path is `/wp-json/acme-books/v1/books`.

`RestRoute` has two abstract methods, `permission_check()` and `handle()`, and one optional one, `schema()`:

* **`permission_check()`** — there is no default. A public route returns `true` explicitly, which for a REST route means callable by anyone on the internet. A private one returns `current_user_can( ... )`, or a `WP_Error`.
* **`handle()`** — runs only after the permission check passes and after every bound property is populated.
* **`schema()`** — optional. Describes the *response*. Return `null` to publish none; return an array and WordPress exposes it through an `OPTIONS` request, the same way core's own routes do.

`#[Property]` binds a request parameter, a `{token}` in the pattern, a query-string value or a body field, onto a typed property. `handle()` reads `$this->search` and never `$request->get_param( 'search' )`.

The property type is the declaration: `string` makes WordPress reject anything else with a 400 before `handle()` runs. `Length` narrows the value, and `Sanitize` cleans it on the way in. Both are published to the caller. Every type and rule you can declare is in **[`validation`](modules/validation/)**.

> \[!NOTE]
> **A default is what makes an argument optional**, as `public string $search = ''` does. A property without a default is a required parameter. A `{token}` from the URL is always required.

## 6. The settings page

```bash
$ wp zt make page settings
Created resources/views/admin-pages/settings.php
Success: Created resources/admin-pages/settings.php
```

Two files. The class decides *what* the page is: its title, who may see it, what a submission does. The template decides what it looks like. Fill in the class, which is the `settings.php` in `resources/admin-pages/`:

```php
<?php
/**
 * settings admin page.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Books\Core\Modules\AdminPages\AdminPage;
use Acme\Books\Core\Modules\AdminPages\ParentMenu;
use Acme\Books\Core\Modules\Log;
use Acme\Books\Core\Modules\Options;

return new class extends AdminPage {

    public function title(): string {
        return __( 'Book Settings', 'acme-books' );
    }

    public function capability(): string {
        return 'manage_options';
    }

    public function parent(): ParentMenu|string|null {
        return 'edit.php?post_type=book';
    }

    public function handle_submit(): void {
        $per_page = isset( $_POST['per_page'] )
            ? min( 100, max( 1, absint( wp_unslash( $_POST['per_page'] ) ) ) )
            : 10;

        $options = $this->with( Options::class );

        $options->set( 'per_page', $per_page );
        $options->save();

        $this->with( Log::class )->info( 'Book settings saved', array( 'per_page' => $per_page ) );

        $this->set_flash( __( 'Settings saved.', 'acme-books' ) );

        wp_safe_redirect( $this->get_page_url() );
        exit;
    }

    public function render(): void {
        $this->view(
            'admin-pages/settings',
            array(
                'title'      => $this->title(),
                'action'     => $this->get_page_url(),
                'nonce'      => $this->get_nonce_action(),
                'nonce_name' => $this->get_nonce_field_name(),
                'notice'     => $this->get_flash( '' ),
                'per_page'   => (int) $this->with( Options::class )->get( 'per_page', 10 ),
            )
        );
    }
};
```

And the template it renders:

```php
<?php
/** @var \Acme\Books\Core\Modules\Views $this */
/** @var string $title */
/** @var string $action */
/** @var string $nonce */
/** @var string $nonce_name */
/** @var string $notice */
/** @var int $per_page */
?>
<div class="wrap">
    <h1><?php echo esc_html( $title ); ?></h1>

    <?php if ( '' !== $notice ) : ?>
        <div class="notice notice-success is-dismissible">
            <p><?php echo esc_html( $notice ); ?></p>
        </div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url( $action ); ?>">
        <?php wp_nonce_field( $nonce, $nonce_name ); ?>

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">
                    <label for="per_page"><?php esc_html_e( 'Books per API response', 'acme-books' ); ?></label>
                </th>
                <td>
                    <input type="number" name="per_page" id="per_page" min="1" max="100"
                        value="<?php echo esc_attr( (string) $per_page ); ?>" />
                </td>
            </tr>
        </table>

        <?php submit_button(); ?>
    </form>
</div>
```

A template keeps markup out of PHP strings, and it sees only the array the `render()` call passes. Inside it `$this` is the [`views`](modules/views/) module, and the `@var` block at the top gives your editor completion.

`resources/admin-pages/settings.php` registers the page slug `acme-books-settings`. Returning `'edit.php?post_type=book'` from `parent()` nests it under the Books menu. Return a `ParentMenu` case such as `ParentMenu::Settings` for a core menu, or `null` for a top-level menu.

The module enforces `capability()` before anything on the page runs, verifies the nonce on every POST, and only then calls `handle_submit()`. The nonce travels in a field named by `get_nonce_field_name()`, which is why the template passes `$nonce_name` to `wp_nonce_field()`. There is no `add_menu_page()`, no `admin_menu` hook, and no `check_admin_referer()` to write.

`handle_submit()` redirects after saving, so a refresh does not resubmit the form. The notice travels across the redirect in `set_flash()`, which reads once. `Options` writes nothing until `save()`.

### Where the dependencies came from

Neither file builds anything. `with()` is available in every file a module discovers, and it returns the shared instance of a module:

```php
$this->with( Options::class )->get( 'per_page', 10 );
```

Ask for `Options` in ten files and all ten share it. Asking for a module that `bootstrap.php` does not list throws.

## 7. A script for the settings page

The page works without JavaScript. Giving it some is two commands:

```bash
$ wp zt add assets
Added assets
Declared in bootstrap.php: assets
Created webpack.config.js
Added to package.json: @wordpress/scripts, @wordpress/dependency-extraction-webpack-plugin, webpack-remove-empty-scripts
Added npm scripts: build, start
Success: Done.

$ wp zt make script settings
Success: Created src/entries/settings (2 files)
```

That writes `src/entries/settings/index.ts` and a `style.scss` beside it, which the script imports:

```ts
import './style.scss';

function start(): void {
    document.querySelector( '.acme-books-settings' )?.classList.add( 'is-ready' );
}

if ( 'loading' === document.readyState ) {
    document.addEventListener( 'DOMContentLoaded', start );
} else {
    start();
}
```

Build it, then load it from the page. Add this method to the class in `settings.php`. The page calls `enqueue_assets()` only while it is being displayed:

```bash
$ npm install && npm run build
```

```php
public function enqueue_assets(): void {
    $this->with( Assets::class )->enqueue_entry( 'settings' );
}
```

That is the whole wiring. There is no `register_script()` and no version string to bump. The build wrote a manifest of every entry, and the `assets` module registered each one on `init`. See **[JavaScript](javascript.md)** for shared code and ES module entries.

## 8. Flush rewrite rules on activation

Rewrite rules need flushing once, when the `book` post type first appears. That is activation work, and it gets its own class:

```bash
$ wp zt make activation Activation
Declared in bootstrap.php under `acme-books_loaded`.
Success: Created lib/Modules/Activation.php
```

`make activation` writes to `lib/Modules/`, your tree beside the copied `lib/Core/`, and appends the class to `bootstrap.php`.

The generated class already extends `ActivationHandler` and has both methods. Fill them in:

```php
<?php

/**
 * Activation activation handler.
 */

declare( strict_types=1 );

namespace Acme\Books\Modules;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Books\Core\Kernel\Abstracts\ActivationHandler;
use Acme\Books\Core\Modules\Log;

class Activation extends ActivationHandler {

    public function activate( bool $network_wide ): void {
        flush_rewrite_rules();

        $this->with( Log::class )->info( 'Acme Books activated' );
    }

    public function deactivate( bool $network_wide ): void {
        flush_rewrite_rules();
    }
}
```

`activate()` and `deactivate()` are both abstract, so neither can be forgotten. `ActivationHandler`'s own `on_boot()` is already written — it registers both with `register_activation_hook()`/`register_deactivation_hook()` against your entry file.

Flushing is enough here. WordPress activates a plugin after `init` has fired, so `PostTypes` has already registered `book` by the time `activate()` runs.

> \[!IMPORTANT]
> **This is the one feature where `run()`'s timing matters.** WordPress fires `activate_{plugin}` right after the plugin file loads and does not re-fire it for a late subscriber. An entry file that defers `run()` to `plugins_loaded` misses it, so `activate()` never runs. The entry file in section 2 calls `acme_books();` at load for this reason.

## 9. Check the wiring

If you forget to list a module, nothing fails loudly: the feature is just absent. `wp zt doctor` finds it.

```bash
$ wp zt doctor
zestry.json    Acme\Books -> lib/
debug mode     on (ACME_BOOKS_DEBUG is not set, and the environment type is "local")
bootstrap.php  13 classes declared
Success: No problems found.
```

Thirteen is every module `add` and `make` put in `bootstrap.php`, which is what "no problems" means. It exits non-zero when it finds something, so it can gate a build. See [`wp zt doctor`](commands/doctor.md) for everything it checks.

## 10. What you have

The finished plugin has the layout shown in [Getting started](getting-started.md#what-is-yours-and-what-came-from-the-toolkit), plus these files you wrote or generated:

* `acme-books.php` and `bootstrap.php`;
* `resources/post-types/book.php`, `resources/routes/books.php` and `resources/admin-pages/settings.php`;
* `resources/views/admin-pages/settings.php`, the page's template;
* `src/entries/settings/`, built to `build/entries/` (gitignored, but it ships in the zip);
* `lib/Modules/Activation.php`, yours, which nothing overwrites.

A directory is a feature set, a file returns an object, and `with()` reaches every module. Adding the next feature is one more file. A scheduled job, for example, is `wp zt add cron` and then `wp zt make schedule sync`.

## Next

* [Modules](modules/) — what each one discovers, and what its files return
* [`Plugin`](plugin.md) — `configure()`, `make()`, `wire()`, and everything else the entry file can do
* [Command reference](commands/) — every `wp zt` command
* [`wp zt update`](commands/update.md) — take a later release of the toolkit without losing your edits
