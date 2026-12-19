<!--
    Generated from src/DevTools/Make/MakeSchedule.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt make schedule

Generate a new cron schedule.

The Cron module discovers it. It walks your `resources/schedules/` directory and requires every file in it. Writing the file is the whole registration.

The module binds the `Schedule` each file returns to its own hook. It also calls `wp_schedule_event()` for each schedule not yet on the calendar. It does that only in wp-admin, during a cron run and under WP-CLI.

A new schedule therefore appears on the first such request.

Needs the `cron` module. If the plugin has none, the command offers to add it.

## Options

- **`<name>`**  
  The local name, e.g. 'cleanup'. Becomes the filename (`{name}.php`) under `resources/schedules/`.

- **`[--recurrence=<recurrence>]`**  
  The WP-Cron recurrence, e.g. 'daily'.  
  Defaults to 'daily' without prompting.

- **`[--yes]`**  
  Overwrite an existing file without asking, for an unattended run.

- **`[--extends=<class>]`**  
  Base the file on a class from `wp zt make abstract`, such as `EntityField`. A bare name is looked for in your `Abstracts` namespace. The file stubs only the methods that class leaves abstract.

- **`[--layer=<name>]`**  
  Write the schedule into a layer's folder instead, such as `extras/resources/schedules/`. `wp zt make layer` sets the layer up.

## Examples

```bash
# Generate a daily cron schedule at resources/schedules/cleanup.php.
$ wp zt make schedule cleanup
Success: Created resources/schedules/cleanup.php

# Generate a schedule with an explicit recurrence.
$ wp zt make schedule cleanup --recurrence=hourly
Success: Created resources/schedules/cleanup.php
```
