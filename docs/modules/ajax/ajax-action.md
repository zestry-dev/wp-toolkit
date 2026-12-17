<!--
    Generated from src/Modules/Ajax/AjaxAction.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# AjaxAction

[Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

Base class for file-based AJAX action handlers.

An action file returns a subclass instance. The Ajax module:

- assigns the shared plugin,
- checks authorization with `permission_check()`,
- verifies the nonce when `is_nonce_required()` returns true,
- calls `handle()` and sends what it returns as JSON.

For example, `save-profile.php` can return `current_user_can( 'edit_user', $id )` from `permission_check()`, override `get_nonce_context()` with the profile ID, and implement `handle()`. A route and an ability have the same two methods.

`permission_check()` is abstract, so every action makes an explicit allow or refuse decision. A nonce proves the request was intended (CSRF protection), not that the user is permitted. Both checks run before `handle()`.

A file at `resources/actions/save-profile.php` registers as `wp_ajax_{plugin-slug}_save-profile` (see `Ajax::get_action_slug()`). `wp zt make action <name>` generates a starting point.

The page that triggers the action gets its URL, with a nonce attached, from the Ajax module: `$ajax->get_action_url( 'save-profile' )`. The module refuses the request before `handle()` runs in two cases:

- `permission_check()` refuses it.
- `is_nonce_required()` returns true, its default, and the nonce does not verify.

## What it takes

Declare each input as a typed property with `Property`, as in a route and an ability. Read it as `$this->post_id`:

```php
#[Property( 'Which post to act on.' )]
public int $post_id;
```

Before `permission_check()` runs, the module:

- checks the value against its schema,
- casts it,
- cleans it with each rule's `sanitize()`,
- binds it.

A capability decision can then name what it decides about: `current_user_can( 'edit_post', $this->post_id )`.

The rules' `check()` methods run after the capability and nonce checks pass.

An argument that does not fit, or a required argument left out, is refused before `handle()` runs. The response is a 400 with this body:

```json
{"success":false,"data":{"code":"rest_invalid_param","message":…,"params":[…],"errors":{"guests[1].email":…}}}
```

Nothing publishes an action's schema, so its descriptions need no translation.

A bound value is also unslashed. WordPress gives an AJAX hook `$_REQUEST` with its slashes, but unslashes a REST route's parameters. An action that declares no arguments reads the request itself and must call `wp_unslash()`.

## Generated starting point

[`wp zt make action <name>`](../../commands/make-action.md) writes this file:

```php
<?php
/**
 * example AJAX action.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\Ajax\AjaxAction;
// use Acme\Plugin\Core\Modules\Validation\Property;

return new class() extends AjaxAction {

	// The action is this file's name: {plugin-slug}_example. Your JavaScript
	// posts that name as `action`.
	//
	// If you rename the file, callers that still send the old name get
	// WordPress's bare `0`.

	// Declare what the action takes. The value is checked against its type,
	// unslashed, cast and bound before the methods below run, so read
	// $this->post_id, not $_POST['post_id']. A rule on the property refuses the
	// request after permission_check(). Uncomment to use:
	//
	// #[Property( 'Which post to act on.' )]
	// public int $post_id;


	// Authorization check, run before the nonce check and handle(). Return false
	// to refuse with a 403, or a WP_Error to give the reason (its 'status' data,
	// or 403).
	//
	// A nonce proves the user meant the request, not that the user is allowed,
	// so both checks run. Replace 'manage_options' with the capability this
	// action needs.
	//
	// For an action on one item, ask about that item. 'edit_posts' lets any
	// author act on any post by changing the id. Properties are bound before
	// this runs:
	//
	// return \current_user_can( 'edit_post', $this->post_id );
	//
	// If the item is not a post, check that it belongs to the current user.
	public function permission_check(): bool|\WP_Error {
		return \current_user_can( 'manage_options' );
	}

	// False (default): only logged-in users may call this action. A logged-out
	// request is refused with a 403 before permission_check() runs.
	//
	// Return true to let logged-out visitors call the action. A nonce does not
	// protect it, because WordPress mints every anonymous nonce under user id 0.
	// Treat every request to it as hostile input.
	public function is_public(): bool {
		return false;
	}

	// Scopes this action's nonce to one resource, such as a post ID, so the
	// nonce cannot be reused for another. Null scopes it to the action name.
	// Pass the same value when you create the nonce:
	// $ajax->create_action_nonce( $action_name, $context ).
	public function get_nonce_context(): string|int|null {
		return null;
	}

	// True (default): the request must carry a valid nonce, or it is refused
	// with a 403. The nonce is checked after permission_check(), before handle().
	//
	// Return false for an action that cannot carry a nonce, such as a public
	// webhook.
	public function is_nonce_required(): bool {
		return true;
	}

	// Runs after both checks pass. Return what the caller gets, sent as
	// {"success":true,"data":...}. Return a WP_Error for a failure the caller
	// should see (its 'status' data, or 500).
	public function handle(): mixed {
		throw new \LogicException( 'example: handle() is not written yet.' );
	}
};
```

## You must implement

These 2 methods are abstract: a subclass that does not declare all of them will not load.

### `permission_check()`

Decide whether the current request may run this action.

```php
abstract public function permission_check(): bool|\WP_Error
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | True when the current user may run the action |
| **Throws** | — |

Runs before the nonce check and before `handle()`.

- Return false to refuse the request with a 403.
- Return a `WP_Error` to say why. Its message reaches the caller, with the `status` in its data, or 403.

A typical implementation returns a `current_user_can()` call, with a resource id for meta capabilities. The method is abstract, so every action makes its own decision. An action open to any logged-in user returns `true`.

Declared properties are already bound: checked against their schema, cast, and cleaned by each rule's `sanitize()`. The check can decide on `$this->id`.

No rule's `check()` has run yet. The rules run after this method and the nonce check allow the request.

<br>

### `handle()`

Do the work, once the caller is authorized and every rule has passed.

```php
abstract public function handle(): mixed
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | What to send back, or a `WP_Error` |
| **Throws** | — |

Return what the caller should get. The module sends it as `{"success":true,"data":…}`.

Return a `WP_Error` for a failure the caller should see. The module sends `{"success":false,"data":[{"code":…,"message":…}]}` with the `status` in its data, or 500. As in a route and an ability, you do not send a response or end the request yourself.

## Methods you can use

### `is_public()`

Decide whether logged-out visitors may run the action.

```php
public function is_public(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Whether logged-out visitors may run this action |
| **Throws** | — |

Return true only for endpoints designed for unauthenticated requests. The default keeps the generated `wp_ajax_nopriv_` hook refusing with a 403.

> [!CAUTION]
> **A nonce does not protect an unauthenticated action.** Every anonymous visitor shares the nonce for an action, and an attacker gets one from any page that embeds `get_action_url()`. Treat every request as hostile: check input, rate-limit, and add your own per-request token.

<br>

### `get_nonce_context()`

Return the value that scopes the action's nonce, or null.

```php
public function get_nonce_context(): string|int|null
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Nonce context, or null for the default scope |
| **Throws** | — |

Return a resource identifier, such as a post ID, to create a nonce that cannot be reused for another resource. A raw int is accepted as it is: `return $this->post_id;` works. Declared properties are bound before this method runs, and the whole `string|int|null` range reaches `Ajax::verify_action_nonce()`.

The value must match the one the nonce was created with:

- the third argument to `Ajax::create_action_nonce()`, or
- the argument that the `$context_key` of `Ajax::get_action_url()` names.

Return null to scope the nonce to the action name alone.

<br>

### `is_nonce_required()`

Decide whether the dispatcher must verify a nonce.

```php
public function is_nonce_required(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Whether a request nonce is required |
| **Throws** | — |

A nonce protects state-changing endpoints against CSRF for authenticated users. It gives no CSRF protection on the public (`wp_ajax_nopriv_`) path, see `is_public()`. Requiring a nonce on an action that also allows unauthenticated access gives a false sense of security.

Override this method only for an endpoint that takes no nonce on purpose, such as a public webhook.

<br>

### `get_name()`

The action name this is dispatched under.

```php
final public function get_name(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

The name is your plugin slug, an underscore and your filename. `resources/actions/save-draft.php` answers to `{plugin-slug}_save-draft`, because `wp_ajax_*` is one namespace shared by every plugin. JavaScript sends this value as its `action` parameter.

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
