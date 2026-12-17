<!--
    Generated from resources/commands/update.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt update

[What it reports](#what-it-reports) &nbsp;·&nbsp; [What you change yourself](#what-you-change-yourself) &nbsp;·&nbsp; [Options](#options) &nbsp;·&nbsp; [Examples](#examples)

Re-copy the toolkit source this plugin already has.

A later release of the toolkit does not reach a plugin that has already run `wp zt init`. This command fetches it. It replaces everything under your `Core/` directory with what the installed toolkit writes.

`Core/` holds the kernel and each module you added.

The command touches nothing outside `Core/`. Your own modules live beside it, and the command cannot see them.

## What it reports

Every file is in one of five states:

- **unchanged**: matches what was copied, and upstream has not moved. Nothing to do.
- **upstream**: upstream changed it and you have not. This is the update, and taking it loses nothing.
- **missing**: recorded as copied and no longer on disk. The command writes it back with the upstream changes, without `--force`.
- **edited**: you changed it and upstream has not. Replacing it would discard your work for no gain, so the command **keeps it as it is**.
- **conflict**: both changed. Only these need a decision.

A missing file whose whole module you deleted is reported as removed, with the command that puts the module back. The command copies what the plugin has, so it never reintroduces a module you took out.

Some files are on disk and written by the toolkit, but missing from `zestry.lock.json`. A merge that took one side can cause this.

Such a file is a conflict when it differs from what the command would write. When it matches, it is unchanged and the command records it.

Upstream may remove or rename a file in a module you still have. A later release then no longer ships it. The command deletes such a file and drops it from `zestry.lock.json`, as long as you have not edited it.

It keeps an edited one and names it on every run, until you delete it or `--force` does.

The command names conflicted files individually, because a fix from upstream waits behind something of yours. It only counts upstream, missing and edited files. It names edited files only with `--force`, the run that would discard them.

Telling edited from upstream needs `zestry.lock.json`, written by `init` and every `add` since. A plugin that never committed it has none:

- The command says so.
- Every file that differs counts as `upstream`, **so your edits are replaced, not kept**.
- Run `--dry-run` first, and commit or set aside what you changed.

The command names each module you copied that needs a module you have not copied. Each line carries the `wp zt add` command that fixes it. `update` never adds a module, so it only tells you.

The command keeps the lock entry of a conflicted file as it was. That is the hash and toolkit version of the copy. The command names the file on every run until `--force` replaces it.

The command never reports a file the toolkit has not changed since you copied it. That holds however many releases ago it was, and whether or not you edited it.

## What you change yourself

Some releases need a change no copy can make:

- a renamed command;
- a file the toolkit generated once and now writes differently;
- behavior your own code relied on.

When your copied files predate such a release, the report lists each change on one line. Each line links to the [Upgrading](../upgrading.md) page. A dry run lists them too.

The changes stop showing once the update has run. A conflicted file you keep still dates from the old release, so they show again until you take it.

## Options

- **`[--dry-run]`**  
  Report and stop. Writes nothing, and exits zero whatever it finds.

- **`[--force]`**  
  Replace edited and conflicted files too, discarding those changes.

  - The command also deletes an edited file the toolkit no longer ships.
  - Without the flag, the command keeps all of these files.
  - With the flag, the command names edited files too, because this run would discard them.

- **`[--diff]`**  
  Show what replacing each named file would change, as a unified diff:

  - An upstream file shows the upstream change.
  - A conflict shows what `--force` would do to your version.
  - With `--force`, the diff includes edited files.

- **`[--yes]`**  
  Answer the confirmation prompt affirmatively, for an unattended run.

## Examples

```bash
# See what a later release would change, before changing anything.
$ wp zt update --dry-run
Behind wp-toolkit 1.4.0: 3 files from 1.2.0, 1 from 1.3.0.
3 files to update, 1 you have edited, 1 conflicted.
  conflict  lib/Core/Kernel/Abstracts/Module.php
Changes to make yourself (https://zestry-dev.github.io/wp-toolkit/v1.4/upgrading):
  1.3.0  Every cookie is now encrypted, so one set before reads as absent until it is set again.
Success: Dry run; nothing written.

# The same, with what each of those files would become.
$ wp zt update --dry-run --diff
...
--- lib/Core/Kernel/Abstracts/Module.php (yours)
+++ lib/Core/Kernel/Abstracts/Module.php (wp-toolkit 1.4.0)
@@ -40,7 +40,7 @@
...

# A module deleted from the plugin. The command copies what you have, so it
# says so and does not offer to put back what you took out.
$ wp zt update
Everything matches the installed toolkit.
2 files removed with the "ajax" module. `wp zt add ajax` puts it back.
Success: Already up to date.

# A file a later release no longer ships. Left as it was copied, it goes.
$ wp zt update
1 file to update, 1 no longer in the toolkit.
  delete    lib/Core/Modules/Ajax/Retired.php
Replace 1 file and delete 1 the toolkit no longer ships? [y/N] y
Success: Updated 1 file, deleted 1.

# Take it. Your edited files are kept.
$ wp zt update
3 files to update, 1 you have edited, 1 conflicted.
  conflict  lib/Core/Kernel/Abstracts/Module.php
Replace 3 files? [y/N] y
Success: Updated 3 files. 2 kept as they are.
```
