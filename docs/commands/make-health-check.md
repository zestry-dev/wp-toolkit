<!--
    Generated from src/DevTools/Make/MakeHealthCheck.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make health-check

Generate a Site Health check.

Writes a file into the plugin's `resources/health-checks/` directory, where the SiteHealth module discovers it. The filename becomes the check's identifier, so `api-key` registers as `{plugin-slug}_api-key`.

A health check is one test on the Status tab of Site Health, under Tools. The file's `label()` names it and `run()` returns the verdict.

## Options

- **`<name>`**  
  The check's local name, in kebab-case, e.g. `api-key`.

- **`[--extends=<class>]`**  
  Base the file on a class from `wp zt make abstract`, such as `EntityField`. A bare name is looked for in your `Abstracts` namespace. The file stubs only the methods that class leaves abstract.

- **`[--yes]`**  
  Skip every prompt: overwrite an existing file, and add the `site-health` module when the plugin has none.

- **`[--layer=<name>]`**  
  Write the check into a layer's folder instead, such as `extras/resources/health-checks/`. `wp zt make layer` sets the layer up.

## Examples

```bash
# Generate resources/health-checks/api-key.php.
$ wp zt make health-check api-key
Success: Created resources/health-checks/api-key.php
```
