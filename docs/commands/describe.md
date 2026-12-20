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

The command derives all of it from your `zestry.json`, your `bootstrap.php` and the classes on disk. It describes the plugin you have.

`--format=json` gives the same answer for a script or an agent.

The command edits no file and builds no module.

The layers and the registrations come from the running plugin. Run the command where the plugin is active. Otherwise those two parts say they are unknown.

Each registration row has a `layer` field. The report prints a layer's name after the file when it is not `base`.

A module built after WP-CLI starts, such as on `admin_init`, shows no registrations.

The modules report has one row per module. The columns are the module, its directory, the class a file there returns, and the command that makes one.

## What it cannot tell you

A module marked `configured` has setup code in `bootstrap.php`, a function after the class name. The command does not run it, so it cannot say what the code changes. The report says where to look.

## Options

- **`[<section>]`**  
  Only one part of the report. Without it, the report has all three, and the other formats print `modules`:

  - `modules`: what is installed, and where each module looks;
  - `layers`: the plugin's layers;
  - `registrations`: what each module registered, such as routes and pages.  
  Accepts `modules`, `layers`, `registrations`.

- **`[--module=<name>]`**  
  Only this module, such as `rest-api`. The report then leaves the layers out, which belong to the whole plugin.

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
  admin-pages    resources/admin-pages/     AdminPage     wp zt make page
  ajax           resources/actions/         AjaxAction    wp zt make action
  cli            resources/commands/        Command       wp zt make command
  cron           resources/schedules/       Schedule      wp zt make schedule   NOT DECLARED
  fields         resources/fields/          Field         wp zt make field
      resources/fields/ 40 files via Acme\Plugin\Abstracts\EntityField
  path           —
  rest-api       resources/routes/          Route         wp zt make route
  views          resources/views/

· = installable, not added. `wp zt add <name>` to add one.

LAYERS
  base           the plugin folder
  extras         extras/          priority 10, overrides 1 path

REGISTRATIONS
  rest-api
    route        GET /acme-plugin/v1/widgets       resources/routes/get-widgets.php
    route        POST /acme-plugin/v1/widgets      extras/resources/routes/save.php  (extras)
  admin-pages
    page         acme-plugin_settings              "Settings", manage_options

# Only the REST routes.
$ wp zt describe registrations --module=rest-api --format=csv
module,kind,name,detail,layer,file
rest-api,route,"GET /acme-plugin/v1/widgets",,base,resources/routes/get-widgets.php

# For a script, or an agent.
$ wp zt describe --format=json --installed
[{"name":"ajax","installed":true,"declared":true,
  "configured":false,"reads":"resources/actions/","returns":"AjaxAction",
  "via":"","make":"action","file":"lib/Core/Modules/Ajax/Ajax.php"}]
```
