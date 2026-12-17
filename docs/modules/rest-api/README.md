<!--
    Generated from src/Modules/RestApi/RestApi.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# RestApi

Discovers `resources/routes/` &nbsp;·&nbsp; Each file returns [`Route`](route.md) &nbsp;·&nbsp; Dependencies [`path`](../path/), [`request`](../request/), [`validation`](../validation/)

Discovers plugin REST API routes and registers them with WordPress.

A routes directory contains one PHP file per route. Unlike Ajax and AdminPages, a route's folder and file name play no part in its URL. Folders are only organization.

A route file returns a `Route`, built with the static constructor for its HTTP method. The `Route` declares the namespace version and the URL pattern as strings.

Each file's RestRoute handles one HTTP method. The module wires the instance, so `with()` reaches every module.

- `Request` turns the declared properties into WordPress's args schema.
- The module binds each checked and cleaned value onto its property before `handle()` runs.

Each `{name}` token in a pattern becomes a named regex capture group. It matches any run of non-slash characters, unless the type of the bound property narrows it:

- An `int` matches an integer: digits, with an optional minus.
- A backed enum matches only its cases.

Any other URL is a 404. A [`#[Property]`](../validation/property.md) or a [rule](../validation/rule.md) refuses further, with a 400. The module throws at registration if a token has no property to bind to.

> [!NOTE]
> **A property bound to a pattern token is always required**, whatever its declaration says. WordPress refuses a request whose URL does not provide the token before routing begins. Every other argument is required only when its property has no default.

**To accept `null`, give the property a default**, such as `?string $note = null`. WordPress counts a parameter sent as `null` as not sent. So `?string $note` with no default refuses `{"note": null}` as missing.

- A `null` sent for a property that can hold one is bound as `null`, even over a non-null default.
- A `null` sent for a property that cannot hold one counts as not sent. The property keeps its default.

[Adding it](#adding-it) &nbsp;·&nbsp; [A minimal route file](#a-minimal-route-file) &nbsp;·&nbsp; [Narrowing what a route accepts](#narrowing-what-a-route-accepts) &nbsp;·&nbsp; [One route per HTTP method](#one-route-per-http-method) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Writing a Route](#writing-a-route) &nbsp;·&nbsp; [Related classes](#related-classes) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add rest-api
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the hook key says when.** `RestApi` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'acme-plugin_loaded' => array(
        RestApi::class,
    ),
);
```

`acme-plugin_loaded` is your plugin's own action, fired at the end of `run()` once every module is built. It is `{slug}_loaded`, so a plugin slugged `acme-crm` spells it `acme-crm_loaded`. It is the earliest hook key that still has the whole plugin behind it.

## A minimal route file

```php
// resources/routes/widgets/get-one.php
use Acme\Plugin\Core\Modules\RestApi\Route;
use Acme\Plugin\Core\Modules\RestApi\RestRoute;
use Acme\Plugin\Core\Modules\Validation\Property;

return Route::get( 'v1', '/widgets/{id}', new class extends RestRoute {
    #[Property( 'The widget to return.' )]
    public int $id;

    public function permission_check( WP_REST_Request $request ): bool|\WP_Error {
        return true;
    }

    public function handle( WP_REST_Request $request ): mixed {
        return new WP_REST_Response( array( 'id' => $this->id ) );
    }

    public function schema(): ?array {
        return null;
    }
} );
```

## Narrowing what a route accepts

The property's type is already a rule. `int $id` makes the token match integers only, so `/widgets/abc` reaches no route and gets a 404. A rule states the rest.

A client can read every limit that a rule publishes, so prefer a rule to a `check`:

```php
use Acme\Plugin\Core\Modules\RestApi\Route;
use Acme\Plugin\Core\Modules\RestApi\RestRoute;
use Acme\Plugin\Core\Modules\Validation\Property;
use Acme\Plugin\Core\Modules\Validation\Rule;
use Acme\Plugin\Core\Modules\Validation\Rules\OneOf;
use Acme\Plugin\Core\Modules\Validation\Rules\Range;

