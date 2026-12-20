---
url: https://zestry-dev.github.io/wp-toolkit/v0.7/testing.md
---
# Testing

A test creates a temporary plugin in a temporary folder, writes fixture files into it, and checks what the toolkit does with them. Your features are files in a directory, and the module that discovers them needs real files, real hooks and a real database. So the tests run against WordPress's own PHPUnit suite.

New to the toolkit? Read sections 1 to 3, then come back for the rest.

Every test lives under `tests/`, in one directory per runner:

| Directory | Runner | Mirrors |
|---|---|---|
| `tests/php/` | PHPUnit | your PHP: `resources/post-types/book.php` → `tests/php/PostTypes/BookTest.php` |
| `tests/js/` | Jest | `src/`: `src/shared/collections/index.ts` → `tests/js/shared/collections/index.test.ts` |
| `tests/e2e/` | Playwright | nothing: a spec tests a flow through the whole plugin |

Most of this page is about the PHP suite. JavaScript is [section 8](#8-javascript-unit-tests), the browser [section 9](#9-end-to-end-tests), and the editor setup is an [appendix](#10-editor-setup-optional).

## 1. Set up the suite

[`wp zt init`](commands/init.md) writes the suites along with the rest of the plugin, and nothing it writes overwrites a file that was already there. If you skipped a suite, copy its files from a plugin that has them: running `init` again is refused.

PHPUnit (needs Docker for `wp-env`, below):

| File | What it is |
|---|---|
| `phpunit.xml.dist` | Collects `tests/php/`. Support code sits in `tests/php/Support/` and is excluded from the suite. |
| `tests/php/bootstrap.php` | Finds WordPress's test suite, then loads your autoloader and the plugins your plugin requires ([section 6](#a-plugin-your-plugin-requires)). |
| `tests/php/Support/TestCase.php` | The base every test extends. Declares the modules you have installed. |
| `tests/php/Support/PluginTestCase.php` | For tests about what you ship: extends the base and adds a second `Plugin` pointed at your real entry file, so every module walks `resources/` itself, under the test slug. |
| `tests/php/Support/wp-cli-stubs.php` | Recording doubles for `WP_CLI` and `WP_CLI_Command`. |
| `tests/php/ExampleTest.php` | One passing test. Delete it once you have your own. |
| `.wp-env.test.json` | The WordPress to run against. `"core": null` means the latest release. Name a version, or `"WordPress/WordPress"` for trunk, instead. |

Jest and Playwright:

| File | What it is |
|---|---|
| `tests/js/…/index.test.ts` | One unit test for your first package under `src/shared/` or `src/entries/`, if you have one. |
| `tests/e2e/playwright.config.js` | Playwright, set up to start the test WordPress. |
| `tests/e2e/specs/plugin.spec.js` | One spec that finds your plugin active. |

`init` also adds PHPUnit and the three packages your editor needs to `composer.json` (see [the appendix](#10-editor-setup-optional)), an `autoload-dev` entry mapping `Acme\Plugin\Tests\` to `tests/php/`, and the npm packages and scripts. Install Docker first, since `wp-env` runs WordPress in it. Then:

```bash
composer update && npm install
npx playwright install chromium   # once: the browser Playwright drives
npm run env:start
npm run test:php
npm run test:unit
npm run test:e2e
```

A passing PHP run ends with a line like `OK (1 test, 1 assertion)`. To run one file, or one test method:

```bash
npm run test:php -- tests/php/ReportsTest.php
npm run test:php -- --filter test_greet_says_hello
```

Leave out a runner you do not want by passing `--no-php-tests`, `--no-js-tests` or `--no-e2e-tests` to `init`. Without Docker, install the test suite with WordPress's `install-wp-tests.sh` and export `WP_TESTS_DIR`. The generated bootstrap reads it and nothing below changes.

## 2. Write your first test

Give [`wp zt make test`](commands/make-test.md) the file you want to test, and the test lands at the path that mirrors it. The command page lists the rules.

```bash
wp zt make test resources/post-types/book.php   # tests/php/PostTypes/BookTest.php
wp zt make test Reports                         # tests/php/ReportsTest.php, for something not written yet
```

Every test gets a fresh directory, a fake entry file in it, and a `Plugin` pointed at that file:

```php
namespace Acme\Plugin\Tests;

use Acme\Plugin\Tests\Support\TestCase;

final class ReportsTest extends TestCase {

    public function test_something(): void {
        $this->plugin;       // a Plugin on a temporary directory
        $this->plugin_dir;   // that directory
        $this->write_plugin_file( 'resources/views/card.php', '…' );
    }
}
```

`$this->plugin` is the `Plugin` instance. The slug is `{your-slug}-test`, and every name a module registers carries it: option rows, hook names, AJAX actions, `wp {slug} …` commands. A test slug therefore keeps test data out of anything your real plugin stores.

> \[!IMPORTANT]
> **Never load your plugin's entry file from a test.** It would boot your whole plugin into the test run, with every hook bound. Tests build their own instance instead. Your Composer autoloader already makes every class available without the entry file.

**The module declarations are yours to edit.** Nothing is built that is not declared, so the generated file lists the modules you had installed when it was written:

```php
$this->plugin = ( new Plugin( $this->entry_file, 'acme-plugin-test' ) )->declare_multiple(
    array(
        Path::class,
        Views::class,

        'acme-plugin-test_loaded' => array(
            PostTypes::class,
        ),
    )
);
```

Add to that list as you add modules, or call `declare()` in the test itself:

* List every module the test needs.
* Put each `Bootable` module under a [hook key](glossary.md#hook-key). The name is arbitrary in a test, because `get()` builds and boots a module at once. A `Bootable` module at the top level [throws](kernel/bootable.md).

To exercise the files you actually ship instead, point a second `Plugin` at your real entry file. `get_shipped_path()` is on the base test case and resolves against your plugin's root however deep the test sits:

```php
$plugin = new Plugin( self::get_shipped_path( 'acme-plugin.php' ), 'acme-test' );
$plugin->declare( Path::class );
$plugin->declare( CLI::class, 'init' );
$plugin->get( CLI::class );   // discovers your real resources/commands/ directory
```

That instance shares nothing with the one your entry file builds in production.

## 3. Give a module files to discover

Write the fixture first, then resolve the module. Resolving it is what boots it, and boot is what walks the directory. `WP_CLI::last()` below is a recording double: see [section 5](#5-the-wp-cli-doubles).

```php
public function test_a_command_is_registered_from_the_commands_directory(): void {
    // CLI discovers nothing unless it believes it is running under WP-CLI.
    if ( ! defined( 'WP_CLI' ) ) {
        define( 'WP_CLI', true );
    }

    $this->write_plugin_file(
        'resources/commands/greet.php',
        '<?php
        use Acme\Plugin\Core\Modules\CLI\Command;

        return new class extends Command {
            public function handle( array $args, array $assoc_args ): void {
                $this->success( "Hello, " . $args[0] );
            }
        };'
    );

    $this->plugin->get( CLI::class );

    $this->assertSame( 'acme-plugin-test greet', \WP_CLI::last( 'add_command' )[0] );
}
```

> \[!IMPORTANT]
> **Order is the whole thing here.** A discovery module walks its directory inside `on_boot()`, and `on_boot()` runs inside the `get()` call. A fixture written afterwards is never seen. Write files first, resolve second.

A module hanging its work on a later hook needs that hook fired: `AdminPages` registers on `admin_menu`, so resolve it, then `do_action( 'admin_menu' )`, then assert. Each module's page names the hook it uses.

Call `configure()` before `get()`. After `get()` it has no effect:

```php
$this->plugin->configure(
    Cron::class,
    static function ( Cron $cron ): void {
        $cron->add_custom_interval( 'quarter_hourly', 900, 'Quarter hourly' );
    }
);

$this->plugin->get( Cron::class );   // configured, then booted, then discovered
```

Each module gates itself on the request it serves, and the gate runs before discovery. Satisfy it first, or the module does nothing and your assertion reports an empty result rather than a wrong one:

| Module | Needs |
|---|---|
| `CLI` | The `WP_CLI` constant. |
| `Ajax` | `wp_doing_ajax()` to be true. |
| `AdminPages` | `is_admin()` to be true. |

`WP_CLI` is a constant, so it cannot be undefined again. To assert the "not under WP-CLI" branch, do it in the first test in the file.

Every module reads one fixed directory, so write your fixtures into the one its page names. An absent directory registers nothing and throws nothing, which is worth a test of its own:

```php
$this->plugin->get( CLI::class );

$this->assertNull( \WP_CLI::last( 'add_command' ) );
```

## 4. Test one file, without its module

A `Command`, an `AjaxAction`, a `Route`, a `Schedule` is a plain object that its module `require`s and wires. You can do both halves yourself, and skip discovery entirely. `wire()` assigns the plugin to an object the module has never seen, as the module would. Skip it and the first `$this->with( … )` in your handler fatals.

```php
public function test_greet_says_hello(): void {
    $command = require self::get_shipped_path( 'resources/commands/greet.php' );

    $this->plugin->wire( $command );
    $command->set_arguments( array( 'Ada' ), array() );

    $command->handle( array( 'Ada' ), array() );

    $this->assertSame( array( 'Hello, Ada' ), \WP_CLI::last( 'success' ) );
}
```

`set_arguments()` is only needed if the command reads `get_args()` or `get_assoc_args()`, or calls `confirm()` or `ask()`. Those consult `--yes` from the recorded arguments.

An `AjaxAction`'s `handle()` returns what the caller gets, the way a route's and an ability's do, so a test reads it straight back:

```php
public function test_the_action_returns_the_report(): void {
    $action = require self::get_shipped_path( 'resources/actions/report.php' );
    $this->plugin->wire( $action );

    $this->assertSame( array( 'rows' => 3 ), $action->handle() );
}
```

Calling `handle()` directly bypasses what the module does around it: binding the declared arguments, `permission_check()`, the nonce, the rules, and sending the JSON. To assert those, let the module register the action and fire the hook. Sending ends in `wp_die()`, so this helper replaces the die handler with one that throws, and reads the buffered JSON:

```php
private function dispatch( callable $run ): array {
    $die_handler = static function (): callable {
        return static function (): void {
            throw new \RuntimeException( '__ajax_die__' );
        };
    };

    add_filter( 'wp_die_ajax_handler', $die_handler );
    ob_start();

    try {
        $run();
    } catch ( \RuntimeException $e ) {
        if ( '__ajax_die__' !== $e->getMessage() ) {
            throw $e;
        }
    } finally {
        $json = ob_get_clean();
        remove_filter( 'wp_die_ajax_handler', $die_handler );
    }

    return json_decode( (string) $json, true );
}
```

The test itself is short. Set things up in this order before resolving: the AJAX flag, the action name, the user, the fixture. Then resolve, because `get()` discovers the action and authenticating first makes the nonce verifiable:

```php
add_filter( 'wp_doing_ajax', '__return_true' );
$_REQUEST['action'] = $this->plugin->get_namespaced_name( 'report' );
wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
$this->write_plugin_file( 'resources/actions/report.php', $this->action_fixture() );

$ajax = $this->plugin->get( Ajax::class );

$nonce = $ajax->create_action_nonce( 'report' );
$_REQUEST['_wpnonce'] = $nonce;
$_POST['_wpnonce']    = $nonce;

$response = $this->dispatch(
    static function () use ( $ajax ): void {
        do_action( 'wp_ajax_' . $ajax->get_action_slug( 'report' ) );
    }
);
```

## 5. The WP-CLI doubles

`Command` extends `\WP_CLI_Command`, and `WP_CLI` is a static facade. Neither exists under PHPUnit, because the WP-CLI phar is not loaded. `tests/php/Support/wp-cli-stubs.php` stands in for both, and `tests/php/bootstrap.php` requires it before the WordPress bootstrap. A real WP-CLI runtime is never shadowed.

The doubles record every call, so you assert against `\WP_CLI::last( 'success' )` rather than captured output. `error()` and `halt()` record instead of ending the process, so a test can assert on a failure path.

Call `\WP_CLI::reset()` in `set_up()` so one test's recorded calls do not leak into the next. Add any method your own commands call that the stub lacks, such as `error_multi_line()`.

## 6. Reaching a module in a test

A module is built the same way anything else is:

```php
$this->write_plugin_file( 'resources/views/card.php', 'Hi <?php echo esc_html( $name ); ?>' );

$views = $this->plugin->get( Views::class );

$this->assertSame( 'Hi Ada', $views->get( 'card', array( 'name' => 'Ada' ) ) );
```

A module that is not `Bootable` reads the filesystem when you call it rather than at boot, so ordering is less strict here than in section 3. Keeping fixtures first costs nothing.

> \[!IMPORTANT]
> **Never `new` a module in a test.** The constructor is `final` and takes no arguments, so `new Path()` compiles and then fatals on the first method call, because nothing assigned the plugin. `get()`, `make()` and `wire()` are the only three things that assign it.

Three ways to get an instance, and the difference matters in tests:

* **`get()`** caches. The second call returns the same object, and a module is not re-booted.

* **`make()`** does not, which is how you test two configurations side by side:

  ```php
  $api = $this->plugin->make(
      Options::class,
      static function ( Options $options ): void {
          $options->set_group_name( 'api' );
      }
  );
  ```

* **`wire()`** gives the plugin to an object you built yourself.

You cannot swap a module for a fake. `$this->with( Views::class )` always returns the real `Views`, so a `FakeViews` declared beside it changes nothing. Where you need a seam, give the class under test a setter and call it after `wire()`.

### A plugin your plugin requires

`tests/php/bootstrap.php` loads each plugin your entry file's `Requires Plugins:` header names, from `wp-content/plugins/`. Its activation hook does not run. List the plugin in `.wp-env.test.json`, then run `npm run env:start`:

```json
"plugins": [ "https://downloads.wordpress.org/plugin/contact-form-7.zip" ]
```

To test your code with it, extend `PluginTestCase` and get your module from `$this->shipped_plugin`, after adding the module to the list in its `set_up()`:

```php
public function test_a_form_prints_one_response_box(): void {
    $this->shipped_plugin->get( Integration::class ); // binds its hooks

    $form = wpcf7_save_contact_form( array( 'form' => '[text your-name] [submit]' ) );

    $this->assertSame( 1, substr_count( $form->form_html(), 'wpcf7-response-output' ) );
}
```

A bootstrap generated before 0.7.0 lacks this step: copy the `tests_add_filter( 'muplugins_loaded', ... )` call from [the stub](https://github.com/zestry-dev/wp-toolkit/blob/main/src/DevTools/stubs/tests/bootstrap.php.stub), and replace `{{entry_file}}` with your entry file's name.

## 7. Things that bite

* **`Options` writes only on `save()`.** Assert against the database only after calling it, and delete the row in `tear_down()`.
* **Migrations never run themselves.** Call `run_pending()` explicitly in the test that needs the schema.
* **Database changes are rolled back after each test, but the filesystem is not.** The generated base case removes its temporary directory in `tear_down()`. Anything you create outside it is yours to clean up.
* **Do not try to reproduce activation.** Call `activate()` and `deactivate()` on the handler directly. They are public and are the whole contract. A test cannot fire the real hook, and a late boot calls `_doing_it_wrong()`, which PHPUnit fails on.

## 8. JavaScript unit tests

`npm run test:unit` is Jest, through `wp-scripts test-unit-js`: WordPress's own preset, Babel included, so TypeScript and JSX need nothing more. A test runs in a simulated browser, with `document` and `window` there.

Tests live in `tests/js/`, mirroring `src/`, and keep the extension of the file they test. [`wp zt make test`](commands/make-test.md) writes them: give it the script or its package directory.

```js
import { formatCount } from '../../../../src/shared/collections/index';

describe( 'formatCount', () => {
	it( 'groups thousands', () => {
		expect( formatCount( 12000 ) ).toBe( '12,000' );
	} );
} );
```

## 9. End-to-end tests

`npm run test:e2e` is Playwright, on the config `@wordpress/scripts` ships, driving a real browser against the WordPress in `.wp-env.test.json`. It reads that file's port, and starts the WordPress itself when nothing is answering there yet. Point `WP_BASE_URL` at another site to run against that instead.

Specs go in `tests/e2e/specs/` and take their fixtures from `@wordpress/e2e-test-utils-playwright`: `admin` opens wp-admin screens, `editor` drives the block editor, `requestUtils` sets state up over the REST API, and `page` is Playwright's own. Every spec starts logged in as an administrator.

```js
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

test( 'the reports screen lists last month', async ( { admin, page } ) => {
	await admin.visitAdminPage( 'admin.php', 'page=acme-plugin_reports' );

	await expect( page.getByRole( 'heading', { name: 'Reports' } ) ).toBeVisible();
} );
```

`npm run test:e2e:debug` opens Playwright's UI, to step through a spec. A failing run leaves its trace and a screenshot in `artifacts/`, which is ignored by git.

## 10. Editor setup (optional)

A green test run does not need this section. It fixes the "undefined method" warnings your editor shows on WordPress assertions.

`vendor/` holds no `WP_UnitTestCase`. It ships with the WordPress test suite, which `wp-env` mounts at `/wordpress-phpunit`, not with any Composer package. A base test case that extends it extends something your editor cannot see, which produces:

```
Undefined method 'assertNotWPError'.  intelephense(P1013)
```

Three `require-dev` packages close the gap, and each covers one link:

| Package | Supplies |
|---|---|
| `yoast/wp-test-utils` | `Yoast\WPTestUtils\WPIntegration\TestCase`, the real class your base case extends |
| `php-stubs/wordpress-tests-stubs` | `WP_UnitTestCase`, `WP_UnitTestCase_Base`, `WP_UnitTest_Factory`: every WordPress assertion |
| `yoast/phpunit-polyfills` | `Yoast\PHPUnitPolyfills\TestCases\TestCase`, which reaches PHPUnit's own |

With all three the chain is unbroken from your test file to `PHPUnit\Framework\TestCase`. The stubs package declares no autoloader, so it is safe beside the real suite. Do not `require` it yourself. Its version tracks WordPress's, so keep it at or above the WordPress you test against.

## Next

* [`wp zt init`](commands/init.md): what else it writes, and the flags that skip each suite
* [`wp zt make test`](commands/make-test.md): one command per new test file
* [`Plugin`](plugin.md): `get()`, `make()`, `wire()`, `configure()` and the rest of what a test drives
* [Modules](modules/): the directory each one discovers, and what its files return
* [`wp zt doctor`](commands/doctor.md): the wiring mistakes that produce no error at all, and no test either
