<?php

/**
 * Devtool command: `wp zt add <module>...`.
 *
 * Copies one or more feature modules into a project already set up with
 * `wp zt init`, resolving each one's transitive dependencies against the registry
 * first (see registry.php) so a module never ends up copied without something
 * it needs. Every `namespace Zestry\WPToolkit\...;`/`use Zestry\WPToolkit\...;` in each copied file is
 * rewritten to the namespace zestry.json recorded during init. A module already
 * present on disk is skipped, unless `--force` asks for it to be replaced.
 */

declare( strict_types=1 );

use Zestry\WPToolkit\DevTools\Abstracts\AddCommand;

return new class() extends AddCommand {

	/**
	 * Copy one or more feature modules into an initialized plugin.
	 *
	 * Requires `wp zt init` to have run in this plugin first. The command reads
	 * `zestry.json` for the namespace chosen there. The files land in `lib/Core/`.
	 *
	 * The command resolves each requested module's dependencies before it copies
	 * anything. `wp zt add rest-api` also copies its dependencies (`path`,
	 * `validation` and `request`), without being asked for them by name. The
	 * [module index](../modules/README.md) says what each module does.
	 *
	 * Each copied file gets your plugin's own namespace.
	 *
	 * A module already present at its destination is left untouched and logged as
	 * skipped. `wp zt update` brings it up to date and keeps your edits.
	 *
	 * `--force` replaces it with a fresh copy instead, so the module goes back to
	 * exactly what the toolkit writes. The command asks once for the whole batch
	 * and names every file you have edited since the copy.
	 *
	 * If you updated the Composer package, run `wp zt update` first. `add` refuses
	 * to copy a module from the new release next to copied files from the old one.
	 * `wp zt make` can add a module too, so it refuses the same way.
	 *
	 * The command declares each copied module in the plugin's `bootstrap.php`,
	 * which is what builds it. With no `bootstrap.php` to append to, the command
	 * prints the entry line. Paste it where your plugin declares its modules.
	 *
	 * > [!IMPORTANT]
	 * > **`abilities` and `icons-library` need WordPress 7.1.** The command
	 * > checks the `Requires at least:` header of your entry file, not the
	 * > WordPress you develop on. A lower or missing header refuses the whole
	 * > batch, so no module ships broken for your oldest supported site.
	 *
	 * Two modules also write build tooling outside their own tree. Everything
	 * either writes is additive: the command keeps anything already there and
	 * reports it.
	 *
	 * `add blocks` writes this toolchain:
	 *
	 * - the scripts and devDependencies in your package.json;
	 * - a tsconfig.json and an eslint.config.mjs;
	 * - a `.prettierrc.js`, if you have no Prettier config;
	 * - `build/`, `vendor/` and `node_modules/` in your .gitignore.
	 *
	 * It writes no `webpack.config.js`, because `wp-scripts` finds every block by
	 * globbing for a `block.json` anywhere under `src/`.
	 *
	 * `add assets` writes the `webpack.config.js`, which lets one build produce
	 * blocks, entries and shared packages. A stock `wp-scripts` setup cannot do
	 * that. The [JavaScript guide](../javascript.md) says why.
	 *
	 * `add assets --force` replaces that `webpack.config.js` too, which brings one
	 * from an older release up to date. The module reads the manifest the build
	 * writes.
	 *
	 * ## OPTIONS
	 *
	 * <module>...
	 * : One or more module names to copy in. Available modules: path,
	 * validation, request, cookie, globals, transients, file-transients, db,
	 * views, assets, log, options, ajax, admin-pages, rest-api, cli, cron,
	 * fields, post-types, blocks, meta-boxes, site-health, abilities,
	 * icons-library, migrations, queue.
	 *
	 * [--force]
	 * : Replace a module already present instead of skipping it, discarding any
	 * edits to its files. Asks first. Its dependencies are replaced with it; to
	 * replace one on its own, name it alone.
	 *
	 * [--layer=<name>]
	 * : Declare the modules in a layer's `bootstrap.php`, such as
	 * `extras/bootstrap.php`, so only that layer builds them. The files still go
	 * into `lib/Core/`.
	 *
	 * A module the plugin's own `bootstrap.php` declares stays there. When the
	 * layer declares `queue`, `add` writes the table's migration into the layer's
	 * own migrations.
	 *
	 * [--yes]
	 * : Answer the `--force` confirmation affirmatively, for an unattended run.
	 *
	 * ## EXAMPLES
	 *
	 *     # Copy the REST API module, and the modules it depends on.
	 *     $ wp zt add rest-api
	 *     Also adding required dependencies: path, validation, request
	 *     Added path
	 *     Added validation
	 *     Added request
	 *     Added rest-api
	 *     Declared in bootstrap.php: path, validation, request, rest-api
	 *     Success: Done.
	 *
	 *     # Copy several in one call.
	 *     $ wp zt add cli admin-pages
	 *     Success: Done.
	 *
	 *     # Already on disk, so it is left exactly as it is.
	 *     $ wp zt add cli
	 *     Skipped cli (already present)
	 *     `wp zt update` brings what is already present up to date, and `--force` replaces it.
	 *     Success: Done.
	 *
	 *     # Let only the extras layer build the queue. The plugin has its dependencies already.
	 *     $ wp zt add queue --layer=extras
	 *     Added queue
	 *     Declared in extras/bootstrap.php: queue
	 *     Created 19700101000000-create-queue-table.php
	 *     Run your migrations to create the queue table, then write a job with `wp zt make job <name>`.
	 *     Success: Done.
	 *
	 *     # Put it back the way the toolkit writes it.
	 *     $ wp zt add cli --force
	 *     Warning: This replaces what is already present: cli
	 *       edited  lib/Core/Modules/CLI/CLI.php
	 *     Your edits to 1 file will be lost. Continue? [y/N] y
	 *     Replaced cli
	 *     Success: Done.
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function handle( array $args, array $assoc_args ): void {
		parent::handle( $args, $assoc_args );
	}
};