return Route::get( 'v1', '/widgets/{id}', new class extends RestRoute {
    #[Property( 'The widget to return.' ), Range( min: 1 )]
    public int $id;

    #[Property( 'How to render it.' ), OneOf( 'json', 'csv' )]
    public string $format = 'json';

    #[Property( 'Only widgets this account owns.' )]
    #[Rule( check: array( self::class, 'is_own_account' ) )]
    public int $account_id = 0;

    public static function is_own_account( int $value ): ?string {
        return 0 === $value || acme_account_belongs_to_user( $value, get_current_user_id() )
            ? null
            : __( 'That account is not yours.', 'acme' );
    }

    // ... permission_check(), handle(), schema()
} );
```

A `check` runs your code. It can say what JSON Schema cannot, such as whether a row exists or a slug is free.

- It runs after `permission_check()` has allowed the caller. A lookup then tells nothing to a caller who may not ask.
- A returned message refuses the request with a 400 before `handle()` runs. The shape is core's own for a refused parameter.
- The top-level message is `Invalid parameter(s): account_id`. Your message is the value under that name in `data.params`.
- A number reaches the check cast, so `is_own_account()` gets 5 for `?account_id=5`.

A check across two fields cannot be a rule on the route itself. A route, an ability or an action that carries a class rule throws on its first call. Two ways around it:

- Put the fields in a `Structure` with the rule on it, and declare one property of that type.
- Compare the fields in `handle()`, where every property is bound.

## One route per HTTP method

A sibling file can declare the same `/widgets/{id}` pattern under another method, with its own stricter `permission_check()`. Group the files into folders as you like. The directory is only organization, and the pattern lives in the file.

```php
// resources/routes/widgets/delete-one.php
return Route::delete( 'v1', '/widgets/{id}', new class extends RestRoute {
    #[Property( 'The widget to delete.' )]
    public int $id;

    // A widget is a post here. Ask about this one, not about widgets in
    // general: 'delete_posts' would let any author delete another's.
    public function permission_check( WP_REST_Request $request ): bool|\WP_Error {
        return current_user_can( 'delete_post', $this->id );
    }

    // ... handle(), schema()
} );
```

## Changing the defaults

`RestApi` takes no configuration. The entry above is all it needs — reach it with `$this->with( RestApi::class )` from any module or discovered file, or `$plugin->get( RestApi::class )` from your entry file.

## Writing a Route

A file in `resources/routes/` returns a [`Route`](route.md) instance, which [`wp zt make route <name>`](../../commands/make-route.md) generates.

## Related classes

Shipped with this module, and written against directly:

- [`RestRoute`](rest-route.md) — abstract class, base class for a file-based REST API route that handles one HTTP method

## Constants

### `ROUTES_ROOT`

```php
const ROUTES_ROOT = 'resources/routes';
```

The plugin-relative directory of route files.

## Methods

### `get_rest_namespace( $version )`

Build the REST namespace for a version, namespaced under the plugin slug.

```php
public function get_rest_namespace( string $version ): string
```

|  | Details |
|---|---|
| **Parameters** | `$version` — The route's own namespace version, e.g. `'v1'` |
| **Return** | The full REST namespace, e.g. `'acme-plugin/v1'` |
| **Throws** | — |

Returns the `{plugin-slug}/{version}` namespace that `register_routes()` registers under. Every module that namespaces names has a matching accessor, such as `Ajax::get_action_slug()` and `Cron::get_schedule_slug()`. Call this method instead of writing the slug in a JS `fetch()` or a `rest_url()` call.

<br>

### `get_route_url( $version, $pattern, $args )`

Build the full URL of a route, like `Ajax::get_action_url()` for an action.

```php
public function get_route_url( string $version, string $pattern, array $args = array() ): string
```

|  | Details |
|---|---|
| **Parameters** | `$version` — The route's namespace version, e.g. `'v1'`<br>`$pattern` — The route path, e.g. `'/widgets/42'`<br>`$args` — Optional query arguments |
| **Return** | The full REST URL |
| **Throws** | — |

`$pattern` is the pattern as the route file declares it. The method does not substitute placeholder tokens. Replace them yourself, with the values only you know:

```php
$api->get_route_url( 'v1', '/widgets/42' );
```

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, honored only while `init` is still ahead |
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

- [`Route`](route.md) — what a file in `resources/routes/` returns
- [`path`](../path/) — copied in alongside this one
- [`request`](../request/) — copied in alongside this one
- [`validation`](../validation/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add rest-api`](../../commands/add.md) — the command that copies it
