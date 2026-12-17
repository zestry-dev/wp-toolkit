<!--
    Generated from src/Modules/PostTypes/PostType.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# PostType

[Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

Base class for a file-based custom post type registration.

A post type file returns a subclass instance. The PostTypes module calls `get_args()` and passes the result to WordPress core's `register_post_type()`. Inside the class, `$this->with( Module::class )` gives you any module.

The post type's name comes from the file's name, not from this class. `resources/post-types/book.php` registers as `book`. `wp zt make post-type <name>` generates a starting point.

Only `singular_name()` and `plural_name()` are required. `get_args()` builds all the labels (Add New Book, Edit Book, ...) from your two names. Without them WordPress would show 'Add Post' and 'Search Posts'.

A few labels keep WordPress's defaults unless `labels()` supplies them: `name_admin_bar`, `parent_item_colon`, `items_list` and the `item_*` strings.

WordPress caps a post type name at 20 characters, so a plugin slug prefix would leave little room. Use a short, plain, globally unique name, as WooCommerce's `product` does.

## Generated starting point

[`wp zt make post-type <name>`](../../commands/make-post-type.md) writes this file:

> [!IMPORTANT]
> **A post type name is not prefixed with your plugin slug.** The second plugin that registers `book` replaces the first one's arguments, labels and capabilities. Put your own prefix in the filename: `resources/post-types/acme-book.php`.
>
> **Renaming the file orphans your posts.** Every saved post keeps the old name, stays in the database and appears nowhere.

```php
<?php
/**
 * Example post type.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\PostTypes\PostType;

return new class() extends PostType {

	// The post type name is this file's name: example, with no plugin prefix
	// (WordPress allows 20 characters).
	//
	// If you rename the file, every saved post keeps the old name. The posts
	// stay in the database and appear nowhere.

	// For example 'Book'. The toolkit builds every label WordPress needs from it
	// (Add New Book, Edit Book) in get_default_labels().
	public function singular_name(): string {
		return \__( 'Book', 'acme-plugin' );
	}

	// For example 'Books'.
	public function plural_name(): string {
		return \__( 'Books', 'acme-plugin' );
	}

	// An empty array (default) uses the labels built from the names above. It
	// does not turn labels off. Return a key here to override one label or add
	// another, such as array( 'parent_item_colon' => __( 'Parent Book:', 'acme-plugin' ) ).
	public function labels(): array {
		return array();
	}

	// The core editor features this post type has: 'title', 'editor',
	// 'thumbnail', 'excerpt', 'custom-fields' and others.
	public function supports(): array {
		return array( 'title', 'editor' );
	}

	// A bundle. WordPress derives publicly_queryable, show_ui, show_in_nav_menus
	// and exclude_from_search from it. show_in_menu follows show_ui, and
	// show_in_admin_bar follows show_in_menu.
	public function is_public(): bool {
		return true;
	}

	// Each argument in that bundle has a method of its own: is_shown_in_ui(),
	// is_shown_in_menu(), is_shown_in_nav_menus(), is_shown_in_admin_bar(),
	// is_publicly_queryable() and is_excluded_from_search().
	//
	// They are left out here, and their default, null, derives the value from
	// is_public(). Add the ones you need for a mix that is_public() cannot
	// express.
	//
	// For example, is_public() false with is_shown_in_ui() true gives a post
	// type that is off the front end and editable in the admin.
	public function is_shown_in_ui(): ?bool {
		return null;
	}

	// True gives an archive at the post type's default slug. A string gives an
	// archive at that slug. False gives no archive page.
	public function has_archive(): bool|string {
		return true;
	}

	// False (default) is flat, like Posts. True allows parent and child posts,
	// like Pages.
	public function is_hierarchical(): bool {
		return false;
	}

	// Whether the REST API exposes this post type and the block editor can use it.
	public function is_shown_in_rest(): bool {
		return true;
	}

	// The base name from which WordPress derives this post type's capabilities
	// (edit_{type}, delete_{type}s). 'post' reuses the built-in Post capabilities
	// with no setup.
	//
	// A different name gets its own capabilities. Grant them to a role, or nobody
	// can manage the post type, administrators included.
	//
	// WordPress checks each post's author and status against them. Grant
	// edit_others_{type}s only to a role that may edit other people's posts.
	public function capability_type(): string {
		return 'post';
	}

	// The permalink structure of this post type's URLs, or false to turn off
	// pretty permalinks for it. It takes WordPress's own `rewrite` keys.
	public function rewrite(): array|false {
		return array( 'slug' => $this->get_post_type() );
	}

	// The admin menu icon: a dashicon class name or an icon URL.
	public function menu_icon(): string {
		return 'dashicons-admin-post';
	}

	// Null (default): WordPress orders the menu item.
	public function menu_position(): ?int {
		return null;
	}
};
```

## You must implement

These 2 methods are abstract: a subclass that does not declare all of them will not load.

### `singular_name()`

The singular display name, e.g. 'Book'.

```php
abstract public function singular_name(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

Used as written for the `singular_name` label and the labels that name one item (`Add New Book`, `Edit Book`, ...). Write it in sentence case and pass it through `__()`. The menu label uses `plural_name()`.

<br>

### `plural_name()`

The plural display name, e.g. 'Books'.

```php
abstract public function plural_name(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

## Methods you can use

### `labels()`

Additional or overriding labels beyond `get_args()`'s defaults.

```php
public function labels(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

The base label set covers the commonly needed keys. Override this to replace a label or add a missing key, such as `parent_item_colon` on a hierarchical post type.

<br>

### `supports()`

The features this post type supports in the editor.

```php
public function supports(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Any of WordPress's post-type `supports` keys, e.g. 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields' |
| **Throws** | — |

<br>

### `is_public()`

Whether the post type is intended for public display on the front end.

```php
public function is_public(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

This is a bundle. WordPress derives the arguments in this table from it. Each has a method below that breaks out of the bundle:

| WordPress argument | Method | Follows |
| --- | --- | --- |
| `publicly_queryable` | `is_publicly_queryable()` | `public` |
| `show_ui` | `is_shown_in_ui()` | `public` |
| `show_in_nav_menus` | `is_shown_in_nav_menus()` | `public` |
| `exclude_from_search` | `is_excluded_from_search()` | the inverse of `public` |
| `show_in_menu` | `is_shown_in_menu()` | `show_ui` |
| `show_in_admin_bar` | `is_shown_in_admin_bar()` | `show_in_menu` |

<br>

### `is_shown_in_ui()`

Whether the post type gets a management UI in the admin.

```php
public function is_shown_in_ui(): ?bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `?bool` |
| **Throws** | — |

Null (the default) lets WordPress derive it from `is_public()`. Return a bool for a combination `public` alone cannot express. For example, `is_public()` false and this true keep a post type off the front end and editable in the admin.

<br>

### `is_shown_in_menu()`

Where the post type appears in the admin menu.

```php
public function is_shown_in_menu(): bool|string|null
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | True for a top-level menu of its own, false for no menu entry, or the slug of an existing top-level menu (`'tools.php'`, `'edit.php?post_type=book'`) to nest it there as a submenu |
| **Throws** | — |

Needs `is_shown_in_ui()` to be on. Null (the default) follows it.

<br>

### `is_shown_in_nav_menus()`

Whether the post type is offered when building a nav menu.

```php
public function is_shown_in_nav_menus(): ?bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `?bool` |
| **Throws** | — |

Null (the default) derives it from `is_public()`.

<br>

### `is_shown_in_admin_bar()`

Whether the post type appears in the admin bar's "+ New" menu.

```php
public function is_shown_in_admin_bar(): ?bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `?bool` |
| **Throws** | — |

Null (the default) derives it from `is_shown_in_menu()`.

<br>

### `is_publicly_queryable()`

Whether front-end queries may request this post type.

```php
public function is_publicly_queryable(): ?bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `?bool` |
| **Throws** | — |

Null (the default) derives it from `is_public()`. To make a post type admin-only, see `is_shown_in_ui()`.

<br>

### `is_excluded_from_search()`

Whether the post type is kept out of front-end search results.

```php
public function is_excluded_from_search(): ?bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `?bool` |
| **Throws** | — |

Null (the default) derives it from the inverse of `is_public()`. A public post type is searchable, and a non-public one is not.

<br>

### `has_archive()`

Whether this post type has an archive page.

```php
public function has_archive(): bool|string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | True for the default archive slug (the post type name), a string for a custom archive slug, or false to disable the archive entirely |
| **Throws** | — |

<br>

### `is_hierarchical()`

Whether child pages can be created (a hierarchical post type, like Pages).

```php
public function is_hierarchical(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

<br>

### `is_shown_in_rest()`

Whether this post type is exposed through the REST API and block editor.

```php
public function is_shown_in_rest(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

<br>

### `capability_type()`

The capability name that WordPress derives this post type's capabilities from.

```php
public function capability_type(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

WordPress builds names such as `edit_{type}` and `delete_{type}s` from it. Return `'post'` to reuse the built-in Post capabilities, which leaves nothing extra to manage. Return a distinct name to give this post type a capability set of its own.

> [!CAUTION]
> **Grant a custom capability type to a role before anyone can use it.** WordPress derives the capabilities but assigns them to no role. Until a role holds them, nobody can manage the post type, an administrator included.

For a capability type `book`, grant these:

- `edit_books`, `edit_others_books`, `edit_published_books` and `edit_private_books`
- `publish_books` and `read_private_books`
- `delete_books`, `delete_others_books`, `delete_published_books` and `delete_private_books`

A role that writes only its own posts gets the ones without `others`. See `has_mapped_capabilities()` for how WordPress applies them.

<br>

### `has_mapped_capabilities()`

Whether WordPress checks a post's author and status before a user acts on it.

```php
public function has_mapped_capabilities(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

On by default. Editing someone else's book then needs `edit_others_books`, and editing a published one needs `edit_published_books`.

This is `true` here even though WordPress defaults it to false for a capability type of its own. The value becomes WordPress's `map_meta_cap` argument.

> [!CAUTION]
> **Turning this off lets any holder of `edit_book` edit every post of the type.** Private posts are included. Turn it off only when your own [`map_meta_cap` filter](https://developer.wordpress.org/reference/hooks/map_meta_cap/) checks the post's author and status.

<br>

### `rewrite()`

The permalink structure, or false to disable pretty permalinks for this post type entirely.

```php
public function rewrite(): array|false
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array\|false` |
| **Throws** | — |

Becomes WordPress's own `rewrite` argument, so it takes the same keys: `slug`, `with_front`, `feeds`, `pages` and `ep_mask`.

<br>

### `menu_icon()`

The dashicon or custom icon shown in the admin menu.

```php
public function menu_icon(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | A dashicon class such as `dashicons-book`, an icon URL, or a `data:image/svg+xml;base64,` URI |
| **Throws** | — |

<br>

### `menu_position()`

The admin menu position, or null for the default ordering.

```php
public function menu_position(): ?int
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `?int` |
| **Throws** | — |

A lower number sits higher. Posts is at 5 and Comments at 25.

<br>

### `get_post_type()`

This post type's own name, as registered.

```php
final public function get_post_type(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

The registered name, taken from the file name. Use it when you need the name from inside the class, for example in a query.

<br>

### `get_args()`

Build the full argument array passed to `register_post_type()`.

```php
public function get_args(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

Merges `get_default_labels()` with this post type's `labels()` overrides, then adds every other declared option. Override this method only for a `register_post_type()` argument that has no method above.

<br>

### `post_types()`

The PostTypes module that manages this post type.

```php
final protected function post_types(): PostTypes
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `PostTypes` |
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
