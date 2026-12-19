<!--
    Generated from src/DevTools/Make/MakeRoute.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make route

Generate a new REST route.

The RestApi module discovers it. On `rest_api_init` it walks your `resources/routes/` directory at any depth and requires every file in it. Writing the file is the whole registration.

The module hands the `Route` each file returns to `register_rest_route()` under `{plugin-slug}/{version}`. Subdirectories are organization only and are not part of the URL.

`handle()` throws until you write it, so a request to the new route is an error you can see.

Needs the `rest-api` module. If the plugin has none, the command offers to add it.

## Options

- **`<name>`**  
  The local name, e.g. 'get-widget'. Becomes the filename (`{name}.php`) under `resources/routes/`.

- **`[--method=<method>]`**  
  The HTTP method: get, post, put, patch, or delete. Prompted for when not given.

- **`[--version=<version>]`**  
  The REST namespace version, e.g. 'v1'. Prompted for when not given.

- **`[--pattern=<pattern>]`**  
  The URL pattern, e.g. '/widgets/{id}'. Prompted for when not given.

- **`[--yes]`**  
  Overwrite an existing file without asking and take each prompt's default, for an unattended run.

- **`[--layer=<name>]`**  
  Write the route into a layer's folder instead, such as `extras/resources/routes/`. `wp zt make layer` sets the layer up.

> [!NOTE]
> **This generator asks for anything you leave out.** Give every option above and it never stops.
>
> `--yes` answers every prompt with the documented default, without reading input — which is what an unattended run wants. Without it, and with nothing on standard input, the command waits.

## Examples

```bash
# Generate a REST route, prompting for method/version/pattern.
$ wp zt make route get-widget
HTTP method (get, post, put, patch, delete): (default: get)
Namespace version: (default: v1)
URL pattern: (default: /get-widget)
Success: Created resources/routes/get-widget.php
```
