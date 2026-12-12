<!--
    Generated from src/Modules/Cookie.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Cookie

Dependencies [`transients`](../transients/)

Reads and writes this plugin's cookies, every one of them encrypted.

Every name is prefixed with your plugin slug, so `set( 'seen_tour', '1' )` writes `acme_plugin_seen_tour` and cannot collide with WordPress's own cookies or another plugin's. `get_cookie_name()` hands back the full name for the places you need it verbatim — JavaScript, or a caching plugin's exclusion list.

The defaults are the safe ones: `HttpOnly`, `Secure` whenever the site is on HTTPS, and `SameSite=Lax`, which is what lets a cookie survive the redirect that follows a form post.

Every value is sealed before it is sent: the browser holds ciphertext, so it can neither read a value nor change it unnoticed, and a cookie that was edited, written by hand or sealed under old salts reads as absent. Three pairs, differing only in what they hold:

| Write | Read | Holds |
|---|---|---|
| `set()` | `get()` | a string |
| `set_encrypted()` | `get_encrypted()` | any value, which comes back as itself |
| `set_flash()` | `get_flash()` | the same, for exactly one more request |

None of them is readable from JavaScript: they are `HttpOnly`, and a script could not open the seal anyway. A value your script needs goes into the page with `wp_add_inline_script()`.

