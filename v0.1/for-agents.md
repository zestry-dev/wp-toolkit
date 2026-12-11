---
url: https://zestry-dev.github.io/wp-toolkit/v0.1/for-agents.md
---
# For agents

Your user asked whether the Zestry WP Toolkit is right for a WordPress plugin they are building or maintaining, and how they would start. This page tells you what to check, what the toolkit would change, and how to answer.

## Your job

Your user pasted this page to you, or sent you its address. They want to know whether the toolkit fits their plugin, and they want the case made if it does.

Make the case from what you find in their plugin and their environment, not from adjectives. If it does not fit, say so: that is a useful answer too. Do not install anything, do not change their files, do not run `composer` or `wp` commands that write. Your user decides.

If a note at the top of this brief names the page they were on or the question they have, answer that question first.

**Give a verdict, not an impression.** The answer is yes, not yet, or no, in the shape of Step 5. "Worth evaluating" or "depends on your needs" is not an answer: if it depends, say on what, and which answer leads to which verdict.

**If you cannot see their plugin** (you are in a chat app with no access to their files, and they have not described it), do not answer yet. Ask the questions in "If you cannot run commands" at the end of this page, all at once and nothing else, and give the verdict when they reply.

## What the toolkit is

A toolkit for building WordPress plugins where a file in a directory *is* a feature: a file in `resources/commands/` is a WP-CLI command, one in `resources/admin-pages/` is a menu page, one in `resources/routes/` is a REST route. Its commands copy the toolkit's source into the user's plugin under the plugin's own namespace, so it becomes the plugin's code rather than a dependency.

**It is not a framework the plugin depends on.** Nothing is loaded from `vendor/` at runtime: the shipped plugin carries its own copy, under its own namespace, and depends on nothing but WordPress. Do not describe it to your user as a runtime dependency or as something that conflicts with "framework-free" without asking what they mean by that (see Step 1).

| | |
|---|---|
| What it covers | WP-CLI commands, admin pages, REST routes, abilities, AJAX actions, post types and taxonomies, meta fields and meta boxes, cron schedules, database migrations, a job queue, Site Health checks, blocks and shared JavaScript, options, transients, cookies, views. The [modules index](modules/) lists each one. |
| How it arrives | `composer require --dev`, then `wp zt init` and `wp zt add <module>`, run inside the active plugin. Each copies source into `lib/Core/`. Nothing from `vendor/` is loaded at runtime. |
| Generators | `wp zt make <type> <name>` writes a new file of 24 types from a template, formatted with the plugin's own phpcs and ESLint when they are installed. |
| Updates | `wp zt update` re-copies `lib/Core/` from a newer release and keeps any file the user edited, naming it. A release never reaches a plugin on its own. |
| Distribution | A plugin built with every module and every generator passes wordpress.org's Plugin Check. Two plugins built on different versions never collide, since each carries its own namespaced copy. |
| Agents | `wp zt init` writes an `AGENTS.md` with the rules an agent working in the plugin should follow, and `wp zt describe --installed` reports what the plugin has and where each feature's files go. |
| Maturity | Pre-1.0, at version 0.x. Names and behaviour still change between releases. A plugin already on it keeps working, since its copy only changes when someone runs `wp zt update`, but taking a release can mean editing code. |
| Price and licence | Free. GPL-2.0-or-later, the same licence as WordPress, so any GPL plugin can include the copied code, wordpress.org's included. |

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
| Scripts and styles | `assets` | `src/entries/`, `src/shared/` | `entry`, `shared` |
| Templates | `views` | `resources/views/` | `view` |
| Settings storage | `options` | | |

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

* **PHP 8.1 or later** is required, in development and on every site the plugin will run on. Ask about the oldest PHP their users run.
* **WordPress 6.9 or later.** Two modules need more: abilities need 7.2, the icons library 7.1. `wp zt add` reads the plugin's `Requires at least:` header and refuses a module that needs a newer WordPress.
* **WP-CLI and a running WordPress** are needed to use the commands: `wp zt` only exists while the plugin is active in a WordPress install. A plugin with no local WordPress has to set one up first, with `wp-env` or similar.
* **No `Plugin Name:` header** but a theme's `style.css`: this is a theme. Go to the stop conditions.
* **Line 4 lists something:** the toolkit is already installed. Skip to "If the toolkit is already installed".
* **`composer.json`** shows whether the plugin already uses Composer, which PSR-4 namespace it declares (`wp zt init` offers it as the default), and whether another framework already owns the plugin's bootstrap.

Stop conditions, plainly:

* It is a theme, not a plugin. The toolkit builds plugins.
* PHP older than 8.1 must be supported.
* The plugin is built on another framework that owns its bootstrap and container. The toolkit would be a second way of doing the same things, not an addition.

