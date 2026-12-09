<!--
    Generated from the docblocks in resources/commands/.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# Command reference

`zt` is short for *zestry toolkit*.

Run these from inside your own plugin's directory, with the plugin active.
Every command except [`wp zt init`](init.md) also needs that plugin to have
been initialized — see [Getting started](../getting-started.md).

## Set the plugin up

- [`wp zt init`](init.md) — Set up a plugin to receive wp-toolkit source.
- [`wp zt tests`](tests.md) — Set this plugin up to run PHP, JavaScript and end-to-end tests.

## Generate your own code

- [`wp zt make ability`](make-ability.md) — Generate an ability.
- [`wp zt make abstract`](make-abstract.md) — Generate an intermediate abstract of your own.
- [`wp zt make action`](make-action.md) — Generate a new AJAX action.
- [`wp zt make activation`](make-activation.md) — Generate an activation handler.
- [`wp zt make block`](make-block.md) — Generate a new editor block.
- [`wp zt make command`](make-command.md) — Generate a new WP-CLI command.
- [`wp zt make debug-section`](make-debug-section.md) — Generate a Site Health debug section.
- [`wp zt make entry`](make-entry.md) — Generate a script entry of this plugin's own.
- [`wp zt make field`](make-field.md) — Generate a post meta field.
- [`wp zt make health-check`](make-health-check.md) — Generate a Site Health check.
- [`wp zt make job`](make-job.md) — Generate a new background job.
- [`wp zt make meta-box`](make-meta-box.md) — Generate a post edit screen meta box.
- [`wp zt make migration`](make-migration.md) — Generate a new database migration.
- [`wp zt make module`](make-module.md) — Generate a new plain Module subclass.
- [`wp zt make page`](make-page.md) — Generate a new admin page.
- [`wp zt make post-type`](make-post-type.md) — Generate a new custom post type.
- [`wp zt make route`](make-route.md) — Generate a new REST route.
- [`wp zt make rule`](make-rule.md) — Generate a validation rule of your own.
- [`wp zt make schedule`](make-schedule.md) — Generate a new cron schedule.
- [`wp zt make shared`](make-shared.md) — Generate a shared JavaScript package.
- [`wp zt make taxonomy`](make-taxonomy.md) — Generate a new custom taxonomy.
- [`wp zt make test`](make-test.md) — Generate a test, for a class name or for a source file.
- [`wp zt make update`](make-update.md) — Generate an update handler.
- [`wp zt make view`](make-view.md) — Generate a view template.

## Keep it healthy

- [`wp zt doctor`](doctor.md) — Check this plugin's module wiring for silent misconfiguration.
- [`wp zt update`](update.md) — Re-copy the toolkit source this plugin already has.

## Everything else

- [`wp zt add`](add.md) — Copy one or more feature modules into an initialized plugin.
- [`wp zt debug`](debug.md) — Turn this plugin's debug mode on or off.
- [`wp zt describe`](describe.md) — Report what this plugin has, where each module looks, and what it expects.
- [`wp zt migrations squash`](migrations-squash.md) — Write a baseline: one migration that creates the schema all the others build up to.
- [`wp zt overwrite`](overwrite.md) — Copy one or more feature modules into an initialized plugin, replacing any of them (or their dependencies) already present.
