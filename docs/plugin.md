<!--
    Generated from src/Kernel/Plugin.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Plugin

[The entry file](#the-entry-file) &nbsp;·&nbsp; [The bootstrap file](#the-bootstrap-file) &nbsp;·&nbsp; [Declaring modules in the entry file instead](#declaring-modules-in-the-entry-file-instead) &nbsp;·&nbsp; [Constants](#constants) &nbsp;·&nbsp; [Methods](#methods)

The one object your plugin builds, in its entry file.

It holds every module the plugin is made of and builds each one. It also answers what the plugin knows about itself: its slug, its directory and the headers of its entry file. A module reaches another module with `$this->with( Path::class )`.

Most plugins call only `bootstrap()` and `run()`. The other methods are for special cases.

`bootstrap.php` declares every module. `bootstrap()` reads it and `run()` builds the modules. `wp zt init` creates the file and `wp zt add` appends to it, so the entry file never changes.

The plugin builds nothing that `bootstrap.php` does not list, and asking for an undeclared class throws. To reach a module your plugin may not have declared, emit a hook instead of asking for the module. Compose the name with `get_namespaced_name()`, check `has_action()`, and fall back when nothing is listening.

## The entry file

Constructs the plugin and runs it. The number of modules does not change this file, because the declarations live in `bootstrap.php`.

The function `acme_plugin()` stores the plugin before it runs it. Code that asks for the plugin while it starts receives this one. Code outside the module system calls it too: a test, a template or a hand-registered callback.

```php
// acme-plugin.php
use Acme\Plugin\Core\Kernel\Plugin;

require_once __DIR__ . '/vendor/autoload.php';

function acme_plugin(): Plugin {
    static $plugin = null;

    if ( null === $plugin ) {
        // Stored first, so a call during run() gets this same plugin.
        $plugin = ( new Plugin( __FILE__ ) )->bootstrap();
        $plugin->run();
    }

    return $plugin;
}

acme_plugin();
```

## The bootstrap file

Declares every module the plugin uses, with the configuration each one needs.

With this file in place, a file in a discovery folder registers itself:

- `resources/actions/save-profile.php` becomes an AJAX action (see `AjaxAction`).
- `resources/commands/greet.php` becomes the WP-CLI command `wp acme-plugin greet` (see `Command`).
- `resources/admin-pages/settings.php` becomes an admin menu page (see `AdminPage`).

None of them needs a registration call.

```php
// bootstrap.php
use Acme\Plugin\Core\Modules\AdminPages\AdminPages;
use Acme\Plugin\Core\Modules\Ajax\Ajax;
use Acme\Plugin\Core\Modules\Cookie;
use Acme\Plugin\Core\Modules\Cron\Cron;
use Acme\Plugin\Core\Modules\Path;
use Acme\Plugin\Core\Modules\Request\Request;
use Acme\Plugin\Core\Modules\Transients;
use Acme\Plugin\Core\Modules\Validation\Validation;
use Acme\Plugin\Core\Modules\Views;

return array(
    // What the modules below ask for with `with()`: a module that is not
    // listed cannot be reached, so `wp zt add` lists these for you.
    Path::class,
    Views::class,
    Transients::class,
    Cookie::class,
    Validation::class,
    Request::class,

    'acme-plugin_loaded' => array(
        AdminPages::class,
    ),

    'init' => array(
        Ajax::class,
        Cron::class => static function ( Cron $cron ): void {
            $cron->add_custom_interval( 'every_15_minutes', 900, 'Every 15 Minutes' );
        },
    ),
);
```

## Declaring modules in the entry file instead

`bootstrap.php` is the recommended way, and it is optional. `bootstrap()` passes what it read to `declare_multiple()`, which is public and takes the same entries. A plugin that prefers one file calls `declare_multiple()` directly.

```php
// acme-plugin.php
function acme_plugin(): Plugin {
    static $plugin = null;

    if ( null === $plugin ) {
        $plugin = ( new Plugin( __FILE__ ) )->declare_multiple(
            array(
                Path::class,
                'init' => array(
                    Cron::class => static function ( Cron $cron ): void {
                        $cron->add_custom_interval( 'every_15_minutes', 900, 'Every 15 Minutes' );
                    },
                ),
            )
        );
        $plugin->run();
    }

    return $plugin;
}

acme_plugin();
```

## Constants

### `MAX_SLUG_LENGTH`

```php
const MAX_SLUG_LENGTH = 32;
```

The longest slug a registered name can carry.

## Methods

### `__construct( $entry, $slug )`

Constructs the plugin and its module repository.

```php
public function __construct( string $entry, ?string $slug = null )
```

|  | Details |
|---|---|
| **Parameters** | `$entry` — The absolute path to your plugin's entry file<br>`$slug` — The plugin slug; defaults to the entry file's directory name |
| **Return** | — |
| **Throws** | `InvalidArgumentException` — When the slug is not one a registered name can carry |

Pass `__FILE__` from your entry file. The plugin reads its own directory and its headers from that path.

The slug is your plugin's namespace, and every name a module registers carries it:

- option names, hook names and script handles
- AJAX action names, REST namespaces and admin page slugs
- WP-CLI commands (`wp {slug} greet`) and the default table prefix

`is_plugin_debug()` reads the `{SLUG}_DEBUG` constant.

Without a slug, the plugin uses the name of the directory that holds the entry file: `plugins/acme-crm/plugin.php` gives `acme-crm`.

Choose the slug once. Changing it renames everything registered under the old slug. That orphans stored options and the schedules that point at the old hook names.

**Spell the slug `acme`, `acme-crm` or `acme-crm2`.** Any other slug throws.

- Start with a lowercase letter.
- Continue with lowercase letters and digits, with single dashes between them.
- Use up to `MAX_SLUG_LENGTH` characters.

Pass the slug as the second argument when the directory name does not fit.

<br>

### `configure( $name, $configurator )`

Configures a module before the plugin builds it.

```php
public function configure( string $name, callable $configurator ): self
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The class name to configure<br>`$configurator` — Callback receiving the module and plugin |
| **Return** | Fluent interface for method chaining |
| **Throws** | `LogicException` — When the module is already built |

The callback runs after the module has the plugin and before `on_boot()`. It is the same callback as a `bootstrap.php` class entry's value.

```php
$plugin->configure( Cron::class, function ( Cron $cron ) {
    $cron->add_custom_interval( 'every_15_minutes', 900, 'Every 15 Minutes' );
} );
```

**This does not declare the module.** List the module in `bootstrap.php` or pass it to `declare_multiple()`, or nothing builds it.

Configuring a module that is already built throws, because the callback would never run.

<br>

### `declare( $name, $hook, $priority )`

Declares one module and sets when the plugin builds it.

```php
public function declare( string $name, ?string $hook = null, int $priority = 10 ): self
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The module class to declare<br>`$hook` — The hook to build it on, optionally `hook:priority`, or several joined by `\|`<br>`$priority` — The priority, when a hook does not carry one |
| **Return** | `self` |
| **Throws** | `LogicException` — When the plugin has already run |

```php
$plugin->declare( Path::class );                  // built as run() reaches it
$plugin->declare( PostTypes::class, 'init' );     // built on init
$plugin->declare( Dashboard::class, 'init:20' );  // ordered behind the default 10
$plugin->declare( Update::class, 'admin_init|cli_init' );  // whichever fires first
```

A `Bootable` module must name a hook, or it throws. Its `on_boot()` runs when that hook fires.

`get_loaded_hook()` is the earliest hook that has the whole plugin behind it. It fires on `plugins_loaded`, after every plugin's file has loaded. List a module under `'init'` when WordPress does not accept its work that early.

Declare every module before `run()`. A declaration after it throws, because `run()` has already scheduled every module it knows.

<br>

### `declare_multiple( $entries, $hook )`

Declares everything a `bootstrap.php` returns.

```php
public function declare_multiple( array $entries = array(), ?string $hook = null ): self
```

|  | Details |
|---|---|
| **Parameters** | `$entries` — The entries `bootstrap.php` would hold<br>`$hook` — The hook this list is listed under, when it is a group |
| **Return** | `self` |
| **Throws** | `ModuleException` — When an entry names no class, or has a shape this method does not accept<br>`LogicException` — When the plugin has already run |

`bootstrap()` calls it with the entries it read. Your entry file can call it directly to keep declarations in one file.

**List a `Bootable` module under the hook that should run its `on_boot()`.** The hook key groups the modules that share it:

```php
return array(
    // Built with the plugin. Nothing happens until something asks.
    Path::class,
    Views::class,
    Options::class => static function ( Options $options ): void {
        $options->add_autoloaded_groups( array( 'reports' ) );
    },

    // These act. The key is when.
    'acme-plugin_loaded' => array(
        Log::class,          // binds its hook before anything can log through it
        AdminPages::class,
    ),

    'init' => array(
        PostTypes::class,
        Assets::class,
    ),

    // Behind Assets at 10: an inline script attached to a handle Assets
    // registers has to come after the handle exists.
    'init:20' => array(
        Dashboard::class,
    ),
);
```

An entry has one of four shapes, and its key says which. A hook key names one hook or several joined with `|`, and `:20` after a hook sets its priority:

| Written | Means |
|---|---|
| `Path::class,` | Declared, built as `run()` reaches it. |
| `Options::class => $callable` | The same, with a configurator run before it boots. |
| `'init' => array( … )` | Everything in the list is built on `init`. |
| `'admin_init\|cli_init' => array( … )` | Built on whichever of the hooks fires first. |

A hook key takes the same two class shapes: `'init' => array( Assets::class => $callable )` builds `Assets` on `init` with a configurator.

<br>

### `bootstrap( $file )`

Declares every module that a `bootstrap.php` lists.

```php
public function bootstrap( ?string $file = null ): self
```

|  | Details |
|---|---|
| **Parameters** | `$file` — Absolute path to the bootstrap file; defaults to `bootstrap.php` beside the entry file |
| **Return** | `self` |
| **Throws** | `ModuleException` — When the file does not return an array, or an entry is malformed |

`wp zt add` registers each module it copies in this file, so the module works as soon as it arrives:

```php
// bootstrap.php
return array(
    Path::class,
    Options::class => static function ( Options $options ): void {
        $options->add_autoloaded_groups( array( 'reports' ) );
    },

    'init' => array(
        Cron::class,
    ),
);
```

`declare_multiple()` describes every entry shape.

A missing file is not an error: the method returns the plugin unchanged. You can call it unconditionally and declare everything in the entry file instead, or mix both approaches.

<br>

### `add_layer( $name, $dir, $config, $requires, $priority )`

Adds a layer: a folder that adds, replaces or removes modules of the plugin.

```php
public function add_layer( string $name, string $dir, ?\Closure $config = null, ?string $requires = null, int $priority = 10 ): self
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The layer's name: lowercase letters and digits, with single dashes. `base` is the plugin's own folder<br>`$dir` — The layer's folder, absolute<br>`$config` — A closure returning the layer's config<br>`$requires` — The oldest version of this plugin the layer works with. Older, and the layer does not apply<br>`$priority` — The layer's place among the others. Lower comes first |
| **Return** | `self` |
| **Throws** | `LogicException` — When called after the plugin started, or after run() outside the before-run action<br>`InvalidArgumentException` — When the name is not a valid layer name |

A layer's folder mirrors the plugin's own layout. Its `bootstrap.php` declares more modules, with the same entry shapes as the plugin's own file. A folder inside the plugin can be a layer, and an add-on adds one from its own folder.

```php
$plugin ??= ( new Plugin( __FILE__, 'acme-plugin' ) )
    ->add_layer(
        'extras',
        __DIR__ . '/extras',
        static fn (): array => array(
            'modules' => array(
                'override' => array( CssCompiler::class => ExtendedCssCompiler::class ),
                'remove'   => array( WelcomeNotices::class ),
            ),
        )
    )
    ->bootstrap()
    ->run();
```

The config closure returns what the layer changes in the plugin:

- `modules.override` maps a declared class to a class the layer declares under the same hook key. Asking for the first class returns the second, which must extend it.
- `modules.remove` lists declared classes the layer drops, so nothing builds them.

**Call it in the entry file before `run()`, or on `get_before_run_hook()`.** Another plugin adds its layer from that action. A call anywhere else throws.

The layers apply when the plugin starts, in priority order, lower first:

- Layers with the same priority keep the order they were added in.
- A layer whose folder does not exist is skipped, such as one not deployed.
- A name is added once. A second layer with that name is skipped.
- The constant `{SLUG}_SKIP_LAYERS` switches layers off by name, such as `define( 'ACME_PLUGIN_SKIP_LAYERS', 'extras' );`.

**A layer that cannot apply throws, or is skipped.** A layer inside the plugin's folder throws a `ModuleException`. A layer outside it is skipped with an admin notice, and throws in plugin debug mode.

**An add-on's file that conflicts gives way.** Some conflicts show only when a module reads its folder, such as a file the plugin also has.

- Outside plugin debug mode, the file is left out with an admin notice. The rest of the add-on loads.
- In plugin debug mode, the conflict throws.
- In a layer inside the plugin, it always throws.

<br>

### `has_layer( $name )`

Returns whether a layer is applied.

```php
public function has_layer( string $name ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The layer's name |
| **Return** | `bool` |
| **Throws** | — |

The plugin's own folder is the layer `base`, so `has_layer( 'base' )` is always true. Inside a layer's config closure, it is true for every layer about to be applied.

<br>

### `get_layers()`

Returns the plugin's layers, to find files across them.

```php
public function get_layers(): Layers
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `Layers` |
| **Throws** | — |

`get_applied()` lists the layers that apply, and `get_skipped()` the ones that do not, with the reason. A layer whose folder does not exist is in neither list, as it was not deployed with the plugin.

<br>

### `set_languages_path( $path )`

Tells WordPress where this plugin keeps its own translations.

```php
public function set_languages_path( string $path ): self
```

|  | Details |
|---|---|
| **Parameters** | `$path` — Plugin-relative directory holding the `.mo` files |
| **Return** | `self` |
| **Throws** | — |

Call it only for a plugin that ships its own `languages/` directory. WordPress already looks in `wp-content/languages/plugins`, where translations of a wordpress.org plugin are installed.

The files load under get_text_domain(): the `Text Domain:` header of the entry file, else the plugin slug. `wp zt init` writes the same domain into every copied file, so the strings and the `.mo` files use one domain.

```php
// acme-plugin.php, inside the accessor that builds the plugin.
$plugin = ( new Plugin( __FILE__ ) )
    ->set_languages_path( 'languages' )
    ->bootstrap();
$plugin->run();
```

The method registers a path and loads nothing, so calling it as the plugin file loads is early enough. WordPress warns about using a translation before `init`, not about registering where translations live.

<br>

### `get( $name )`

Returns a module the plugin declared.

```php
public function get( string $name ): object
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The class name to get |
| **Return** | The shared instance |
| **Throws** | `ModuleException` — If the class was never declared, has not reached the hook it is listed under, or the plugin has not started<br>`ModuleNotFoundException` — If the class does not exist or does not extend Module<br>`CircularDependencyException` — If the dependency graph re-enters itself |

Use `get()` from an entry file, a template or anywhere else that holds the plugin. Inside a module, `$this->with( X::class )` is shorter. Asking for a module that is not declared throws.

<br>

### `make( $name, $configurator )`

Builds a fresh, unshared instance of a module class.

```php
public function make( string $name, ?callable $configurator = null ): object
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The class name to construct<br>`$configurator` — Optional callback run before boot |
| **Return** | A new instance |
| **Throws** | `ModuleNotFoundException` — If the class does not exist or does not extend Module<br>`CircularDependencyException` — If the dependency graph re-enters itself |

Every call returns a new instance, unlike get(). The configurator runs before boot(). For example, it builds a second instance of a module, such as a dedicated Options group:

```php
$api_options = $plugin->make( Options::class, function ( Options $o ) {
    $o->set_group_name( 'api' );
} );
```

<br>

### `wire( $instance )`

Gives an object the plugin, so it can reach modules through `with()`.

```php
public function wire( PluginAware $instance ): PluginAware
```

|  | Details |
|---|---|
| **Parameters** | `$instance` — The object to wire |
| **Return** | The same instance, now holding the plugin |
| **Throws** | — |

It serves an object that the plugin did not build, for example a CLI command or an AJAX action. The object must implement `PluginAware`, which the `WithPlugin` trait does.

<br>

### `get_slug()`

Returns the plugin slug, which namespaces every module's registered names.

```php
public function get_slug(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The plugin slug |
| **Throws** | — |

<br>

### `get_namespaced_name( $name, $glue )`

Returns a local name, namespaced to this plugin.

```php
public function get_namespaced_name( string $name, string $glue = '_' ): string
```

|  | Details |
|---|---|
| **Parameters** | `$name` — The local name, without the plugin prefix<br>`$glue` — What to join the two halves with |
| **Return** | The namespaced name |
| **Throws** | — |

Every global name that the plugin registers comes through this method. Each name in a namespace that all plugins share gets the same prefix.

The method joins the two halves with `_` by default, and a slug never holds `_`. The slug `acme` and the name `import-finished` give `acme_import-finished`, so a plugin and its add-on cannot build the same name.

```php
do_action( $plugin->get_namespaced_name( 'import-finished' ), $count );
```

Both halves appear in the result as you spelled them. A REST namespace joins with `/` and a WP-CLI command with a space, so pass that as `$glue`.

<br>

### `with_lock( $name, $callback, $ttl )`

Runs a callback only while no other request runs it under the same name.

```php
public function with_lock( string $name, callable $callback, int $ttl = 5 * MINUTE_IN_SECONDS ): bool
```

|  | Details |
|---|---|
| **Parameters** | `$name` — A name for the work, unique within this plugin<br>`$callback` — Called with the `Lock`<br>`$ttl` — Seconds the lock is trusted without being renewed |
| **Return** | Whether the callback ran |
| **Throws** | `InvalidArgumentException` — When the lock's option name is longer than 191 characters |

When two requests arrive together, one runs the callback. The other gets `false` at once and runs nothing.

```php
$ran = $plugin->with_lock(
    'rebuild-index',
    function ( Lock $lock ): void {
        $this->rebuild();
    },
    5 * MINUTE_IN_SECONDS
);
```

The method releases the lock when the callback returns or throws, and the exception still reaches you.

`$ttl` is how long other requests trust a lock that is never released, for example when the request was killed. Choose a time longer than the work takes, or call `Lock::renew()` between steps.

A lock does not record that the work was done. A callback that must run once ever checks inside whether it is still needed.

Check against the database, not against a value read before the lock was taken. `Options::reload()` reads an option group again.

The lock is the option `{slug}_lock_{name}`, and an option name holds at most 191 characters. A longer name throws.

<br>

### `get_bootstrap_file()`

Returns the file this plugin reads its module declarations from.

```php
public function get_bootstrap_file(): ?string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The path, or null when `bootstrap()` has not run |
| **Throws** | — |

It is the path `bootstrap()` read: `bootstrap.php` beside your entry file, unless you passed another. It is null until `bootstrap()` is called. It is also null for a plugin that declares its modules in the entry file.

<br>

### `get_entry_file()`

Returns the plugin's entry file, as passed to the constructor.

```php
public function get_entry_file(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `string` |
| **Throws** | — |

<br>

### `get_text_domain()`

Returns the plugin's text domain: the `Text Domain:` header, else the slug.

```php
public function get_text_domain(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The text domain |
| **Throws** | — |

<br>

### `get_languages_path()`

Returns the absolute languages directory that set_languages_path() registered.

```php
public function get_languages_path(): ?string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The directory, or null when the plugin never set one. WordPress then looks in `wp-content/languages/plugins` |
| **Throws** | — |

<br>

### `get_header( $header )`

Returns one header of the plugin, read from the entry file's docblock.

```php
public function get_header( string $header ): ?string
```

|  | Details |
|---|---|
| **Parameters** | `$header` — The header as the entry file writes it, e.g. 'Text Domain', or its `get_plugin_data()` key, e.g. 'TextDomain' |
| **Return** | The header's value, or null if absent or blank |
| **Throws** | — |

Name a standard header as the file writes it, or by its `get_plugin_data()` key. `Plugin Name` and `Name` are the same header, and so are `Text Domain` and `TextDomain`. Name any other header as the file writes it.

The first call reads the standard headers and the headers that your plugin registers through the `extra_plugin_headers` filter. The plugin remembers each value for the rest of the request. A header outside both is read on its own the first time you ask for it.

<br>

### `get_version()`

Returns the plugin's declared version, the same as `get_header( 'Version' )`.

```php
public function get_version(): ?string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The plugin's `Version:` header value, or null if absent |
| **Throws** | — |

<br>

### `is_wp_debug()`

Returns whether WordPress debug mode is enabled.

```php
public function is_wp_debug(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | True if the WP_DEBUG constant is defined and set to true |
| **Throws** | — |

The method reads the constant on every call, so a late `define( 'WP_DEBUG' )` counts.

<br>

### `is_wp_cli()`

Returns whether WP-CLI is active.

```php
public function is_wp_cli(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | True if the WP_CLI constant is defined and set to true |
| **Throws** | — |

<br>

### `is_plugin_debug()`

Returns whether plugin debug mode is enabled.

```php
public function is_plugin_debug(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

The plugin's own constant `{SLUG}_DEBUG` decides when it is defined. The constant for a plugin slugged `acme-plugin` is `ACME_PLUGIN_DEBUG`.

- Debug mode is on only when the constant is exactly `true`.
- Without the constant, debug mode is on for a development site (see `is_development_site()`) and off everywhere else.
- Define the constant as `false` to turn debug mode off on a development site.

The method reads the constant on every call, so a late `define()` counts.

<br>

### `is_development_site()`

Returns whether this install belongs only to its developer.

```php
public function is_development_site(): bool
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `bool` |
| **Throws** | — |

It is true when `wp_get_environment_type()` is `local` or `development`. wp-env and Local set those values. `WP_ENVIRONMENT_TYPE` sets them anywhere else.

The method does not look at the site's address. Where `WP_HOME` is built from the request, the visitor would choose the answer.

The method works the answer out once per request.

<br>

### `run()`

Starts the plugin on `plugins_loaded`, or at once when that has already fired.

```php
public function run(): self
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | `self` |
| **Throws** | `ModuleException` — When a declared class cannot be built, or a discovery module cannot read its root<br>`LogicException` — When the plugin has already been run<br>`Throwable` — Whatever a module's own `on_boot()` raises, unchanged |

Call it from your entry file, as the file loads, after you declare the modules. It waits for `plugins_loaded` at priority 0, so every other plugin has loaded when your modules are built. It then does this, in order:

1. fires `get_before_run_hook()`, with this plugin;
2. builds every declared module that no hook key holds back;
3. fires `get_loaded_hook()`.

**It does the work at once in two cases:**

- `plugins_loaded` has already fired.
- WordPress is including the file to activate it (`WP_SANDBOX_SCRAPING`).

An `ActivationHandler` then registers its callback before `activate_{plugin}` fires.

Do not hook `run()` to `plugins_loaded` yourself. On the activation request that hook has passed, and `activate()` never runs.

Until the plugin starts, `get()` throws. Ask for a module from `get_loaded_hook()` or later.

**Modules boot in the order they are listed.**

- A module that throws stops the modules after it.
- The plugin wraps nothing. The toolkit's own failures are `ModuleException`s, and whatever your `on_boot()` throws arrives as it was.
- A second call to `run()` throws.

<br>

### `get_loaded_hook()`

Returns the action that this plugin fires once every module is built.

```php
public function get_loaded_hook(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The action name |
| **Throws** | — |

The action is `{slug}_loaded`, such as `acme-plugin_loaded` for a plugin slugged `acme-plugin`. It passes this plugin and fires once every declared module is built, so a listener can reach any of them:

```php
add_action( 'acme-plugin_loaded', function ( $plugin ) {
    $plugin->get( Options::class )->get( 'api_key' );
} );
```

**A module can be listed under this hook, as a hook key.** The plugin builds it when the hook fires and not in declaration order. That is how a module says "after everything else this plugin has":

```php
// bootstrap.php
'acme-plugin_loaded' => array(
    Reports::class,
),
```

The hook fires on `plugins_loaded`, before `init`. List a module whose work WordPress does not accept that early under `'init'`.

`get_namespaced_name()` builds the name, like every other hook the plugin fires. The slug keeps its dashes.

<br>

### `get_before_run_hook()`

Returns the action that this plugin fires when it starts, before any module is built.

```php
public function get_before_run_hook(): string
```

|  | Details |
|---|---|
| **Parameters** | — |
| **Return** | The action name |
| **Throws** | — |

The action is `{slug}_before_run`, such as `acme-plugin_before_run`, and it passes this plugin.

It fires on `plugins_loaded`, after every plugin's file has loaded. A listener added by any plugin is therefore in place.

Modules are not built yet, so `get()` throws inside a listener.

<br>

### `get_debug_constant( $slug )`

Returns the name of a plugin's own debug constant.

```php
public static function get_debug_constant( string $slug ): string
```

|  | Details |
|---|---|
| **Parameters** | `$slug` — The plugin slug |
| **Return** | `string` |
| **Throws** | — |

The name is `{SLUG}_DEBUG`, upper-cased with dashes turned into underscores. A plugin slugged `acme-crm` reads `ACME_CRM_DEBUG`. `is_plugin_debug()` asks whether the constant is set.

The method is static and takes the slug. Tooling can name the constant for a plugin that is not running. `wp zt debug` writes this name into `wp-config.php`.

<br>

### `get_skip_layers_constant( $slug )`

Returns the name of the constant that switches a plugin's layers off by name.

```php
public static function get_skip_layers_constant( string $slug ): string
```

|  | Details |
|---|---|
| **Parameters** | `$slug` — The plugin slug |
| **Return** | `string` |
| **Throws** | — |

The name is `{SLUG}_SKIP_LAYERS`, upper-cased with dashes turned into underscores. Its value is a comma-separated list of layer names: `define( 'ACME_CRM_SKIP_LAYERS', 'extras' );`.

<br>

### `get_loaded_hook_of( $slug )`

Returns the name of the action a plugin fires once it has run.

```php
public static function get_loaded_hook_of( string $slug ): string
```

|  | Details |
|---|---|
| **Parameters** | `$slug` — The plugin slug |
| **Return** | `string` |
| **Throws** | — |

It gives the same answer as `get_loaded_hook()`, for a plugin that is not running. The method is static and takes the slug, so tooling can name the hook. The generated test case heads its acting modules with it.
