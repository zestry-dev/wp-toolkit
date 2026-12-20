<!--
    Generated from resources/commands/doctor.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt doctor

[Also worth a look](#also-worth-a-look) &nbsp;·&nbsp; [What it leaves to other commands](#what-it-leaves-to-other-commands) &nbsp;·&nbsp; [Options](#options) &nbsp;·&nbsp; [Examples](#examples)

Check this plugin's module wiring for silent misconfiguration.

These checks each look for a silent mistake. The mistake gives no error at runtime, or an error that does not say what is wrong:

- `bootstrap.php` declares modules, but the entry file never reached `->bootstrap()->run()`. Nothing built any module. Every hook is unbound and every directory unread.
- A module is on disk but `bootstrap.php` does not list it. Nothing builds it, so `on_boot()` never runs.
- A declared module asks for an unlisted module with `$this->with()`. The call throws the first time the code runs. The problem names both modules: `The "cookie" module is used by "admin-pages", and never declared`.
- A declaration's class file is gone.
- `zestry.json` names a root directory that is not there.
- The entry file has no `Requires at least:` header, so WordPress activates the plugin on any version.
- A module needs a newer WordPress than the plugin promises. On an older site it registers against an API that is not there.
- `zestry.lock.json` cannot be read. `wp zt update` stops on it and does not guess which copied files you changed.
- A folder in a module's directory is named like a file the module loads, such as `resources/routes/reports.php/`. The module takes it for that file. Loading it fails with a PHP error that does not say it is a folder.
- A layer inside the plugin still uses a name the plugin dropped. Each of these breaks without an error:
  - It listens to a hook of the plugin's that the plugin no longer names.
  - Its method is marked `#[\Override]`, and nothing it extends has the method.
  - Its script uses a `HOOKS.*` key the plugin's `HOOKS` no longer has.

A hook counts as named when code holds its name, or the part after the slug. A file under `resources/` named for it counts too.
- A module reports a problem of its own on this site:
  - A cron event whose schedule file is gone or switched off fires unanswered.
  - A queued job whose file is gone or switched off is never claimed.
  - A declared queue whose table is missing runs no job.

Needs an initialized plugin. With no `zestry.json` in the current directory, the command exits non-zero and tells you to run `wp zt init`. It stops the same way when `bootstrap.php` does not parse.

The command only reads, so it is safe to run at any point.

## Also worth a look

After the problems, the `report` format lists what may need your attention. Each item comes with the command that looks into it:

- a copy from a different release than the installed one;
- edited or missing copied files;
- a missing `zestry.lock.json`.

These never change the exit code.

## What it leaves to other commands

This command checks wiring and is fast enough to run on every build. Other commands cover the rest:

- `wp zt update --dry-run --diff`: what an update would change, file by file.
- `wp zt describe`: what the plugin has and where each module looks.
- `wp zt make test`: a new test for one of your files.
- `wp zt migrations squash --check`: whether the migrations baseline is behind.

It does not check whether a module's directory holds files. An empty one is a module before its first file.

## Options

- **`[--format=<format>]`**  
  Render output in a particular format. `report` is the default, for a person.

  - `report` prints a summary, then each problem with what it causes and where. The summary lists the namespace and root, the debug mode and its cause, and the number of declared classes.
  - The other formats print only the problems, with a `file` and a `problem` field. They leave out the advice, which is for a reader.

  Every format exits non-zero when it finds a problem, so any of them can gate a build.

  With `--overrides`, the other formats print one row per link of a chain. The fields are `kind`, `target`, `position`, `layer`, `value` and `in_effect`, so CI can compare two builds.

  Position 0 of a module chain is the plugin's class, with an empty `layer`. Position 0 of a path chain is the first layer with a copy, usually `base`.  
  Accepts `report`, `csv`, `json`, `yaml`.

- **`[--overrides]`**  
  Describe what each layer replaces or removes, in place of the checks. Each replaced module or path is one chain: the layers in order, and what is in effect. Skipped layers and the parts of add-ons left out follow.

  The plugin must be running. The command exits zero, as it reports no problem.

## Examples

```bash
# What the layers change, and what wins.
$ wp zt doctor --overrides
layers  base, extras, reports (add-on)

MODULES REPLACED
  CssCompiler                         CssCompiler -> extras (CustomCssCompiler)   resolves to CustomCssCompiler

PATHS REPLACED
  resources/admin-pages/settings.php  base -> extras                              extras's file
  resources/admin-pages/reports.php   extras -> reports                           reports's file
    ! extras's file is not used.

REMOVED
  resources/admin-pages/welcome.php   removed by extras

SKIPPED LAYERS
  stats                               It requires version 2.3 of the plugin, and this is 2.1.

# Check the plugin in the current directory.
$ wp zt doctor
zestry.json    Acme\Plugin -> lib/
debug mode     on (ACME_PLUGIN_DEBUG is not set, and the environment type is "local")
bootstrap.php  6 classes declared

! The "cron" module is copied in but never declared.
  A module is built because bootstrap.php lists it, so one that is not
  listed is never built: it discovers no files and binds no hooks.
  lib/Core/Modules/Cron/Cron.php

Error: 1 problem found.

# Nothing wrong.
$ wp zt doctor
Success: No problems found.

# For tooling. Exits non-zero, so it gates a build on its own.
$ wp zt doctor --format=json
[{"file":"lib\/Core\/Modules\/Cron\/Cron.php","problem":"The \"cron\" module is copied in but never declared."}]

# The same fields in a format that is easier to read.
$ wp zt doctor --format=yaml
---
-
  file: lib/Core/Modules/Cron/Cron.php
  problem: The "cron" module is copied in but never declared.
```
