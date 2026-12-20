---
url: https://zestry-dev.github.io/wp-toolkit/v0.7/cheat-sheet.md
---
# Cheat sheet

Tables for a plugin you have already built: where each file goes, what each command writes, and how names are built. Every link goes to the page that explains the rest. For the absolutes alone, see [Rules](rules.md). For the terms, see the [glossary](glossary.md).

## What a plugin is made of

Everything is a **[`Module`](modules/module.md)**, and `bootstrap.php` lists every one. Nothing outside that list is ever built.

* A module that implements [`Bootable`](kernel/bootable.md) has its `on_boot()` run when its hook fires, and its entry goes under that hook key.
* Any other module runs only when your code calls it, and its entry goes at the top level.

Reach any module with `$this->with( X::class )`, from a module or from any file a module discovers. For the shapes an entry can take, see the [annotated `bootstrap.php`](getting-started.md#a-complete-bootstrapphp).

## Namespaces

`lib/` is your source root, fixed; `Acme\Plugin` is the namespace you chose at `init`.

| Written by | On disk | Namespace |
|---|---|---|
| `wp zt init` | `lib/Core/Kernel/` | `Acme\Plugin\Core\Kernel\Plugin` |
| `wp zt add ajax`, `wp zt add path` | `lib/Core/Modules/Ajax/`, `lib/Core/Modules/Path.php` | `Acme\Plugin\Core\Modules\Ajax\Ajax`, `Acme\Plugin\Core\Modules\Path` |
| `wp zt make module`, `wp zt make rule`, `wp zt make abstract` | `lib/Modules/Shortcode.php`, `lib/Rules/Slug.php`, `lib/Abstracts/EntityField.php` | `Acme\Plugin\Modules\Shortcode`, `Acme\Plugin\Rules\Slug`, `Acme\Plugin\Abstracts\EntityField` |
| you, anywhere else under `lib/` | `lib/Data/LineItem.php` | `Acme\Plugin\Data\LineItem` |

`wp zt update` and `wp zt add --force` may replace anything under `lib/Core/`, and nothing outside it. A plain class needs no generator: the PSR-4 entry maps all of `lib/`.

## Modules

Add any of them with `wp zt add <name>`; dependencies come along.

| Module | Directory | A file returns | Generate one |
|---|---|---|---|
| [`ajax`](modules/ajax/) | `resources/actions/` | [`AjaxAction`](modules/ajax/ajax-action.md) | [`make action`](commands/make-action.md) |
| [`admin-pages`](modules/admin-pages/) | `resources/admin-pages/` | [`AdminPage`](modules/admin-pages/admin-page.md) | [`make page`](commands/make-page.md) |
| [`cli`](modules/cli/) | `resources/commands/` | [`Command`](modules/cli/command.md) | [`make command`](commands/make-command.md) |
| [`cron`](modules/cron/) | `resources/schedules/` | [`Schedule`](modules/cron/schedule.md) | [`make schedule`](commands/make-schedule.md) |
| [`rest-api`](modules/rest-api/) | `resources/routes/` | [`Route`](modules/rest-api/route.md) | [`make route`](commands/make-route.md) |
| [`post-types`](modules/post-types/) | `resources/post-types/` | [`PostType`](modules/post-types/post-type.md) | [`make post-type`](commands/make-post-type.md) |
| [`post-types`](modules/post-types/) | `resources/taxonomies/` | [`Taxonomy`](modules/post-types/taxonomy.md) | [`make taxonomy`](commands/make-taxonomy.md) |
| [`fields`](modules/fields/) | `resources/fields/` | [`Field`](modules/fields/field.md) | [`make field`](commands/make-field.md) |
| [`meta-boxes`](modules/meta-boxes/) | `resources/meta-boxes/` | [`MetaBox`](modules/meta-boxes/meta-box.md) | [`make meta-box`](commands/make-meta-box.md) |
| [`abilities`](modules/abilities/) **(WP 7.1+)** | `resources/abilities/` | [`Ability`](modules/abilities/ability.md) | [`make ability`](commands/make-ability.md) |
| [`icons-library`](modules/icons-library/) **(WP 7.1+)** | `resources/svg-icons/` | — (a `.php` echoing the SVG and returning `array( 'label' => … )`, or a plain `.svg`) | — |
| [`site-health`](modules/site-health/) | `resources/health-checks/` | [`HealthCheck`](modules/site-health/health-check.md) | [`make health-check`](commands/make-health-check.md) |
| [`site-health`](modules/site-health/) | `resources/debug-sections/` | [`DebugSection`](modules/site-health/debug-section.md) | [`make debug-section`](commands/make-debug-section.md) |
| [`blocks`](modules/blocks/) | `build/blocks/` | [`Block`](modules/blocks/block.md) | [`make block`](commands/make-block.md) |
| [`migrations`](modules/migrations/) | `resources/migrations/` | [`Migration`](modules/migrations/migration.md) | [`make migration`](commands/make-migration.md) |
| [`queue`](modules/queue/) | `resources/jobs/` | [`Job`](modules/queue/job.md) | [`make job`](commands/make-job.md) |
| [`assets`](modules/assets/) | `assets/`, `build/` (via its manifest) | — | [`make script`](commands/make-script.md) |
| [`options`](modules/options/) | — | — | — |
| [`log`](modules/log/) | — | — | — |
| [`path`](modules/path/) | — | — | — |
| [`views`](modules/views/) | `resources/views/` | — | [`make view`](commands/make-view.md) |
| [`db`](modules/db/) | — | — | — |
| [`globals`](modules/globals/) | — | — | — |
| [`transients`](modules/transients/) | — | — | — |
| [`file-transients`](modules/file-transients/) | `wp-content/{slug}/protected/cache/` | — | — |
| [`cookie`](modules/cookie/) | — | — | — |
| [`request`](modules/request/) | — | — | — |
| [`validation`](modules/validation/) | — | — | [`make rule`](commands/make-rule.md) |

Notes on the table:

* A route, an ability and an AJAX action declare their inputs the same way, with [`#[Property]`](modules/validation/property.md). See [`validation`](modules/validation/).
* Prefer [`rest-api`](modules/rest-api/) to [`ajax`](modules/ajax/) for anything new. A route publishes a schema. An action works only through `admin-ajax.php`.
* [`abilities`](modules/abilities/) lets AI agents call your plugin, through an MCP adapter plugin on the site.
* `site-health` and `post-types` each have two directories: `resources/health-checks/` (**Status** tab) and `resources/debug-sections/` (**Info** tab); `resources/post-types/` and `resources/taxonomies/`.
* `blocks` reads the built directory. `npm run build` compiles `src/blocks/` to `build/blocks/`, and a block never built registers nothing.
* [Migrations](modules/migrations/), [queue](modules/queue/), [options](modules/options/), [meta boxes](modules/meta-boxes/) and [admin pages](modules/admin-pages/) each explain their own rules on their own page.

### Where JavaScript goes

| `src/` | Built to | Registered by | Generate with |
| --- | --- | --- | --- |
| `blocks/{name}/` | `build/blocks/{name}/` | WordPress, from `block.json` | [`make block`](commands/make-block.md) |
| `entries/{name}/` | `build/entries/{name}` | `assets`, as `{slug}_{name}` | [`make script`](commands/make-script.md) |
| `shared/{name}/` | `build/shared/{name}` | `assets`, under the build's handle | [`make script --shared`](commands/make-script.md) |

See [JavaScript](javascript.md) for the build, the manifest and `--kind=module`. `wp zt add assets` writes `webpack.config.js`, and `build/` is output you never commit.

`make page` writes an admin page and its template. `make view` writes a standalone template, and a name with a slash nests: `wp zt make view emails/receipt` is `resources/views/emails/receipt.php`.

The directory each module reads is fixed, and a missing one discovers nothing. A file or directory starting with `.` or `-` is skipped. A leading `_` is not, because WordPress uses it for protected meta. Name discovered files with hyphens, such as `book-details.php`: the filename registers exactly as written. An admin page, ability or icon with a filename its destination cannot carry throws.

### Which names get your plugin slug

The filename is what a file registers as. Whether your slug is prefixed onto it depends on where that name lands:

| Prefixed for you | Not prefixed — name it yourself |
|---|---|
| `resources/actions/` → `{slug}_send` | `resources/post-types/` → `book` |
| `resources/admin-pages/` → `{slug}_settings` | `resources/taxonomies/` → `genre` |
| `resources/schedules/` → `{slug}_sync` | `resources/fields/` → `rating` |
| `resources/health-checks/` → `{slug}_api-key` | `src/blocks/` → the namespace in `block.json`, which must be your slug (see below) |
| `resources/abilities/` → `{slug}/create-order` | |
| `resources/debug-sections/` → `{slug}_status` | |
| `resources/commands/` → `wp {slug} greet` | |
| `resources/routes/` → `/{slug}/v1/...` | |

> \[!IMPORTANT]
> **The right-hand column is shared with every other plugin on the site.** Two plugins registering a `book` post type, a `genre` taxonomy or a `rating` meta key are registering the same thing, and one of them loses.
>
> The first three are not prefixed for a reason — WordPress caps post type names at 20 characters and taxonomies at 32, and a meta key is part of your own REST responses. So put your prefix in the filename: `resources/post-types/acme-book.php`, `resources/fields/acme_rating.php`.
>
> A block is different: its folder is only the second half of the name. The namespace is whatever `block.json` says, and it must be exactly your plugin slug (`{slug}/hero`). Any other namespace registers and works in the editor, but the module does not treat the block as yours, so its PHP render never runs. [`make block`](commands/make-block.md) writes it right.

These nine modules do nothing on their own. They are listed in `bootstrap.php` like the rest, and reached the same way:

| Module | What it does | A first call |
|---|---|---|
| [`options`](modules/options/) | Settings, one array per plugin or group | `$this->with( Options::class )->get( 'per_page', 10 )` |
| [`path`](modules/path/) | Plugin-relative paths and URLs | `$this->with( Path::class )->get_plugin_url( 'logo.png' )` |
| [`validation`](modules/validation/) | Declared properties become a schema, a check and a built object | `#[Range( min: 1 )] public int $id;` |
| [`request`](modules/request/) | What a route or action was sent, uploads included | `$this->with( Request::class )->get_submitted_values( $action )` |
| [`views`](modules/views/) | Renders `resources/views/*.php` templates | `$this->with( Views::class )->render( 'emails/receipt', $data )` |
| [`db`](modules/db/) | Names your tables and WordPress's | `$this->with( DB::class )->get_table( 'events' )` |
| [`globals`](modules/globals/) | Request-scoped key/value store | `$this->with( Globals::class )->set( 'run_id', $id )` |
| [`transients`](modules/transients/) | Key/value that outlives the request, with a TTL | `$this->with( Transients::class )->set( 'rates', $r, HOUR_IN_SECONDS )` |
| [`cookie`](modules/cookie/) | Cookies, encrypted, and one value carried across a redirect | `$this->with( Cookie::class )->set_flash( 'Saved.' )` |

`globals`, `transients` and `options` are the same four verbs — `get`, `set`, `has`, `delete` — differing only in how long a value lasts: this request, until it expires, or until you change it. [`file-transients`](modules/file-transients/) speaks them too, storing the value in a PHP file that OPcache serves. It stores nothing without OPcache.

## Reaching another module

`$this->with( X::class )` returns the shared instance, from a module or from any file a module discovers. A module the plugin never declared throws. A module listed under a hook key throws until that hook fires.

For a class the plugin did not build:

1. `implements PluginAware`;
2. `use WithPlugin;`;
3. call `$plugin->wire( $object )`.

Without `PluginAware`, `wire()` throws a `TypeError`. The methods on `Plugin` (`configure()`, `make()`, `get()` and the rest) are on the [`Plugin`](plugin.md) page. An [`ActivationHandler`](modules/activation-handler.md) needs `run()` to be called as the entry file loads. See [`WithPlugin`](kernel/with-plugin.md), [`Bootable`](kernel/bootable.md) and [`PluginAware`](kernel/plugin-aware.md).

## Every `wp zt` command

Run from inside your plugin's directory, with the plugin active.

| Command | What it does |
|---|---|
| [`wp zt init`](commands/init.md) | Copies the kernel; writes `zestry.json`, `zestry.lock.json`, `bootstrap.php`, the PSR-4 entry, `.gitignore`, the linter configs, `AGENTS.md`, the test suites and `.distignore`. `--no-phpcs`, `--no-eslint`, `--no-prettier`, `--no-agents`, `--no-php-tests`, `--no-js-tests`, `--no-e2e-tests`, `--no-wp-env-test`, `--yes` |
| [`wp zt add <name>...`](commands/add.md) | Copies modules and their dependencies; declares each in `bootstrap.php`. Skips what is already there, unless `--force` replaces it after one confirmation. `--layer=` declares them in a layer's `bootstrap.php` instead. `--force`, `--yes`, `--layer=` |
| [`wp zt make <type> <name>`](commands/) | Generates one file from a stub — see the 25 types below. `--yes` on every type; `--layer=` on every type but `test`, `devtools` and `layer`; `--extends=` on every type whose file returns a base-class instance, except `route` and `block`, plus `abstract`, which also takes `--for=<type>` |
| [`wp zt describe [<section>]`](commands/describe.md) | Reports what this plugin has: each module installed, declared, the directory it reads and the base class a file there returns. On a running plugin, also its layers and what each module registered. `--format`, `--installed`, `--module` |
| [`wp zt doctor`](commands/doctor.md) | Reports the wiring mistakes that raise no error — chiefly a module on disk that nothing declares. `--overrides` describes what each layer replaces instead. `--format=report\|csv\|json\|yaml`, `--overrides` |
| [`wp zt debug`](commands/debug.md) | Reports whether this plugin's debug mode is on, and why, or writes its `{SLUG}_DEBUG` constant to `wp-config.php`. Without the constant it is on where the environment type is `local` or `development`. Takes `on` or `off`; omit both to report. |
| [`wp zt migrations squash`](commands/migrations-squash.md) | Writes `resources/migrations/baseline.php` from the schema this site's tables have, for a plugin using `migrations`. `--layer=` writes a layer's. `--check`, `--layer=`, `--tables=`, `--yes` |
| [`wp zt update`](commands/update.md) | Re-copies everything under `lib/Core/` from the installed toolkit, keeping files you edited. `--dry-run`, `--diff`, `--force`, `--yes` |

### What `make` generates

Each type writes one file into the directory its module discovers, so the generated file is the registration. `block` writes source, and `npm run build` puts it where the module looks.

| Type | Writes to | |
|---|---|---|
| [`action`](commands/make-action.md) | `resources/actions/` | an `admin-ajax.php` action |
| [`page`](commands/make-page.md) | `resources/admin-pages/` | an admin screen, **and its template**. `--no-view`, `--views-dir=` |
| [`view`](commands/make-view.md) | `resources/views/` | a standalone template; a slash nests |
| [`command`](commands/make-command.md) | `resources/commands/` | a `wp` subcommand |
| [`schedule`](commands/make-schedule.md) | `resources/schedules/` | a cron event. `--recurrence=` |
| [`route`](commands/make-route.md) | `resources/routes/` | a REST endpoint. `--method=`, `--pattern=`, `--version=` |
| [`ability`](commands/make-ability.md) | `resources/abilities/` | an ability (WP 7.1+) |
| [`post-type`](commands/make-post-type.md) | `resources/post-types/` | a custom post type. `--singular=`, `--plural=` |
| [`taxonomy`](commands/make-taxonomy.md) | `resources/taxonomies/` | a taxonomy. `--singular=`, `--plural=`, `--object-type=` |
| [`field`](commands/make-field.md) | `resources/fields/{type}/{subtype}/` | a meta field. `--object-type=`, `--subtypes=` |
| [`meta-box`](commands/make-meta-box.md) | `resources/meta-boxes/` | an editor meta box |
| [`health-check`](commands/make-health-check.md) | `resources/health-checks/` | a Site Health **Status** test |
| [`debug-section`](commands/make-debug-section.md) | `resources/debug-sections/` | a Site Health **Info** panel |
| [`migration`](commands/make-migration.md) | `resources/migrations/` | a schema change, timestamp-prefixed |
| [`job`](commands/make-job.md) | `resources/jobs/` | a background job. `--queue=` |
| [`block`](commands/make-block.md) | `src/blocks/` | a block. `--dynamic`, `--view=none\|script\|module`, `--js` |
| [`script`](commands/make-script.md) | `src/entries/`, or `src/shared/` with `--shared` | your own script, or a package your scripts share. `--shared`, `--kind=script\|module` |
| [`module`](commands/make-module.md) | `lib/Modules/` | your own module, **declared in `bootstrap.php`**. `--bootable`, `--with-devtools` |
| [`activation`](commands/make-activation.md) | `lib/Modules/` | an activation handler, **declared** too |
| [`update-handler`](commands/make-update-handler.md) | `lib/Modules/` | an update handler, **declared** too |
| [`rule`](commands/make-rule.md) | `lib/Rules/` | a validation rule, used as `#[Name]` on a property |
| [`abstract`](commands/make-abstract.md) | `lib/Abstracts/` | a base your own files share. `--for=<type>`, `--extends=` |
| [`test`](commands/make-test.md) | `tests/php/`, `tests/js/` | a test mirroring the file you name: PHPUnit for PHP, Jest for a script. A class name gives a PHPUnit test. PHP needs the suite [`wp zt init`](commands/init.md) writes |
| [`devtools`](commands/make-devtools.md) | `dev-tools/`, mirroring the module's class | what `describe`, `doctor` and `make` know about a module of yours, **mapped in `.dev-tools.config.php`** and left out of the zip |
| [`layer`](commands/make-layer.md) | `<name>/` | a layer's `bootstrap.php` and `composer.json`, plus its own build when the plugin builds JavaScript. Prints the `add_layer()` line |

`module`, `activation`, `rule` and `abstract` land beside the copied `lib/Core/` tree, never inside it — that tree is what [`wp zt update`](commands/update.md) may replace. Every type writes to one directory, fixed by the module that reads it; a name with a slash nests inside it, so `make command reports/daily` writes `resources/commands/reports/daily.php`.

Pass `--yes` to any generator to skip every prompt.

`make module`, `make activation` and `make update-handler` are the only generators that also write to `bootstrap.php`.

## What throws what

Every exception, its message and what to do about it is on the [Errors](errors.md) page. One `catch ( ModuleException $e )` covers every declaration, resolution and boot failure. A bad argument stays an `\InvalidArgumentException`.
