<!--
    Generated from src/Modules/Fields/Fields.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Fields

Discovers `resources/fields/` &nbsp;·&nbsp; Each file returns [`Field`](field.md) &nbsp;·&nbsp; Dependencies [`path`](../path/)

Registers meta from files, with types, sanitizers and permissions.

A file in `resources/fields/` returns a `Field`. It is post meta by default, or term, user or comment meta when it says so. It names the subtypes (post types or taxonomies) it attaches to.

Fields register and protect meta. They render nothing.

`wp zt make field` files each field under `{object-type}/{subtype}/`, so the directory reads as an index. **Nothing reads those folders.**

- The filename is the key.
- `Field::subtypes()` says what the field attaches to.
- Two folders may hold the same filename. That is how one key holds an integer on `book` and a string on `movie`.

**A field holds one value per object.** To find posts by one of several values, use a taxonomy (see `Taxonomy`), not an array in a field.

## Reading and writing

`get()`, `has()`, `set()` and `delete()` work on **the fields this plugin registers** and refuse anything else:

- a key that no file declares,
- a key whose file switched itself off,
- a key declared for a subtype other than the object's (another post type, for post meta).

A mistyped key passed to `get_post_meta()` returns `''`, which looks like a field nobody has filled in. The refusal prevents that.

**A meta key is owned per subtype,** as WordPress registers it. These methods therefore take the object and not the key alone. They ask `get_object_subtype()` what they hold and look the key up for that subtype.

A field naming `book` is not found for a movie, where the key may belong to another plugin.

To list what a plugin declares, including switched-off fields, use `get_all_fields()` or `get_fields_of()`.

These methods are not a general post-meta helper. Reading meta needs to know whether a key holds one value or many, and only a registration says. For unregistered meta, use `get_post_meta()`.

WordPress's classic keys have better functions:

- `get_post_thumbnail_id()` for `_thumbnail_id`,
- `get_page_template_slug()` for `_wp_page_template`.

This module renders no form. The block editor edits a registered field through REST. For a classic editor screen, add the `meta-boxes` module.

A `MetaBox` names the keys its form submits. Each key is read, unslashed and written back through this module, so the field's `validate()` and `sanitize()` apply.

