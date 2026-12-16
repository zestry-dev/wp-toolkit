<!--
    Generated from src/Kernel/Traits/WithFolderWalker.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# WithFolderWalker

Lists the files under a folder, to a depth you choose.

A module using this trait lists the PHP (or other) files under one of its folders. It needs no directory recursion of its own. Every file-discovery module uses it, so no manifest or config file is needed.

A file or directory whose name begins with `.` or `-` is private and excluded. A module can ship a folder such as `-partials/` or `.disabled/`, and the walk never picks it up.
