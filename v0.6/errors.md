---
url: https://zestry-dev.github.io/wp-toolkit/v0.6/errors.md
---
# Errors

Every way a module can fail to come up is a `ModuleException`, so a single `catch` handles all of them. Two other families are not module failures, and `catch ( ModuleException $e )` does not swallow them: see [What is not a `ModuleException`](#what-is-not-a-moduleexception). The kernel has four classes, and two modules add their own three below the same base:

```
\RuntimeException
└── ModuleException                    declaring, resolving or booting failed
    ├── ModuleNotFoundException        the class cannot be built
    ├── CircularDependencyException    two classes need each other
    ├── DiscoveryException             a discovered file is wrong
    ├── RenamedMigrationException      migrations module
    ├── ManyBaselinesException         migrations module
    └── MissingQueueTableException     queue module
```

The first four live under `Acme\Plugin\Core\Kernel\Exceptions\` once `wp zt init` has copied the kernel into your plugin. The other three come with their module:

* [`RenamedMigrationException`](modules/migrations/): you renamed a migration file after it ran. Nothing runs when it is thrown.
* `ManyBaselinesException`: two baseline files are on disk.
* `MissingQueueTableException`: the queue was used before `migrations run` created its table.

## Catching them

Everything above is thrown while the plugin comes up, so one `catch` around `run()` covers the lot. In your plugin's main file:

```php
use Acme\Plugin\Core\Kernel\Exceptions\ModuleException;
use Acme\Plugin\Core\Kernel\Plugin;

function acme_plugin(): ?Plugin {
    static $plugin = null;

    if ( null !== $plugin ) {
        return $plugin;
    }

    try {
        $plugin = ( new Plugin( __FILE__ ) )->bootstrap();
        $plugin->run();

        return $plugin;
    } catch ( ModuleException $exception ) {
        $plugin = null;

        add_action(
            'admin_notices',
            static function () use ( $exception ): void {
                printf(
                    '<div class="notice notice-error"><p>%s</p></div>',
                    esc_html( 'Acme Plugin failed to start: ' . $exception->getMessage() )
                );
            }
        );

        return null;
    }
}
```

Catching limits the failure to your plugin instead of the whole site. It does not fix anything, so keep the message visible: every one of these names the exact file, class or directory at fault.

***

## `ModuleException`

[Reference](kernel/module-exception.md)

The base class, and thrown directly for four things: a `bootstrap.php` the plugin cannot read, a `Bootable` module left at the top level, a module nothing declared, and a module asked for before its hook. In the examples below, `$this->with( X::class )` is how a module asks for another module, and a `Bootable` module is one that does something on its own, in `on_boot()`.

### A `bootstrap.php` the plugin cannot read

**What causes it.** The file returns something other than an array, or a class entry has the wrong kind of value. Three messages say so:

```
Bootstrap file must return an array: /…/acme-plugin/bootstrap.php
```

The file has no `return`, or returns something else.

```
Bootstrap entries must name a class.
```

An entry is not a `Foo::class` name or a hook key.

```
The `bootstrap.php` entry for Acme\Plugin\Core\Modules\Cron\Cron is array. A class
entry's value is the callback that configures it:
`Acme\Plugin\Core\Modules\Cron\Cron::class => static function ( $module ) { ... }`. A
module needing no configuration is written bare, and when it boots is a group
hook key above it: `'init' => array( Acme\Plugin\Core\Modules\Cron\Cron::class )`.
```

A class entry's value is an array instead of the function that configures the module.

**What to do.** Return an array. A bare class is built as it is, and a hook key holds the modules to boot when that hook fires:

```php
// bootstrap.php
use Acme\Plugin\Core\Modules\Cron\Cron;
use Acme\Plugin\Core\Modules\Path;

return array(
    Path::class,

    'init' => array( Cron::class ),
);
```

A class entry's value is the function that configures the module:

```php
    'init' => array(
        Cron::class => static function ( Cron $cron ): void {
            $cron->add_custom_interval( 'every_15_minutes', 900, 'Every 15 Minutes' );
        },
    ),
```

Add `:priority` to a [hook key](glossary.md#hook-key): `'init:20'` runs at priority 20 instead of the default 10.

### A `Bootable` module left at the top level

```
Acme\Plugin\Modules\Shortcodes is Bootable, so list it under the hook that should run its on_boot(), not at the top level of /…/acme-plugin/bootstrap.php.
Use `'acme-plugin_loaded' => array( Acme\Plugin\Modules\Shortcodes::class )` to boot it once the whole plugin is up,
or `'init' => array( Acme\Plugin\Modules\Shortcodes::class )` to wait for WordPress.
```

**What causes it.** The class implements `Bootable`, so the plugin must call its `on_boot()` when a hook fires. A class at the top level of `bootstrap.php` is built but never booted.

**What to do.** Move it under a hook key. `{slug}_loaded` is your own plugin's action, fired at the end of `run()` once every module exists. `init` is where anything WordPress will not accept earlier belongs.

### A module nothing declared

```
Acme\Plugin\Core\Modules\Options is not declared, so nothing built it. Add it to
/…/acme-plugin/bootstrap.php -- that file is everything this plugin is made of,
and nothing outside it is ever built.
```

**What causes it.** Something called `$this->with()` for a module the file never lists. Nothing is built on demand, so there is no instance to hand back.

**What to do.** Add it to `bootstrap.php`, or let `wp zt add <name>` do it.

### A module asked for before its hook

```
Acme\Plugin\Core\Modules\Blocks\Blocks boots on `init`, which has not fired yet. Ask
for it from `init` or later, or list it under a hook key this plugin can live
with.
```

**What causes it.** The module is listed under a hook key, and something asked for it before that hook fired.

**What to do.** Ask for the module from that hook or later, or change the hook key. After the hook has fired, asking is fine: the module is built at once.

***

## `ModuleNotFoundException`

[Reference](kernel/module-not-found-exception.md)

```
Class Acme\Plugin\Modules\Shortcode does not exist.
Class Acme\Plugin\Modules\Shortcode must extend Acme\Plugin\Core\Kernel\Abstracts\Module.
```

**What causes it.** Something asked for a class the plugin cannot build, through `$this->with()`, `make()` or a `bootstrap.php` entry.

The first message is almost always a namespace or autoload problem. The copied source has a `Core` segment that your own code does not: `Acme\Plugin\Core\Modules\Cron\Cron` is right and `Acme\Plugin\Modules\Cron` is wrong. The second message means the class exists but is not a module.

**What to do.** Check the namespace against the map in [Troubleshooting](troubleshooting.md#class-not-found), then `composer dump-autoload`. If the class is yours, make sure it extends the base class:

```php
use Acme\Plugin\Core\Kernel\Abstracts\Module;
```

A declaration in `bootstrap.php` whose file has since been deleted or renamed is the other common source. `wp zt doctor` finds those before they reach a request.

***

## `CircularDependencyException`

[Reference](kernel/circular-dependency-exception.md)

```
Circular module dependency detected: Acme\Plugin\Modules\Reports -> Acme\Plugin\Modules\Exporter -> Acme\Plugin\Modules\Reports.
```

**What causes it.** Module A asks for module B while B is being built, and B asks for A. The message prints the whole chain, ending with the class that closed it.

**What to do.** Ask for the other module later, at the time you use it:

```php
namespace Acme\Plugin\Modules;

use Acme\Plugin\Core\Kernel\Abstracts\Module;
use Acme\Plugin\Core\Kernel\Contracts\Bootable;

class Exporter extends Module implements Bootable {

    public function run(): void {
        // Reached when the hook fires, by which point Reports is fully built.
        $reports = $this->with( Reports::class );
    }

    public function on_boot(): void {
        add_action( 'acme_export', array( $this, 'run' ) );
    }
}
```

If the two classes need each other in both directions for good, move the shared part into a third class that both depend on.

***

## `DiscoveryException`

[Reference](kernel/discovery-exception.md)

The one you will meet most, because it is the one your own feature files trigger. It arrives in several shapes.

### A discovered file returned the wrong thing

```
The file "/…/acme-plugin/resources/commands/greet.php" must return an instance of
Acme\Plugin\Core\Modules\CLI\Command. Got: integer
```

`Got: integer` is a missing `return`, because `require` yields `1` for a file that returns nothing. `Got: SomeClass` means the returned object does not extend the base class that module expects. A command file that returns nothing:

```php
// resources/commands/greet.php
use Acme\Plugin\Core\Modules\CLI\Command;

new class extends Command {   // no `return`
    public function handle( array $args, array $assoc_args ): void {
        $this->success( 'Hello.' );
    }
};
```

With `return new class extends Command { … };` the file works. A missing directory is not an error: [Modules](modules/) lists the directory each module reads, and one that does not exist means you have none of those files yet.

### Two files claim one name

```
Two admin pages resolve to the name "acme-plugin_reports": resources/admin-pages/reports.php
and resources/admin-pages/reports/index.php. Only one of them can be it, so rename the other.
```

Your filenames register as written, so this happens only where two paths mean one name: `reports.php` and `reports/index.php` are one admin page. A command file can also collide with a command a module registers itself, such as `resources/commands/queue/work.php` against the `queue` module's `wp acme-plugin queue work`. Rename the file.

### An admin page nested under a page that cannot hold it

Three refusals, each raised when WordPress builds the admin menu:

| Message | Cause | Fix |
| --- | --- | --- |
| `The page "acme-plugin_summary" is nested by its folder under "acme-plugin_reports", but no page has that slug.` | The page sits in a `reports/` folder and no page `reports` exists. | Add `reports/index.php`, or `reports.php` beside the folder, or return a `parent()` from the nested page. |
| `The page "acme-plugin_summary" is nested under "acme-plugin_reports", which is hidden and therefore on no menu for it to appear in.` | The parent page is hidden. | Nest it under a page that is listed. |
| `The page "acme-plugin_summary" is nested under "acme-plugin_reports", which is in the network admin menu instead of the site one.` | A site-menu page cannot sit under a network-menu page. | Put both pages in the same menu. |

### A name the destination cannot carry

```
The admin page "Monthly Report.php" would register as "acme-plugin-Monthly Report",
which cannot appear in a URL as `?page=acme-plugin-Monthly Report`. Rename the file
using only letters, digits, `-`, `_`, `.` or `~`.
```

```
The ability "create_order.php" would register as "acme-plugin/create_order", which
WordPress refuses: an ability name takes only lowercase letters, digits and dashes
on either side of the `/`. Rename the file.
```

Three destinations hold a filename to their own character set:

| Destination | Allowed characters |
| --- | --- |
| An [admin page](modules/admin-pages/)'s slug | Letters, digits, `-`, `_`, `.` and `~`. |
| An [ability](modules/abilities/)'s name | Lowercase letters, digits and `-`. |
| An [icon](modules/icons-library/)'s name | Lowercase letters, digits, `-` and `_`, starting and ending with a letter or digit. |

The toolkit does not repair a name for you. Rename the file. `wp zt make` writes an acceptable name in the first place, and says when it had to.

### An SVG icon WordPress would quietly alter

```
WordPress would remove path[stroke], path[stroke-width] from the icon "logo.svg", which
leaves it rendering as less than it is. Only the svg, path and polygon elements
survive, plus rect and circle from WordPress 7.2, with a few attributes each: redraw
the icon with filled paths.
```

This is raised only while your plugin's debug constant is on (`wp zt debug on`). The [`icons-library`](modules/icons-library/) page explains which elements and attributes survive.

### WordPress refused the registration

```
WordPress refused to register the post type "acme_book" from acme_book.php. It gave
no reason, which usually means the name is not one it accepts.
```

`register_post_type()`, `register_taxonomy()` and `register_block_type()` report a refusal by returning false or an error, with no reason. Check the name against what that function accepts: a post type is capped at 20 characters, a taxonomy at 32.

***

## `\LogicException`: a generated file not yet written

A file from `wp zt make` whose method runs only when something calls it throws until you write it:

```
greet: handle() is not written yet.
GET /reports/{id}: handle() is not written yet.
Acme\Plugin\Rules\Slug::check() is not written yet.
```

The message is the stub, so write the method:

| File | Method to write |
| --- | --- |
| Command, job, route, AJAX action, ability | `handle()` |
| Admin page | `handle_submit()` |
| Rule | `check()` |

A file that runs by itself keeps an empty default instead, so it never throws: an activation handler, a migration, a schedule, a health check.

***

## What is not a `ModuleException`

Two families sit outside the hierarchy.

**`\InvalidArgumentException`: you passed something wrong.** These are mistakes you can see by reading the calling code:

| Where | Message shape |
|---|---|
| [`Path`](modules/path/) | `Resource path must stay within the plugin directory.` |
| [`Views`](modules/views/) | `View file does not exist: dashboard (in views root: views)`, `Invalid view name.` |
| [`Assets`](modules/assets/) | `Asset manifest does not exist: /…/build/panel.asset.php` |
| [`DB`](modules/db/) | `Table name "acme-reports" must contain only letters, digits and underscores.` |
| [`CLI`](modules/cli/) | `Command name collision: "acme-plugin report" (report.php) is also used as a subdirectory by "acme-plugin report list" (report/list.php). A command file cannot share its name with a folder of commands beneath it.` Plugin debug mode gives the file names. Without it you get WP-CLI's own `can't have subcommands` error. |
| [`Cron`](modules/cron/) | `Schedule "digest" has an unregistered recurrence "fortnightly". Register it with Cron::add_custom_interval() first, or use a WordPress built-in (hourly, twicedaily, daily, weekly).` |
| [`RestApi`](modules/rest-api/) | `The file "/…/routes/report.php" has a pattern placeholder with no matching declared property: id. Give the route a property of that name with #[Property] or a rule.` |
| [`Validation`](modules/validation/) | A declaration the module cannot describe: [the messages below](#validation-declaration-messages). |
| [`Abilities`](modules/abilities/) | `The ability acme-plugin/import declares an upload, file. An ability's input is JSON, which cannot carry a file: take it in a REST route or an AJAX action.` |
| [`Log`](modules/log/) | `Unknown log level "verbose". Expected one of: emergency, alert, critical, error, warning, notice, info, debug.` |

**`\RuntimeException`: the environment refused.** WordPress or MySQL would not do what was asked: `Could not create upload directory: …`, `Options::save() failed to persist option "acme-plugin__options_"`, `dbDelta() reported creating "wp_acme_reports", but the table does not exist.` These mean a filesystem permission, a full disk, or a database privilege, not a wiring mistake.

The `wp zt` commands throw plain `\RuntimeException` too, for a missing or malformed `zestry.json` or `zestry.lock.json`, but only under WP-CLI and never during a request your plugin serves. See [`wp zt init`](commands/init.md) and [`wp zt update`](commands/update.md).

### Validation declaration messages

A route or an ability raises these while it registers. A rule on the route or ability itself surfaces on its first call. An AJAX action has no registration pass, so the same mistake surfaces on the first call that reaches it. The message is the same and names the property. [`validation`](modules/validation/) lists what you can declare.

| Message shape |
|---|
| `Acme\Plugin\Routes\Report::$id needs a single declared type. A union, `mixed` or an untyped property cannot be described to a caller.` |
| `…::$rows is an array that does not say what it holds. Add #[ListOf( Thing::class )] for a list, or #[MapOf( Thing::class )] for keys of the caller's choosing. For fixed keys, write a Structure.` |
| `Acme\Plugin\Reports\Filter declares no properties, so nothing describes it. Give its properties #[Property] or a rule, or type the value as object.` |
| `Acme\Plugin\Order::$address is typed Acme\Plugin\Address, which is neither string, int, float, bool, an enum, a date, nor a Structure.` |
| `…::$total is static. A declared property belongs to one value, and a static one belongs to every value at once.` |
| `"id" is readonly on an object that answers more than one call, so it can only ever be set once. Drop readonly, or move it into a Structure of its own.` (fires on the second call) |
| `class@anonymous carries a rule of its own, and it answers calls rather than being built from one. Move the properties into a Structure, and the rule onto that.` |
| `The rule Acme\Plugin\Rules\Slug on …::$slug states "type", which a rule cannot say. …` |

***

## See also

* [Troubleshooting](troubleshooting.md): the failures that throw nothing at all.
* [Kernel reference](kernel/): a page per exception, plus the contracts and traits every module shares.
* [`wp zt doctor`](commands/doctor.md): catches the wiring mistakes before they reach a request.
