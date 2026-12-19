<!--
    Generated from src/DevTools/Make/MakeDebugSection.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make debug-section

Generate a Site Health debug section.

Writes a file into the plugin's `resources/debug-sections/` directory, where the SiteHealth module discovers it. The filename becomes the section's identifier, so `status` registers as `{plugin-slug}_status`.

A debug section is a block of facts on the Info tab of Site Health, under Tools. Unlike a health check it has no verdict. The file's `label()` names the section and `fields()` returns its rows.

## Options

- **`<name>`**  
  The section's local name, in kebab-case, e.g. `status`.

- **`[--extends=<class>]`**  
  Base the file on a class from `wp zt make abstract`, such as `EntityField`. A bare name is looked for in your `Abstracts` namespace. The file stubs only the methods that class leaves abstract.

- **`[--yes]`**  
  Skip every prompt: overwrite an existing file, and add the `site-health` module when the plugin has none.

- **`[--layer=<name>]`**  
  Write the section into a layer's folder instead, such as `extras/resources/debug-sections/`. `wp zt make layer` sets the layer up.

## Examples

```bash
# Generate resources/debug-sections/status.php.
$ wp zt make debug-section status
Success: Created resources/debug-sections/status.php
```
