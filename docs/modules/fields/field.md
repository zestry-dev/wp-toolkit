<!--
    Generated from src/Modules/Fields/Field.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Field

[A field](#a-field) &nbsp;·&nbsp; [Generated starting point](#generated-starting-point) &nbsp;·&nbsp; [Methods](#methods)

One piece of meta — post, term, user or comment — registered with a type and a schema.

A file in `resources/fields/` returns one of these. It names what it attaches to, so it works the same for a post type you registered and for one you did not — and the same again for term, user and comment meta.

Registering meta rather than just calling `update_post_meta()` is what gives it a type, a sanitiser, a permission check and a place in the REST API. The permission check is WordPress's capability check, which REST and meta boxes go through; `Fields::set()` called directly checks nothing. The block editor reads and writes meta over REST, so a registered field is one your editor JavaScript can bind to; an unregistered one is invisible to it.

**A field holds one value per object.** For several, return `array` from `type()` and store them in one row — the shape REST and the block editor expect. To *find* posts by one of those values, use a taxonomy: meta stored as an array cannot be searched by its individual entries.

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
> **This name is not prefixed with your plugin slug, so choose it as though every plugin on the site can see it — because they can.** A meta key is part of your REST responses, so adding a prefix for you would change your own API.
>
> Two plugins registering `rating` are the same meta key on the same post, and whichever registers second loses. Put your own prefix in the filename: `resources/fields/acme_rating.php`.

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

	// The meta key is this file's name -- example. Post meta keys are shared
	// across every plugin on a post, so name the file with a prefix when the
	// field attaches to a post type you do not own.
	//
	// WordPress marks meta protected by a leading underscore in the key, so
	// naming the file `_example.php` is one way to say it. This is the other,
	// and it works for a key of any spelling: protected means no Custom Fields
	// panel entry and no block able to bind to it. Who may *write* it is
	// can_edit() below, either way.
	//
	// public function is_protected(): ?bool {
	//     return true;
	// }

	// What this attaches to within its object type: post type names for post
	// meta, taxonomy names for term meta. An empty list means every subtype.
	//
	// This is also what says the field owns its key. A meta key belongs to a
	// subtype, so naming yours is what stops the Fields accessors writing this
	// key to a post type it was never registered for -- where nothing here
	// would sanitize or validate it.
	public function subtypes(): array {
		return array( 'book' );
	}

	// Which meta table this is stored in. Post, Term, User or Comment -- each
	// is a separate table, and a key is only ever unique within one of them.
	public function object_type(): MetaType {
		return MetaType::Post;
	}

	// string, boolean, integer, number, array or object. An array or object
	// shown in REST needs a schema; see is_shown_in_rest().
	public function type(): string {
		return 'string';
	}

	// Runs on every write, including through REST.
	public function sanitize( mixed $value ): mixed {
		return \sanitize_text_field( (string) $value );
	}

	// A field holds one value per object. For several, return 'array' from
	// type() and store them in one row -- and if you need to FIND posts by
	// one of the values, use a taxonomy instead, which is indexed.

	// On by default, because the block editor reads and writes meta over
	// REST -- a field kept out of it cannot be edited there. Turn it off for
	// anything that should not be public: it is readable by anyone who can
	// read the object, and that is anyone for a term, or for a user who has
	// published a post.
	//
	// public function is_shown_in_rest(): bool|array {
	//     return false;
	// }

	// Who may change the value. Add a condition to the parent's, which asks
	// whether the user can edit the object -- the post, term, user or comment.
	// WordPress asks that too before saving, but keeping it here means the
	// answer is still right when your own code calls can_edit(). On a user
	// field, the default lets only someone who may edit every user set their
	// own value; return \user_can( $user_id, 'edit_user', $object_id ) for a
	// field users fill in themselves. Ask about $user_id, not the current user:
	// WordPress may be checking someone else.
	//
	// public function can_edit( int $object_id, int $user_id ): bool {
	//     return parent::can_edit( $object_id, $user_id ) && \user_can( $user_id, 'manage_options' );
	// }

	// Save the value with each revision, so it reverts with the post. The post
	// type must support 'revisions' or the field does not register at all --
	// a PostType here supports only title and editor by default.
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

Your filename, verbatim: `resources/fields/acme_rating.php` stores under `acme_rating`. Post meta keys are shared across every plugin on a post, so name the file with a prefix when the field attaches to a post type you do not own.

**The filename, never the folders above it.** `wp zt make field` files each one under `{object-type}/{subtype}/`, and nothing reads that: a meta key is a database column, so the folder a file sits in must not be able to change the key its rows are found by. Rearrange them freely. What a field attaches to is `subtypes()`, in the file.

A leading underscore works, so `resources/fields/_acme_secret.php` stores under `_acme_secret` — WordPress's mark for protected meta. The filename is the key, exactly as written, because the key is what stored rows are found by. `is_protected()` is the other way to say the same thing, for a key whose spelling you would rather choose freely.

Override this for a key a filename genuinely cannot hold — or to give two fields one key, which is legal as long as their `subtypes()` do not overlap. Two files in different folders may simply share a filename, and that is the easier way to say the same thing.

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

Post type names for post meta, taxonomy names for term meta. User and comment meta have no subtypes: leave this empty there, since naming one throws a `DiscoveryException`.

**This is what decides the field owns its key**, not the filename and not the folder it sits in. A meta key belongs to a subtype, the way WordPress registers it: `rating` on `book` and `rating` on `movie` can be two fields with a type and a schema each. So naming your subtypes is also what stops `Fields::set()` writing this field's key to a post type it was never registered for — a write nothing here would sanitise or validate, because to WordPress it is someone else's key.

An empty list attaches the field to **every** subtype — every post type, every taxonomy — which is what you want for user meta and rarely what you want for post meta.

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

One of `string`, `boolean`, `integer`, `number`, `array` or `object`. An `array` or `object` shown in REST needs a schema — see `is_shown_in_rest()`.

This describes the REST schema; it does not cast anything on the PHP side. `get_post_meta()` still hands back a string for a field typed `integer`, so cast at the point you read it.

> [!IMPORTANT]
> **It does decide what a write may look like**, since `validate()` holds every write to this schema. The default is `string`, and WordPress is strict about that one: `set( $id, 'acme-count', 5 )` on a field that never declared a type is refused, because 5 is not a string. Declare the type you actually store. `integer` and `number` are the lenient ones — they take a numeric string, which is what a value read back out of the database always is.

Use `array` to hold several values. A field is always one value per object here, so many values means one array in one row rather than many rows — which is also what REST wants, given a schema.

<br>

### `description()`

What this field is for, shown in the REST schema.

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

Null means no default, which is not the same as an empty string: with no default, reading an unset key gives `''` for a single value.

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

**On by default, where WordPress defaults it off.** The block editor reads and writes meta over REST, so a field kept out of it cannot be edited there at all. Turn it off for anything that should not be public, because a field in REST is readable by anyone who can read the object it is on:

- **post meta**: anyone who can read the post, so a published post's
fields are public;
- **term meta**: anyone, since terms are public in REST;
- **user meta**: anyone who can see the user there, which includes an
anonymous visitor for any user who has published a post;
- **comment meta**: anyone who can read the comment.

**A protected field is the exception** (`is_protected()`, or a key starting with `_`): it is read only in the `edit` context, which needs permission to edit the object, and the block editor asks in that context. A `context` in the `schema` you return here replaces that.

Two things that make a field silently invisible rather than erroring:

- **The post type must be in REST too.** A `PostType` here is by default;
`post` and `page` are; another plugin's may not be.
- **An `array` or `object` type needs a schema**, given as an array here
with a `schema` key, or WordPress refuses to register it.

**The `schema` you give here is enforced on every write**, not only on the REST one that publishes it — `minimum`, `maximum`, `enum`, `pattern`, `minItems` and the rest hold for `update_post_meta()`, a meta box and WP-CLI alike. That is `validate()` reading `get_schema()`, and it is why turning REST off does not turn the constraints off with it.

```php
public function is_shown_in_rest(): bool|array {
    return array( 'schema' => array( 'minimum' => 1, 'maximum' => 5 ) );
}
```

<br>

### `is_protected()`

Whether WordPress should treat this field as protected meta.

```php
public function is_protected(): ?bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | True or false to decide, null to let the key's name decide |
| **Throws** | — |

WordPress answers this by looking for a leading underscore and nothing else, which makes a property of a filename. This says it out loud instead, so `submission-payload` and `_submission_payload` can be the same decision spelled the way you prefer.

**It does not decide who may write the field.** That is `can_edit()`, and every field registers with an `auth_callback` of its own that calls it — so the underscore's usual effect, where WordPress refuses a protected key to everyone, does not apply to a field written this way, and the default `can_edit()` is the same as what an unprotected key gets. What protection still decides:

- **The Custom Fields panel**, which lists unprotected keys only. A
field you render yourself does not want a second, raw editor for the same value sitting under it.
- **Block bindings**, which refuse a protected key as a source. Mark a
field protected and no block can bind to it.
- **Who reads it over REST**: only someone who can edit the object, see
`is_shown_in_rest()`.

> [!NOTE]
> **The answer is per object type, not per subtype.** WordPress hands the filter `post`, `term`, `user` or `comment` and never `page` or `product` — so a field declared on `page` alone still answers for that key across every post type. A key is one key; only the subtypes it is *registered* against are narrower.
>
> This is the one thing two fields sharing a key cannot each decide for themselves. Where they disagree, discovery says so rather than letting whichever was read last quietly win.

`null`, the default, defers to WordPress — so a key already named with a leading underscore stays protected without saying so twice.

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

Off by default. Turn it on for a field that is part of the content — a subtitle, a summary — so it reverts with everything else when someone restores a revision. Leave it off for anything incidental to the post: a view count saved into every revision is noise.

**The post type must support `revisions`, or the field does not register at all.** Not "revisions quietly do nothing" — `register_post_meta()` returns false and the key is never registered, so nothing about it works. A `PostType` here supports `title` and `editor` by default, so add `revisions` to its `supports()` before turning this on.

<br>

### `validate( $value )`

Whether a value is acceptable at all.

```php
public function validate( mixed $value ): bool|\WP_Error
```

|  | Details |
|---|---|
| **Parameters** | `$value` — The incoming value |
| **Return** | True to accept it, false or a `WP_Error` to refuse |
| **Throws** | — |

**By default this enforces your own schema**, so `minimum`, `maximum`, `enum`, `pattern`, `minItems` and the rest of the keywords `is_shown_in_rest()` publishes hold on **every** write — `update_post_meta()`, `Fields::set()`, a meta box, WP-CLI, an ability, the REST API. WordPress reads that schema in its REST controller and nowhere else, so without this a field declaring `maximum: 5` stores 9 through any other route and says nothing.

Override to add a rule a schema cannot express, and call `check_schema()` if you still want the declared keywords enforced:

```php
public function validate( mixed $value ): bool|\WP_Error {
    $checked = $this->check_schema( $value );

    return true === $checked ? $this->is_a_working_day( $value ) : $checked;
}
```

**Return `true` to accept.** Anything else refuses the write: `false` for no reason given, or a `WP_Error` carrying one — which is what the default returns, and what `Fields::set()` hands back to its caller. A refusal through `update_post_meta()` cannot carry the message, since WordPress casts the filter's return to a bool.

**The value has already been through `sanitize()` by the time this sees it.** That is WordPress's order for meta, and it is the reverse of how it treats a REST parameter: a request argument is validated and then sanitised, meta is sanitised and then offered for a veto.

So a sanitiser that coerces leaves nothing to reject: clamp 99 to 5 in `sanitize()` and this is asked about 5. Decide which job each does — coerce a value into shape, or refuse it — rather than both.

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

Runs for every write, including through REST, and before `validate()` — WordPress calls it itself, from inside the write. The default returns the value untouched.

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

Checked on top of WordPress's own edit permission for that object, never instead of it. To narrow it, keep the default and add your condition — `parent::can_edit( $object_id, $user_id ) && ...` — so the answer stays right when your own code calls this directly, with nothing checked before it.

The default asks whether they can edit that object — `edit_post`, `edit_term`, `edit_user` or `edit_comment`, by `object_type()` — and is deliberately not what WordPress does. Core decides from the key's name: a key starting with `_` is refused to everyone, so prefixing a key to hide it from the classic custom-fields box also stops the block editor saving it, with nothing to say why.

**On a user field, nobody sets their own value by default** unless they may edit every user (`edit_users`). WordPress lets every logged-in user edit their own profile, so asking `edit_user` alone would let any subscriber set a plan or a credit balance for themselves, over REST too. For a field users should fill in themselves, such as a bio or a preference, allow it:

```php
public function can_edit( int $object_id, int $user_id ): bool {
    return user_can( $user_id, 'edit_user', $object_id );
}
```

Ask about `$user_id` with `user_can()`, never `current_user_can()`: it is the user WordPress is checking, which is not always the one logged in — `user_can( $editor, 'edit_post_meta', $post_id, $key )` asks about `$editor` whoever runs it. From your own code, pass `get_current_user_id()` to ask about the visitor.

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

What `type()` and `description()` say, plus whatever `is_shown_in_rest()` carries under its `schema` key — assembled the way WordPress assembles it for REST, so the constraints a caller reads in your API are the constraints a write is checked against. Both are derived from the same three methods, so neither can drift from the other.

<br>

### `check_schema( $value )`

Hold a value to the declared schema, and say why when it does not fit.

```php
final protected function check_schema( mixed $value ): bool|\WP_Error
```

|  | Details |
|---|---|
| **Parameters** | `$value` — The sanitised value |
| **Return** | True to accept it, or why it was refused |
| **Throws** | — |

What `validate()` does by default, kept separate so an override can still have it. `rest_validate_value_from_schema()` does the work, and it lives in `wp-includes/rest-api.php`, which is always loaded — so this needs no REST request and nothing required.

**An empty value is accepted whatever the schema says.** A key that has never been written reads back as `''`, and `''` satisfies neither `type: integer` nor any `enum` — so checking it would have a field refuse its own absence, and would make `enum` unusable on anything optional. Put `'required' => true` in the schema for a field that must be filled in.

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

Whether this should be registered at all.

```php
public function is_enabled(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |
