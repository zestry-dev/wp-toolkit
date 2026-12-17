<!--
    Generated from src/Kernel/Exceptions/DiscoveryException.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# DiscoveryException

Thrown when a module's file-based discovery cannot proceed.

Catch this to handle a malformed discovery layout in any module that reads files, without catching unrelated failures. It is thrown in these cases:

- **A discovered file returned the wrong thing.** The usual cause is a missing `return`, because `require` yields `1` for a file that returns nothing.
- **Two files resolve to one registered name.** This needs a name built from more than the filename: `reports.php` and `reports/index.php` are two paths for one admin page.
- **An admin page is nested under a page that cannot hold it.** No menu lists the page, which happens in two cases:
  - its folder has no page of its own
  - its parent is hidden or in the other admin menu

Add `index.php` in the folder, add `<folder>.php` beside it, or return a `parent()`.
- **A filename the destination cannot carry.** These names fail:
  - an admin page slug that a URL would have to encode
  - an ability name outside `[a-z0-9-]`
  - an icon name outside the icon pattern
- **An SVG icon that WordPress would change without refusing.** It registers and then renders incomplete.
- **A folder named like a file.** A directory called `reports.php` is handed to discovery as a file. Only plugin debug mode checks for this.
- **An icon that draws nothing or points nowhere.** The template produces no output, or it asks for a collection that nothing has registered.
- **WordPress refused the registration.** The `register_*` call returned `false`, `null` or a `WP_Error` and did not throw.

**The toolkit refuses a name and never repairs it.** A name spelled for you is a name you cannot find again. Rename the file.

`wp zt make` writes an acceptable name and says when it changed yours.

The class extends `ModuleException`, and therefore `\RuntimeException`. One `catch ( ModuleException $e )` around boot covers every way a module can fail to come up. To write a discovery module of your own, call `name_collision()` to build the same message the built-in modules use.

## Methods

### `name_collision( $label, $name, $first, $other )`

Returns the exception for two files that claim one name.

```php
public static function name_collision( string $label, string $name, string $first, string $other ): self
```

|  | Details |
|---|---|
| **Parameters** | `$label` — What the module discovers, e.g. `commands`<br>`$name` — The name both files resolved to<br>`$first` — The file that claimed it<br>`$other` — The file that collided with it |
| **Return** | `self` |
| **Throws** | — |
