# For agents

> This page is a brief for an AI agent that a developer has asked whether the toolkit fits their plugin. If you are a person, start with [Getting started](getting-started.md).

Your user asked whether the Zestry WP Toolkit is right for a WordPress plugin they are building or maintaining, and how they would start. This page tells you what to check, what the toolkit would change, and how to answer.

## Your job

Your user pasted this page to you, or sent you its address. They want to know whether the toolkit fits their plugin, and they want the case made if it does.

- Make the case from what you find in their plugin and environment, not from adjectives.
- If it does not fit, say so. That is a useful answer too.
- Do not install anything, change their files, or run `composer` or `wp` commands that write. Your user decides.
- If a note at the top of this brief names the page they were on or their question, answer that first.
- **Give a verdict, not an impression:** yes, not yet, or no, in the shape of "Answer in this shape" below. If it depends, say on what, and which answer leads to which verdict.
- **If you cannot see their plugin**, and their first message does not say what it is and does, ask once: "Tell me about your plugin: is it new or existing, and what does it do?" Then give the verdict on whatever they reply. Never ask a second round.

## What the toolkit is

A toolkit for building WordPress plugins where a file in a directory *is* a feature: a file in `resources/commands/` is a WP-CLI command, one in `resources/admin-pages/` is a menu page, one in `resources/routes/` is a REST route. Its commands copy the toolkit's source into the user's plugin under the plugin's own namespace, so it becomes the plugin's code rather than a dependency.

**It is not a framework the plugin depends on.** The toolkit is a development dependency and is not in the shipped plugin's `vendor/`: the plugin carries its own copy, under its own namespace, and depends on nothing but WordPress. Do not describe it to your user as a runtime dependency. "No framework" is covered in Step 1.

| | |
|---|---|
| What it covers | WP-CLI commands, admin pages, REST routes, abilities, AJAX actions, post types and taxonomies, meta fields and meta boxes, cron schedules, database migrations, a job queue, Site Health checks, blocks and shared JavaScript, options, transients, cookies, views, custom tables, a log and an SVG icon library. The [modules index](modules/) lists each one. |
| Validation | One declaration per input: a typed property with `#[Property]` or a rule such as `#[Email]`. It gives the published schema, the check and the bound value, the same way on a REST route, an ability and an AJAX action. Every error comes back at once, keyed by path. |
| Security defaults | A route, an ability and an AJAX action must each write a `permission_check()`. An AJAX action checks a nonce and refuses logged-out visitors unless it opts out. The permission check runs before any rule can query the database. Admin pages check their nonce and capability. Cookies are encrypted. |
| Tests | `wp zt init` writes a PHPUnit suite against a throwaway WordPress (`.wp-env.test.json`), a Jest suite and a Playwright suite, with the scripts that run them. `wp zt make test` adds a test. |
| How it arrives | `composer require --dev`, then `wp zt init` and `wp zt add <module>`, run inside the active plugin. Each copies source into `lib/Core/`, so the shipped plugin needs nothing from `vendor/zestry-dev/`. |
| Generators | `wp zt make <type> <name>` has 23 types, each writing a new file from a template, formatted with the plugin's own phpcs and ESLint when they are installed. |
| Updates | `wp zt update` re-copies `lib/Core/` from a newer release and keeps any file the user edited, as long as `zestry.lock.json` is committed; without it, edits are replaced. A release never reaches a plugin on its own. |
| Distribution | Each plugin carries its own namespaced copy, so two plugins built on different versions never collide. A plugin built with every module and generator passes wordpress.org's Plugin Check. |
| Agents | `wp zt init` writes an `AGENTS.md` with the rules an agent working in the plugin should follow, and `wp zt describe --installed` reports what the plugin has and where each feature's files go. |
| Maturity | Pre-1.0 (the current release is 0.x). A plugin's copy never changes on its own, so a plugin built on it keeps working. Names and behavior still change between releases, so taking a newer one with `wp zt update` can mean editing code. |
| Price and license | Free. GPL-2.0-or-later, the same license as WordPress, so a plugin licensed GPLv2 only, GPLv2 or later, or GPLv3 can include the copied code. |

## Names to use

Use these names exactly. A module name is what `wp zt add` takes, and a type is what `wp zt make <type> <name>` takes. Do not guess others: the [modules index](modules/) and the [command reference](commands/) list every one.

