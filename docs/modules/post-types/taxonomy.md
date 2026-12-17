<!--
    Generated from src/Modules/PostTypes/Taxonomy.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Taxonomy

[Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

Base class for a file-based custom taxonomy registration.

A taxonomy file returns a subclass instance. The PostTypes module wires it, calls `get_args()` and passes the result to WordPress core's `register_taxonomy()`.

Only `singular_name()`, `plural_name()` and `object_types()` are required. Unlike a `PostType`, a taxonomy must also say what it attaches to.

`get_args()` builds a full label set from the first two. Without that label set, WordPress core falls back to the generic 'Tags' and 'Categories' wording of the built-in taxonomies.

The taxonomy's name comes from its filename, not from this class: `resources/taxonomies/genre.php` registers as `genre`. Like a post type name, it is not prefixed with your plugin slug. WordPress caps a taxonomy name at 32 characters, so use a short, plain, globally unique name.

Taxonomies are registered after every post type (see `PostTypes`). `object_types()` can therefore name any post type your plugin discovers, in either directory, whatever the file order.

A file at `resources/taxonomies/genre.php` attaches to a `book` post type discovered from `resources/post-types/book.php`. `wp zt make taxonomy <name>` generates a starting point.

## Generated starting point

[`wp zt make taxonomy <name>`](../../commands/make-taxonomy.md) writes this file:

> [!IMPORTANT]
> **A taxonomy name is not prefixed with your plugin slug.** The second plugin that registers `genre` replaces the first one's arguments and labels. Put your own prefix in the filename: `resources/taxonomies/acme-genre.php`.

```php
<?php
/**
 * Example taxonomy.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\PostTypes\Taxonomy;

return new class() extends Taxonomy {

	// The taxonomy name is this file's name: example, with no plugin prefix
	// (WordPress allows 32 characters).
	//
	// If you rename the file, every term already assigned keeps the old name.
	// The terms stay in the database and appear nowhere.

	// For example 'Genre'. The toolkit builds every label WordPress needs from it.
	public function singular_name(): string {
		return \__( 'Genre', 'acme-plugin' );
	}

	// For example 'Genres'.
	public function plural_name(): string {
		return \__( 'Genres', 'acme-plugin' );
	}

	// The post type names this taxonomy attaches to: a post type from this
	// plugin's resources/post-types/ directory, or any registered post type,
	// including WordPress's built-in 'post'.
	public function object_types(): array {
		return array( 'book' );
	}

	// An empty array (default) uses the labels built from the names above. It
	// does not turn labels off.
	//
	// For a hierarchical taxonomy, add 'parent_item' and 'parent_item_colon'
	// here. The defaults leave them out, as WordPress core does for a flat
	// taxonomy.
	public function labels(): array {
		return array();
	}

	// False (default) is flat, with comma-separated tag input, like Tags. True
	// gives parent and child terms with a checkbox tree, like Categories.
	public function is_hierarchical(): bool {
		return false;
	}

	// Whether the REST API exposes this taxonomy and the block editor can use it.
	public function is_shown_in_rest(): bool {
		return true;
	}

	// A bundle. WordPress derives publicly_queryable, show_ui and
	// show_in_nav_menus from it. show_in_menu, show_tagcloud and
	// show_in_quick_edit follow show_ui.
	public function is_public(): bool {
		return true;
	}

	// Each argument in that bundle has a method of its own: is_shown_in_ui(),
	// is_shown_in_menu(), is_shown_in_nav_menus(), is_publicly_queryable(),
	// is_shown_in_tagcloud() and is_shown_in_quick_edit().
	//
	// They are left out here, and their default, null, derives the value. Add
	// the ones you need for a mix that is_public() cannot express.
	//
	// For example, is_public() false with is_shown_in_ui() true gives a taxonomy
	// that is off the front end and editable in the admin.
	public function is_shown_in_ui(): ?bool {
		return null;
	}

	// The permalink structure of this taxonomy's term archive URLs, such as
	// /genre/sci-fi/. Return false to turn off pretty permalinks for it. It
	// takes WordPress's own `rewrite` keys.
	public function rewrite(): array|false {
		return array( 'slug' => $this->get_taxonomy() );
	}
};
```

## You must implement

These 3 methods are abstract: a subclass that does not declare all of them will not load.

### `singular_name()`

The singular display name, e.g. 'Genre'.

```php
abstract public function singular_name(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

<br>

### `plural_name()`

The plural display name, e.g. 'Genres'.

```php
abstract public function plural_name(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

<br>

### `object_types()`

The post type name(s) this taxonomy attaches to.

```php
abstract public function object_types(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

An entry may be a post type from your plugin's `resources/post-types/` directory (see `PostType`). It may also be any other registered post type, including WordPress's built-in `post`.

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

The base label set covers the commonly needed keys. Override this to replace a label or add a missing key, such as `parent_item` or `parent_item_colon` on a hierarchical taxonomy.

<br>

### `is_hierarchical()`

Whether this taxonomy behaves like categories (true) or tags (false).

```php
public function is_hierarchical(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

- A hierarchical taxonomy supports parent and child terms. The admin edits it with a checkbox tree, like WordPress's Category taxonomy.
- A non-hierarchical taxonomy is flat. The admin edits it with a comma-separated tag input, like WordPress's Tag taxonomy.

<br>

### `is_shown_in_rest()`

Whether this taxonomy is exposed through the REST API and block editor.

```php
public function is_shown_in_rest(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

<br>

### `is_public()`

Whether this taxonomy is intended for public display on the front end.

```php
public function is_public(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

This is a bundle: WordPress derives `publicly_queryable`, `show_ui` and `show_in_nav_menus` from it, and `show_in_menu`, `show_tagcloud` and `show_in_quick_edit` from `show_ui`. Each of those has its own method below to break out of the bundle one argument at a time.

<br>

### `is_shown_in_ui()`

Whether the taxonomy gets a management UI in the admin.

```php
public function is_shown_in_ui(): ?bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `?bool` |
| **Throws** | — |

Null (the default) lets WordPress derive it from `is_public()`. Return a bool for a combination `public` alone cannot express. For example, `is_public()` false and this true keep a taxonomy off the front end and editable in the admin.

<br>

### `is_shown_in_menu()`

Whether the taxonomy gets a submenu entry under its post type's menu.

```php
public function is_shown_in_menu(): ?bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `?bool` |
| **Throws** | — |

Requires `is_shown_in_ui()` to be on, and defaults to it.

<br>

### `is_shown_in_nav_menus()`

Whether the taxonomy's terms are offered when building a nav menu.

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

### `is_publicly_queryable()`

Whether front-end queries may request this taxonomy's term archives.

```php
public function is_publicly_queryable(): ?bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `?bool` |
| **Throws** | — |

Null (the default) derives it from `is_public()`.

<br>

### `is_shown_in_tagcloud()`

Whether the taxonomy is offered to the Tag Cloud widget.

```php
public function is_shown_in_tagcloud(): ?bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `?bool` |
| **Throws** | — |

Null (the default) derives it from `is_shown_in_ui()`.

<br>

### `is_shown_in_quick_edit()`

Whether the taxonomy is editable from the post list's `Quick Edit`.

```php
public function is_shown_in_quick_edit(): ?bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `?bool` |
| **Throws** | — |

Null (the default) derives it from `is_shown_in_ui()`.

<br>

### `rewrite()`

The permalink structure, or false to disable pretty permalinks for this taxonomy.

```php
public function rewrite(): array|false
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array\|false` |
| **Throws** | — |

Becomes WordPress's own `rewrite` argument, so it takes the same keys: `slug`, `with_front`, `hierarchical` and `ep_mask`.

<br>

### `get_taxonomy()`

This taxonomy's own name, as registered.

```php
final public function get_taxonomy(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

Read from the PostTypes module's registry, which derives it from the file's name in the taxonomies directory. The taxonomy object stores no name.

<br>

### `get_args()`

Build the full argument array passed to `register_taxonomy()`.

```php
public function get_args(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

Merges `get_default_labels()` with this taxonomy's own `labels()` overrides, then adds every other declared option. Override this method only for a `register_taxonomy()` argument that has no method above.

<br>

### `post_types()`

The PostTypes module that manages this taxonomy.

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
