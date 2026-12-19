<!--
    Generated from src/DevTools/Make/MakeAction.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make action

Generate a new AJAX action.

The Ajax module discovers it. On an AJAX request for one of your actions, it requires only the matching file in `resources/actions/`. Writing the file is the whole registration.

The module maps the `AjaxAction` the file returns onto these hooks:

- `wp_ajax_{plugin}-{action}`;
- `wp_ajax_nopriv_`, if the action opts logged-out visitors in.

`handle()` throws until you write it.

Needs the `ajax` module. If the plugin has none, the command offers to add it.

## Options

- **`<name>`**  
  The local name, e.g. 'send-welcome-email'. Becomes the filename (`{name}.php`) under `resources/actions/`.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

- **`[--extends=<class>]`**  
  Base the file on a class from `wp zt make abstract`, such as `EntityField`. A bare name is looked for in your `Abstracts` namespace. The file stubs only the methods that class leaves abstract.

- **`[--layer=<name>]`**  
  Write the action into a layer's folder instead, such as `extras/resources/actions/`. `wp zt make layer` sets the layer up.

## Examples

```bash
# Generate an AJAX action at resources/actions/send-welcome-email.php.
$ wp zt make action send-welcome-email
Success: Created resources/actions/send-welcome-email.php
```
