<!--
    Generated from src/DevTools/Make/MakeAbility.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make ability

Generate an ability.

Writes a file into the plugin's `resources/abilities/` directory, where the Abilities module discovers it. The filename becomes the ability's name. `create-order` registers as `{plugin-slug}/create-order`.

The ability is reachable over the REST API, and offered to any MCP adapter on the site. An MCP adapter is what lets an AI agent call abilities.

WordPress matches both halves of that name against `^[a-z0-9-]+$` and refuses anything else. The command writes a name outside that pattern as the one WordPress accepts and says what it wrote. `create_order` lands as `resources/abilities/create-order.php`.

`handle()` throws until you write it.

> [!IMPORTANT]
> **`effect()` and `is_public()` in the generated file are placeholders to revisit.** They return `Effect::Read` and `false`: a read-only ability that nothing outside your PHP can call. An ability that writes must say so, or WordPress answers its POST, PUT or DELETE request with a 405.

The file comments both methods with what to weigh.

## Options

- **`<name>`**  
  The ability's local name, in kebab-case, e.g. `create-order`.

- **`[--extends=<class>]`**  
  Base the file on a class from `wp zt make abstract`, such as `EntityField`. A bare name is looked for in your `Abstracts` namespace. The file stubs only the methods that class leaves abstract.

- **`[--yes]`**  
  Skip every prompt: overwrite an existing file, and add the `abilities` module when the plugin has none.

- **`[--layer=<name>]`**  
  Write the ability into a layer's folder instead, such as `extras/resources/abilities/`. `wp zt make layer` sets the layer up.

## Examples

```bash
# Generate resources/abilities/create-order.php.
$ wp zt make ability create-order
Success: Created resources/abilities/create-order.php
```
