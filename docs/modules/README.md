<!--
    Generated from src/DevTools/registry.php and each class it names.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Modules

A module is anything a plugin is made of, and `bootstrap.php` lists every one. Some implement `Bootable`, and the plugin calls their `on_boot()` when a hook fires. The rest run only when your code calls them. Listing one is what builds it, and nothing outside that file is ever built.

## What your files are named

A discovered file's name is the thing it registers as: `resources/commands/greet.php` is `wp your-plugin greet`, `post-types/book.php` is the `book` post type, `fields/acme_rating.php` is the `acme_rating` meta key. You never repeat that name inside the file.

Whether your plugin slug is prefixed onto that name depends on where the name lands:

- **Prefixed**, when the name goes into something every plugin on the site shares — admin page slugs, cron hooks, AJAX actions, Site Health checks, REST namespaces, WP-CLI commands. Two plugins with a `sync` schedule must not collide, so yours is `your-plugin-sync`. A hyphen joins the two halves wherever the destination takes one; the few that take something else say so — an option name joins with `_`, a REST namespace with `/`, a WP-CLI command with a space.
- **Not prefixed**, when the name is your own public API and something else constrains it — post types and taxonomies, which WordPress caps at 20 and 32 characters; meta keys, which appear in your REST responses. Prefix these yourself in the filename when you need to.

A block is its own case. The folder is only the second half of its name; the namespace is set in its `block.json`, and it must be exactly your plugin slug, not just a prefix of it. A block namespaced anything else still registers and works in the editor, but its PHP render never runs.

All of them extend [`Module`](module.md). One that implements [`Bootable`](../kernel/bootable.md) has its `on_boot()` run when the hook it is listed under fires; a module without it runs only when your code calls it.

Everything here is optional. `wp zt add <name>` copies one into your plugin, along with anything it depends on.

## Every module

Add nothing up front. Reach for one when you hit what it solves:

| Module | Reach for it to… | Discovers | A file returns | Also copies |
|---|---|---|---|---|
| [`abilities`](abilities/) | give an AI agent a tool it can call (WordPress 7.1+) | `resources/abilities/` | [`Ability`](abilities/ability.md) | `path`, `validation` |
| [`admin-pages`](admin-pages/) | add a screen to the admin menu | `resources/admin-pages/` | [`AdminPage`](admin-pages/admin-page.md), [`ModernAdminPage`](admin-pages/modern-admin-page.md) | `cookie`, `path`, `views` |
| [`ajax`](ajax/) | answer `admin-ajax.php`, for callers that already speak it | `resources/actions/` | [`AjaxAction`](ajax/ajax-action.md) | `path`, `request`, `validation` |
| [`assets`](assets/) | enqueue a script or stylesheet, and share code between them | `assets/`, `build/` (read, not walked) | — | `path` |
| [`blocks`](blocks/) | build a block for the editor | `build/blocks/` | [`Block`](blocks/block.md) | `path` |
| [`cli`](cli/) | add a `wp` command | `resources/commands/` | [`Command`](cli/command.md) | `path` |
| [`cookie`](cookie/) | read and write a cookie, and carry a value across a redirect | — | — | `transients` |
| [`cron`](cron/) | run something on a schedule | `resources/schedules/` | [`Schedule`](cron/schedule.md) | `path` |
| [`db`](db/) | name a database table, yours or WordPress's | — | — | — |
| [`fields`](fields/) | register meta for posts, terms, users or comments | `resources/fields/` | [`Field`](fields/field.md) | `path` |
| [`file-transients`](file-transients/) | keep a large value in memory between requests, with OPcache | — | — | `path` |
| [`globals`](globals/) | pass a value between classes within one request | — | — | — |
| [`icons-library`](icons-library/) | publish an SVG icon, for the editor and your own markup (WordPress 7.1+) | `resources/svg-icons/` | — | `path` |
| [`log`](log/) | record what went wrong | — | — | — |
| [`meta-boxes`](meta-boxes/) | put a panel on the post or comment editor | `resources/meta-boxes/` | [`MetaBox`](meta-boxes/meta-box.md) | `path`, `fields` |
| [`migrations`](migrations/) | create or change a database table | `resources/migrations/` | [`Migration`](migrations/migration.md), [`Baseline`](migrations/baseline.md) | `path`, `db`, `options`, `cli` |
| [`options`](options/) | store settings | — | — | — |
| [`path`](path/) | resolve a path or URL inside the plugin | — | — | — |
| [`post-types`](post-types/) | register a custom post type or taxonomy | `resources/post-types/`, `resources/taxonomies/` | [`PostType`](post-types/post-type.md), [`Taxonomy`](post-types/taxonomy.md) | `path` |
| [`queue`](queue/) | run work in the background, out of the request that asked for it | `resources/jobs/` | [`Job`](queue/job.md) | `path`, `db`, `cli`, `migrations` |
| [`request`](request/) | read what a route or action was sent, uploads included | — | — | `validation` |
| [`rest-api`](rest-api/) | expose an HTTP endpoint | `resources/routes/` | [`Route`](rest-api/route.md) | `path`, `request`, `validation` |
| [`site-health`](site-health/) | report a verdict on Site Health, or list values on Info | `resources/health-checks/`, `resources/debug-sections/` | [`HealthCheck`](site-health/health-check.md), [`DebugSection`](site-health/debug-section.md) | `path` |
| [`transients`](transients/) | keep a value past the request, with an expiry | — | — | — |
| [`validation`](validation/) | describe a value as a class, then check, clean and build it | — | — | — |
| [`views`](views/) | render a PHP template | `resources/views/` (read, not walked) | — | `path` |

**`blocks` and `assets` also write build tooling outside their own tree.** `blocks` writes npm scripts and devDependencies, a `tsconfig.json`, an `eslint.config.mjs` and `.gitignore` entries. `assets` writes the `webpack.config.js`, which is what lets one build produce blocks, entries and shared packages together — blocks alone need no config file. Everything either writes is additive, and [`wp zt add`](../commands/add.md) lists it.

One worth calling out: **`ajax` serves `admin-ajax.php`**, not the REST API. Reach for it when something already speaks that protocol — an existing script, a third-party integration — and `rest-api` otherwise.

**`path` arrives on its own** with almost every other entry, so it is rarely worth naming.

> [!NOTE]
> **A module whose directory does not exist yet discovers nothing, and says nothing.** The directory each one reads is fixed, so adding a module before writing its first file is fine.