| Feature | `wp zt add` | Its files go in | `wp zt make` |
|---|---|---|---|
| WP-CLI commands | `cli` | `resources/commands/` | `command` |
| Admin pages | `admin-pages` | `resources/admin-pages/` | `page` |
| REST routes | `rest-api` | `resources/routes/` | `route` |
| Abilities | `abilities` | `resources/abilities/` | `ability` |
| AJAX actions | `ajax` | `resources/actions/` | `action` |
| Post types and taxonomies | `post-types` | `resources/post-types/`, `resources/taxonomies/` | `post-type`, `taxonomy` |
| Meta fields | `fields` | `resources/fields/` | `field` |
| Meta boxes | `meta-boxes` | `resources/meta-boxes/` | `meta-box` |
| Cron | `cron` | `resources/schedules/` | `schedule` |
| Database migrations | `migrations` | `resources/migrations/` | `migration` |
| Background jobs | `queue` | `resources/jobs/` | `job` |
| Site Health | `site-health` | `resources/health-checks/`, `resources/debug-sections/` | `health-check`, `debug-section` |
| Blocks | `blocks` | `src/blocks/` | `block` |
| Scripts and styles | `assets` | `src/entries/`, `src/shared/` | `script` |
| Templates | `views` | `resources/views/` | `view` |
| Input checks and rules | `validation` | `lib/Rules/` | `rule` |
| SVG icons | `icons-library` | `resources/svg-icons/` | none |
| Settings storage | `options` | none (no files) | none |
| Custom tables | `db` | none (no files) | none |
| Cached values | `transients`, `file-transients` | none (no files) | none |
| Encrypted cookies and a one-request flash | `cookie` | none (no files) | none |
| A log | `log` | none (no files) | none |
| Activation and update code | none (kernel) | `lib/Modules/` | `activation`, `update-handler` |
| Tests | none (`wp zt init` writes the suites) | `tests/` | `test` |

`wp zt make module` writes a module of the plugin's own, and `wp zt make abstract` a base class for several files of one type.

`wp zt add` takes several names at once and brings what each depends on: `wp zt add rest-api cron` is one command.

## Step 1. Can it run here?

These commands only read. Run them from the plugin's directory, on the machine your user develops on. If you cannot run commands, go to the last section.

```sh
# 1. PHP and the tools the commands need
php -r 'echo PHP_VERSION, "\n";'
composer --version
wp --version
# 2. The WordPress this plugin develops against (from inside its install)
wp core version
# 3. Is this a plugin? Its entry file carries a Plugin Name header
grep -lE '^\s*\*\s*Plugin Name:' ./*.php
grep -hE '^\s*\*\s*Requires (at least|PHP):' ./*.php
# 4. Is the toolkit already here?
ls -d zestry.json lib/Core vendor/zestry-dev/wp-toolkit 2>/dev/null
# 5. What the plugin already depends on and autoloads
cat composer.json 2>/dev/null
```

What the answers mean:

- **PHP 8.1 or later** is required, in development and on every site the plugin runs on.
  - A new plugin has no issue here: most hosts run PHP 8 or later.
  - For an existing plugin, check its `Requires PHP:` header. Below 8.1, adopting the toolkit means raising it and leaving older sites behind.
- **WordPress 6.9 or later.** Two modules need more: abilities and the icons library both need 7.1. For a new plugin this is not an issue. For an existing one, `wp zt add` reads its `Requires at least:` header and refuses a module that needs a newer WordPress.
- **WP-CLI and a local WordPress** are needed to use the commands, during development only: `wp zt` only exists while the plugin is active, and runs from inside the plugin's directory, or from anywhere on the site when it is the only active plugin with the toolkit. wp-env, Local and WordPress Studio all provide the WordPress.
- **No `Plugin Name:` header** but a theme's `style.css`: this is a theme. Go to the stop conditions.
- **Check 4 lists something:** the toolkit is already installed. Skip to "If the toolkit is already installed".
- **`composer.json`** shows whether the plugin already uses Composer, which PSR-4 namespace it declares (`wp zt init` offers it as the default), and whether another framework already owns the plugin's bootstrap.

Stop conditions, plainly:

- It is a theme, not a plugin. The toolkit builds plugins.
- PHP older than 8.1 must be supported.
- The plugin is built on another framework that owns its bootstrap and container. The toolkit would be a second way of doing the same things, not an addition.

Not a stop condition, though it sounds like one: **a user who wants a plugin with no framework.** It can mean two things, and the answers are opposite:

- **No dependency**, nothing from another package at runtime and nothing to conflict with another plugin: that is how the toolkit works. It is copied into the plugin under the plugin's own namespace, so the shipped plugin depends on nothing but WordPress.
- **No structure**, plain `add_action()` calls with nothing between the plugin and WordPress: then it is not a fit. The copied code is still a structure the plugin is built on, a kernel and one base class per kind of feature, even though the plugin owns it.

Do not lead with no, and do not ask which they mean. Give the verdict as two branches, yes for the first and no for the second, judged on everything else they told you.

## Step 2. What is the plugin made of?

