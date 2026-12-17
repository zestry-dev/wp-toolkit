<!--
    Generated from src/Modules/Cookie.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Cookie

Dependencies [`transients`](../transients/)

Reads and writes this plugin's cookies, every one of them encrypted.

Every cookie name starts with your plugin slug and an underscore. `set( 'seen_tour', '1' )` writes the cookie `acme-plugin_seen_tour`, a name that cannot collide with a WordPress cookie or another plugin's cookie. `get_cookie_name()` returns the full name.

Every cookie is sent with these attributes:

- `HttpOnly`, so no script can read it. To hand a value to your script, print it into the page with `wp_add_inline_script()`.
- `Secure` whenever the site is on HTTPS.
- `SameSite=Lax`: the browser sends the cookie when someone arrives from another site, such as a payment page.

Every value is encrypted before it is sent, so the browser can neither read it nor change it. A cookie that was edited, written by hand or encrypted under old salts reads as absent.

| Write | Read | Holds |
|---|---|---|
| `set()` | `get()` | an array or an object as itself, anything else as text |
| `set_flash()` | `get_flash()` | the same, for the next request only |

[Adding it](#adding-it) &nbsp;·&nbsp; [Reading and writing](#reading-and-writing) &nbsp;·&nbsp; [Storing something structured](#storing-something-structured) &nbsp;·&nbsp; [Carrying a notice across a redirect](#carrying-a-notice-across-a-redirect) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add cookie
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it.** `Cookie` is not `Bootable`, so it runs only when your code calls it and goes at the top level. `wp zt add` writes that for you. Left out, the first `with( Cookie::class )` throws rather than building it, which [`wp zt doctor`](../../commands/doctor.md) catches before a request does.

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

An array is serialized and encrypted on the way out, and restored on the way back. The browser sees only the encrypted value.

```php
$cookies->set( 'cart', array( 'items' => array( 12, 40 ) ), DAY_IN_SECONDS );

$cart = $cookies->get( 'cart', array( 'items' => array() ) );
```

## Carrying a notice across a redirect

A form handler redirects after a POST, so a refresh does not submit the form again. The redirect loses everything the handler knew.

A `?updated=1` in the URL carries one fact across. It is bookmarkable, so the notice shows again on every refresh.

`set_flash()` carries a value to the next request, outside the URL.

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

`AdminPage::set_flash()` and `get_flash()` do the same for an admin page, with no wiring.

> [!CAUTION]
> **Never decide what someone may do from a cookie's value.** A copied cookie reads the same for any user, and on any site of a network, until the salts change. Check `current_user_can()` and `get_current_user_id()` instead.

> [!IMPORTANT]
> **A cookie value is limited to `MAX_COOKIE_BYTES` once encrypted.** Browsers drop a cookie over about 4 KB without an error, and encryption adds about a third. `set()` refuses a larger value with a `_doing_it_wrong()` notice, and `set_flash()` moves it into a transient.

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

The largest cookie value this module asks a browser to keep, in bytes.

### `MAX_STORED_FLASH_BYTES`

```php
const MAX_STORED_FLASH_BYTES = 65536;
```

The most payload bytes `set_flash()` keeps in a transient.

## Methods

### `get( $name, $fallback )`

Read one of this plugin's cookies.

```php
public function get( string $name, mixed $fallback = null ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local name, without the plugin prefix<br>`$fallback` — Returned when there is nothing to read |
| **Return** | The value, or the fallback |
| **Throws** | — |

Returns only a value that `set()` wrote. An array or an object comes back as itself. Any other value comes back as text: `5` as `"5"`, `true` as `"1"`, and `false` or `null` as `""`.

A cookie that fails to decrypt returns the fallback, without a notice. That covers a cookie edited in the browser, written by hand, cut short, or written before the salts changed.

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

It tells an empty value from an absent cookie. `get()` returns `""` for both when its fallback is `""`. A cookie that fails to decrypt counts as absent.

<br>

### `set( $name, $value, $lifetime )`

Write one of this plugin's cookies, encrypted.

```php
public function set( string $name, mixed $value, int $lifetime = 0 ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local name, without the plugin prefix<br>`$value` — What to store<br>`$lifetime` — Seconds from now; 0 for a session cookie |
| **Return** | Whether the header was sent |
| **Throws** | — |

Takes any value `maybe_serialize()` can store. `get()` returns an array or an object as itself, and a number or a boolean as text.

The value is also put into `$_COOKIE`, so the rest of this request reads it back. PHP's own `setcookie()` does not do that.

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

### `set_flash( $value, $name )`

Store a value for the next request only.

```php
public function set_flash( mixed $value, string $name = self::FLASH_COOKIE ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$value` — Anything `maybe_serialize()` can represent<br>`$name` — The cookie to travel in, when one flash is not enough |
| **Return** | Whether the header was sent. False for a payload over `MAX_STORED_FLASH_BYTES` |
| **Throws** | — |

The value is encrypted like `set()`, and nothing of it reaches the URL. Its expiry is encrypted with it. A copied cookie sent back after `FLASH_TTL` returns nothing, even from a browser that ignores the cookie's own expiry.

<br>

### `get_flash( $fallback, $name )`

Take a flashed value and delete it, so a refresh does not show it again.

```php
public function get_flash( mixed $fallback = null, string $name = self::FLASH_COOKIE ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$fallback` — Returned when nothing was flashed<br>`$name` — The cookie it travelled in |
| **Return** | The flashed value, or the fallback |
| **Throws** | — |

Call this before anything is echoed, since deleting a cookie sends a header. After output has started:

- The cookie cannot be deleted. The next request returns the same flash again until `FLASH_TTL` has passed.
- A flash stored in a transient still reads once, because its transient is deleted on the first read.

An `AdminPage` handles this for you. Its own `get_flash()` returns a value the module read while a header could still be sent.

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
| **Throws** | `InvalidArgumentException` — When the name holds any other character, or is empty |

The name is your slug, an underscore, then the local name. WordPress uses the underscore in its own cookie names too. The slug keeps its dashes: `acme-plugin` and `seen_tour` give `acme-plugin_seen_tour`.

Use it wherever the name is needed outside PHP, such as a caching plugin's exclusion list.

The local name holds letters, digits, `_` and `-`. PHP reads a `.` back as `_`, so such a cookie would never read. A space, `;` or `=` is not valid in a header.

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

- [`transients`](../transients/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add cookie`](../../commands/add.md) — the command that copies it
