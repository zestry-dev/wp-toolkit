<!--
    Generated from src/Modules/MetaBoxes/MetaBox.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# MetaBox

[A box](#a-box) &nbsp;·&nbsp; [Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [You must implement](#you-must-implement) &nbsp;·&nbsp; [Methods you can use](#methods-you-can-use)

One panel on the post or comment edit screen.

A file in `resources/meta-boxes/` returns one of these. You write the markup and decide what to store. The module handles the nonce and the checks that decide whether a `save_post` is a save worth acting on.

## A box

`render()` writes the form. The module prints the nonce field. Escape what you print.

```php
use Acme\Plugin\Core\Modules\Fields\Fields;
use Acme\Plugin\Core\Modules\MetaBoxes\MetaBox;
use WP_Post;

return new class extends MetaBox {

    public function title(): string {
        return __( 'Book details', 'acme-plugin' );
    }

    public function screens(): array {
        return array( 'book' );
    }

    public function render( object $post ): void {
        $fields = $this->with( Fields::class );

        printf(
            '<label for="acme_rating">%s</label>
             <input type="number" id="acme_rating" name="acme_rating" value="%s" min="1" max="5">',
            esc_html__( 'Rating', 'acme-plugin' ),
            esc_attr( (string) $fields->get( $post->ID, 'acme_rating', '' ) )
        );
    }

    public function fields(): array {
        return array( 'acme_rating' );
    }

    public function save( object $post ): void {
        // The field above is already stored. Nothing else to do here.
    }
};
```

## Generated starting point

[`wp zt make meta-box <name>`](../../commands/make-meta-box.md) writes this file:

```php
<?php
/**
 * example meta box.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\MetaBoxes\MetaBox;
// use Acme\Plugin\Core\Modules\MetaBoxes\Context;
// use Acme\Plugin\Core\Modules\MetaBoxes\MetaBoxType;
// use Acme\Plugin\Core\Modules\MetaBoxes\Priority;

return new class() extends MetaBox {

	// The box id is this file's name: {plugin-slug}_example. WordPress stores
	// each user's collapsed and hidden choices under that id.
	//
	// If you rename the file, every user's choices are lost.

	// Reach any declared module with `$this->with( Fields::class )`.

	public function title(): string {
		return \__( 'Example', 'acme-plugin' );
	}

	// The post types this box appears on. The default is the built-in 'post'. A
	// comment box needs none, because WordPress has one comment screen.
	public function screens(): array {
		return array( 'post' );
	}

	// Post or Comment. WordPress draws boxes on those two screens only.
	//
	// public function object_type(): MetaBoxType {
	//     return MetaBoxType::Comment;
	// }

	// Your markup. Escape everything you print: esc_attr() for a value in an
	// attribute, esc_html() for a value in text. The nonce field is already
	// printed before this method runs.
	public function render( object $post ): void {
		\printf(
			'<input type="text" name="example" value="%s" class="widefat">',
			\esc_attr( (string) \get_post_meta( $post->ID, 'example', true ) )
		);
	}

	// The meta keys this form submits, named after your resources/fields/ files.
	// The Fields module reads, unslashes and writes each key present in the
	// request, so the field's validate() and sanitize() apply.
	//
	// public function fields(): array {
	//     return array( 'example' );
	// }

	// Runs only on a real save: not an autosave or a revision, with a valid nonce
	// and a user who may edit this post. It runs after the keys above are
	// stored, so it can do what that list cannot express.
	public function save( object $post ): void {
	}

	// The column and the position in it. Only the listed cases work. A box
	// registered under any other value is never drawn.
	//
	// public function context(): Context   { return Context::Side; }
	// public function priority(): Priority { return Priority::High; }
};
```

## You must implement

These 3 methods are abstract: a subclass that does not declare all of them will not load.

### `title()`

The heading shown on the panel.

```php
abstract public function title(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | A short, translated title |
| **Throws** | — |

<br>

### `render( $edited )`

Write the panel's markup.

```php
abstract public function render( object $edited ): void
```

|  | Details |
|---|---|
| **Parameters** | `$edited` — The object being edited |
| **Return** | — |
| **Throws** | — |

You escape everything you print: `esc_attr()` for a value in an attribute and `esc_html()` for a value in text. The module prints the nonce field before this method runs.

A post box may name the parameter `$post`, as the example does. It is a `WP_Comment` on the comment screen.

<br>

### `save( $edited )`

Store what the form submitted.

```php
abstract public function save( object $edited ): void
```

|  | Details |
|---|---|
| **Parameters** | `$edited` — The object being saved |
| **Return** | — |
| **Throws** | — |

**This runs only for a real save by a permitted user.** For a post, `save_post` also fires for autosaves and revisions. An autosave carries none of your fields.

A handler without a check would read them as empty and erase what is stored. A comment has neither case and arrives on `edit_comment`.

Before this method runs, the module checks the nonce and `can_edit()`. For a post it also skips autosaves and revisions.

`$edited` is the `WP_Post` or `WP_Comment` being saved, matching `object_type()`.

This method runs after every key named by `fields()` has been stored. It handles what that list cannot store. Leave it empty when the list covers everything.

`$_POST` holds raw values that nothing has unslashed. Writing through `Fields::set()` applies the field's `validate()`. WordPress applies its `sanitize()` on any write, including a bare `update_post_meta()`.

## Methods you can use

### `screens()`

The screens this box appears on.

```php
public function screens(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

Return post type names for a post box. Override this for a custom post type, because the default is the built-in `post`.

A comment box needs nothing here. WordPress renders one comment edit screen and cannot target a comment type. `comment` is the default and the only value that draws a box.

<br>

### `object_type()`

Which kind of screen this box belongs to.

```php
public function object_type(): MetaBoxType
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `MetaBoxType` |
| **Throws** | — |

<br>

### `fields()`

The meta keys this box's form submits.

```php
public function fields(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Meta keys declared by your `resources/fields/` files |
| **Throws** | — |

Name the keys and the module reads them. It unslashes each submitted value and writes it through `Fields::set()`, so the field's `validate()` and `sanitize()` both apply.

- A key the form did not submit is left alone and not written empty.
- A field the current user may not write is skipped without a message. The field's own `can_edit()` applies, so listing a field here does not bypass it.

```php
public function fields(): array {
    return array( 'acme_rating', 'acme_blurb' );
}
```

This covers a form whose inputs are named after the fields they edit. `save()` runs afterwards for anything else. A value assembled from several inputs, a taxonomy term and non-meta data are examples.

<br>

### `context()`

Which column of the edit screen the panel sits in.

```php
public function context(): Context
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `Context` |
| **Throws** | — |

<br>

### `priority()`

Where the panel sits among the others in its column.

```php
public function priority(): Priority
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `Priority` |
| **Throws** | — |

<br>

### `can_edit( $object_id, $user_id )`

Whether a user may save this box on a given object.

```php
public function can_edit( int $object_id, int $user_id ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$object_id` — The post or comment being saved<br>`$user_id` — The user saving it |
| **Return** | `bool` |
| **Throws** | — |

This is checked before `save()`, on top of the nonce. The default asks whether the user can edit the object, which the screen required to show them the box.

- To narrow it, call the default and add your condition: `parent::can_edit( $object_id, $user_id ) && ...`. Ask about `$user_id` with `user_can()`.
- Each field listed in `fields()` is checked again on its own. The module skips it when the user may not write it.

<br>

### `get_id()`

The identifier this box is registered under.

```php
final public function get_id(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

It is your filename with the plugin slug prefixed. A box's id is an element id on a screen that every plugin can add to. `resources/meta-boxes/details.php` gives `{plugin-slug}_details`.

<br>

### `meta_boxes()`

The module that discovered this box.

```php
final protected function meta_boxes(): MetaBoxes
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `MetaBoxes` |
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
