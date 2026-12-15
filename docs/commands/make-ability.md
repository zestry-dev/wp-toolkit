<!--
    Generated from resources/commands/make/ability.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make ability

Generate an ability.

Writes a file into the plugin's `resources/abilities/` directory, where the Abilities module discovers it. The filename becomes the ability's name, so `create-order` registers as `{plugin-slug}/create-order` — reachable over the REST API and offered to any MCP adapter on the site.

WordPress matches both halves of that name against `^[a-z0-9-]+$` and refuses anything else, so a name outside it is written as the one it accepts and the command says what it wrote: `create_order` lands as `resources/abilities/create-order.php`.

`handle()` throws a `LogicException` ("handle() is not written yet", naming the ability) until you write it, so calling the ability before then fails loudly.

**Two of the generated methods are placeholders, not defaults to keep.** `effect()` returns `Effect::Read` and `is_public()` returns `false`, because those are the two answers that cannot do any harm if you never revisit them — a read-only ability nothing outside your PHP can call. An ability that writes has to say so, or WordPress answers the wrong HTTP method with a 405; and one nothing can reach is one no agent will find. Both are commented in the file with what to weigh.

## Options

- **`<name>`**  
  The ability's local name, in kebab-case, e.g. `create-order`.

- **`[--extends=<class>]`**  
  Extend one of your own abstracts instead of the toolkit base. A bare name is looked for under your Abstracts\ namespace; the generated file stubs the methods that class leaves abstract, and nothing it has already settled.

- **`[--yes]`**  
  Answer both prompts without reading input: overwrite an existing file, and add the `abilities` module when this plugin has none.

## Examples

```bash
# Generate resources/abilities/create-order.php.
$ wp zt make ability create-order
Success: Created resources/abilities/create-order.php
```