[Adding it](#adding-it) &nbsp;·&nbsp; [A field](#a-field) &nbsp;·&nbsp; [Changing the defaults](#changing-the-defaults) &nbsp;·&nbsp; [Writing a Field](#writing-a-field) &nbsp;·&nbsp; [Related classes](#related-classes) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods) &nbsp;·&nbsp; [See also](#see-also)

## Adding it

```bash
wp zt add fields
```

> [!IMPORTANT]
> **A module is built because `bootstrap.php` lists it, and the heading says when.** `Fields` is `Bootable`, so it goes under the hook that runs its `on_boot()`. `wp zt add` writes that for you. Left at the top level it throws; left out entirely, nothing is discovered and nothing reports why, which is what [`wp zt doctor`](../../commands/doctor.md) catches.

```php
// bootstrap.php
return array(
    'init' => array(
        Fields::class,
    ),
);
```

## A field

```php
// resources/fields/post/book/acme_rating.php -- the filename is the meta key
return new class extends Field {

    public function subtypes(): array {
        return array( 'book' );
    }

    public function type(): string {
        return 'integer';
    }
};
```

## Changing the defaults

`Fields` takes no configuration. The entry above is all it needs — reach it with `$this->with( Fields::class )` from any module or discovered file, or `$plugin->get( Fields::class )` from your entry file.

## Writing a Field

A file in `resources/fields/` returns a [`Field`](field.md) instance, which [`wp zt make field <name>`](../../commands/make-field.md) generates.

## Related classes

Shipped with this module, and written against directly:

- [`MetaType`](meta-type.md) — enum, what kind of thing a field is stored against

## Constants

### `FIELDS_ROOT`

```php
const FIELDS_ROOT = 'resources/fields';
```

Where fields are discovered, relative to the plugin root.

## Methods

### `get_discovered_fields()`

Every discovered field, by object type, then subtype, then meta key.

```php
public function get_discovered_fields(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Object type => subtype => meta key => instance |
| **Throws** | `DiscoveryException` — When a file returns the wrong value, or two files claim one key on one subtype |

WordPress keys its own registry by the same three levels. A meta key is unique only within one subtype of one object type. `rating` on `book` and `rating` on `movie` are two registrations with a type and a schema each.

A field that names no subtypes sits under the `''` key. WordPress spells "every subtype" that way, and it is the only shape user meta has. A field that names several subtypes appears under each of them.

To read one subtype, use `get_fields_of()`. It resolves a subtype against the `''` bucket.

The list holds every declared field, including a field whose `is_enabled()` returns false. Only `register_fields()` acts on `is_enabled()`. The value accessors refuse a key of a switched-off field.

<br>

### `get_key_of( $field )`

The meta key of a field, taken from the file it was discovered in.

```php
public function get_key_of( Field $field ): string
```

|  | Details |
|---|---|
| **Parameters** | `$field` — The instance to look up |
| **Return** | `string` |
| **Throws** | `InvalidArgumentException` — When the instance was not discovered by this module |

This is the reverse lookup of `PostTypes::get_post_type_of()`. A field named by its filename never repeats the name inside the file.

Only the filename counts, never the folders above it, because a meta key is a database column.

<br>

### `get( $object_id, $key, $fallback, $type )`

Read a field's value from an object.

```php
public function get( int $object_id, string $key, mixed $fallback = null, MetaType $type = MetaType::Post ): mixed
```

|  | Details |
|---|---|
| **Parameters** | `$object_id` — The object to read from<br>`$key` — A meta key one of your fields declares<br>`$fallback` — Returned when the object has no value stored. Null, the default, returns the field's own `default_value()`<br>`$type` — Which meta table the key lives in. Post meta by default |
| **Return** | The stored value, or `$fallback`, or the field's default |
| **Throws** | `InvalidArgumentException` — When no field declares that key for this object's subtype |

Unlike `get_post_meta()`, this always reads a single value, because a field holds one. The bare function returns an array when you forget `$single`. This method also throws for a key that no field declares, where the bare function returns `''` for a typo.

The object comes first, as in `get_post_meta()`.

<br>

### `has( $object_id, $key, $type )`

Whether an object has a value stored for a field.

```php
public function has( int $object_id, string $key, MetaType $type = MetaType::Post ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$object_id` — The object to check<br>`$key` — A meta key one of your fields declares<br>`$type` — Which meta table the key lives in. Post meta by default |
| **Return** | `bool` |
| **Throws** | `InvalidArgumentException` — When no field declares that key for this object's subtype |

This differs from `null !== get()`, which cannot tell a stored null from a field that was never set.

<br>

### `set( $object_id, $key, $value, $type )`

Write a field's value to an object.

```php
public function set( int $object_id, string $key, mixed $value, MetaType $type = MetaType::Post ): bool|\WP_Error
```

|  | Details |
|---|---|
| **Parameters** | `$object_id` — The object to write to<br>`$key` — A meta key one of your fields declares<br>`$value` — The value to store<br>`$type` — Which meta table the key lives in. Post meta by default |
| **Return** | True once written, a `WP_Error` when the field refused the value, false when nothing was written for another reason |
| **Throws** | `InvalidArgumentException` — When no field declares that key for this object's subtype |

The field's `sanitize()` shapes the value, and its `validate()` may then refuse it. WordPress applies that order for meta from inside the write, not in this method, so `update_post_meta()` behaves the same.

**Returns a `WP_Error` when the field refuses the value.** `Options`, `Globals` and `Transients` take anything, and a field is held to its own schema.

- Check the return with `is_wp_error()` when the value came from a request.
- The message names the key and what was wrong, so a form can show it.
- A plain `false` means nothing was written, and not because of a refusal. Usually the value is already stored.

**This checks no permission.** Check the current user before calling it, as WordPress does before a REST write.

<br>

### `delete( $object_id, $key, $type )`

Remove a field's value from an object.

```php
public function delete( int $object_id, string $key, MetaType $type = MetaType::Post ): void
```

|  | Details |
|---|---|
| **Parameters** | `$object_id` — The object to remove it from<br>`$key` — A meta key one of your fields declares<br>`$type` — Which meta table the key lives in. Post meta by default |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When no field declares that key for this object's subtype |

Removing a value that was never stored is not an error.

<br>

### `get_all_fields()`

Every declared field, as a plain list.

```php
public function get_all_fields(): array
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | Every instance once, even a field attached to several subtypes |
| **Throws** | `DiscoveryException` — When discovery fails |

This is a list and not a map. A meta key does not identify one field, because two fields can share a key on different subtypes. Use `get_fields_of()` for a map.

The list includes switched-off fields. Call an instance's `is_enabled()` to tell them apart.

<br>

### `get_fields_of( $type, $subtype )`

Every field attached to one subtype, by meta key.

```php
public function get_fields_of( MetaType $type, string $subtype = '' ): array
```

|  | Details |
|---|---|
| **Parameters** | `$type` — The object type<br>`$subtype` — The subtype within it. `''` asks for the fields attached to every subtype and nothing else |
| **Return** | `array` |
| **Throws** | `DiscoveryException` — When discovery fails |

On a shared key, the field of the subtype wins over the field attached to every subtype. A `book` field named `rating` wins over a field with that key attached to all post types.

WordPress picks a `sanitize_callback` and an `auth_callback` in the same order. Its own `get_registered_meta_keys()` has no fallback and reads one subtype's bucket exactly.

The subtype is a post type name for post meta and a taxonomy name for term meta. Users and comments have one subtype each, and `get_object_subtype()` names it for an object you hold. The list includes switched-off fields, like `get_all_fields()`.

<br>

### `get_field( $key, $type, $subtype )`

The field that declares a key, within one subtype of an object type.

```php
public function get_field( string $key, MetaType $type = MetaType::Post, string $subtype = '' ): Field
```

|  | Details |
|---|---|
| **Parameters** | `$key` — The meta key<br>`$type` — The object type it belongs to. Post meta by default<br>`$subtype` — The subtype it is attached to |
| **Return** | `Field` |
| **Throws** | `InvalidArgumentException` — When no field of that subtype declares that key, the field that does is switched off, or WordPress refused to register it |

**A meta key is owned per subtype, not per plugin.** `rating` on `book` and `rating` on `movie` can be two fields, so a key alone is ambiguous.

The accessors therefore ask `get_object_subtype()` about the object they receive. An empty `$subtype` asks only about the fields attached to every subtype.

A field that switched itself off is refused with its own message. Its meta was never registered. A read would return `''`, and a write would store a value nothing knows the shape of.

To get everything declared, use `get_fields_of()`.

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

- [`Field`](field.md) — what a file in `resources/fields/` returns
- [`path`](../path/) — copied in alongside this one
- [`Module`](../module.md) — what every module inherits
- [`wp zt add fields`](../../commands/add.md) — the command that copies it
