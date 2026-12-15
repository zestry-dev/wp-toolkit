<!--
    Generated from resources/commands/debug.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt debug

Turn this plugin's debug mode on or off.

Your plugin has a debug switch of its own, separate from `WP_DEBUG`: the constant `{SLUG}_DEBUG`, which `$plugin->is_plugin_debug()` reads. It exists for the case `WP_DEBUG` misses — working on one plugin against a site that is not otherwise in debug mode, where turning `WP_DEBUG` on would fill the screen with everyone else's notices.

The toolkit reads it too. The [`icons-library`](../modules/icons-library/) module checks every SVG against WordPress's sanitizer while this switch is on, and skips the check entirely when it is off. `WP_DEBUG` does not turn it on.

**On a local site it is on unless you say otherwise.** Without the constant, debug mode follows the site: on where WordPress's environment type is `local` or `development` (wp-env and Local set it), or the address is `localhost`, `127.0.0.1`, `::1` or a name under `.localhost` or `.test`; off everywhere else. `off` on such a site writes the constant as `false`, since removing it would leave debug mode on.

The constant is written to `wp-config.php` by WP-CLI's own `wp config`, so it is a fact about this install and never ships with the plugin. Running this on a production site is not something to do by habit.

Called with nothing, it reports whether debug mode is on, and why, and changes nothing.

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
