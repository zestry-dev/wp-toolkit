<!--
    Generated from src/Modules/Fields/Field.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Field

[A field](#a-field) &nbsp;·&nbsp; [Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [Methods](#methods)

One piece of meta (post, term, user or comment) with a type and a schema.

A file in `resources/fields/` returns one of these. It names what it attaches to. It works the same for your own post type, another post type, and term, user and comment meta.

Registering meta gives it:

- a type and a sanitizer,
- a permission check, which is WordPress's capability check, and
- a place in the REST API.

Calling `update_post_meta()` alone gives it none of these. `Fields::set()` called directly checks no permission. The block editor reads and writes meta over REST, so your editor JavaScript binds to a registered field only.

**A field holds one value per object.** For several values, return `array` from `type()` and store them in one row. REST and the block editor expect that shape.

Meta stored as an array cannot be searched by its individual entries. To find posts by one of the values, use a taxonomy.

## A field

```php
// resources/fields/acme_rating.php
use Acme\Plugin\Core\Modules\Fields\Field;

return new class extends Field {

    public function subtypes(): array {
        return array( 'book' );
    }

    public function type(): string {
        return 'integer';
    }

    public function sanitize( mixed $value ): mixed {
        return max( 1, min( 5, (int) $value ) );
    }
};
```

> [!IMPORTANT]
> **Choose the key as if every plugin on the site can see it, because the toolkit adds no prefix.** Two plugins that register `rating` share one meta key, and the second loses. Put your own prefix in the filename: `resources/fields/acme_rating.php`.

## Generated starting point

[`wp zt make field <name>`](../../commands/make-field.md) writes this file:

```php
<?php
/**
 * example meta field.
 */

declare( strict_types=1 );

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Acme\Plugin\Core\Modules\Fields\Field;
use Acme\Plugin\Core\Modules\Fields\MetaType;

return new class() extends Field {

	// The meta key is this file's name: example. Every plugin shares the meta
	// keys of a post. Prefix the file name when the field attaches to a post type
	// you do not own.
	//
	// WordPress protects a key that starts with an underscore, so a file named
	// `_example.php` is protected. This method protects a key of any spelling.
	//
	// A protected key has no Custom Fields panel entry, and no block can bind to
	// it. can_edit() decides who may write the field either way.
	//
	// public function is_protected(): ?bool {
	//     return true;
	// }

	// What the field attaches to within its object type: post type names for post
	// meta, taxonomy names for term meta. An empty list means every subtype.
	//
	// The subtypes also decide that the field owns its key. The Fields accessors
	// then refuse to write the key to a post type it was not registered for.
	// Nothing would clean or check the value there.
	public function subtypes(): array {
		return array( 'book' );
	}

	// The meta table that stores the field: Post, Term, User or Comment. A key is
	// unique only within one table.
	public function object_type(): MetaType {
		return MetaType::Post;
	}

	// string, boolean, integer, number, array or object. An array or object shown
	// in REST needs a schema. See is_shown_in_rest().
	public function type(): string {
		return 'string';
	}

	// Runs on every write, including writes through REST.
	public function sanitize( mixed $value ): mixed {
		return \sanitize_text_field( (string) $value );
	}

	// A field holds one value per object. For several values, return 'array'
	// from type() and store them in one row. To find posts by one of the values,
	// use a taxonomy instead, which is indexed.

	// On by default, because the block editor reads and writes meta over REST.
	// A field kept out of REST cannot be edited there.
	//
	// Turn it off for anything that must not be public. Anyone who can read the
	// object can read the value. For a term, that is anyone. For a user who has
	// published a post, it is also anyone.
	//
	// public function is_shown_in_rest(): bool|array {
	//     return false;
	// }

	// Who may change the value. The parent method asks whether the user can edit
	// the object (a post, term, user or comment). You add a condition to that.
	//
	// WordPress asks the same before it saves. Your condition also applies when
	// your own code calls can_edit().
	//
	// On a user field, the default lets only someone who may edit every user set
	// their own value. Return \user_can( $user_id, 'edit_user', $object_id ) for a
	// field that users fill in themselves. Ask about $user_id, not the current
	// user, because WordPress may be checking someone else.
	//
	// public function can_edit( int $object_id, int $user_id ): bool {
	//     return parent::can_edit( $object_id, $user_id ) && \user_can( $user_id, 'manage_options' );
	// }

	// Save the value with each revision, so it reverts with the post. The post
	// type must support 'revisions', or the field is not registered. A PostType
	// supports only title and editor by default.
	//
	// public function has_revisions(): bool {
	//     return true;
	// }
};
```

## Methods

### `key()`

The meta key this field is stored under.

```php
public function key(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

The key is your filename as written: `resources/fields/acme_rating.php` stores under `acme_rating`. Every plugin on a post shares its meta keys. Prefix the filename when the field attaches to a post type you do not own.

Only the filename counts, never the folders above it. `wp zt make field` files each field under `{object-type}/{subtype}/`, and nothing reads those folders. What a field attaches to is `subtypes()`.

A leading underscore works: `resources/fields/_acme_secret.php` stores under `_acme_secret`, WordPress's mark for protected meta. `is_protected()` does the same for a key you spell freely.

Override this for a key a filename cannot hold, or to give two fields one key. Two fields may share a key only when their `subtypes()` do not overlap.

<br>

### `object_type()`

What kind of object this field is stored against.

```php
public function object_type(): MetaType
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `MetaType` |
| **Throws** | — |

<br>

### `subtypes()`

The subtypes this field attaches to, within its object type.

```php
public function subtypes(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

Post meta takes post type names, and term meta takes taxonomy names. User and comment meta have no subtypes. Leave this empty there: naming one throws a `DiscoveryException`.

**The subtypes decide that the field owns its key.** WordPress registers a meta key per subtype. `rating` on `book` and `rating` on `movie` can be two fields with a type and a schema each.

Naming subtypes also stops `Fields::set()` writing the key to a post type the field was not registered for. To WordPress that key belongs to someone else, so nothing would sanitize or validate the write.

An empty list attaches the field to **every** subtype. That suits user meta and rarely suits post meta.

<br>

### `type()`

The value's type.

```php
public function type(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

One of `string`, `boolean`, `integer`, `number`, `array` or `object`. An `array` or `object` shown in REST needs a schema (see `is_shown_in_rest()`).

The type describes the REST schema and casts nothing in PHP. `get_post_meta()` returns a string for a field typed `integer`, so cast where you read it.

> [!IMPORTANT]
> **The type also decides what a write may look like,** because `validate()` holds every write to this schema. The default `string` refuses `set( $id, 'acme-count', 5 )`, because 5 is not a string, so declare the type you store. `integer` and `number` accept a numeric string.

<br>

### `description()`

The description of this field, shown in the REST schema.

```php
public function description(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

<br>

### `default_value()`

The value returned when nothing is stored.

```php
public function default_value(): mixed
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `mixed` |
| **Throws** | — |

Null means no default. With no default, reading an unset key returns `''` for a single value.

<br>

### `is_shown_in_rest()`

Whether the field appears in the REST API.

```php
public function is_shown_in_rest(): bool|array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | True, false, or an array carrying `schema` |
| **Throws** | — |

**On by default, where WordPress defaults it off.** The block editor reads and writes meta over REST, so a field kept out of REST cannot be edited there.

Anyone who can read the object can read a field in REST:

- **Post meta:** anyone who can read the post, so the fields of a
published post are public.
- **Term meta:** anyone, because terms are public in REST.
- **User meta:** anyone who can see the user in REST. An anonymous
visitor can see a user who has published a post.
- **Comment meta:** anyone who can read the comment.

Turn REST off for anything that must not be public.

**A protected field is the exception** (`is_protected()`, or a key that starts with `_`). REST returns it only in the `edit` context, which needs permission to edit the object. The block editor asks in that context.

A `context` in the `schema` you return here replaces that.

Two things make a field invisible without an error:

- **The post type must be in REST too.** A `PostType` here is by default,
and `post` and `page` are. Another plugin's post type may not be.
- **An `array` or `object` type needs a schema,** given as an array here
with a `schema` key. Without one WordPress refuses to register the field.

**The `schema` you give here is enforced on every write,** not only on the REST write. `minimum`, `maximum`, `enum`, `pattern`, `minItems` and the other keywords hold for `update_post_meta()`, a meta box and WP-CLI. That is `validate()` reading `get_schema()`.

Turning REST off does not turn the constraints off.

```php
public function is_shown_in_rest(): bool|array {
    return array( 'schema' => array( 'minimum' => 1, 'maximum' => 5 ) );
}
```

<br>

### `is_protected()`

Whether WordPress treats this field as protected meta.

```php
public function is_protected(): ?bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | True or false to decide, null to let the key's name decide |
| **Throws** | — |

WordPress decides this from a leading underscore in the key. This method states it directly, so `submission-payload` and `_submission_payload` can be the same decision.

Protection does not decide who may write the field. `can_edit()` decides that, and every field registers an `auth_callback` that calls it. A protected key is not refused to everyone, as WordPress would do.

Protection decides:

- **The Custom Fields panel:** it lists unprotected keys only.
- **Block bindings:** they refuse a protected key as a source.
- **Who reads the field over REST:** only someone who can edit the object
(see `is_shown_in_rest()`).

> [!NOTE]
> **The answer is per object type, not per subtype.** WordPress passes the filter the object type only. A field on `page` alone answers for that key on every post type.

Two fields that share a key and disagree make register_fields() throw a DiscoveryException on `init`.

Null, the default, defers to WordPress. A key that starts with an underscore stays protected.

<br>

### `has_revisions()`

Whether the value is saved with each revision of the post.

```php
public function has_revisions(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

Off by default. Turn it on for a field that is part of the content, such as a subtitle. The value then reverts when someone restores a revision.

Leave it off for anything incidental, such as a view count.

**The post type must support `revisions`, or the field is not registered.** `register_post_meta()` returns false and the key is never registered. A `PostType` here supports `title` and `editor` by default, so add `revisions` to its `supports()` first.

<br>

### `validate( $value )`

Whether a value is acceptable.

```php
public function validate( mixed $value ): bool|\WP_Error
```

|  | Details |
|---|---|
| **Parameters** | `$value` — The incoming value |
| **Return** | True to accept it, false or a `WP_Error` to refuse |
| **Throws** | — |

**By default this enforces your own schema.** The keywords `is_shown_in_rest()` publishes (`minimum`, `maximum`, `enum`, `pattern`, `minItems` and the rest) hold on **every** write:

- `update_post_meta()` and `Fields::set()`,
- a meta box, WP-CLI and an ability,
- the REST API.

WordPress reads that schema only in its REST controller. Without this method, a field declaring `maximum: 5` would store 9 through any other route.

Override it to add a rule a schema cannot express. Call `check_schema()` to keep the declared keywords enforced:

```php
public function validate( mixed $value ): bool|\WP_Error {
    $checked = $this->check_schema( $value );

    return true === $checked ? $this->is_a_working_day( $value ) : $checked;
}
```

**Return `true` to accept.** Anything else refuses the write: `false` without a reason, or a `WP_Error` with one. `Fields::set()` returns the `WP_Error` to its caller.

`update_post_meta()` cannot carry the message, because WordPress casts the filter's return value to a bool.

**The value has already been through `sanitize()`.** WordPress sanitizes meta and then offers it for a veto, the reverse of a REST parameter. If `sanitize()` clamps 99 to 5, this method is asked about 5.

Give each method one job. `sanitize()` coerces a value into shape. This method refuses a value.

<br>

### `sanitize( $value )`

Clean a value on its way into the database.

```php
public function sanitize( mixed $value ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$value` — The incoming value |
| **Return** | The value to store |
| **Throws** | — |

Runs for every write, including through REST, and before `validate()`. WordPress calls it from inside the write. The default returns the value unchanged.

<br>

### `can_edit( $object_id, $user_id )`

Whether a user may write this field on one object.

```php
public function can_edit( int $object_id, int $user_id ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$object_id` — The post, term, user or comment being edited<br>`$user_id` — The user asking to write it |
| **Return** | `bool` |
| **Throws** | — |

WordPress's own edit permission for the object is checked first. This method adds to it and never replaces it.

To narrow it, call the default and add your condition: `parent::can_edit( $object_id, $user_id ) && ...`. The answer stays right when your own code calls this method with nothing checked before it.

The default asks whether the user can edit the object: `edit_post`, `edit_term`, `edit_user` or `edit_comment`, by `object_type()`.

Core decides from the key's name instead and refuses a key that starts with `_` to everyone.

A prefix meant to hide a key from the custom fields box also stops the block editor saving it. No message says why.

**On a user field, nobody sets their own value by default** unless they may edit every user (`edit_users`). WordPress lets every logged-in user edit their own profile. Asking `edit_user` alone would let any subscriber set a plan or a credit balance for themselves, over REST too.

For a field that users fill in themselves, such as a bio, allow it:

```php
public function can_edit( int $object_id, int $user_id ): bool {
    return user_can( $user_id, 'edit_user', $object_id );
}
```

Ask about `$user_id` with `user_can()`, never `current_user_can()`. WordPress checks the user it passes in, who is not always the logged-in user.

`user_can( $editor, 'edit_post_meta', $post_id, $key )` asks about `$editor`, whoever is logged in. From your own code, pass `get_current_user_id()` to ask about the visitor.

<br>

### `get_schema()`

The schema this field's values are held to.

```php
final public function get_schema(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `array` |
| **Throws** | — |

It combines what `type()` and `description()` return with the `schema` key of `is_shown_in_rest()`. WordPress assembles it the same way for REST. The constraints a caller reads in your API are therefore the constraints a write is checked against.

<br>

### `check_schema( $value )`

Check a value against the declared schema and return the reason it fails.

```php
final protected function check_schema( mixed $value ): bool|\WP_Error
```

|  | Details |
|---|---|
| **Parameters** | `$value` — The sanitized value |
| **Return** | True to accept it, or why it was refused |
| **Throws** | — |

`validate()` does this by default, and this method lets an override keep it. `rest_validate_value_from_schema()` does the work. It is in `wp-includes/rest-api.php`, which is always loaded, so no REST request is needed.

**An empty value is accepted whatever the schema says.** A key never written reads back as `''`, and `''` fails `type: integer` and every `enum`. Checking it would make a field refuse its own absence, and `enum` would be unusable on optional fields.

Put `'required' => true` in the schema for a field that must be filled in.

<br>

### `fields()`

The module that discovered this field.

```php
final protected function fields(): Fields
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `Fields` |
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
