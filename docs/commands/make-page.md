<!--
    Generated from src/DevTools/Make/MakePage.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make page

Generate a new admin page.

The AdminPages module discovers it. On an admin request it walks your `resources/admin-pages/` directory at any depth and requires every file in it. Writing the file is the whole registration.

The module registers the `AdminPage` each file returns through `add_menu_page()` or `add_submenu_page()`:

- A file in a folder goes under the page of that folder.
- WordPress menus are two levels deep, so deeper folders land under the top-level page.

The page's slug becomes `?page={plugin-slug}_{name}`. It can hold only letters, numbers, dashes and underscores. The command writes any other name as one that survives and says what it wrote.

The command writes two files: the page class and the template it renders.

Requires the `admin-pages` module (`wp zt add admin-pages`), which brings `views` with it. `views` renders the template.

The page opens and draws as it stands. `handle_submit()` throws until you write it.

## Options

- **`<name>`**  
  The local name, e.g. 'settings'. Becomes the filename (`{name}.php`) under `resources/admin-pages/`.

- **`[--no-view]`**  
  Skip the template, and generate a `render()` that echoes its own markup instead of rendering one. The page class is written either way.

- **`[--views-dir=<dir>]`**  
  Write the template under this plugin-relative directory instead of `resources/views`. Pass it when you have changed `VIEWS_ROOT` in your copy of the `views` module. `wp zt update` keeps that edit and reports the file as edited.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

- **`[--extends=<class>]`**  
  Base the file on a class from `wp zt make abstract`, such as `EntityField`. A bare name is looked for in your `Abstracts` namespace. The file stubs only the methods that class leaves abstract.

- **`[--layer=<name>]`**  
  Write the page and its template into a layer's folder instead, such as `extras/resources/admin-pages/`. `wp zt make layer` sets the layer up.

## Examples

```bash
# Generate an admin page and the template it renders.
$ wp zt make page settings
Created resources/views/admin-pages/settings.php
Success: Created resources/admin-pages/settings.php

# Only the class, for a page that renders almost nothing.
$ wp zt make page ping --no-view
Success: Created resources/admin-pages/ping.php
```
