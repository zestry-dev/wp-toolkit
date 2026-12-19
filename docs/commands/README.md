<!--
    Generated from the docblocks in resources/commands/.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Command reference

`zt` is short for *zestry toolkit*.

Run these from inside your own plugin's directory, with the plugin active.
Every command except [`wp zt init`](init.md) and [`wp zt debug`](debug.md) also
needs that plugin to have been initialized — see [Getting started](../getting-started.md).

## Set the plugin up

- [`wp zt init`](init.md) — Set up a plugin to receive wp-toolkit source.

## Add toolkit code

- [`wp zt add`](add.md) — Copy one or more feature modules into an initialized plugin.

## Generate your own code

- [`wp zt make ability`](make-ability.md) — Generate an ability.
- [`wp zt make abstract`](make-abstract.md) — Generate an intermediate abstract of your own.
- [`wp zt make action`](make-action.md) — Generate a new AJAX action.
- [`wp zt make activation`](make-activation.md) — Generate an activation handler.
- [`wp zt make block`](make-block.md) — Generate a new editor block.
- [`wp zt make command`](make-command.md) — Generate a new WP-CLI command.
- [`wp zt make debug-section`](make-debug-section.md) — Generate a Site Health debug section.
- [`wp zt make devtools`](make-devtools.md) — Generate the development tooling of one of your modules.
- [`wp zt make field`](make-field.md) — Generate a meta field: post, term, user or comment meta.
- [`wp zt make health-check`](make-health-check.md) — Generate a Site Health check.
- [`wp zt make job`](make-job.md) — Generate a new background job.
- [`wp zt make layer`](make-layer.md) — Set up a layer folder, which adds to, replaces or removes plugin parts.
- [`wp zt make meta-box`](make-meta-box.md) — Generate a meta box for the post or comment edit screen.
- [`wp zt make migration`](make-migration.md) — Generate a new database migration.
- [`wp zt make module`](make-module.md) — Generate a new plain Module subclass.
- [`wp zt make page`](make-page.md) — Generate a new admin page.
- [`wp zt make post-type`](make-post-type.md) — Generate a new custom post type.
- [`wp zt make route`](make-route.md) — Generate a new REST route.
- [`wp zt make rule`](make-rule.md) — Generate a validation rule of your own.
- [`wp zt make schedule`](make-schedule.md) — Generate a new cron schedule.
- [`wp zt make script`](make-script.md) — Generate a script of this plugin's own, or a package its scripts share.
- [`wp zt make taxonomy`](make-taxonomy.md) — Generate a new custom taxonomy.
- [`wp zt make test`](make-test.md) — Generate a test, for a class name or for a source file.
- [`wp zt make update-handler`](make-update-handler.md) — Generate an update handler.
- [`wp zt make view`](make-view.md) — Generate a view template.

## Keep it healthy

- [`wp zt doctor`](doctor.md) — Check this plugin's module wiring for silent misconfiguration.
- [`wp zt update`](update.md) — Re-copy the toolkit source this plugin already has.

## Inspect and configure

- [`wp zt debug`](debug.md) — Turn this plugin's debug mode on or off.
- [`wp zt describe`](describe.md) — Report what this plugin has, where each module looks, and what it expects.

## Migrations

- [`wp zt migrations squash`](migrations-squash.md) — Write a baseline: one migration that creates the schema all the others build up to.
