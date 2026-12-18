# Upgrading

A new release of the toolkit never reaches your plugin on its own. [Updating the toolkit](shipping.md#updating-the-toolkit-in-a-shipped-plugin) covers how you take one:

```bash
composer update zestry-dev/wp-toolkit
wp zt update --dry-run
wp zt update
```

This page lists what that doesn't do for you: the changes you have to make yourself. [`wp zt update`](commands/update.md) prints one line for each change your plugin needs, with a link here.

`wp zt update` keeps every copied file you have edited. If it reports one as `edited` or `conflict`, a change below doesn't reach that file. Merge it by hand, or pass `--force`.

The page lists releases newest first. Find the first release after yours, then work up the page to the new one, skipping none. A release with nothing to change by hand isn't listed.

Each release starts with a table of its changes. The Change column links to the steps below it. A change you don't have the module for, or the situation in "Affects you if", needs nothing.

<!-- zestry:include generator="upgrade-notes" -->
## 0.7.0

| Change | Affects you if | Do |
| --- | --- | --- |
| [The plugin starts on plugins loaded](#the-plugin-starts-on-plugins-loaded) | code calls `get()` on your plugin before `plugins_loaded`, such as right after `run()` in the entry file | Move that code into a callback on your plugin's loaded action. |
| [Log sends records elsewhere through writers](#log-sends-records-elsewhere-through-writers) | you edited `write()` in your copy of `Log.php` | Move your code from `write()` into `add_writer()`, then replace `Log.php` with `wp zt update --force`. |
| [A plugin slug with a digit keeps it in generated files](#a-plugin-slug-with-a-digit-keeps-it-in-generated-files) | your plugin slug has a digit, and you ran `wp zt add assets` or `wp zt make script --shared` | Write your slug where the files have it split, such as `cf-7-builder`, then rebuild. |

### The plugin starts on plugins loaded

Keep `run()` in your entry file. It now builds the modules on `plugins_loaded`, at priority 0, then fires `{slug}_loaded`. On the activation request it builds them at once, as before.

Between `run()` and `plugins_loaded`, `get()` throws a `ModuleException`. Move such a call into a callback:

```php
add_action( 'acme-plugin_loaded', static function ( Plugin $plugin ): void {
	$plugin->get( Options::class );
} );
```

### Log sends records elsewhere through writers

An edited `Log.php` is kept by `wp zt update`, so it does not get `add_writer()` or later fixes. A writer receives the level, the message, the context and the `Log` module. `format_line()` returns the line `error_log()` gets. See the Log page for a writer that adds each record to a file.

### A plugin slug with a digit keeps it in generated files

- `webpack.config.js`: set `PLUGIN_SLUG` to your slug, or run `wp zt add assets --force`. Until then, the Assets module refuses the build manifest with a `DiscoveryException`.
- Each `src/shared/*/package.json`: rename `@cf-7-builder/fields` to `@cf7-builder/fields`, change every import of it, and run `npm install`.

Then run `npm run build`.

## 0.6.0

| Change | Affects you if | Do |
| --- | --- | --- |
| [Names your plugin builds join its slug with an underscore](#names-your-plugin-builds-join-its-slug-with-an-underscore) | you build names with `get_namespaced_name()` | Run `wp zt add assets --force`, rebuild, and rename every hand-written use of the old names. |
| [File transients live in wp-content](#file-transients-live-in-wp-content) | you have the `file-transients` module | Make `wp-content/{slug}/` writable, and delete the old private folder. |
| [Debug mode no longer follows the site address](#debug-mode-no-longer-follows-the-site-address) | you set up a local site by hand, without wp-env or Local | Add `define( 'WP_ENVIRONMENT_TYPE', 'local' );` to `wp-config.php`, or run `wp zt debug on`. |
| [A transient says how long it lives](#a-transient-says-how-long-it-lives) | you have the `transients` or `file-transients` modules | Add a `$ttl` to every `set()` and `remember()` call that omits it. |
| [Cookies are encrypted with a new key](#cookies-are-encrypted-with-a-new-key) | you have the `cookie` module | Nothing. Every cookie and flash set earlier reads as absent once. |
| [Private files are replaced by protected files](#private-files-are-replaced-by-protected-files) | you have the `path` module | Replace each `*_private_file()` call with `*_protected_file()`, then delete the old folder and option. |
| [An upload is read from the uploaded files alone](#an-upload-is-read-from-the-uploaded-files-alone) | you have the `request` or `rest-api` or `ajax` modules | Keep a file with `store()`, or call `is_ok()` before passing `to_array()` to a sideload function. |
| [A schema stated below a map or a list is enforced](#a-schema-stated-below-a-map-or-a-list-is-enforced) | you have the `validation` module | Read what each `args()`, `input_schema()` and `parse()` override states for a map or a list. |
| [Update and migration runs take a real lock](#update-and-migration-runs-take-a-real-lock) | you have an `UpdateHandler` or call `run_pending()` | Run `wp zt update`, handle a `false` from `run_pending()`, and set `get_stale_run_threshold()` above your longest migration. |
| [Store the plugin before running it](#store-the-plugin-before-running-it) | your entry file builds the plugin in an accessor function | Change the accessor to store the plugin before `run()`, and call `run()` once. |
| [Orphaned cron events are only the ones the module scheduled](#orphaned-cron-events-are-only-the-ones-the-module-scheduled) | you have the `cron` module | List your events with `wp cron event list`, and delete any that nothing listens to with `wp cron event delete <hook>`. |
| [A rule check sees the cleaned value](#a-rule-check-sees-the-cleaned-value) | you have the `validation` module | Drop clean steps inside a `check()` that a `sanitize()` already does, and re-test checks that relied on raw text. |
| [A value of anything reaches an ability as sent](#a-value-of-anything-reaches-an-ability-as-sent) | you have the `abilities` module | Delete code that took the first item back out of a `mixed` list, or joined it. |
| [A post type with its own capability type checks whose post it is](#a-post-type-with-its-own-capability-type-checks-whose-post-it-is) | a post type returns its own name from `capability_type()` | Grant each role the `_others_`, `_published_` and `_private_` capabilities it needs. |
| [A protected field is read over REST only by someone who can edit](#a-protected-field-is-read-over-rest-only-by-someone-who-can-edit) | you have the `fields` module | Request `context=edit` as a user who can edit the object, or publish the field with `is_shown_in_rest()`. |
| [A user field is not set by the user it is on](#a-user-field-is-not-set-by-the-user-it-is-on) | you have the `fields` module | Override `can_edit()` on a field that users fill in themselves, such as a bio. |
| [Editing checks on a field and a meta box take the user](#editing-checks-on-a-field-and-a-meta-box-take-the-user) | you have the `fields` or `meta-boxes` modules | Add `int $user_id` to every `can_edit()` override, and ask `user_can()` about it. |
| [An admin page nonce has its own field](#an-admin-page-nonce-has-its-own-field) | you have the `admin-pages` module | Pass `nonce_name` to your template and to `wp_nonce_field()`. |
| [The license moved into each copied file docblock](#the-license-moved-into-each-copied-file-docblock) | you edited a copied file, or your `phpcs.xml` is from 0.4.0 or 0.5.0 | Move the license lines into the docblock of each edited copied file, and delete the `WrongStyle` exclusion from `phpcs.xml`. |
| [A dotted string path always splits in Arr and Options](#a-dotted-string-path-always-splits-in-arr-and-options) | you read a key with a dot in its name through `Arr` or `Options` | Reach a key with a dot in its name with an array path, as in `Arr::get( $data, array( 'acme.version' ) )`. |
| [A network activation sets up one site and the others on their first request](#a-network-activation-sets-up-one-site-and-the-others-on-their-first-request) | your plugin is network-activated | Make `activate()` safe on a front-end request: no redirect, and no wp-admin assumed. |
| [An update handler can return null for not now](#an-update-handler-can-return-null-for-not-now) | your `UpdateHandler` calls `Migrations::run_pending()` | Return `null` from `update()` when `run_pending()` returns `false`. |
| [The loaded hook and two filters keep the slug as written](#the-loaded-hook-and-two-filters-keep-the-slug-as-written) | your slug has a dash | Rename the `{slug}_loaded` hook key, the listeners on it and on the two filters, and the test hook key. |
| [An update handler also runs under WP-CLI](#an-update-handler-also-runs-under-wp-cli) | you have an update handler listed under `admin_init` | Change its hook key in `bootstrap.php` to `'admin_init\|cli_init'`. |
| [Declaring after run and configuring a built module now throw](#declaring-after-run-and-configuring-a-built-module-now-throw) | you call `declare()`, `declare_multiple()` or `configure()` after `run()` | Move those calls to `bootstrap.php`, or to before `run()`. |
| [Set the migration threshold without subclassing](#set-the-migration-threshold-without-subclassing) | you subclass `Migrations` to change its threshold | Delete the subclass, and set the threshold in the module configurator. |
| [A resumed migration run checks for renames](#a-resumed-migration-run-checks-for-renames) | you rename migration files | If the resume throws `RenamedMigrationException`, fix the file name, or run `wp {slug} migrations run --force`. |
| [Cookie names are checked](#cookie-names-are-checked) | you have the `cookie` module | Rename a cookie with any other character, and keep each flash under 64 KB. |
| [Fields keep backslashes and return their default](#fields-keep-backslashes-and-return-their-default) | you have the `fields` module | Remove slashing you added by hand, and state `items` on an array field shown in REST. |
| [Duplicates and class rules and args parameters are checked](#duplicates-and-class-rules-and-args-parameters-are-checked) | you have the `validation` module | Check lists with `Distinct`, class rules that state a limit, and typed `args()` parameters. |
| [An AJAX error is one object](#an-ajax-error-is-one-object) | you have the `ajax` module | Read `response.data.code` and `response.data.message` in your JavaScript. |
| [Property takes no description](#property-takes-no-description) | a `#[Property]` in your code passes a description | Move each description into `args()` or `input_schema()`, or into a docblock where nothing publishes it. |

### Names your plugin builds join its slug with an underscore

Changed: AJAX actions, admin page slugs, cron hooks, script handles, transient keys, meta box and Site Health ids, and the log action. Option names, REST namespaces, abilities and WP-CLI commands stay.

- **Handles** are `{slug}_{name}` and `{slug}_shared-{name}`. Rename any you write as a string.
- **AJAX actions** are `{slug}_{name}`. JavaScript that writes the name out must send it.
- **Admin pages** are `?page={slug}_{name}`, with the body class `{base}--{slug}_{name}`. Fix hand-written links and e2e tests.
- **Old cron events and transients** stay behind. Delete them with `wp cron event delete {slug}-{name}` and `wp transient delete {slug}-{key}`.
- **Other hooks** from `get_namespaced_name()` change too. Rename listeners, or pass `'-'` as the second argument to keep the old name.

### File transients live in wp-content

Nothing to migrate: the first `get()` misses and your code builds the value again. Without write access, `is_available()` is false and `get_unavailable_reason()` says why. The values are not encrypted. wordpress.org may refuse the module outside caching, backup or migration plugins. See [Private files are replaced by protected files](#private-files-are-replaced-by-protected-files).

### Debug mode no longer follows the site address

wp-env and Local set the environment type, so nothing changes there.

### A transient says how long it lives

Pass `0` only for a small value under a key from a fixed set. WordPress loads a transient with no expiry on every request.

### Cookies are encrypted with a new key

A visitor sees a notice once more, or is asked again, as after a salt change.

### Private files are replaced by protected files

Protected files are PHP files in `wp-content/{slug}/protected/`, one folder per site on multisite.

- **Rename the calls.** `put_private_file( $name, $contents )` is `put_protected_file( $name, $value )`. `get_private_file( $name )` is `get_protected_file( $name )`, which returns `null`, or your fallback, when nothing is stored. `has_protected_file()` and `delete_protected_file()` complete the set.
- **A value may be an array, string, number, boolean or null.** Nothing converts the old files. Write again what you keep.
- **Delete the old folder once.** Run `wp option delete {slug}_private_folder`, and delete `wp-content/uploads/{slug}/private-*/`.
- **Values are not encrypted.** Keep API keys elsewhere. wordpress.org may refuse the folder outside caching, backup or migration plugins.

### An upload is read from the uploaded files alone

A file property ignores a parameter of the same name, so a caller cannot point it at a server path. A value that is not an upload is refused at its path.

### A schema stated below a map or a list is enforced

A wrong shape is a 400 before the permission check. The module refuses a key that `additionalProperties: false` leaves out, a missing `required` key, and an entry of the wrong type. The error names the path, such as `skin.foo`.

- **A `'mixed'` value with a stated schema** is checked as a whole. Its `Each` rule now runs.
- **A stated type the declaration does not allow throws,** such as `integer` under `#[MapOf( 'string' )]`. Narrowing, such as `object` for `'mixed'`, is fine.
- **A route default its schema refuses** throws in debug mode.
- **`public array $meta = array();` with a stated `required` key** refuses every request without `meta`. Declare `public ?array $meta = null;` for "optional, but complete when sent".
- **A `Keys` rule that cleans a key** changes matching. Name the key in `properties` as `handle()` sees it.
- **Delete a `validate_callback`** that only ran `rest_validate_value_from_schema()`.

### Update and migration runs take a real lock

- **Run `wp zt update`.** The lock is a new kernel class, `Lock`.
- **The update check runs only for a user who can `manage_options`,** or from WP-CLI.
- **A handler that keeps its version elsewhere** also overrides `forget_recorded_version()`. For an `Options` group, call `reload()` (see [`UpdateHandler`](modules/update-handler.md)).
- **`run_pending()` returns a bool.** `false` means another run holds the lock. `wp {slug} migrations run` exits non-zero.
- **`get_stale_run_threshold()` bounds one migration.** A longer one is taken over and stops with an exception.

### Store the plugin before running it

```php
function acme_plugin(): Plugin {
    static $plugin = null;

    if ( null === $plugin ) {
        // Stored first, so a call during run() gets this same plugin.
        $plugin = ( new Plugin( __FILE__ ) )->bootstrap();
        $plugin->run();
    }

    return $plugin;
}
```

A second `run()` throws a `LogicException` that names the plugin.

### Orphaned cron events are only the ones the module scheduled

The module records each event it schedules from now on. An event scheduled before this release is not recorded, so the module does not report it. `unschedule_all()` also clears every recorded event, including one whose file is gone.

### A rule check sees the cleaned value

This holds on routes, AJAX actions, abilities and `parse()`/`validate()`. A `Keys` check gets the cleaned key. Schema keywords such as `Length` still judge what was sent.

- **Drop the `trim()` in a `check()`** such as `username_exists( trim( $value ) )` when a `sanitize()` cleans the value.
- **Three spaces after `Sanitize( 'trim' )`** arrive as an empty string, which `NotBlank` refuses.
- **`Url` accepts `example.com`.** WordPress cleans it to `http://example.com` first.

### A value of anything reaches an ability as sent

Every value arrives as sent. The one exception is a whole number written as a float, such as `2.0`, which arrives as `2`. The published input schema lists the same types in another order.

### A post type with its own capability type checks whose post it is

Holding `edit_book` alone no longer lets a user edit, delete or read every book. A role needs `edit_books`, `edit_others_books`, `edit_published_books`, `edit_private_books`, `publish_books`, `read_private_books` and the matching `delete_*` capabilities. The list is under `capability_type()`.

A `get_args()` override that only added `'map_meta_cap' => true` can go. If your own `map_meta_cap` filter answers these questions, return `false` from `has_mapped_capabilities()`.

### A protected field is read over REST only by someone who can edit

The block editor asks in the `edit` context, so a panel that edits the field is unaffected. To publish the field to everyone again, return this from `is_shown_in_rest()`:

```php
array( 'schema' => array( 'context' => array( 'view', 'edit' ) ) )
```

### A user field is not set by the user it is on

```php
public function can_edit( int $object_id, int $user_id ): bool {
    return user_can( $user_id, 'edit_user', $object_id );
}
```

A `can_edit()` that already added `&& current_user_can( 'edit_users' )` keeps working. The extra condition can go.

### Editing checks on a field and a meta box take the user

Without the parameter, PHP refuses the class on load.

```php
// Before
public function can_edit( int $object_id ): bool {
    return parent::can_edit( $object_id ) && current_user_can( 'manage_options' );
}

// After
public function can_edit( int $object_id, int $user_id ): bool {
    return parent::can_edit( $object_id, $user_id ) && user_can( $user_id, 'manage_options' );
}
```

A call from your own code passes the user: `$field->can_edit( $post_id, get_current_user_id() )`.

### An admin page nonce has its own field

- **In each page's `render()`,** pass `'nonce_name' => $this->get_nonce_field_name(),`.
- **In the template,** call `wp_nonce_field( $nonce, $nonce_name );`.
- **A form that calls `$this->nonce_field()`** needs no change.

### The license moved into each copied file docblock

- **`wp zt update` keeps an edited copied file** and lists it as conflicted. Move its three license lines into its docblock, or take the new file with `wp zt update --force`.
- **`init` never rewrites `phpcs.xml`,** so delete the `Squiz.Commenting.FileComment.WrongStyle` exclusion yourself.

### A dotted string path always splits in Arr and Options

A dot in a string path always means one level down, in `get()`, `has()`, `set()`, `forget()` and `pluck()`. `Options` takes only a string, so `get( 'acme.version' )` reads `['acme']['version']`. Rename a stored top-level key with a dot, or read it with `get_option()`.

### A network activation sets up one site and the others on their first request

- **Load `wp-admin/includes/upgrade.php` before `dbDelta()`.**
- **Another site is not set up when activation ends.** Wait before you read its tables, or call `activate_site( $site_id )` first.
- **A failure on a first request** is a warning under `WP_DEBUG`. The module retries about ten minutes later.
- **Deactivation is unchanged,** and skips a network over `wp_is_large_network()`.

### An update handler can return null for not now

```php
if ( ! $this->with( Migrations::class )->run_pending() ) {
    return null;
}
```

The module tries again once `get_lock_duration()` has passed. A failure recorded earlier stays on screen until an attempt returns `true`. Widen the return type to `bool|\WP_Error|null` only if the override returns `null`.

### The loaded hook and two filters keep the slug as written

A plugin slugged `acme-plugin` fires `acme-plugin_loaded`, not `acme_plugin_loaded`.

- **In `bootstrap.php`,** rename `'acme_plugin_loaded'` to `'acme-plugin_loaded'`. A module under the old key is never built.
- **In `tests/php/Support/TestCase.php`,** rename the test hook key to `'acme-plugin-test_loaded'`. This undoes [The generated test case names a hook nothing fires](#the-generated-test-case-names-a-hook-nothing-fires) from 0.5.0.

### An update handler also runs under WP-CLI

WP-CLI never fires `admin_init`. A hook key can name several hooks joined by `|`, and the plugin builds the module on whichever fires first. `wp zt make update-handler` writes this key.

### Declaring after run and configuring a built module now throw

Both `declare()` and `declare_multiple()` throw a `LogicException` once `run()` has run. `configure()` throws for a module that is already built.

### Set the migration threshold without subclassing

A subclass breaks `get( Migrations::class )`, the migrations commands and `wp zt migrations squash`.

```php
Migrations::class => static fn ( Migrations $m ) => $m->set_stale_run_threshold( 20 * MINUTE_IN_SECONDS ),
```

### A resumed migration run checks for renames

The resume now checks for a rename, like any other run.

### Cookie names are checked

A cookie already stored under such a name is no longer read. A flash over 64 KB is refused with a notice and stores nothing. Store the data elsewhere and flash its identifier.

### Fields keep backslashes and return their default

- **`set()` stores `C:\temp` as written.** Slashing you added by hand now keeps the extra slashes.
- **`get()` returns `default_value()`** when nothing is stored and you pass no fallback.
- **An array field shown in REST must state `items`.** Discovery throws without it.
- **A field WordPress refuses to register is protected.** `Fields` refuses to write it.

### Duplicates and class rules and args parameters are checked

- **A list with `Distinct`** refuses items that become equal once cast or cleaned. `?ids=5,05` is refused.
- **A `#[Rule]` on a `Structure` class** throws for a keyword WordPress does not check on objects, such as `maxLength`. It throws too when two class rules state one keyword. Move the limit to a property, or merge the rules.
- **A parameter stated only in `args()`** is checked against its schema when it has a `type`. Give it a `validate_callback` to check it yourself.

### An AJAX error is one object

The error's data joins the object, except its `status`:

```json
{"success":false,"data":{"code":"slug_taken","message":"That slug is taken.","field":"slug"}}
```

### Property takes no description

An attribute cannot call `__()`, so a description there was never translated. Now it lives in the schema alone:

```php
#[Property]
public int $order_id;

public function input_schema(): array {
    return array(
        'properties' => array(
            'order_id' => array( 'description' => __( 'The order to cancel.', 'acme' ) ),
        ),
    );
}
```

A route's `args()` takes the same entry without the `properties` level. An AJAX action and a `parse()` target publish no schema, so a description there was read by nobody: keep it as a docblock on the property. A rule beside the attribute declares the property alone, so `#[Property( '…' ), Email]` becomes `#[Email]`.

## 0.5.0

| Change | Affects you if | Do |
| --- | --- | --- |
| [Rules run after the permission check](#rules-run-after-the-permission-check) | you have the `rest-api` or `ajax` or `abilities` modules | Decide on `$this` in a route's `permission_check()`, and update tests that expect a rule's 400 from a caller without permission. |
| [An AJAX action has the same methods as a route and an ability](#an-ajax-action-has-the-same-methods-as-a-route-and-an-ability) | you have the `ajax` or `rest-api` modules | In each AJAX action, rename two methods and have `handle()` return its result. |
| [A URL token matches only what its property can hold](#a-url-token-matches-only-what-its-property-can-hold) | you have the `rest-api` module | Expect a 404 where a token does not fit, and check routes with overlapping patterns. |
| [A field asks about the object it is stored on](#a-field-asks-about-the-object-it-is-stored-on) | you have a term, user or comment field, or override `can_edit()` | Rename the parameter to `$object_id` in each `can_edit()` override, and re-check fields you restricted. |
| [Cookie encrypted methods are gone and older cookies read as absent](#cookie-encrypted-methods-are-gone-and-older-cookies-read-as-absent) | you have the `cookie` module | Rename `set_encrypted()` and `get_encrypted()` calls to `set()` and `get()`. |
| [Blocks generated with your slug as their text domain](#blocks-generated-with-your-slug-as-their-text-domain) | your text domain differs from your slug, and `wp zt make block` wrote a block | In each block under `src/blocks/`, set your text domain in `block.json` and in each `__()`. |
| [The generated test case names a hook nothing fires](#the-generated-test-case-names-a-hook-nothing-fires) | your test case came from `wp zt init` | In [`tests/php/Support/TestCase.php`](testing.md), rename the test hook key to your slug with every dash an underscore, then `_test_loaded`. |
| [A drain of every queue reads the whole table](#a-drain-of-every-queue-reads-the-whole-table) | you have the `queue` module | Add the `available` index to your queue table with a migration. |
| [A nested admin page needs its folder page](#a-nested-admin-page-needs-its-folder-page) | you have the `admin-pages` module | Add the folder's own page, as `index.php` inside it or `<folder>.php` beside it, or return a `parent()` from the page. |
| [A page CSS class for another page matches its body class](#a-page-css-class-for-another-page-matches-its-body-class) | you have the `admin-pages` module | Change any selector that used `{base}--settings` to the form with the plugin slug. |
| [A meta box skips fields its user may not write](#a-meta-box-skips-fields-its-user-may-not-write) | you have the `meta-boxes` module | If a field stops saving for some users, widen its `can_edit()`. Or move it to a box only the right users see. |
| [Queue retry fails when nothing can answer](#queue-retry-fails-when-nothing-can-answer) | you have the `queue` module | Add `--yes` to every `wp {slug} queue retry` line run from cron or CI. |
| [Switched-off schedules and oversized options](#switched-off-schedules-and-oversized-options) | you have the `cron` or `options` modules | Check code that arms or runs a switched-off schedule by name, and code that expects a large option to autoload. |

### Rules run after the permission check

A call is checked in this order: schema and `sanitize()`, your permission check, `check()`, `handle()`. An AJAX action's nonce check follows the permission check.

- **`$request['ids']` is the value as sent,** `"1,2"` for `?ids=1,2`. `$this->ids` is cast as `handle()` sees it.
- **A refused caller gets a 401 or 403** where a rule answered with a 400. A value of the wrong type is still a 400.
- **A `check()` on an `int`, `float` or `bool` property gets the value cast.** A check typed `string` there fails. So does one testing `is_string()`.
- **`sanitize()` must be a pure clean.** Move lookups into `check()`. In debug mode, a `sanitize()` that queries the database or makes a request throws.
- **A rule typed for less than its schema accepts** refuses the value with a 400. A callback that cannot be called throws, naming the property.
- **A `validate_callback` in `args()`** replaces only the schema check. Rules still run.

### An AJAX action has the same methods as a route and an ability

- **`capability_check()` becomes `permission_check()`.** It may also return a `WP_Error`, whose message is sent with its `status`, or 403.
- **`allow_not_privileged()` becomes `is_public()`.**
- **Declare `handle(): mixed` and return the data,** sent as `{"success":true,"data":…}`. Return a `WP_Error` for a failure, sent with its `status`, or 500. `: void` no longer fits.
- **`get_slug()` becomes `get_name()`,** and `Ajax::get_slug_of()` becomes `get_name_of()`.
- **A route's `schema()` is optional.**

### A URL token matches only what its property can hold

A `{id}` bound to `public int $id` matches `-?\d+`. A token bound to a backed enum matches only its cases. Routes register fewest open tokens first.

- **A client or test expecting a 400 for `/widgets/abc`** gets WordPress's `rest_no_route` 404.
- **Overlapping patterns** such as `/widgets/{slug}` and `/widgets/special` may reach a different handler. Check that the narrower one wins.

### A field asks about the object it is stored on

Only a call by name, or a body using `$post_id`, needs the rename. A role that can edit the term, user or comment may now save its field. Check any field you restricted by relying on the old answer.

### Cookie encrypted methods are gone and older cookies read as absent

A string you stored with `set()` comes back as the same string. Each cookie is encrypted with a key of its own, so every older cookie resets once. A flash set just before the update is lost.

### Blocks generated with your slug as their text domain

- **`block.json`:** set `"textdomain"`.
- **`edit.js` or `edit.tsx`:** set the second argument of each `__()`.

### The generated test case names a hook nothing fires

`wp zt init` wrote `'acme-plugin-test_loaded'`, but the test plugin fires `acme_plugin_test_loaded`. A test that only calls `get()` never notices. One that calls `run()` boots none of the modules under the key.

### A drain of every queue reads the whole table

Run `wp zt make migration add-queue-index`. Give its `up()` the `CREATE TABLE` from your `*-create-queue-table.php` migration, with this line added under `KEY claim`:

```
KEY available (status,available_at),
```

Pass it to `$this->db_delta()` as that migration does, then run your migrations.

### A nested admin page needs its folder page

A page in `resources/admin-pages/reports/` nests under the page for `reports`. The exception names the page and the missing parent.

### A page CSS class for another page matches its body class

A call with no argument is unchanged.

### A meta box skips fields its user may not write

The box asks WordPress's `edit_{type}_meta` question for each field before it saves.

### Queue retry fails when nothing can answer

Retrying every failed job asks first. With no input to answer, as in a crontab, the command exits non-zero. Retrying one job by id is unchanged.

### Switched-off schedules and oversized options

- **A switched-off schedule** is skipped by `schedule()` and `run_now()`, and `unschedule_all()` clears it too.
- **An option row over WordPress's autoload size limit** is saved with autoload off. Reading it costs a query on first use.
<!-- /zestry:include -->

Releases before 0.5.0 are on [Upgrading from 0.4 and older](upgrading-0.4-and-older.md).
