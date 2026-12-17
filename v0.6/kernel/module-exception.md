---
url: https://zestry-dev.github.io/wp-toolkit/v0.6/kernel/module-exception.md
---
# ModuleException

Thrown when a module is listed wrongly, cannot be found, or fails to start.

Catch this to handle any error while declaring, building or booting a module, without catching unrelated runtime exceptions.

`Plugin` throws it directly in these cases:

* `bootstrap.php` cannot be read. These cases fail:
  * it returns something other than an array
  * an entry names no class
  * a class entry's value is not a callback
* Code asks for a module that `bootstrap.php` never declares.
* Code asks for a module before the hook it is listed under has fired.
* A `Bootable` module is listed with no hook key above it, so nothing would call its `on_boot()`. See `Bootable`.

Building a module throws the subclasses `ModuleNotFoundException` and `CircularDependencyException`. File-discovery modules throw `DiscoveryException`.
