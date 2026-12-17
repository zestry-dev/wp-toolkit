<!--
    Generated from src/Modules/Fields/MetaType.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# MetaType

What kind of thing a field is stored against.

WordPress keeps a separate meta table per type. Its own meta functions take the type as their first argument, as in `get_metadata( 'post', ... )`.

A field declares one of these cases and not a string. A typo in a string registers meta against a table that does not exist, and WordPress gives no error.

## Cases

| Case | Value | Description |
| --- | --- | --- |
| `MetaType::Post` | `'post'` | Post meta. This is the common case and the default. |
| `MetaType::Term` | `'term'` | Term meta. Subtypes are taxonomy names. |
| `MetaType::User` | `'user'` | User meta, which has no subtypes. |
| `MetaType::Comment` | `'comment'` | Comment meta, which has no subtypes. |

## Methods

### `has_subtypes()`

Whether meta of this type has subtypes.

```php
public function has_subtypes(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

True for posts and terms, whose subtypes are post type and taxonomy names. False for users and comments.

`get_object_subtype()` returns the literal `user` or `comment` for every user or comment, never a role or a `comment_type`. A field that names a subtype there registers meta that nothing matches. Leave `Field::subtypes()` empty.
