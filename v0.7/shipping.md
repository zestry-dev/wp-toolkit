---
url: https://zestry-dev.github.io/wp-toolkit/v0.7/shipping.md
---
# Shipping

The toolkit is not in your zip. `wp zt init` copied its kernel into `lib/Core/Kernel/` under your own namespace, and every module you added since landed beside it — that is your source now, and it ships the way the rest of your source does. You build a release from the plugin directory you have been working in, minus the tooling. The table [below](#what-is-committed-and-what-ships) lists what stays out.

## The package is a dev dependency

```bash
composer require zestry-dev/wp-toolkit --dev
```

After `init`, nothing in your plugin's runtime references `Zestry\WPToolkit\`: the copy was rewritten to your namespace on the way in. What stays in `vendor/zestry-dev/wp-toolkit` is the `wp zt` commands themselves — `init`, `add`, `make`, `describe`, `doctor`, `debug`, `update`, `migrations squash` — and those are development tools, in the same category as phpcs.

The practical consequence: **`wp zt` disappears from a `--no-dev` install.** Run it while you are working, not while you are packaging.

## You still need `vendor/autoload.php`

**Yes: your plugin needs a Composer autoloader at runtime, and `vendor/` ships.**

`init` added a PSR-4 entry to *your* `composer.json`:

```json
"autoload": {
    "psr-4": { "Acme\\Plugin\\": "lib/" }
}
```

That entry is what finds `Acme\Plugin\Core\Kernel\Plugin` and every module under it. Your entry file's `require_once __DIR__ . '/vendor/autoload.php';` is loading your own classes, not the toolkit's.

Build the shipping `vendor/` with:

```bash
composer install --no-dev --optimize-autoloader
```

You get Composer's autoloader plus any runtime packages you require. `zestry-dev/wp-toolkit` is not among them, and neither is anything under `require-dev`. A plugin with no runtime dependencies still ships `vendor/` for the autoloader.

> \[!IMPORTANT]
> Run `composer install --no-dev` in a build copy, or run `composer install` again afterwards. `--no-dev` deletes your dev dependencies from the working tree, and `wp zt` along with them.

## What is committed, and what ships

They are not the same list. `build/` and `vendor/` ship but are gitignored, so `git archive` would leave them out and is the wrong packaging tool.

| Path | Committed | In the zip |
|---|---|---|
| `acme-plugin.php`, `bootstrap.php` | yes | **yes** — `bootstrap.php` is what builds your modules |
| `lib/` | yes | **yes** — your kernel and modules |
| `src/blocks/` | yes | no — source for the JS build |
| `build/` | no (gitignored) | **yes** — what the Blocks module reads |
| `vendor/` | no (gitignored) | **yes** — built with `--no-dev` |
| `node_modules/` | no | no |
| `zestry.json`, `zestry.lock.json` | yes | optional — nothing reads them at runtime |
| `tests/`, `phpcs.xml`, `eslint.config.mjs`, `package.json` | yes | no |
| `dev-tools/`, `.dev-tools.config.php` | yes | no — [tooling for your modules](devtools.md), read only by `wp zt` |

`init` writes a `.gitignore` covering `build/`, `vendor/`, `node_modules/`, `.DS_Store` and `*.log`, adding only what is missing — an existing `.gitignore` keeps everything already in it. `build/` and `vendor/` are in the zip but not in the repository, because each is reproducible from a build or a lockfile.

### `zestry.json` and `zestry.lock.json`

Both are development records that belong in the repository, and neither is loaded at runtime, so leaving them in the zip is harmless. `zestry.json` holds your namespace and text domain. `zestry.lock.json` holds a hash per copied file, so `wp zt update` can tell your edit from an upstream change.

## The JavaScript build

Source and build output are separate directories, and only the build output ships.

* **`src/blocks/{name}/`** is what you author and commit — `block.json`, scripts, styles, and the optional `block.php`.
* **`build/blocks/`** is what `npm run build` compiles, and it is the directory the [`Blocks`](modules/blocks/) module walks. A block that has never been built registers nothing.
* **`src/shared/{name}/`** is the same split for shared code: you author and commit it, [`npm run build`](javascript.md) compiles it to **`build/shared/`**, and the [`assets`](modules/assets/) module registers what it finds there.

```bash
npm install
npm run build
```

**Build before packaging, every time.** `build/` is gitignored, so a fresh clone has nothing there. The npm packages are dev dependencies, and `node_modules/` never ships.

### Making the zip

`wp dist-archive` is the recommended tool. `wp zt init` wrote its `.distignore`, the list of what it leaves out: `src/`, the tests and the tooling config. (The source is not in the zip, so link your public repository from `readme.txt`.) Build first, install without dev dependencies, then archive from the plugin directory:

```bash
npm run build
composer install --no-dev
wp dist-archive .
```

`vendor/` is not on the list, because your autoloader lives there. Add anything of your own that should not ship. Unzip the archive once and look before you upload it.

A plugin with a [layer](layers/README.md) also runs `npm run build:{layer}` and `composer install --no-dev` in the layer's folder. A layer folder without its `vendor/` throws on every request.

#### `npm run plugin-zip` instead

`wp zt add blocks` also added `npm run plugin-zip`, which wraps `wp-scripts plugin-zip`. It needs a `files` list first.

Without a `files` field in your `package.json`, it falls back to a fixed list of Plugin Handbook directories — `admin/`, `build/`, `includes/`, `languages/`, `public/`, `{name}.php` and a few root files. **`lib/`, `vendor/` and `bootstrap.php` are not on that list**, so the zip it produces will be missing your entire plugin. Declare what ships:

```json
{
    "name": "acme-plugin",
    "files": [
        "acme-plugin.php",
        "bootstrap.php",
        "lib/",
        "build/",
        "vendor/",
        "languages/",
        "readme.txt"
    ]
}
```

The archive's root folder is named after `package.json`'s `name`, so keep that equal to your plugin's directory slug — WordPress resolves a plugin by its directory, and a mismatch installs your plugin under the wrong one.

Only `wp zt add blocks` adds this script. `wp zt add assets` writes the build scripts but not this one, and a plugin with neither has no npm tooling at all. `wp dist-archive` needs none.

## Updating the toolkit in a shipped plugin

A later release of the toolkit never arrives on its own. [`wp zt update`](commands/update.md) re-copies everything under `lib/Core/` from the installed version, and keeps files you edited. Nothing outside `lib/Core/` is touched.

```bash
composer update zestry-dev/wp-toolkit
wp zt update --dry-run
```

Run `--dry-run` first: it reports and writes nothing. Then do the real run on a branch, with your [test suite](testing.md) as the check. [Troubleshooting](troubleshooting.md#wp-zt-update-and-your-edits) explains each state it reports.

Some releases also need a change `update` can't make, such as a renamed command or a file it generated once. [Upgrading](upgrading.md) lists them by version.

## Pre-release checklist

```bash
composer lint                                    # phpcs
npm run lint:js                                  # eslint
npm run test:php                                 # your suite, green
npm run build                                    # build/ from src/
wp zt doctor                                     # wiring that fails silently
```

Plus the things no command can check for you:

* **Bump `Version:`** in the entry file header. `$plugin->get_version()` reads it straight from there, so anything of yours keyed to a version follows automatically.
* **Migrations do not run themselves.** Adding one to `resources/migrations/` ships a pending migration and nothing more — decide how the release runs them (`run_pending()`, or `wp {slug} migrations run`). See [Migrations](modules/migrations/).

`wp zt doctor` comes last because the `--no-dev` install in the next step takes it away. Then build the release as in [Making the zip](#making-the-zip), with `composer install --no-dev --optimize-autoloader`.

## Next

* [Testing](testing.md) — the suite the update step above leans on
* [`wp zt update`](commands/update.md) — every flag, and what each state reports
* [`wp zt doctor`](commands/doctor.md) — what it checks, and what it does not
