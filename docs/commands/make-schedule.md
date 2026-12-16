<!--
    Generated from resources/commands/make/schedule.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make schedule

Generate a new cron schedule.

The Cron module discovers it. It walks your `resources/schedules/` directory and requires every file in it. Writing the file is the whole registration.

The module binds the `Schedule` each file returns to its own hook. It also calls `wp_schedule_event()` for each schedule not yet on the calendar. That call runs only in wp-admin, during a cron run and under WP-CLI, never on an ordinary front-end request.

Needs the `cron` module, so run `wp zt add cron` first if you have not already.

## Options

- **`<name>`**  
  The local name, e.g. 'cleanup'. Becomes the filename (`{name}.php`) under `resources/schedules/`.

- **`[--recurrence=<recurrence>]`**  
  The WP-Cron recurrence, e.g. 'daily'.  
  Defaults to 'daily' without prompting.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

- **`[--extends=<class>]`**  
  Extend one of your own abstracts instead of the toolkit base. A bare name is looked for under your Abstracts\ namespace. The generated file stubs the methods that class leaves abstract, and nothing it has already settled.

## Examples

```bash
# Generate a daily cron schedule at resources/schedules/cleanup.php.
$ wp zt make schedule cleanup
Success: Created resources/schedules/cleanup.php

# Generate a schedule with an explicit recurrence.
$ wp zt make schedule cleanup --recurrence=hourly
Success: Created resources/schedules/cleanup.php
```
