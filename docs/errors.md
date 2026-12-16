# Errors

Every way a module can fail to come up is a `ModuleException`, so a single `catch` handles all of them. The kernel has four classes, and two modules add their own three below the same base:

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

The first four live under `Acme\Plugin\Core\Kernel\Exceptions\` once `wp zt init` has copied the kernel into your plugin. The other three come with their module: [`RenamedMigrationException`](modules/migrations/) is raised when a pending migration shares a timestamp with one that already ran and no longer has a file (nothing runs when it is thrown), `ManyBaselinesException` when two baseline files are on disk, and `MissingQueueTableException` when the queue is used before `migrations run` has created its table.

## Catching them

Everything above is thrown while the plugin comes up, so one `catch` around `run()` covers the lot:

```php
use Acme\Plugin\Core\Kernel\Exceptions\ModuleException;
use Acme\Plugin\Core\Kernel\Plugin;

function acme_plugin(): ?Plugin {
    static $plugin = null;

    if ( null !== $plugin ) {
        return $plugin;
    }

    try {
        // Stored first, so a call during run() gets this same plugin.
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

Catching narrows the blast radius to your plugin instead of the whole site. It does not fix anything, so keep the message visible — every one of these names the exact file, class or directory at fault.

Catch the subclasses individually only when you genuinely handle them differently. `catch ( DiscoveryException $e )` alone, for instance, treats a malformed feature file as recoverable while still letting a broken `bootstrap.php` take the request down.

---

## `ModuleException`

[Reference](kernel/module-exception.md)

The base class, and thrown directly for four things: a `bootstrap.php` the plugin cannot read, a module that acts on its own left at the top level, a module nothing declared, and a module asked for before its hook.

### A `bootstrap.php` the plugin cannot read

```
Bootstrap file must return an array: /…/acme-plugin/bootstrap.php
Bootstrap entries must name a class.
The `bootstrap.php` entry for Acme\Plugin\Core\Modules\Cron\Cron is array. A class
entry's value is the callback that configures it:
`Acme\Plugin\Core\Modules\Cron\Cron::class => static function ( $module ) { ... }`. A
module needing no configuration is written bare, and when it boots is a group
heading above it: `'init' => array( Acme\Plugin\Core\Modules\Cron\Cron::class )`.
```

**What causes it.** A `bootstrap.php` with no `return`, or one returning something other than an array. A class entry whose value is an array rather than the callback that configures it.

**What to do.** The top level is for modules that do nothing until asked; a module that acts on its own goes under the hook it acts on, and a class entry's value is the callback that configures it:

```php
// bootstrap.php
use Acme\Plugin\Core\Modules\AdminPages\AdminPages;
use Acme\Plugin\Core\Modules\Cookie;
use Acme\Plugin\Core\Modules\Cron\Cron;
use Acme\Plugin\Core\Modules\Path;
use Acme\Plugin\Core\Modules\Views;

return array(
    Path::class,        // AdminPages and Cron both read it
    Cookie::class,      // AdminPages' flash
    Views::class,       // AdminPages renders through it

    'init' => array(
        AdminPages::class,
        Cron::class => static function ( Cron $cron ): void {
            $cron->add_custom_interval( 'every_15_minutes', 900, 'Every 15 Minutes' );
        },
    ),
);
```

Add `:priority` to order a heading against everything else on that hook — `'init:20'` runs behind the default 10.

### A module that acts on its own, left at the top level

```
Acme\Plugin\Modules\Shortcodes acts when it is built, so it has to be listed under
the hook it acts on. In /…/acme-plugin/bootstrap.php move it into a group:
`'acme_plugin_loaded' => array( Acme\Plugin\Modules\Shortcodes::class )` boots it once
the whole plugin is up, and `'init' => array( Acme\Plugin\Modules\Shortcodes::class )`
waits for WordPress. The top level is for modules that do nothing until something asks.
```

**What causes it.** The class implements `Bootable`, so it acts the moment it is built — and the top level says nothing about when that is. The two headings the message names cover almost every module.

**What to do.** Move it under a heading. `{slug}_loaded` is your own plugin's action, fired at the end of `run()` once every module exists; `init` is where anything WordPress will not accept earlier belongs.

### A module nothing declared

```
Acme\Plugin\Core\Modules\Options is not declared, so nothing built it. Add it to
/…/acme-plugin/bootstrap.php -- that file is everything this plugin is made of,
and nothing outside it is ever built.
```

**What causes it.** Something called `with()` or `get()` for a module the file never lists. Nothing is built on demand, so there is no instance to hand back.

**What to do.** Add it to `bootstrap.php`, or let `wp zt add <name>` do it.

### A module asked for before its hook

```
Acme\Plugin\Core\Modules\Blocks\Blocks boots on `init`, which has not fired yet. Ask
for it from `init` or later, or list it under a heading this plugin can live
with.
```

**What causes it.** The module is listed under a heading, and something asked for it before that hook fired. Building it now would boot it on the wrong side of whatever it was declared to follow.

**What to do.** Move the `get()` call to that hook or later, or reconsider the heading. A hook that has *already* fired is not an error — the module is built immediately, so the declaration reads as "not before" rather than "exactly at".

---

## `ModuleNotFoundException`

[Reference](kernel/module-not-found-exception.md)

```
Class Acme\Plugin\Modules\Shortcode does not exist.
Class Acme\Plugin\Modules\Shortcode must extend Acme\Plugin\Core\Kernel\Abstracts\Module.
```

**What causes it.** Something asked for a class the plugin cannot build — via `with()`, `get()`, `make()` or a `bootstrap.php` entry.

The first message is almost always a namespace or autoload problem, and the copied source carries a `Core` segment your own code does not. The second means the class exists but is not a module.

**What to do.** Check the namespace against the map in [Troubleshooting](troubleshooting.md#class-not-found), then `composer dump-autoload`. If the class is yours, make sure it extends the base class:

```php
use Acme\Plugin\Core\Kernel\Abstracts\Module;
```

A declaration in `bootstrap.php` whose file has since been deleted or renamed is the other common source. `wp zt doctor` finds those before they reach a request.

---

## `CircularDependencyException`

[Reference](kernel/circular-dependency-exception.md)

```
Circular module dependency detected: Acme\Plugin\Modules\Reports -> Acme\Plugin\Modules\Exporter -> Acme\Plugin\Modules\Reports.
```

**What causes it.** Two modules built with `make()` reached for each other while building. `get()` cannot cycle — it publishes the shared instance before the module boots, so anything reaching back for it during that boot gets the in-flight one — but `make()` never publishes. The message prints the whole chain, ending with the class that closed it.

**What to do.** Break the cycle at one end by reaching for the other module when you use it rather than while building:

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

`with()` at *use* time is safe where reaching for it during boot is not, because the cycle only exists while both are being built. If the two classes need each other in both directions permanently, that is usually a sign the shared part wants to be a third class both depend on.

---

## `DiscoveryException`

[Reference](kernel/discovery-exception.md)

The one you will meet most, because it is the one your own feature files trigger. It arrives in several shapes — the first two from any module, the rest only from a particular destination.

**A discovered file returned the wrong thing.**

```
The file "/…/acme-plugin/resources/commands/greet.php" must return an instance of
Acme\Plugin\Core\Modules\CLI\Command. Got: integer
```

`Got: integer` is a missing `return` — `require` yields `1` for a file that returns nothing. `Got: SomeClass` means the returned object does not extend the base class that module expects. Every discovery module requires each file and expects an instance back:

```php
// resources/commands/greet.php
use Acme\Plugin\Core\Modules\CLI\Command;

return new class extends Command {

    public function handle( array $args, array $assoc_args ): void {
        $this->success( 'Hello.' );
    }
};
```

> [!NOTE]
> **A missing directory is not one of them.** The directory each module reads is fixed, so one that does not exist means you have none of those files yet — the module discovers nothing and says nothing. Adding `cron` before writing your first schedule is fine. [Modules](modules/) lists the directory each one reads.

**Two files claim one name.**

```
Two admin pages resolve to the name "acme-plugin-reports": resources/admin-pages/reports.php
and resources/admin-pages/reports/index.php. Only one of them can be it, so rename the other.
```

Your filenames register as written, so this only happens where a name is built from more than the filename — `reports.php` and `reports/index.php` are two paths meaning one admin page. Rename one of them.

A command file and a module's own command can collide the same way. A module such as `queue` registers `wp acme-plugin queue work` itself, so a file named `resources/commands/queue/work.php` claims the same name, and the message is the same one, naming the file and the command's class. It is thrown in every mode, not only in plugin debug mode. Rename the file.

**An admin page nested under a page that cannot hold it.** Three refusals, each raised when WordPress builds the admin menu:

```
The page "acme-plugin-summary" is nested by its folder under "acme-plugin-reports", but no
page has that slug. Add the folder's own page as index.php inside it, or return a parent()
from "acme-plugin-summary".
```

```
The page "acme-plugin-summary" is nested under "acme-plugin-reports", which is hidden and
therefore on no menu for it to appear in.
```

```
The page "acme-plugin-summary" is nested under "acme-plugin-reports", which is in the
network admin menu instead of the site one.
```

A page in `resources/admin-pages/reports/` nests under the page for `reports`, so that page has to exist: add `reports/index.php`, or `reports.php` beside the folder, or return a `parent()` from the nested page. A hidden page is on no menu, and a page in the site menu cannot sit under one in the network menu. Without the check, each of these pages would load by its URL and be listed nowhere.

**A name the destination cannot carry.**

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

Three destinations hold a filename to their own character set: an [admin page](modules/admin-pages/)'s slug goes into `?page=`, an [ability](modules/abilities/)'s name is matched against `^[a-z0-9-]+$`, and an [icon](modules/icons-library/)'s takes lowercase letters, digits, dashes and underscores, starting and ending with a letter or digit — so an icon name fires for capitals, spaces and punctuation rather than for the separator you chose. None is repaired for you — a name spelled for you is one you cannot find again — so rename the file. `wp zt make` writes an acceptable name in the first place, and says when it had to.

**An SVG icon WordPress would quietly alter.**

```
WordPress would remove path[stroke], path[stroke-width] from the icon "logo.svg", which
leaves it rendering as less than it is. Only the svg, path and polygon elements
survive, plus rect and circle from WordPress 7.2, with a few attributes each: redraw
the icon with filled paths.
```

WordPress runs every icon through `wp_kses()` and keeps whatever survives. On WordPress 7.1 an icon drawn as outlines loses `stroke`, keeps `fill="none"`, and registers as invisible; 7.2 keeps the stroke attributes and adds `rect` and `circle`, but still removes a `<g>`, a `<use>` or an `<ellipse>`. Raised only while your plugin's own debug constant is on — `wp zt debug on` — which is where a picture that renders blank is still cheap to fix. Redraw it with filled paths; most vector editors offer that as "outline stroke" or "expand".

**WordPress refused the registration.**

```
WordPress refused to register the post type "acme_book" from acme_book.php. It gave
no reason, which usually means the name is not one it accepts.
```

Raised where WordPress reports a refusal by returning something falsy rather than by saying anything — `register_post_type()`, `register_taxonomy()` and `register_block_type()`. Check the name against what that function accepts: a post type is capped at 20 characters, a taxonomy at 32.

---

## `\LogicException`: a generated file not yet written

A file from `wp zt make` whose method runs only when something calls it throws until you write it:

```
greet: handle() is not written yet.
GET /reports/{id}: handle() is not written yet.
Acme\Plugin\Rules\Slug::check() is not written yet.
```

The message is the stub, so write the method. Seven types do it: a command, a job, a route, an AJAX action and an ability (`handle()`), a page (`handle_submit()`) and a rule (`check()`). A file that runs by itself keeps an empty default instead, so it never throws: an activation handler, a migration, a schedule, a health check.

---

## What is not a `ModuleException`

Two families sit outside the hierarchy, so `catch ( ModuleException $e )` around `run()` does not swallow them.

**`\InvalidArgumentException` — you passed something wrong.** These are mistakes visible by reading the calling code, and they are your bug rather than a layout problem:

| Where | Message shape |
|---|---|
| [`Path`](modules/path/) | `Resource path must stay within the plugin directory.` |
| [`Views`](modules/views/) | `View file does not exist: dashboard (in views root: views)`, `Invalid view name.` |
| [`Assets`](modules/assets/) | `Asset manifest does not exist: /…/build/panel.asset.php` |
| [`DB`](modules/db/) | `Table name "acme-reports" must contain only letters, digits and underscores.` |
| [`CLI`](modules/cli/) | `Command name collision: "acme-plugin report" (report.php) is also used as a subdirectory by "acme-plugin report list" (report/list.php). A command file cannot share its name with a folder of commands beneath it.` (only in plugin debug mode; otherwise WP-CLI's own `can't have subcommands` error, without the file names). A command file against a module's own command gets `Command name collision: "acme-plugin queue" (/…/resources/commands/queue.php) is also the start of "acme-plugin queue work" (Acme\Plugin\Core\Modules\Queue\WorkQueueCommand). A command cannot have subcommands, so one name cannot be both.`, also only in plugin debug mode. |
| [`Cron`](modules/cron/) | `Schedule "digest" has an unregistered recurrence "fortnightly". Register it with Cron::add_custom_interval() first, or use a WordPress built-in (hourly, twicedaily, daily, weekly).` |
| [`RestApi`](modules/rest-api/) | `The file "/…/routes/report.php" has a pattern placeholder with no matching declared property: id. Give the route a property of that name with #[Property] or a rule.` |
| [`Validation`](modules/validation/) | `Acme\Plugin\Routes\Report::$id needs a single declared type. A union, `mixed` or an untyped property cannot be described to a caller.` |
| [`Validation`](modules/validation/) | `…::$rows is an array that does not say what it holds. Add #[ListOf( Thing::class )] for a list, or #[MapOf( Thing::class )] for keys of the caller's choosing. For fixed keys, write a Structure.` |
| [`Validation`](modules/validation/) | `Acme\Plugin\Reports\Filter declares no properties, so nothing describes it. Give its properties #[Property] or a rule, or type the value as object.` |
| [`Validation`](modules/validation/) | `Acme\Plugin\Order::$address is typed Acme\Plugin\Address, which is neither string, int, float, bool, an enum, a date, nor a Structure.` |
| [`Validation`](modules/validation/) | `…::$total is static. A declared property belongs to one value, and a static one belongs to every value at once.` |
| [`Validation`](modules/validation/) | `"id" is readonly on an object that answers more than one call, so it can only ever be set once. Drop readonly, or move it into a Structure of its own.` |
| [`Validation`](modules/validation/) | `class@anonymous carries a rule of its own, and it answers calls rather than being built from one. Move the properties into a Structure, and the rule onto that.` |
| [`Validation`](modules/validation/) | `The rule Acme\Plugin\Rules\Slug on …::$slug states "type", which a rule cannot say. …` |
| [`Abilities`](modules/abilities/) | `The ability acme-plugin/import declares an upload, file. An ability's input is JSON, which cannot carry a file: take it in a REST route or an AJAX action.` |
| [`Log`](modules/log/) | `Unknown log level "verbose". Expected one of: emergency, alert, critical, error, warning, notice, info, debug.` |

A route or an ability raises these while it registers — except a rule on the route or ability itself, which surfaces on its first call, and the `readonly` one, which only fires on the second call, once the first has already set the property. An AJAX action has no registration pass that reads its declarations, so the same mistake surfaces on the first call that reaches it — the message is identical and still names the property. [`validation`](modules/validation/) lists what you can declare and what you cannot.

**`\RuntimeException` — the environment refused.** WordPress or MySQL would not do what was asked: `Could not create upload directory: …`, `Options::save() failed to persist option "acme-plugin__options_"`, `dbDelta() reported creating "wp_acme_reports", but the table does not exist.` These mean a filesystem permission, a full disk, or a database privilege — not a wiring mistake.

The `wp zt` commands throw plain `\RuntimeException` too, for a missing or malformed `zestry.json` or `zestry.lock.json` — but only under WP-CLI, never during a request your plugin serves.

---

## See also

- [Troubleshooting](troubleshooting.md) — the failures that throw nothing at all.
- [Kernel reference](kernel/) — a page per exception, plus the contracts and traits every module shares.
- [`wp zt doctor`](commands/doctor.md) — catches the wiring mistakes before they reach a request.
