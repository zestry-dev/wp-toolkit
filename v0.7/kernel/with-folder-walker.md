---
url: https://zestry-dev.github.io/wp-toolkit/v0.7/kernel/with-folder-walker.md
---
# WithFolderWalker

Finds the files under one folder.

Discovery modules read their folder through `Layers::find_files()`, which walks it in every layer with this trait. Drop a file in the folder and the module finds it.

**A file or directory whose name begins with `.` or `-` is private.** The walk skips it. Ship a folder such as `-partials/` or `.disabled/` and no module picks it up.
