<!--
    Generated from resources/commands/update.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt update

[What it reports](#what-it-reports) &nbsp;·&nbsp; [What you change yourself](#what-you-change-yourself) &nbsp;·&nbsp; [Options](#options) &nbsp;·&nbsp; [Examples](#examples)

Re-copy the toolkit source this plugin already has.

Copying is one-way: a later release of the toolkit does not reach a plugin that has already run `wp zt init`. This is how you go and get one. It looks at everything under your `Core/` directory — the kernel, and each module you have added — and replaces it with what the currently installed `zestry-dev/wp-toolkit` would write.

Nothing outside `Core/` is touched. Your own modules live beside it, and this command cannot see them.

## What it reports

Every file is one of five things, and the distinction is the point:

- **unchanged** — matches what was copied, and upstream has not moved.
Nothing to do.
- **upstream** — upstream changed it and you have not. This is the
update; taking it loses nothing.
- **missing** — recorded as copied, and no longer on disk. Written back
along with the upstream changes, without needing `--force`. A file whose whole module you deleted is reported as removed instead, and named with the command that puts it back: this copies what the plugin has, so it never reintroduces a module you took out.
- **edited** — you changed it and upstream has not. Replacing it would
discard your work for no gain, so it is **kept as it is**.
- **conflict** — both. Only these need a decision. A file the toolkit
writes that is on disk but missing from `zestry.lock.json`, as after a merge that took one side of it, is a conflict when it differs from what would be written, and unchanged (and recorded) when it matches.

A file a later release no longer ships — removed or renamed upstream, inside a module you still have — is deleted, and dropped from `zestry.lock.json`, as long as you have not edited it. One you have edited is kept and named on every run, until you delete it or `--force` does.

Only conflicted files are named individually: they are the ones where a fix from upstream is waiting behind something of yours. Upstream and missing files are counted, and so are edited ones, which have nothing to take — they are named only with `--force`, the run that would discard them.

Telling the two apart needs `zestry.lock.json`, written by `init` and every `add` since. A plugin that never committed it has none: the command says so, and every file that differs counts as `upstream` — **so your edits are replaced, not kept**. Run `--dry-run` first, and commit or set aside what you changed.

A module you have copied that needs another one you have not is named too, one line each, with the `wp zt add` that fixes it: update never adds a module, so it only tells you.

A conflicted file is kept with its entry in `zestry.lock.json` as it was: the hash and toolkit version from when it was copied. So it is named again on every run, until `--force` replaces it with the upstream version. A file the toolkit has not changed since it was copied is never reported, however many releases ago that was, and whether or not you edited it.

## What you change yourself

Some releases need a change no copy can make: a renamed command, a file the toolkit generated once and now writes differently, a behaviour your own code relied on. When your copied files are older than such a release, the report lists each change on one line, with a link to the Upgrading page for the details. A dry run shows them too, so you can read them before anything is written.

They stop showing once the update has run. A conflicted file you keep still dates from the old release, so they show again on each run until you take it.

## Options

- **`[--dry-run]`**  
  Report and stop. Writes nothing, and exits zero whatever it finds.

- **`[--force]`**  
  Replace edited and conflicted files too, discarding those changes, and delete an edited file the toolkit no longer ships. Without this they are kept. With it, edited files are named too, since this is the run that would discard them.

- **`[--diff]`**  
  Show what replacing each named file would change, as a unified diff: an upstream file's changes, and for a conflict, what `--force` would do to your version. With `--force`, edited files too.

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

# A module deleted from the plugin. This copies what you have, so it
# says so rather than offering to put back what you took out.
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
