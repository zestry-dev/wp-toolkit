<!--
    Generated from resources/commands/describe.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt describe

[What it cannot tell you](#what-it-cannot-tell-you) &nbsp;·&nbsp; [Options](#options) &nbsp;·&nbsp; [Examples](#examples)

Report what this plugin has, where each module looks, and what it expects.

The report answers what you need to know about an unfamiliar plugin before you touch it:

- which features are installed;
- which of them are built;
- which directory each one reads;
- what a file in that directory has to return.

The command derives all of it from `registry.php`, your `zestry.json`, your `bootstrap.php` and the classes on disk. It describes the plugin you have.

`--format=json` gives the same answer for a script or an agent. A docs page describes the toolkit, and this command describes your plugin.

The command edits no file and builds no module.

## What it cannot tell you

The command cannot tell what a module was configured to do. A module whose entry names a configurator is marked `configured`.

Only running that callback shows what it does. This command does not run it, as `wp zt doctor` does not. The report says where to look.

## Options

- **`[--format=<format>]`**  
  Render output in a particular format. `report` is the default, for a person. The other formats print the same rows for a script.  
  Accepts `report`, `table`, `csv`, `json`, `yaml`.

- **`[--installed]`**  
  Only what is in this plugin. Without the flag, everything installable is listed, so you can see what you have not added yet.

## Examples

```bash
# What this plugin has.
$ wp zt describe --installed
Acme\Plugin -> lib/   text domain: acme-plugin   slug: acme-plugin
Upstream under lib/Core/, yours under lib/

MODULES
  ajax           resources/actions/         AjaxAction    wp zt make action
  cli            resources/commands/        Command       wp zt make command
  cron           resources/schedules/       Schedule      wp zt make schedule   NOT DECLARED
  fields         resources/fields/          Field         wp zt make field
      resources/fields/ 40 files via Acme\Plugin\Abstracts\EntityField
  path           —
  views          resources/views/

· = installable, not added. `wp zt add <name>` to add one.

# For a script, or an agent.
$ wp zt describe --format=json --installed
[{"name":"ajax","installed":true,"declared":true,
  "configured":false,"reads":"resources/actions/","returns":"AjaxAction",
  "via":"","make":"action","file":"lib/Core/Modules/Ajax/Ajax.php"}]
```
