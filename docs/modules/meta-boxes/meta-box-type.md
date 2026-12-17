<!--
    Generated from src/Modules/MetaBoxes/MetaBoxType.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# MetaBoxType

What kind of screen a box appears on.

WordPress renders meta boxes on two screens only: the post edit screen and the comment edit screen. Terms and users have no meta boxes. They take custom fields through action hooks that print table rows.

Saving differs between the two, so a box declares its type. The toolkit does not infer it.

- A post save arrives on `save_post`, and may be an autosave or a revision.
- A comment save arrives on `edit_comment`, and is never an autosave or a revision.

## Cases

| Case | Value | Description |
| --- | --- | --- |
| `MetaBoxType::Post` | `'post'` | The post edit screen. Screens are post type names. |
| `MetaBoxType::Comment` | `'comment'` | The comment edit screen. Its only screen is `comment`. |
