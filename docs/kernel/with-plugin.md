<!--
    Generated from src/Kernel/Traits/WithPlugin.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# WithPlugin

Gives a class the plugin, and `with()` to reach every module through it.

Implements the PluginAware contract. `Module` already uses it, so every module has it.

You rarely use the trait yourself. `Command`, `AjaxAction`, `AdminPage` and every other base class of a discovered file already do.

Use it for a plain class you create yourself. Declare `implements PluginAware` as well, because `wire()` refuses an object that does not. Then pass the object to `$plugin->wire( $object )`.

```php
use Acme\Plugin\Core\Kernel\Contracts\PluginAware;
use Acme\Plugin\Core\Kernel\Traits\WithPlugin;
use Acme\Plugin\Core\Modules\Path;

class ReportFormatter implements PluginAware {
    use WithPlugin;

    public function get_template_path(): string {
        return $this->with( Path::class )->get_plugin_path( 'resources/views/report.php' );
    }
}
```

`with()` is the one way to reach a dependency. The call is the same in a module, a command and a page.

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

The plugin knows its slug, its entry file and its headers, as `Plugin` describes. To reach another module, use `with()`.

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

`with()` never builds a module. List it in `bootstrap.php` first, or the call throws and names the class and the file to add it to.

A module listed under a hook key is not available before that hook fires. The call throws until then.
