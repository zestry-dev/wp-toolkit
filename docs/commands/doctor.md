<!--
    Generated from resources/commands/doctor.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt doctor

[Also worth a look](#also-worth-a-look) &nbsp;·&nbsp; [What it leaves to other commands](#what-it-leaves-to-other-commands) &nbsp;·&nbsp; [Options](#options) &nbsp;·&nbsp; [Examples](#examples)

Check this plugin's module wiring for silent misconfiguration.

Eight checks, each targeting a mistake that produces no error at runtime, or one whose error does not say what is wrong:

- a `bootstrap.php` that declares modules where nothing built any of them,
because the entry file never reached `->bootstrap()->run()` — so every module is inert, every hook unbound and every directory unread;
- a module on disk that `bootstrap.php` does not list — never built, so
`on_boot()` never runs and the feature is simply absent. When another declared module reaches that one with `with()`, the problem says which ("The "cookie" module is used by "admin-pages", and never declared"), since that one throws the first time the code runs;
- a declaration whose class file is gone;
- a `zestry.json` naming a root directory that is not there;
- no `Requires at least:` header, so WordPress will activate the plugin on
any version it likes;
- a module needing a newer WordPress than the plugin promises, which on an
older site registers against an API that is not there;
- a `zestry.lock.json` that cannot be read, which `wp zt update` stops on
rather than guessing which copied files you changed;
- a folder inside a module's directory named like a file the module loads
(`resources/routes/reports.php/`), which the module takes for that file: loading it fails with a PHP error that never says it is a folder.

Needs an initialized plugin: with no `zestry.json` in the current directory it exits non-zero telling you to run `wp zt init` first, and it stops the same way when `bootstrap.php` does not parse.

Reads only. Nothing here edits a file, so it is safe to run at any point.

## Also worth a look

After the problems, the report lists things that are not wrong but may be worth your attention, each with the command that looks into it:

- the copied source under `Core/` came from a different toolkit release
than the one installed;
- copied files you have changed since they were copied;
- copied files that are no longer on disk;
- no `zestry.lock.json`, so an update cannot tell your edits from the
toolkit's;
- another active plugin whose slug extends this one's with a dash, or
that this one's extends (`acme` and `acme-pro`), so the names both build by joining their slug to a name with a dash can be the same.

These never change the exit code, and only the `report` format shows them.

## What it leaves to other commands

This command checks wiring, and stays quick enough to run on every build. The rest has a command of its own:

- What an update would change in the copied source, file by file:
`wp zt update --dry-run --diff`.
- What the plugin has, where each module looks and what a file there must
return: `wp zt describe`.
- A new test for one of your files: `wp zt make test`.
- Whether the migrations baseline has fallen behind:
`wp zt migrations squash --check`.

Whether a module's directory holds anything is not checked. Every module reads one fixed directory, so this command can see them all — but an empty one is what a module looks like before its first file is written, which is ordinary and not worth failing a build over.

## Options

- **`[--format=<format>]`**  
  Render output in a particular format. `report` is the default read by a person: the summary (the namespace and root, whether plugin debug mode is on and what decided it, and how many classes `bootstrap.php` declares), then each problem with what it causes and where. The machine-readable formats print the problems alone, with a `file` and a `problem` field — the advice is guidance for a reader, not data for a script, so it is left out. Every format exits non-zero when there is at least one problem, so any of them can gate a build.  
  Accepts `report`, `csv`, `json`, `yaml`.

## Examples

```bash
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

# Same fields, easier to read over someone's shoulder.
$ wp zt doctor --format=yaml
---
-
  file: lib/Core/Modules/Cron/Cron.php
  problem: The "cron" module is copied in but never declared.
```
