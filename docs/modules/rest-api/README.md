<!--
    Generated from src/Modules/RestApi/RestApi.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# RestApi

Discovers `resources/routes/` &nbsp;·&nbsp; Each file returns [`Route`](route.md) &nbsp;·&nbsp; Dependencies [`path`](../path/), [`request`](../request/), [`validation`](../validation/)

Discovers plugin REST API routes and registers them with WordPress.

A routes directory contains one PHP file per route. A route's URL comes from the pattern in the file, not from its folder or file name. Folders are only organization.

Two classes make a route:

- `Route` declares the HTTP method, the namespace version and the URL pattern, as in `Route::get( 'v1', '/widgets/{id}', ... )`.
- `RestRoute` is the class you extend. It holds the `permission_check()` and `handle()` for that one method.

The file returns the `Route` and passes it a `RestRoute`.

Before `handle()` runs, the module checks the request against the properties you declare on the `RestRoute`. It sets each property to the cleaned value, so read `$this->id`, not the request. Inside the class, `$this->with()` gives you any module.

Each `{name}` token in a pattern is matched by the type of the property of that name:

- An `int` property matches digits, so `/widgets/abc` is a 404.
- A backed enum matches only its cases.
- Any other type matches any run of non-slash characters.

A rule that fails gives a 400 instead. The module throws at registration if a token has no property to bind to.

> [!NOTE]
> **A property bound to a pattern token is always required**, whatever its declaration says. WordPress refuses a request whose URL does not provide the token before routing begins.

Every other property is required when it has no default. WordPress counts a parameter sent as `null` as not sent, so a client's `null` is handled like this:

| Property declared as | When the client sends `null` |
| --- | --- |
| `?string $note = null` | bound as `null` |
| `?string $note = 'x'` | bound as `null`, over the default |
| `string $note = 'x'` | counts as not sent, so it keeps `'x'` |
| `?string $note`, no default | refused as missing |

**To accept `null`, give the property a default**, such as `?string $note = null`.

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
    #[Property]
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

The property's type is already a limit: `int $id` makes `/widgets/abc` a 404. Use a [rule](../validation/rule.md) for more, such as a minimum. A client reads every limit a rule publishes, so prefer a rule to a `check`, your own code in `#[Rule( check: ... )]`:

```php
use Acme\Plugin\Core\Modules\RestApi\Route;
use Acme\Plugin\Core\Modules\RestApi\RestRoute;
use Acme\Plugin\Core\Modules\Validation\Property;
use Acme\Plugin\Core\Modules\Validation\Rule;
use Acme\Plugin\Core\Modules\Validation\Rules\OneOf;
use Acme\Plugin\Core\Modules\Validation\Rules\Range;

return Route::get( 'v1', '/widgets/{id}', new class extends RestRoute {
    #[Range( min: 1 )]
    public int $id;

    #[OneOf( 'json', 'csv' )]
    public string $format = 'json';

    #[Property]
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

- It runs after `permission_check()`, so a caller who is not allowed never learns whether a record exists.
- A returned message refuses the request with a 400 before `handle()` runs. The shape is core's own for a refused parameter.
- The top-level message is `Invalid parameter(s): account_id`. Your message is the value under that name in `data.params`.
- A number reaches the check cast, so `is_own_account()` gets 5 for `?account_id=5`.

To compare two fields, check in `handle()`, where every property is bound. Or declare one property typed as a `Structure` with a class rule.

## One route per HTTP method

A sibling file can declare the same `/widgets/{id}` pattern under another method, with its own stricter `permission_check()`. Group the files into folders as you like.

```php
// resources/routes/widgets/delete-one.php
return Route::delete( 'v1', '/widgets/{id}', new class extends RestRoute {
    #[Property]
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

Related classes:

- [`RestRoute`](rest-route.md) — abstract class, base class for a file-based REST API route that handles one HTTP method

## Constants

### `ROUTES_ROOT`

```php
const ROUTES_ROOT = 'resources/routes';
```

The plugin-relative directory of route files.

## Methods

### `get_discovered_routes()`

Every route the plugin's files declare, keyed by the file each came from.

```php
public function get_discovered_routes(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Routes keyed by absolute file path |
| **Throws** | `DiscoveryException` — When a file returns the wrong value |

The routes folder of every layer is read once. A route whose `is_enabled()` returns false is not here.

Each `Route` says its method, version and pattern. Its `route` property is the wired instance that answers the request.

<br>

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

- [`Route`](route.md) — what a file in `resources/routes/` returns
- [`path`](../path/) — copied in alongside this one
- [`request`](../request/) — copied in alongside this one
- [`validation`](../validation/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add rest-api`](../../commands/add.md) — the command that copies it
