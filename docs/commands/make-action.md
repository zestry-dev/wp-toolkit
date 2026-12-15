<!--
    Generated from resources/commands/make/action.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make action

Generate a new AJAX action.

The Ajax module discovers it. On an AJAX request for one of your actions it requires only the matching file in `resources/actions/` and maps the `AjaxAction` it returns onto `wp_ajax_{plugin}-{action}` — plus the matching `wp_ajax_nopriv_` hook if the action opts logged-out visitors in. Writing the file is the whole registration; nothing has to be declared anywhere.

The action's `handle()` throws "handle() is not written yet" until you write it; the message names the action.

Needs the `ajax` module, so run `wp zt add ajax` first if you have not already.

## Options

- **`<name>`**  
  The local name, e.g. 'send-welcome-email'. Becomes the filename (`{name}.php`) under `resources/actions/`.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

- **`[--extends=<class>]`**  
  Extend one of your own abstracts instead of the toolkit base. A bare name is looked for under your Abstracts\ namespace; the generated file stubs the methods that class leaves abstract, and nothing it has already settled.

## Examples

```bash
# Generate an AJAX action at resources/actions/send-welcome-email.php.
$ wp zt make action send-welcome-email
Success: Created resources/actions/send-welcome-email.php
```