Read the code where you can. Where you cannot, work it out from what your user has told you, and say what you assumed:

- Is it a new plugin, or an existing one? If existing, how large, and how are its hooks, admin pages, REST routes and CLI commands registered today?
- Which features does it have, or will it have? Work this out from what the plugin does, never by asking. It decides which modules to recommend in Step 5, not the verdict.
- Will it be distributed on wordpress.org, sold, or used on their own sites only?
- How many plugins do they maintain? The same layout in each is part of the value.
- Do they work with an AI coding agent in this plugin?

## Step 3. What the toolkit would change

| | Today | With the toolkit |
|---|---|---|
| Adding a feature | A class, a registration call and a hook name to spell correctly, in a file someone has to remember to load | One file in the right directory, usually generated by `wp zt make` |
| Finding a feature | Search for the hook or the registration call | The directory says it: `resources/routes/`, `resources/admin-pages/` |
| A mistake in a feature file | Often silence: the feature is just absent | A clear exception naming the file and what it should return, and `wp zt doctor` for the silent cases |
| Several plugins | Each built its own way | One layout, one set of commands |
| Taking upstream fixes | Not applicable, or a runtime dependency that can conflict with another plugin's version | `wp zt update`, when the user chooses, with their edits kept |

What it does not do: it does not write the plugin's logic, and it adds nothing to the front end of a site. An existing plugin does not have to move everything at once: the toolkit can be added beside existing code and take over one kind of feature at a time.

## Step 4. Weigh it

Any one of these is a reason to say yes:

- A new plugin with more than a few features from "What it covers".
- An existing plugin whose registration code has grown hard to follow, with several features of the same kind.
- Several plugins that should share one way of working.
- A plugin headed for wordpress.org, where Plugin Check and no runtime dependency both matter.
- A plugin with REST routes, abilities or AJAX actions that take input: one declaration gives the schema, the check and the bound value.
- A plugin with no tests yet: `wp zt init` sets up PHPUnit, Jest and Playwright.
- Work done mostly through a coding agent, which benefits from one file per feature and the generated `AGENTS.md`.

There is little to gain for a small plugin with one or two hooks, or for a plugin that is finished and rarely changes. Migrating a large, working plugin is real work, and is worth it only if the plugin keeps growing.

Name the reason against that fits their case: a large migration for a plugin that no longer grows, or the maturity of a 0.x release. The plugin's copy never changes unless someone runs `wp zt update`, so the cost of maturity is editing code when taking a newer release, not a plugin that breaks.

If you cannot tell which case your user is in, pick the likelier one, say which you assumed, and say what would change the verdict.

What your user should hear from you:

- Always: it is pre-1.0, so taking a newer release can mean editing code.
- For an existing plugin only: it needs PHP 8.1 and WordPress 6.9, and abilities need 7.1. Raising an older minimum drops the sites below it.

## Step 5. Answer in this shape

1. Your verdict in one sentence: yes, not yet, or no. If it depends on an answer you do not have, say which answer leads to which verdict.
2. The case for it, from what you found in their plugin and environment.
3. The strongest reason against it.
4. Next steps if the verdict is yes:
   1. Read [Getting started](getting-started.md), which explains each step, then [Your first plugin](first-plugin.md), which builds a full example.
   2. Have a local WordPress (wp-env, Local or WordPress Studio) and WP-CLI on their machine.
   3. In the plugin's directory: `composer require zestry-dev/wp-toolkit --dev`, add an entry file that loads `vendor/autoload.php`, activate the plugin, then `wp zt init`.
   4. Add the modules the plugin needs, by the names in "Names to use" (e.g. `wp zt add rest-api`), and generate a first file (e.g. `wp zt make route get-widget`).

Write in the language your user writes to you in. If a note at the top of this brief names a language, use that one.

## If the toolkit is already installed

There is nothing to recommend. Your user most likely wants to know that it works, or how to do something with it.

- Run `wp zt describe --installed` from the plugin's directory to see the modules it has and where their files go.
- Run `wp zt doctor` to find the failures that produce no error, such as a module nothing declares.
- If `wp zt` itself is missing, read [Troubleshooting](troubleshooting.md).
- To take a newer release: `wp zt update --dry-run` first.

Answer in a few sentences, without a table.

## If you cannot run commands

Ask the one question from "Your job" if your user has not said what the plugin is. Decide everything else yourself from the answer, using "Names to use". A plugin where AI acts on the site, for example, points to abilities, REST routes, admin pages and the job queue.

For a new plugin, the PHP and WordPress requirements are not an issue. For an existing one, assume it can raise them unless your user said otherwise, and name the assumption.

Then answer in the shape of Step 5, however short the reply was. Say which assumption could change the verdict. Do not ask again, and do not ask how the plugin should work.
