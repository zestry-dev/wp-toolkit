<!--
    Generated from src/Modules/RestApi/Route.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Route

Pairs a route's version, URL pattern and HTTP method with its RestRoute.

A route file returns one of these, not a bare `RestRoute`. `Route` says where and how the route is reached. [`RestRoute`](rest-route.md) is the class you extend, and it does the work.

Build the `Route` with the static constructor for the HTTP method.

The file declares its own URL. Its folder and file name play no part in it.

```php
use Acme\Plugin\Core\Modules\RestApi\Route;
use Acme\Plugin\Core\Modules\RestApi\RestRoute;
use Acme\Plugin\Core\Modules\Validation\Property;
use Acme\Plugin\Core\Modules\Validation\Rules\Range;

return Route::get( 'v1', '/widgets/{id}', new class extends RestRoute {
    #[Property( 'The widget to return.' ), Range( min: 1 )]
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

The property named like a `{token}` in the pattern binds to it, and its type decides what the token matches. See [RestApi](README.md).

`$version` is combined with the plugin's slug to form WordPress's REST namespace, `{plugin-slug}/{version}`. For plugin `acme-plugin`, the route above is `/wp-json/acme-plugin/v1/widgets/1`.

RestApi registers the routes with the fewest open tokens first. An open token is one whose property is not an `int` or an enum.

Routes with equal counts register in filename order. So `/widgets/special` wins over `/widgets/{slug}`.

## Generated starting point

[`wp zt make route <name>`](../../commands/make-route.md) writes this file:

```php
<?php
/**
 * GET /books
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\RestApi\Route;
use Acme\Plugin\Core\Modules\RestApi\RestRoute;
// use Acme\Plugin\Core\Modules\Validation\Property;
// use Acme\Plugin\Core\Modules\Validation\Rule;
// use Acme\Plugin\Core\Modules\Validation\Rules\Range;

return Route::get(
	'v1',
	'/books',
	new class() extends RestRoute {

		// A {token} in the pattern, or a parameter of the same name, binds to a
		// typed property. A property with no default is required.
		// Uncomment to use:

		// #[Property( 'The widget to return.' ), Range( min: 1 )]
		// public int $id;

		// A rule that states its limit in the schema lets a client read the limit
		// before it calls. A check covers what a schema cannot say, such as that a
		// row exists.
		// Return null when the value is fine, or the message:

		// #[Rule( check: array( self::class, 'is_known' ) )]
		// public int $id;

		// public static function is_known( $value ): ?string {
		//     return null !== acme_find_widget( $value ) ? null : \__( 'There is no such widget.', 'acme-plugin' );
		// }

		// When a second property needs the same rule, `wp zt make rule` gives it a
		// class.

		// An attribute cannot contain `__()`. To translate a description, drop it
		// from the attribute and return it from args(). That method adds to the
		// declarations, so the property keeps its type, rules and required state:

		// #[Property]
		// public int $id;

		// public function args(): array {
		//     return array(
		//         'id' => array( 'description' => \__( 'The widget to return.', 'acme-plugin' ) ),
		//     );
		// }

		// Authorization check, run before handle(). Replace 'manage_options' with
		// the capability the route needs. Return false or a WP_Error to refuse, and
		// true only for a route that anyone on the internet may call.

		// For a route on one item, ask about that item. 'edit_posts' lets any
		// author act on any post by changing the id. The properties are bound
		// already, so decide on the value handle() gets:

		// return \current_user_can( 'edit_post', $this->id );

		// If the item is not a post, check that it belongs to the current user.
		public function permission_check( WP_REST_Request $request ): bool|\WP_Error {
			return \current_user_can( 'manage_options' );
		}

		// Runs after permission_check() passes, with the properties bound: read
		// $this->id, not $request->get_param( 'id' ). An array is sent as JSON with
		// a 200; a WP_REST_Response sets the status, and a WP_Error refuses.
		public function handle( WP_REST_Request $request ): mixed {
			throw new \LogicException( 'GET /books: handle() is not written yet.' );
		}

		// Optional. The JSON Schema of the response that handle() returns, not of
		// the request. Null publishes no schema, and an array is published to an
		// OPTIONS request.
		public function schema(): ?array {
			return null;
		}
	}
);
```

## Methods

### `get( $version, $pattern, $route )`

Declare a GET route.

```php
public static function get( string $version, string $pattern, RestRoute $route ): self
```

|  | Details |
|---|---|
| **Parameters** | `$version` — The REST namespace version (`v1`, `v2`, ...)<br>`$pattern` — The URL pattern relative to the namespace, e.g. `/widgets/{id}`<br>`$route` — The route instance that handles the request |
| **Return** | `self` |
| **Throws** | — |

<br>

### `post( $version, $pattern, $route )`

Declare a POST route.

```php
public static function post( string $version, string $pattern, RestRoute $route ): self
```

|  | Details |
|---|---|
| **Parameters** | `$version` — The REST namespace version (`v1`, `v2`, ...)<br>`$pattern` — The URL pattern relative to the namespace, e.g. `/widgets`<br>`$route` — The route instance that handles the request |
| **Return** | `self` |
| **Throws** | — |

<br>

### `put( $version, $pattern, $route )`

Declare a PUT route.

```php
public static function put( string $version, string $pattern, RestRoute $route ): self
```

|  | Details |
|---|---|
| **Parameters** | `$version` — The REST namespace version (`v1`, `v2`, ...)<br>`$pattern` — The URL pattern relative to the namespace, e.g. `/widgets/{id}`<br>`$route` — The route instance that handles the request |
| **Return** | `self` |
| **Throws** | — |

A PUT route accepts PUT only, independent of any PATCH route on the same pattern.

<br>

### `patch( $version, $pattern, $route )`

Declare a PATCH route.

```php
public static function patch( string $version, string $pattern, RestRoute $route ): self
```

|  | Details |
|---|---|
| **Parameters** | `$version` — The REST namespace version (`v1`, `v2`, ...)<br>`$pattern` — The URL pattern relative to the namespace, e.g. `/widgets/{id}`<br>`$route` — The route instance that handles the request |
| **Return** | `self` |
| **Throws** | — |

<br>

### `delete( $version, $pattern, $route )`

Declare a DELETE route.

```php
public static function delete( string $version, string $pattern, RestRoute $route ): self
```

|  | Details |
|---|---|
| **Parameters** | `$version` — The REST namespace version (`v1`, `v2`, ...)<br>`$pattern` — The URL pattern relative to the namespace, e.g. `/widgets/{id}`<br>`$route` — The route instance that handles the request |
| **Return** | `self` |
| **Throws** | — |
