<!--
    Generated from resources/commands/debug.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt debug

Turn this plugin's debug mode on or off.

Your plugin has a debug switch of its own, separate from `WP_DEBUG`. It is the constant `{SLUG}_DEBUG`, such as `ACME_PLUGIN_DEBUG` for `acme-plugin`. The slug is in upper case, with dashes as underscores.

`$plugin->is_plugin_debug()` reads the constant. `WP_DEBUG` does not turn it on.

Turning `WP_DEBUG` on fills the screen with the notices of every plugin. This switch limits debug mode to yours.

The toolkit reads the constant too. For example, the [`icons-library`](../modules/icons-library/) module checks every SVG only while it is on.

Without the constant, debug mode follows the site:

- It is on where the environment type is `local` or `development`. wp-env and Local set that type.
- It is off everywhere else, including a site at `localhost` without that type.

`off` on a development site writes the constant as `false`, because removing it would leave debug mode on.

The command edits `wp-config.php`, through WP-CLI's `wp config`. The constant belongs to this install and never ships with the plugin. Do not run this on a production site by habit.

Called with nothing, the command reports whether debug mode is on and why. It changes nothing.

## Options

- **`[<state>]`**  
  Whether debug mode should be on. Omit to report which it currently is, without writing anything.  
  Accepts `on`, `off`.

## Examples

```bash
# Which is it, and why?
$ wp zt debug
ACME_PLUGIN_DEBUG is on: not defined, and this is a development site.

# Turn it on for this install.
$ wp zt debug on
Success: ACME_PLUGIN_DEBUG is on.

# And off again: the line is removed, or set to false on a local site.
$ wp zt debug off
Success: ACME_PLUGIN_DEBUG is off.
```
