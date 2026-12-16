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
	 * Requires `wp zt init` to have already run in this plugin (it reads
	 * zestry.json for the namespace chosen there, and the `lib` source root).
	 * Resolves each requested module's dependencies before copying anything, so
	 * `rest-api`, for example, also brings in `path` without needing to be asked
	 * for by name. Every `namespace Zestry\WPToolkit\...;` declaration and `use Zestry\WPToolkit\...;`
	 * import in each copied file is rewritten to the project's own namespace.
	 *
	 * A module already present at its destination is left untouched and logged
	 * as skipped. `wp zt update` is what brings it up to date, keeping your
	 * edits. `--force` replaces it with a fresh copy instead -- after one
	 * confirmation for the whole batch, naming every file you have edited since
	 * it was copied -- which is how a copied module goes back to exactly what
	 * the toolkit writes.
	 *
	 * After you update the package, run `wp zt update` before adding a module.
	 * Until then the copied source is the older release's, and `add` refuses
	 * rather than copy a module from the newer one beside it. `wp zt make`,
	 * which adds a module it needs the same way, stops there too.
	 *
	 * Each copied module is also declared in the plugin's `bootstrap.php`, which
	 * is what builds it -- so a module works the moment it arrives. With no
	 * `bootstrap.php` to append to, the entry line is printed for you to paste
	 * wherever the plugin declares its modules instead.
	 *
	 * **Two modules need a newer WordPress than the rest**: `abilities` and
	 * `icons-library` both need 7.1. Both are measured against your entry file's
	 * own `Requires at least:` header -- the version your users' sites are held
	 * to -- rather than against the WordPress you are developing on, since a
	 * module that works here and not on the oldest site you support is a module
	 * you would ship broken. A header promising less, or missing entirely,
	 * refuses the whole batch and copies nothing, naming the version to set.
	 *
	 * Two modules also write build tooling outside their own tree. Everything
	 * either writes is additive: anything already there is kept as it is and
	 * reported as such.
	 *
	 * `add blocks` writes the toolchain -- the scripts and
	 * devDependencies in your package.json, a tsconfig.json, an
	 * eslint.config.mjs, a `.prettierrc.js` if you have no Prettier config
	 * already, and `build/`, `vendor/` and `node_modules/` in your .gitignore.
	 * It writes **no** `webpack.config.js`: `wp-scripts` finds every block by
	 * globbing for a `block.json` anywhere under `src/`, so blocks alone need
	 * no config file.
	 *
	 * `add assets` writes the `webpack.config.js`, which is what lets one
	 * build produce all three directories -- blocks, entries and shared
	 * packages. The JavaScript guide covers what it does, and why a stock
	 * `wp-scripts` setup cannot. It is the one tooling file `--force` replaces
	 * too, since the module reads the manifest it builds: `add assets --force`
	 * is how one written by an older release is brought up to date.
	 *
	 * ## OPTIONS
	 *
	 * <module>...
	 * : One or more module names to copy in.
	 * Available modules: path, validation, request, cookie, globals, transients, file-transients, db, views, assets, log, options,
	 * ajax, admin-pages, rest-api, cli, cron, fields, post-types, blocks, meta-boxes, site-health,
	 * abilities, icons-library, migrations, queue.
	 *
	 * [--force]
	 * : Replace a module already present instead of skipping it, discarding any
	 * edits to its files. Asks first. Its dependencies are replaced with it; to
	 * replace one on its own, name it alone.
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
