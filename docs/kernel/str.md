<!--
    Generated from src/Kernel/Helpers/Str.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Str

The string operations you would otherwise write out at every use.

Most methods spell a name the way its destination spells names. Most names come from Laravel's `Str`, and three methods behave differently, as listed below.

All methods are static, so there is nothing to set up. Call `Str::kebab()` directly.

## Spelling a name for where it is going

```php
use Acme\Plugin\Core\Kernel\Helpers\Str;

Str::kebab( 'Send_Invoice' );     // 'send-invoice'  a filename, a hook
Str::snake( 'sendInvoice' );      // 'send_invoice'  a database column
Str::pascal( 'send-invoice' );    // 'SendInvoice'   a class name
Str::camel( 'send-invoice' );     // 'sendInvoice'   a JavaScript property
Str::headline( 'send-invoice' );  // 'Send Invoice'  a label
Str::slug( 'Café Menu' );         // 'cafe-menu'     an ability, a block, an npm scope
```

`kebab()`, `snake()`, `camel()`, `pascal()` and `headline()` agree with each other and with the names the toolkit derives from your filenames. `XMLHttpRequest` becomes `xml-http-request`, not one word.

Three methods differ from Laravel's on purpose:

- An acronym stays whole. `snake( 'LaravelPHPFramework' )` gives `laravel_php_framework`, not `laravel_p_h_p_framework`.
- `headline()` is for identifiers, not sentences.
- `limit()` counts its suffix towards the limit and keeps whole words.

## Methods

### `kebab( $value )`

Returns the kebab-case spelling, such as `send-invoice`.

```php
public static function kebab( string $value ): string
```

|  | Details |
|---|---|
| **Parameters** | `$value` — Any spelling |
| **Return** | `string` |
| **Throws** | — |

It calls WordPress's `_wp_to_kebab_case()`, which splits a name into words. The toolkit turns filenames into ability and command names this way.

<br>

### `snake( $value )`

Returns the snake_case spelling, such as `send_invoice`.

```php
public static function snake( string $value ): string
```

|  | Details |
|---|---|
| **Parameters** | `$value` — Any spelling |
| **Return** | `string` |
| **Throws** | — |

Dashes become underscores, as in a database column or a hook name.

<br>

### `camel( $value )`

Returns the camelCase spelling, such as `sendInvoice`.

```php
public static function camel( string $value ): string
```

|  | Details |
|---|---|
| **Parameters** | `$value` — Any spelling |
| **Return** | `string` |
| **Throws** | — |

The first word stays lowercase, as in a JavaScript property or a block attribute.

<br>

### `pascal( $value )`

Returns the PascalCase spelling, such as `SendInvoice`.

```php
public static function pascal( string $value ): string
```

|  | Details |
|---|---|
| **Parameters** | `$value` — Any spelling |
| **Return** | `string` |
| **Throws** | — |

Every word starts uppercase, as in a class name.

<br>

### `headline( $value )`

Returns a label such as `Send Invoice`, made from an identifier.

```php
public static function headline( string $value ): string
```

|  | Details |
|---|---|
| **Parameters** | `$value` — Any spelling |
| **Return** | `string` |
| **Throws** | — |

Pass an identifier: a filename, a slug or a key. Use it for identifiers, not prose: `jefFErson` becomes `Jef F Erson`.

For prose, use `mb_convert_case( $value, MB_CASE_TITLE, 'UTF-8' )`.

Do not show a derived label to users. Write a label with `__()` instead.

<br>

### `slug( $value, $separator )`

Returns a spelling such as `send-invoice` that holds only `[a-z0-9-]`.

```php
public static function slug( string $value, string $separator = '-' ): string
```

|  | Details |
|---|---|
| **Parameters** | `$value` — Any spelling<br>`$separator` — What replaces a dash. Default `-` |
| **Return** | `string` |
| **Throws** | — |

The method works in this order:

1. It transliterates accents with `remove_accents()`.
2. It converts to kebab-case, so `SendInvoice` comes apart into two words.
3. It drops everything outside ASCII letters, digits and dashes.
4. It collapses runs of dashes and trims dashes from both ends.

`kebab()` alone keeps accented and CJK letters, which an npm package name, a block name and an ability name refuse. `slug()` drops CJK letters, so `slug( '漢字' )` returns an empty string.

This method loses characters, unlike the other case methods. Use it only for names that must be ASCII, such as a block name.

<br>

### `squish( $value )`

Collapses every run of whitespace to one space and trims the ends.

```php
public static function squish( string $value ): string
```

|  | Details |
|---|---|
| **Parameters** | `$value` — The string to collapse |
| **Return** | `string` |
| **Throws** | — |

<br>

### `limit( $value, $limit, $suffix )`

Shortens a string to a length without cutting a word in half.

```php
public static function limit( string $value, int $limit, string $suffix = '…' ): string
```

|  | Details |
|---|---|
| **Parameters** | `$value` — The string to shorten<br>`$limit` — The most characters to return, suffix included<br>`$suffix` — Appended when the string had to be shortened |
| **Return** | `string` |
| **Throws** | — |

The suffix counts towards the limit, so the result is never longer than the limit you pass. That matters for a column width or a meta description length.

<br>

### `words( $value, $words, $suffix )`

Trims a string to whole words and appends a suffix when it cut.

```php
public static function words( string $value, int $words = 100, string $suffix = '…' ): string
```

|  | Details |
|---|---|
| **Parameters** | `$value` — The text to trim<br>`$words` — How many words to keep<br>`$suffix` — Appended only when the text is longer than that |
| **Return** | `string` |
| **Throws** | — |

The method calls WordPress's `wp_trim_words()`, which strips tags and normalizes whitespace. Its budget is a count of words, where `limit()` counts characters.

<br>

### `join_path( $segments )`

Joins path segments with exactly one separator between them.

```php
public static function join_path( string ...$segments ): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The joined path |
| **Throws** | — |

The method trims slashes from every segment before it joins them.

- It does not matter which side carried a slash.
- An empty segment adds nothing, so there is no doubled slash.
- A leading slash on the first segment is kept, because it marks an absolute path.

```php
Str::join_path( $plugin_root, 'views/', '/emails/receipt.php' );
```
