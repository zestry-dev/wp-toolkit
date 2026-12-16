<!--
    Generated from src/Modules/Ajax/Ajax.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Ajax

Discovers `resources/actions/` &nbsp;·&nbsp; Each file returns [`AjaxAction`](ajax-action.md) &nbsp;·&nbsp; Dependencies [`path`](../path/), [`request`](../request/), [`validation`](../validation/)

Discovers plugin AJAX actions and registers their WordPress hooks.

An action directory contains PHP files named after the action, such as `resources/actions/save-profile.php`. Each file returns an AjaxAction instance. During an AJAX request the module maps the file to the hook `wp_ajax_{plugin-slug}_{action}`.

It always registers the `wp_ajax_nopriv_` hook too. That hook runs the action only when `is_public()` returns true.

The module loads only the action that the request names, because `admin-ajax.php` answers one action per request:

- A request for `{plugin-slug}_save-profile` loads `save-profile.php` and no
other file.
- A request for anything else, such as WordPress's heartbeat or another
plugin's action, loads no file.

So an action that calls another action finds no hooks of the other registered.

## Reach for a REST route first

For a new feature, a `Route` is usually the better choice. The difference is more than the transport:

- **A route publishes what it accepts.** Both take `#[Property]` on a typed
property, checked and bound before your code runs. Only a route turns it into a schema that a client can read.
- **A route is callable by anything.** `admin-ajax.php` answers one URL with an
`action` parameter, a WordPress convention. A route is an ordinary HTTP endpoint with a versioned namespace.
- **A route composes with the rest of this toolkit.** An
`Ability` is reachable over REST, from an AI agent and from your own PHP at once. An AJAX action cannot take part.

An action is served by `admin-ajax.php`, which WordPress's heartbeat and many existing admin screens already call.

[Adding it](#adding-it) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Writing an AjaxAction](#writing-an-ajaxaction) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add ajax
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the heading says when.** `Ajax` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'init' => array(
        Ajax::class,
    ),
);
```

## Changing the defaults

`Ajax` takes no configuration. The entry above is all it needs — reach it with `$this->with( Ajax::class )` from any module or discovered file, or `$plugin->get( Ajax::class )` from your entry file.

## Writing an AjaxAction

A file in `resources/actions/` returns an [`AjaxAction`](ajax-action.md) instance, which [`wp zt make action <name>`](../../commands/make-action.md) generates.

## Constants

### `FORBIDDEN_ERROR_CODE`

```php
const FORBIDDEN_ERROR_CODE = 'forbidden';
```

The `WP_Error` code of the module's own refusals.

### `ACTIONS_ROOT`

```php
const ACTIONS_ROOT = 'resources/actions';
```

The plugin-relative directory of action files.

## Methods

### `is_ajax_request()`

Determine whether the current request is handled by admin-ajax.php.

```php
public function is_ajax_request(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | True for an AJAX request |
| **Throws** | — |

Calls `wp_doing_ajax()`, not the `DOING_AJAX` constant, so the result passes through the `wp_doing_ajax` filter.

<br>

### `get_action_slug( $name )`

Build the WordPress action name, namespaced to your plugin.

```php
public function get_action_slug( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local action name |
| **Return** | The namespaced action name |
| **Throws** | — |

<br>

### `create_action_nonce( $name, $context )`

Create a nonce for an action and optional context.

```php
public function create_action_nonce( string $name, string|int|null $context = null ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local action name<br>`$context` — The optional nonce context |
| **Return** | The generated nonce |
| **Throws** | — |

`$context` accepts an int as well as a string, such as a post ID. The method appends it to the action name either way, so `123` and `'123'` produce the same nonce.

Only `null` and `''` mean "no context". A context of `0` scopes the nonce like any other value.

<br>

### `get_action_url( $name, $args, $context_key )`

Build the admin-ajax.php URL for an action.

```php
public function get_action_url( string $name, array $args = array(), ?string $context_key = null ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local action name<br>`$args` — Request arguments<br>`$context_key` — Argument key whose value scopes the nonce |
| **Return** | The action URL |
| **Throws** | `InvalidArgumentException` — When the named argument is not a string or an int |

Pass `$context_key` to scope the nonce to one of the request arguments. `get_action_url( 'edit', array( 'post_id' => 123 ), 'post_id' )` creates the nonce against `123`, and the action's `AjaxAction::get_nonce_context()` must return `123` for verification to pass.

<br>

### `verify_action_nonce( $name, $context )`

Verify the nonce supplied with the current request.

```php
public function verify_action_nonce( string $name, string|int|null $context = null ): int|false
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local action name<br>`$context` — The optional nonce context |
| **Return** | The nonce age or false when invalid |
| **Throws** | — |

`$context` must be the value the nonce was created with. As when creating, only `null` and `''` mean "no context". See `create_action_nonce()`.

<br>

### `get_name_of( $action )`

The name an action is registered under, from the file it was discovered in.

```php
public function get_name_of( AjaxAction $action ): string
```

|  | Details |
|---|---|
| **Parameters** | `$action` — The instance to look up |
| **Return** | The `{plugin-slug}_{name}` name it is registered under |
| **Throws** | `InvalidArgumentException` — When the instance was not discovered by this module |

<br>

### `get_discovered_actions()`

Every discovered action, keyed by its local name.

```php
public function get_discovered_actions(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Wired instances keyed by local name |
| **Throws** | `DiscoveryException` — When a file returns the wrong value |

The module keeps the instances, so `get_name_of()` compares against the instances a caller holds.

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

Runs a callback on `init`, or immediately if `init` has already fired.

```php
final public function on_wp_init( callable $callback, int $priority = 10 ): void
```

|  | Details |
|---|---|
| **Parameters** | `$callback` — What to run<br>`$priority` — WordPress hook priority, honoured only while `init` is still ahead |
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

- [`AjaxAction`](ajax-action.md) — what a file in `resources/actions/` returns
- [`path`](../path/) — copied in alongside this one
- [`request`](../request/) — copied in alongside this one
- [`validation`](../validation/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add ajax`](../../commands/add.md) — the command that copies it
