<!--
    Generated from src/Modules/RestApi/RestRoute.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# RestRoute

Base class for a file-based REST API route that handles one HTTP method.

A route file returns a `Route`, which wraps a `RestRoute` instance. `Route` declares the method, version and URL pattern. This class does the work (see `RestApi`).

Inside it, `$this->with()` gives you any module. Before `handle()` runs, the module sets each declared property to the checked value from the request. See [`Property`](../validation/property.md).

A response `schema()` is published only if you override it.

A route file describes its permission and its bound parameters, and implements one `handle()` for the method its `Route` declares.

One file handles one HTTP method. `get.php` and `post.php` for the same resource are two route files, each with its own `permission_check()` and properties. Shared code goes in two places:

- Logic, such as loading the resource: a module of your own, reached with `with()`.
- A limit: a rule class (`wp zt make rule`).

## You must implement

These 2 methods are abstract: a subclass that does not declare all of them will not load.

### `permission_check( $request )`

Decide whether the current request may reach this route.

```php
abstract public function permission_check( WP_REST_Request $request ): bool|\WP_Error
```

|  | Details |
|---|---|
| **Parameters** | `$request` — The current REST request |
| **Return** | True to allow the request, false or a WP_Error to refuse it |
| **Throws** | — |

Return false to refuse the request with a 401 or 403. Return `true` explicitly from a route open to the public.

To refuse with a message, use `deny()`. If you return your own `WP_Error`, add `'status' => 403`, or it goes out as a 500.

## Authentication is already done: this method is authorization

WordPress has identified the caller before this method runs:

| How the caller signed in | What `current_user_can()` sees |
| --- | --- |
| A login cookie with a valid `wp_rest` nonce | that user |
| An application password (for scripts) | that user |
| A login cookie with a wrong nonce | the request never reaches this method: a 403 |
| A login cookie with no nonce | a logged-out visitor (user 0) |

`current_user_can()` is usually the whole answer, and its `false` gives the right status. `deny()` adds a message. `is_application_password()` tells you when to refuse a long-lived credential.

## Your arguments are already bound

Every declared property holds what the caller sent. It is checked against its schema, cast, and cleaned by each rule's `sanitize()` (see [Rule](../validation/rule.md)). Decide on `$this->id`, the value `handle()` acts on.

```php
public function permission_check( WP_REST_Request $request ): bool|\WP_Error {
    return current_user_can( 'edit_post', $this->id );
}
```

- Do not decide on `$request['id']`. It holds the value as sent: `?ids=1,2` is the string `"1,2"` there, and `array( 1, 2 )` in `$this->ids`.
- A rule's `check()` has not run yet. It runs after this method allows the request, so a refused caller never learns what it would have said.
- An optional property that the caller left out holds its default.

## A public route is public to the internet

`return true;` means anyone can call the route, signed in or not. Every logged-out visitor shares one nonce (user id 0), so a nonce does not make an anonymous route safe. Treat everything that reaches it as hostile:

- Check and clean every input.
- Rate-limit by IP or by another key you control.
- Add a token of your own that your page sends with the submission.

<br>

### `handle( $request )`

Handle the request.

```php
abstract public function handle( WP_REST_Request $request ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$request` — The current REST request |
| **Return** | The data to send, a WP_REST_Response or a WP_Error |
| **Throws** | — |

Runs only after permission_check() has allowed the request. By then every rule on the declared properties (see `Property`) has passed, and the values are bound. Read `$this->id`, not `$request`.

Return what the caller gets. WordPress passes it through `rest_ensure_response()`:

- An array or a scalar is sent as JSON with a 200.
- A `WP_REST_Response` sets its own status and headers.
- A `WP_Error` becomes an error response with the `status` in its data.

## Methods you can use

### `schema()`

Describe the shape of this route's response, conforming to JSON Schema.

```php
public function schema(): ?array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | A JSON Schema description of the response, or null to publish none |
| **Throws** | — |

Optional. Left out, the route publishes no schema.

The schema documents the response that handle() returns, not what a request accepts. A client retrieves it with an OPTIONS request or `?context=help`.

<br>

### `args()`

State the parts of an argument's schema an attribute cannot carry.

```php
public function args(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Partial schemas, keyed by argument name |
| **Throws** | — |

The usual use is a translated description. An attribute allows only constant expressions, so `__()` cannot go inside one. Leave the description off the attribute and name the argument here:

```php
// Still the declaration: the type, the default and the binding come from
// here. Only the description moved.
#[Property]
public string $order_by = 'date';

public function args(): array {
    return array(
        'order_by' => array( 'description' => __( 'How to sort.', 'acme-plugin' ) ),
    );
}
```

What you return is merged into the args your declared properties already produce (see [`Property`](../validation/property.md)), keyed by argument name. An argument you name nothing for keeps everything it had.

Values computed at runtime, like the list of post types, go here too: `'enum' => get_post_types()`.

**Write the entries flat, as `register_rest_route()` does, not under `properties`:**

```php
// Right.
return array( 'order_by' => array( 'description' => '...' ) );

// Wrong: registers two parameters called "type" and "properties".
return array( 'type' => 'object', 'properties' => array( ... ) );
```

An entry is a map, and a map is merged into the derived entry. A list, such as an `enum`, is replaced whole. `required` is a boolean on the entry.

An argument with no property behind it is published and nothing binds it. Read its value from `$request`.

<br>

### `deny( $message, $code )`

Refuse the request with the status that tells a client what to do next.

```php
protected function deny( string $message, string $code = 'rest_forbidden' ): \WP_Error
```

|  | Details |
|---|---|
| **Parameters** | `$message` — Why the request is refused, already translated<br>`$code` — Distinguishes this refusal from your others |
| **Return** | An error carrying that message and code at the right status |
| **Throws** | — |

The status comes from `rest_authorization_required_code()`: **401 when nobody is logged in, 403 when someone is.** A 401 tells a client to authenticate and retry. A 403 tells it that retrying will not help.

Returning `false` gives the same status with WordPress's generic message. This method adds a message that names the reason.

Give a `$code` when a client has to tell your refusals apart. **Messages are translated, so a client cannot branch on them.** The code is the only stable part of the response:

```php
return $this->deny( __( 'Your trial has ended.', 'acme-plugin' ), 'trial_expired' );
// {"code":"trial_expired","message":"Your trial has ended.", ...}
```

A code does not start with your plugin slug. The default is core's `rest_forbidden`, so a client that handles it generically keeps working. Pick a code unlikely to clash with core's, such as `trial_expired`.

<br>

### `is_application_password()`

Whether an application password authenticated this request.

```php
protected function is_application_password(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | True when the request authenticated with an application password |
| **Throws** | — |

An application password is a long-lived WordPress credential, often kept in a script. Accepting one needs nothing from you.

A route that changes credentials or billing can refuse it, to require a person:

```php
if ( $this->is_application_password() ) {
    return $this->deny( __( 'This action requires an interactive session.', 'acme-plugin' ) );
}
```

<br>

### `get_application_password_uuid()`

The UUID of the application password that authenticated this request.

```php
protected function get_application_password_uuid(): ?string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The password's UUID, or null |
| **Throws** | — |

Identifies which credential was used, so you can log or revoke it. Returns null when the request did not use one.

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
