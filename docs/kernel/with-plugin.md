<!--
    Generated from src/Kernel/Traits/WithPlugin.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# WithPlugin

Gives a class the plugin, and `with()` to reach every module through it.

Implements the PluginAware contract. `Module` already uses it, so every module has it.

A class the plugin did not build uses the trait itself and is passed to `$plugin->wire( $object )`. Such classes are a `Command`, an `AjaxAction`, an `AdminPage` or anything else a discovered file returns. The class must also declare `implements PluginAware`, because `wire()` refuses an object that does not.

```php
class MyAction implements PluginAware {
    use WithPlugin;

    public function handle(): void {
        $absolute = $this->with( Path::class )->get_plugin_path( 'some/file.php' );
    }
}
```

`with()` is the one way to reach a dependency. The call is the same in a module, a command and a template helper.

## Methods

### `get_plugin()`

Get the plugin this class belongs to.

```php
final public function get_plugin(): Plugin
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The plugin instance |
| **Throws** | — |

The plugin knows its slug, its entry file and its headers. To reach another module, use `with()`.

<br>

### `with( $name )`

Reach another module.

```php
final public function with( string $name ): object
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The module class to reach |
| **Return** | The shared instance |
| **Throws** | `ModuleException` — If it is not declared, or has not booted yet |

Returns the shared instance of a module. Two callers that ask for `Options` receive the same instance and share its state:

```php
$this->with( Options::class )->get( 'api_key' );
```

**List the module in `bootstrap.php` first.** Asking for a module that is not listed throws, and nothing is built because something asked for it.

The message names the class and the file to add it to. `bootstrap.php` is therefore the whole list of what the plugin is made of.

A module listed under a hook heading also throws when asked for before that hook has fired. Building it early would bind it before the hook it is declared to follow.