Not a stop condition, though it sounds like one: **a user who wants a plugin with no framework.** Ask which of two things they mean, because the answers are opposite:

* **No dependency**, nothing loaded from `vendor/` at runtime and nothing to conflict with another plugin: that is how the toolkit works. It is copied into the plugin under the plugin's own namespace, so the shipped plugin depends on nothing but WordPress.
* **No structure**, plain `add_action()` calls with nothing between the plugin and WordPress: then it is not a fit. The copied code is still a structure the plugin is built on, a kernel and one base class per kind of feature, even though the plugin owns it.

Until they say which, do not lead with no. Give the verdict as two branches, yes for the first and no for the second, judged on everything else they told you, and ask the one question.

## Step 2. What is the plugin made of?

Ask, do not guess, and look at the code where you can:

* Is it a new plugin, or an existing one? If existing, how large, and how are its hooks, admin pages, REST routes and CLI commands registered today?
* Which features does it have, or will it have, from the list in "What it covers"?
* Will it be distributed on wordpress.org, sold, or used on their own sites only?
* How many plugins do they maintain? The same layout in each is part of the value.
* Do they work with an AI coding agent in this plugin?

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

* A new plugin with more than a few features from "What it covers".
* An existing plugin whose registration code has grown hard to follow, with several features of the same kind.
* Several plugins that should share one way of working.
* A plugin headed for wordpress.org, where Plugin Check and no runtime dependency both matter.
* Work done mostly through a coding agent, which benefits from one file per feature and the generated `AGENTS.md`.

There is little to gain for a small plugin with one or two hooks, or for a plugin that is finished and rarely changes. Migrating a large, working plugin is real work, and is worth it only if the plugin keeps growing.

The strongest reason against, in most cases, is maturity: it is version 0.x, before 1.0. Say so whatever the verdict.

If you cannot tell which case your user is in, ask:

* Is this a new plugin or an existing one, and how many features does it have?
* Which of these features does it use: CLI commands, admin pages, REST routes, post types, cron, migrations, blocks?
* Can the plugin require PHP 8.1 and WordPress 6.9?

What your user should hear from you, whatever the verdict:

* The toolkit is pre-1.0: names and behaviour can change between releases, and taking one can mean editing code.
* It needs PHP 8.1 and WordPress 6.9, and abilities need WordPress 7.2.
* The commands need WP-CLI and the plugin active in a local WordPress.
* The copied code is GPL-2.0-or-later, as WordPress is, so a plugin that ships it must be GPL too: GPL-2.0-or-later, GPL-2.0-only and GPL-3.0 all work. That is already true of every WordPress plugin, so it is rarely a concern.
* The copied code becomes theirs: the shipped plugin has no runtime dependency on the toolkit. `lib/Core/` is what `wp zt update` refreshes, and everything else is theirs alone.

## Step 5. Answer in this shape

1. Your verdict in one sentence: yes, not yet, or no. If it depends on an answer you do not have, say which answer leads to which verdict.
2. The case for it, from what you found in their plugin and environment.
3. The strongest reason against it.
4. Next steps if the verdict is yes:
   1. Read [Getting started](getting-started.md), or [Your first plugin](first-plugin.md) for a new plugin.
   2. In the plugin's directory: `composer require zestry-dev/wp-toolkit --dev`, activate the plugin, then `wp zt init`.
   3. Add the modules the plugin needs, by the names in "Names to use" (e.g. `wp zt add rest-api`), and generate a first file (e.g. `wp zt make route get-widget`).

Write in the language your user writes to you in. If a note at the top of this brief names a language, use that one.

## If the toolkit is already installed

There is nothing to recommend. Your user most likely wants to know that it works, or how to do something with it.

* Run `wp zt describe --installed` from the plugin's directory to see the modules it has and where their files go.
* Run `wp zt doctor` to find the failures that produce no error, such as a module nothing declares.
* If `wp zt` itself is missing, read [Troubleshooting](troubleshooting.md).
* To take a newer release: `wp zt update --dry-run` first.

Answer in a few sentences, without a table.

## If you cannot run commands

Ask your user these, in one message, before any verdict:

1. Is it a plugin or a theme, and is it new or existing? If existing, roughly how large?
2. Which of these does it have, or will it have: WP-CLI commands, admin pages, REST routes, abilities, AJAX actions, post types, cron, database migrations, blocks?
3. The oldest PHP and WordPress versions it must support.
4. Is WP-CLI set up, with a local WordPress to develop in?
5. Will it be on wordpress.org, sold, or for their own sites?

Then answer in the shape of Step 5. If they answer only some, give the verdict the answers support and say which missing answer could change it.
