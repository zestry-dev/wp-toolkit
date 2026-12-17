<!--
    Generated from src/Modules/Request/UploadedFile.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# UploadedFile

[Storing one](#storing-one) &nbsp;·&nbsp; [Deciding for yourself](#deciding-for-yourself) &nbsp;·&nbsp; [Methods](#methods)

A file the request carried, as an object rather than five array keys.

Type an argument as one of these and the file arrives on the property:

```php
#[Property( 'The image to attach.' )]
public UploadedFile $image;

#[Property( 'Every page of the document.' ), ListOf( UploadedFile::class )]
public array $pages;
```

The property is filled before `handle()` runs. You never construct one, except in a test.

**Only a route or an AJAX action can take one**, because an upload is not JSON. An [Ability](../abilities/ability.md) that declares one throws at registration. Nothing validates the file for you: call `is_ok()` or `store()`, which checks it.

## Storing one

`store()` checks the upload, so a route that keeps the file needs three lines. It refuses a file that never arrived, and it only accepts the types WordPress allows.

```php
public function handle( WP_REST_Request $request ): WP_REST_Response|\WP_Error {
    $stored = $this->image->store();

    if ( is_wp_error( $stored ) ) {
        return $stored;
    }

    return new WP_REST_Response( array( 'url' => $stored['url'] ) );
}
```

## Deciding for yourself

```php
if ( ! $this->image->is_ok() ) {
    return new \WP_Error( 'acme_no_image', $this->image->get_error_message(), array( 'status' => 400 ) );
}

if ( $this->image->size > 5 * MB_IN_BYTES ) {
    return new \WP_Error( 'acme_image_too_large', __( 'Images must be under 5 MB.', 'acme-plugin' ), array( 'status' => 400 ) );
}

// 'mimes' maps a file-extension pattern, here `png`, to its media type.
$stored = $this->image->store( array( 'mimes' => array( 'png' => 'image/png' ) ) );
```

## Methods

### `__construct( $name, $type, $tmp_name, $error, $size )`

```php
public function __construct( public readonly string $name, public readonly string $type, public readonly string $tmp_name, public readonly int $error, public readonly int $size )
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The name the file had on the sender's machine<br>`$type` — The media type the sender claimed. The sender chose it, so do not trust it<br>`$tmp_name` — Where PHP put it, valid only until this request ends<br>`$error` — One of PHP's `UPLOAD_ERR_*` constants<br>`$size` — Its size in bytes |
| **Return** | — |
| **Throws** | — |

<br>

### `store( $overrides )`

Move the file into the uploads directory.

```php
public function store( array $overrides = array() )
```

|  | Details |
|---|---|
| **Parameters** | `$overrides` — Options for `wp_handle_upload()` |
| **Return** | The array `file`, `url`, `type`, or the refusal |
| **Throws** | — |

It wraps `wp_handle_upload()` so that it works in a REST request. It checks `is_ok()` first, so a file that never arrived returns a clear error.

On success it returns WordPress's own array: `file` (the absolute path), `url` and `type`. Otherwise it returns a `WP_Error` carrying the status to answer with. Its codes are core's `rest_upload_no_data` and `rest_upload_unknown_error`, so a client written against the media endpoints handles them the same way.

```php
$stored = $this->image->store();

if ( is_wp_error( $stored ) ) {
    return $stored;
}
```

`$overrides` is passed to `wp_handle_upload()`, so `mimes` narrows what is accepted and `unique_filename_callback` names the result. `test_form` is always false, whatever you pass.

**In a test** no request carries a real upload, so build one from a fixture file of your own. Under WordPress's PHPUnit bootstrap a file that exists is accepted:

```php
$fixture = __DIR__ . '/fixtures/logo.png';
$file    = new UploadedFile( 'logo.png', 'image/png', $fixture, UPLOAD_ERR_OK, filesize( $fixture ) );
$stored  = $file->store();

$this->assertFileExists( $stored['file'] );
```

This stores the file. Adding it to the media library is a second step: `wp_insert_attachment()` with the path this returns.

<br>

### `is_ok()`

Whether the file arrived.

```php
public function is_ok(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

A request can carry a file that did not arrive. It may be too large for the server, cut off part way, or have nowhere to be written. Ask before reading.

<br>

### `get_error_message()`

Why the file did not arrive, in a sentence you can show someone.

```php
public function get_error_message(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Empty when it did arrive |
| **Throws** | — |

<br>

### `to_array()`

The five keys back in the shape WordPress's own upload handling expects.

```php
public function to_array(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

Call `is_ok()` before passing this array to `media_handle_sideload()`. The sideload functions do not check that PHP received the file in this request.
