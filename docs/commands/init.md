<!--
    Generated from resources/commands/init.php.
    Do not edit by hand: run `composer docs` after changing the source.
-->

# wp zt init

[Tooling](#tooling) &nbsp;·&nbsp; [Options](#options) &nbsp;·&nbsp; [Examples](#examples)

Set up a plugin to receive wp-toolkit source.

One-time, interactive setup. Run it in a plugin that has the package (`composer require zestry-dev/wp-toolkit --dev`). The command prompts for two values:

- the namespace that the copied source is rewritten to;
- the text domain that its translation calls are rewritten to.

It then copies the kernel into `lib/Core/Kernel/`. The kernel holds:

- the base classes your plugin extends;
- the contracts and the exceptions your plugin catches;
- the shared traits and helpers.

The command writes four files around that copy:

- `zestry.json`, the toolkit's config file. It records the namespace and the text domain. `zestry` is the toolkit's earlier name.
- `zestry.lock.json`, which records the hash of every copied file as written. `wp zt update` uses it to tell your edit from a change in a new release.
- `bootstrap.php`, the file your modules are declared in.
- `.gitignore`, which covers the directories that are built and not authored.

It then adds a matching PSR-4 entry to your composer.json and runs `composer dump-autoload`. The copied classes load without a further step.

The command refuses to run when zestry.json exists, because the plugin is already initialized. Run `wp zt add <name>` to copy in more feature modules.

Put your own classes in `lib/` too, next to the copied `lib/Core/`. They share one namespace and one PSR-4 entry. The folder is always `lib/`; the other commands' pages write it that way.

Three directories have a fixed job:

| Directory | Holds |
| --- | --- |
| `lib/` | Classes, reached by namespace. |
| `resources/` | Files that are features, such as a command, an admin page or a view. |
| `src/` | JavaScript, built by `@wordpress/scripts`. |

## Tooling

After the source is copied, the command sets up what a plugin usually wants. It writes each item without asking. Pass the matching `--no-` flag below to skip one.

Each item writes only what is missing:

- An existing config file stays.
- A dependency already required keeps its constraint.
- An existing script is never rewritten.

Running the command in a configured plugin therefore changes nothing.

The items:

- `phpcs.xml`, with the ruleset the copied source is written to. Then `composer lint` passes on the code you were handed. The command also adds the three phpcs packages, allows the standards installer to run, and adds `composer lint` and `composer lint:fix`.
- `eslint.config.mjs`, extending `@wordpress/eslint-plugin`. It is flat config, the only format the ESLint in current `@wordpress/scripts` reads. The command adds its npm packages and `npm run lint:js`.
- `.prettierrc.js`, re-exporting `@wordpress/prettier-config`. It is CommonJS, so rename it to `.prettierrc.cjs` if your package.json declares `"type": "module"`. The command adds its npm packages and `npm run format`.
- `.prettierignore`, which keeps the format script off your `composer.json` and your Markdown.
- `AGENTS.md`, the invariants an agent working in this plugin needs, and a `.claude/CLAUDE.md` that points at it. It holds invariants only. `wp zt describe` describes your plugin.
- The test suites: PHPUnit in `tests/php/`, Jest in `tests/js/` and Playwright in `tests/e2e/`. The command also writes a `.wp-env.test.json` to run them against, and the Composer and npm entries that run them. The [testing guide](../testing.md) lists every file.
- `.distignore`, which lists what `wp dist-archive` leaves out of the release zip: `src/`, the tests and every config file above. The command always writes it and never rewrites it once it exists.

The PHP base test case declares the installed modules, which at this point is none. Add each module to its list as you run `wp zt add`.

Dependencies are added unversioned. The pin belongs in your lock file, written the first time you install. Two test packages are held to one major version and still take every update inside it:

- PHPUnit 9 (`^9.6`), the config format of the generated `phpunit.xml.dist`.
- `yoast/wp-test-utils` 1 (`^1.2`), the base class of the generated test case.

The next major of either changes what those files rely on.

## Options

- **`[--yes]`**  
  Take the default answer to every prompt, for an unattended run.

  - The namespace is inferred from the PSR-4 entry in composer.json.
  - The text domain comes from the `Text Domain:` header of the entry file. Without a header it is the directory name.
  - When either inferred value is unusable, the command fails with a message that names what to fix.

  A brand-new plugin has no PSR-4 entry yet, so there is no namespace to infer and the command stops. Add the entry to composer.json first, then run `wp zt init --yes`.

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
Created bootstrap.php. Load it with `$plugin->bootstrap()->run()` in your entry file.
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

# Unattended. composer.json already has the PSR-4 entry (see --yes).
$ wp zt init --yes
Success: Initialized. Run `wp zt add <name>` to copy in feature modules.

# Unattended, without the JS tooling or the browser tests.
$ wp zt init --yes --no-eslint --no-prettier --no-e2e-tests
Success: Initialized. Run `wp zt add <name>` to copy in feature modules.
```
