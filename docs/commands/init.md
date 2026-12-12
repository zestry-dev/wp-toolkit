<!--
    Generated from resources/commands/init.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt init

[Tooling](#tooling) &nbsp;·&nbsp; [Options](#options) &nbsp;·&nbsp; [Examples](#examples)

Set up a plugin to receive wp-toolkit source.

One-time, interactive setup for the plugin that required `wp-toolkit` as a Composer dependency. Prompts for the namespace the copied source should be rewritten to and the text domain its translation calls should be rewritten to, then copies the kernel — Plugin, Module, ActivationHandler, the Bootable and PluginAware contracts, the exceptions your plugin catches, and the shared traits and helpers every class needs — into `{root}/Core/Kernel/`.

Four files are written around that copy: `zestry.json`, recording the two choices above; `zestry.lock.json`, recording the hash of every copied file as it was written, which is what later lets `wp zt update` tell an edit of yours from an upstream change; `bootstrap.php`, the file your modules are declared in; and `.gitignore`, covering the directories that are built rather than authored. It then adds a matching PSR-4 autoload entry to your own composer.json and shells out to `composer dump-autoload`, so the copied classes load without a further step.

Refuses to run if zestry.json already exists, since that means the plugin has already been initialized; run `wp zt add <name>` instead to copy in additional feature modules.

**`lib/` is where your own classes belong too**, beside the copied source rather than in a second root of their own. After this command there is no "toolkit" half to keep separate from: it is all the plugin's code, under one namespace and one PSR-4 entry. A second root would need a second PSR-4 prefix, which every class beneath it then carries as an extra namespace segment.

The two directories are fixed: `lib/` holds classes, reached by namespace, and `resources/` holds the files that *are* features — a command, an admin page, a view — reached by being there. `src/` is left to `@wordpress/scripts`, which treats it as its own source path.

## Tooling

After the source is copied, this sets up the things a plugin usually wants and nothing else provides. Each is written without asking — pass the matching `--no-` flag below to skip one.

Each writes only what is missing: a config file already on disk is left alone, a dependency already required keeps whatever constraint it has, and an existing script is never rewritten — so running this in a configured plugin changes nothing.

- `phpcs.xml`, with the same ruleset the copied source is written to, so
`composer lint` passes on the code you were just handed rather than flagging it. Adds the three phpcs packages, allows the standards installer to run, and adds `composer lint` / `composer lint:fix`.

- `eslint.config.mjs`, extending `@wordpress/eslint-plugin`. Flat config,
because that is the only format the ESLint bundled with current `@wordpress/scripts` reads. Adds its npm packages and `npm run lint:js`.

- `.prettierrc.js`, re-exporting `@wordpress/prettier-config`. It is
CommonJS, so rename it to `.prettierrc.cjs` if your package.json declares `"type": "module"`. Adds its npm packages and `npm run format`, plus a `.prettierignore` — that script is `prettier --write .`, and without one it reformats your `composer.json` and your Markdown too.

- `AGENTS.md`, the invariants an agent working in this plugin needs, and a
`.claude/CLAUDE.md` pointing at it. It carries the invariants, not a description of your plugin — `wp zt describe` answers that from the plugin itself.

- The test suites: PHPUnit in `tests/php/`, Jest in `tests/js/`,
Playwright in `tests/e2e/`, and a `.wp-env.test.json` to run them against, plus the Composer and npm entries that run them. The [testing guide](../testing.md) lists every file. The PHP base test case declares the modules installed now, which at this point is none: add each one to its list as you `wp zt add` it.

- `.distignore`, what `wp dist-archive` leaves out of the release zip:
`src/`, the tests and every config file above. Not optional, and never rewritten once it exists.

Dependencies are added unversioned. The pin belongs in your lock file, written the first time you install. Two test packages are held to one major version, still taking every update inside it: PHPUnit 9 (`^9.6`), whose config format the generated `phpunit.xml.dist` is written in, and `yoast/wp-test-utils` 1 (`^1.2`), whose base class the generated test case extends. The next major of either changes what those files rely on.

## Options

- **`[--yes]`**  
  Take the default answer to every prompt, for an unattended run. The namespace is inferred from composer.json's PSR-4 entry, the text domain from the entry file's own `Text Domain:` header (or the directory name when it declares none). Fails with a message naming what to fix when either inferred value is unusable, rather than proceeding with a wrong one. A brand-new plugin has no PSR-4 entry yet — `init` is what writes one — so there is nothing to infer a namespace from and this stops rather than guessing. For an unattended first run, declare the entry in composer.json yourself before calling this; every run after that has one.

- **`[--no-phpcs]`**  
  Skip the phpcs.xml and its Composer dev dependencies.

- **`[--no-eslint]`**  
  Skip the ESLint config and its npm dev dependencies.

- **`[--no-agents]`**  
  Skip AGENTS.md, the instructions an agent working in this plugin reads.

- **`[--no-prettier]`**  
  Skip the Prettier config and its npm dev dependencies.

- **`[--no-php-tests]`**  
  Skip the PHPUnit suite and its Composer entries.

- **`[--no-js-tests]`**  
  Skip Jest: no `test:unit` scripts.

- **`[--no-e2e-tests]`**  
  Skip Playwright: no config, no spec, no `test:e2e` scripts.

- **`[--no-wp-env-test]`**  
  Skip `.wp-env.test.json`, `@wordpress/env` and the scripts that start it. For a plugin that already has a WordPress to test against.

## Examples

```bash
# A full run. The copied source becomes the plugin's own code, so a
# plain project namespace is normal here.
$ wp zt init
Namespace (e.g. Vendor\MyPlugin): Vendor\MyPlugin
Text domain: (default: my-plugin) my-plugin
Copy the kernel into lib/Core/Kernel/ under Vendor\MyPlugin? [Y/n] y
Created bootstrap.php. Read it with `$plugin->bootstrap()` in your entry file.
Added to .gitignore: build/, vendor/, node_modules/, .DS_Store, *.log
Wrote phpcs.xml
Added to composer.json: wp-coding-standards/wpcs, ...
Wrote eslint.config.mjs
Wrote .prettierrc.js
Wrote .prettierignore
Added to package.json: eslint, @wordpress/eslint-plugin, prettier, ...
Wrote .distignore
Wrote phpunit.xml.dist
Wrote tests/php/bootstrap.php
...
Wrote .wp-env.test.json
Success: Run `composer update`, `npm install` and `npx playwright install chromium`, then `npm run env:start`, `npm run test:php`, `npm run test:unit` and `npm run test:e2e`.
Success: Initialized. Run `wp zt add <name>` to copy in feature modules.

# Unattended, taking every inferred default and setting up everything.
$ wp zt init --yes
Success: Initialized. Run `wp zt add <name>` to copy in feature modules.

# Unattended, without the JS tooling or the browser tests.
$ wp zt init --yes --no-eslint --no-prettier --no-e2e-tests
Success: Initialized. Run `wp zt add <name>` to copy in feature modules.
```
