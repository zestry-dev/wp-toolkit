<!--
    Generated from resources/commands/make/page.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make page

Generate a new admin page.

The AdminPages module discovers it. On an admin request it walks your `resources/admin-pages/` directory at any depth and requires every file in it. Writing the file is the whole registration.

The module registers the `AdminPage` each file returns through `add_menu_page()` or `add_submenu_page()`:

- A file in a folder goes under the page of that folder.
- WordPress menus are two levels deep, so deeper folders land under the top-level page.

The page's slug becomes `?page={plugin-slug}_{name}`. It can hold only what a URL does not encode. The command writes any other name as one that survives and says what it wrote.

The command writes two files, as `make block` writes several: the page class and the template it renders. A page is mostly a form with tables, fields and notices.

Markup built by concatenation stops being reviewable before it stops growing. A template costs nothing, even for a page with one field.

Requires the `admin-pages` module (`wp zt add admin-pages`), which brings `views` with it. `views` renders the template.

The page opens and draws as it stands. Submitting its form throws "handle_submit() is not written yet" until you write that method. A form that saves nothing cannot pass for one that does.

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
  Extend one of your own abstracts instead of the toolkit base. A bare name is looked for under your Abstracts\ namespace. The generated file stubs the methods that class leaves abstract, and nothing it has already settled.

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
