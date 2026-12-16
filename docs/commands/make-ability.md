<!--
    Generated from resources/commands/make/ability.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make ability

Generate an ability.

Writes a file into the plugin's `resources/abilities/` directory, where the Abilities module discovers it. The filename becomes the ability's name. `create-order` registers as `{plugin-slug}/create-order`, reachable over the REST API and offered to any MCP adapter on the site.

WordPress matches both halves of that name against `^[a-z0-9-]+$` and refuses anything else. The command writes a name outside that pattern as the one WordPress accepts and says what it wrote. `create_order` lands as `resources/abilities/create-order.php`.

`handle()` throws a `LogicException` ("handle() is not written yet", naming the ability) until you write it. Calling the ability before then throws.

> [!IMPORTANT]
> **`effect()` and `is_public()` in the generated file are placeholders to revisit.** They return `Effect::Read` and `false`: a read-only ability that nothing outside your PHP can call. An ability that writes must say so, or WordPress answers the wrong HTTP method with a 405.

The file comments both methods with what to weigh.

## Options

- **`<name>`**  
  The ability's local name, in kebab-case, e.g. `create-order`.

- **`[--extends=<class>]`**  
  Extend one of your own abstracts instead of the toolkit base. A bare name is looked for under your Abstracts\ namespace. The generated file stubs the methods that class leaves abstract, and nothing it has already settled.

- **`[--yes]`**  
  Skip both prompts. Overwrite an existing file, and add the `abilities` module when the plugin has none.

## Examples

```bash
# Generate resources/abilities/create-order.php.
$ wp zt make ability create-order
Success: Created resources/abilities/create-order.php
```
