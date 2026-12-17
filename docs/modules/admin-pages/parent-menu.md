<!--
    Generated from src/Modules/AdminPages/ParentMenu.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# ParentMenu

The built-in WordPress menus an AdminPage can be nested under.

What `AdminPage::parent()` returns decides where the page goes:

- One of these cases places the page under that built-in menu.
- A slug string nests the page under a custom parent, typically another AdminPage.
- Null places the page by its folder. A file at the root of the pages directory becomes a top-level menu. Any other file nests under the page of its top-level folder.

The two admin menus hold different sections:

- `Sites` exists only in the network menu.
- `Posts`, `Media`, `Pages`, `Comments` and `Tools` exist only in a site's menu.

A page that asks for a section its `AdminMenu` lacks throws an exception. The page is never registered where nobody sees it.

## Cases

| Case |
| --- |
| `ParentMenu::Dashboard` |
| `ParentMenu::Posts` |
| `ParentMenu::Media` |
| `ParentMenu::Pages` |
| `ParentMenu::Comments` |
| `ParentMenu::Themes` |
| `ParentMenu::Plugins` |
| `ParentMenu::Users` |
| `ParentMenu::Tools` |
| `ParentMenu::Settings` |
| `ParentMenu::Sites` |