[Adding it](#adding-it) &nbsp;·&nbsp; [Reading and writing](#reading-and-writing) &nbsp;·&nbsp; [Storing something structured](#storing-something-structured) &nbsp;·&nbsp; [Carrying a notice across a redirect](#carrying-a-notice-across-a-redirect) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add cookie
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it.** `Cookie` does nothing until something asks, so it goes at the top level — which `wp zt add` writes for you. Left out, the first `with( Cookie::class )` throws rather than building it, which [`wp zt doctor`](../../commands/doctor.md) catches before a request does.

```php
// bootstrap.php
return array(
    Cookie::class,
);
```

## Reading and writing

A lifetime of `0` is a session cookie, gone when the browser closes.

```php
$cookies = $plugin->get( Cookie::class );

$cookies->set( 'seen_tour', '1', WEEK_IN_SECONDS );

if ( '1' === $cookies->get( 'seen_tour' ) ) {
    return;
}

$cookies->forget( 'seen_tour' );
```

## Storing something structured

Serialized and encrypted on the way out, decrypted and restored on the way back, so an array survives the round trip and the browser sees ciphertext.

```php
$cookies->set_encrypted( 'cart', array( 'items' => array( 12, 40 ) ), DAY_IN_SECONDS );

$cart = $cookies->get_encrypted( 'cart', array( 'items' => array() ) );
```

## Carrying a notice across a redirect

A form handler redirects because the browser's current request is still the POST — a refresh resubmits it. But the redirect throws away everything the handler knew, which is why a saved page so often comes back with `?updated=1` in the URL: a query argument is the crude way to say one thing survived. It is also bookmarkable, so the notice reappears on every refresh, for a save that happened once.

`set_flash()` is the less crude way. The value survives exactly one request, is read once, and never reaches the URL.

```php
public function handle_submit(): void {
    $this->with( Options::class )->set( 'threshold', $this->threshold );

    $this->with( Cookie::class )->set_flash( array( 'saved' => __( 'Settings saved.', 'acme-plugin' ) ) );

    wp_safe_redirect( $this->get_page_url() );
    exit;
}

public function render(): void {
    $this->view( 'admin-pages/settings', array(
        'notice' => $this->get_flash( array() )['saved'] ?? '',
    ) );
}
```

`AdminPage::set_flash()` and `get_flash()` are the two-line version of this for a page, and need no wiring at all.

> [!IMPORTANT]
> Encryption stops the browser reading or forging the contents, and does nothing about size: browsers cap a cookie near 4 KB and drop a longer one without saying so, and sealing adds about a third. `set_flash()` handles that for you by moving a large payload into a transient. `set()` and `set_encrypted()` cannot — a cookie's lifetime is yours to choose and a transient could not honour it — so they refuse and say so, past `MAX_COOKIE_BYTES`.

## Changing the defaults

`Cookie` takes no configuration. The entry above is all it needs — reach it with `$this->with( Cookie::class )` from any module or discovered file, or `$plugin->get( Cookie::class )` from your entry file.

## Constants

### `FLASH_TTL`

```php
const FLASH_TTL = 30;
```

How long a flashed value waits to be read, in seconds.

### `FLASH_COOKIE`

```php
const FLASH_COOKIE = 'flash';
```

The cookie a flashed value travels in.

### `MAX_COOKIE_BYTES`

```php
const MAX_COOKIE_BYTES = 3072;
```

The largest value this will ask a browser to hold, in bytes.

## Methods

### `get( $name, $fallback )`

Read one of this plugin's cookies.

```php
public function get( string $name, ?string $fallback = null ): ?string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local name, without the plugin prefix<br>`$fallback` — Returned when there is nothing to read |
| **Return** | The value, or the fallback |
| **Throws** | — |

Only a value `set()` wrote comes back. A cookie edited in the browser, written by hand or left from before the salts were rotated does not authenticate, and reads exactly as an absent one.

<br>

### `has( $name )`

Whether the browser sent one of this plugin's cookies, intact.

```php
public function has( string $name ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local name, without the plugin prefix |
| **Return** | `bool` |
| **Throws** | — |

The way to tell an empty string apart from an absent cookie, which `get()` reports the same when its fallback is null. A cookie that does not authenticate counts as absent here too.

<br>

### `set( $name, $value, $lifetime )`

Write one of this plugin's cookies, encrypted.

```php
public function set( string $name, string $value, int $lifetime = 0 ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local name, without the plugin prefix<br>`$value` — What to store<br>`$lifetime` — Seconds from now; 0 for a session cookie |
| **Return** | Whether the header was sent |
| **Throws** | — |

The browser holds ciphertext, so it can neither read the value nor change it unnoticed. To hand a value to your JavaScript, print it into the page with `wp_add_inline_script()` instead: the cookie itself is `HttpOnly`, so no script could read it anyway.

The value is also put into `$_COOKIE`, so the rest of *this* request reads it back — PHP's own `setcookie()` does not, which is a reliable half hour of debugging for anyone who has not met it before.

<br>

### `forget( $name )`

Delete one of this plugin's cookies.

```php
public function forget( string $name ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local name, without the plugin prefix |
| **Return** | Whether the header was sent |
| **Throws** | — |

<br>

### `set_encrypted( $name, $value, $lifetime )`

Store any value, serialized and encrypted.

```php
public function set_encrypted( string $name, mixed $value, int $lifetime = 0 ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$value` — Anything `maybe_serialize()` can represent<br>`$name` — The local name, without the plugin prefix<br>`$lifetime` — Seconds from now; 0 for a session cookie |
| **Return** | Whether the header was sent |
| **Throws** | — |

`set()` for a value that is not a string: an array or an object arrives back as itself rather than as a string.

<br>

### `get_encrypted( $name, $fallback )`

Read a value written by `set_encrypted()`.

```php
public function get_encrypted( string $name, mixed $fallback = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local name, without the plugin prefix<br>`$fallback` — Returned when there is nothing to read |
| **Return** | The stored value, or the fallback |
| **Throws** | — |

A value that does not authenticate is discarded exactly as an absent one is, and silently: a cookie the browser truncated, a cookie left over from before the salts were rotated, and a cookie somebody edited are one event from here, and none of them is a developer's mistake to warn about.

<br>

### `set_flash( $value, $name )`

Store a value for the next request only.

```php
public function set_flash( mixed $value, string $name = self::FLASH_COOKIE ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$value` — Anything `maybe_serialize()` can represent<br>`$name` — The cookie to travel in, when one flash is not enough |
| **Return** | Whether the header was sent |
| **Throws** | — |

Survives exactly one redirect, encrypted like `set_encrypted()`, and nothing of it reaches the URL. Its expiry is sealed in with it, so a copied cookie replayed after `FLASH_TTL` is refused here, not only dropped by a browser that honours the cookie's own expiry.

<br>

### `get_flash( $fallback, $name )`

Take a flashed value, which can be read only once.

```php
public function get_flash( mixed $fallback = null, string $name = self::FLASH_COOKIE ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$fallback` — Returned when nothing was flashed<br>`$name` — The cookie it travelled in |
| **Return** | The flashed value, or the fallback |
| **Throws** | — |

The second call returns the fallback: reading deletes the cookie, so a refresh does not show a notice again for something that already happened. WordPress's own `get_settings_errors()` consumes its transient the same way.

Deleting a cookie means sending one, so call this before anything is echoed. Past that the value still reads once, and the cookie lapses on its own `FLASH_TTL` instead of being cleared outright. An `AdminPage` has this handled: its own `get_flash()` reads a value the module took while headers were still open.

<br>

### `get_cookie_name( $name )`

The full name a cookie is stored under.

```php
public function get_cookie_name( string $name ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local name |
| **Return** | The full cookie name |
| **Throws** | — |

Your slug joined to the local name with `_`, the separator WordPress uses for its own cookies. Reach for this wherever the name is needed outside PHP — reading it in JavaScript, or naming it in a caching plugin's exclusion list.

<br>

### `on_wp_init( $callback, $priority )`

*Inherited from [`Module`](../module.md).*

Run a callback on `init`, or immediately if `init` has already fired.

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

- [`transients`](../transients/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add cookie`](../../commands/add.md) — the command that copies it
