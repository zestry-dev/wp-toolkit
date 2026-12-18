<?php

/**
 * DevTools: what each release asks a plugin to change by hand
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

// Required by the DevTools commands, never requested directly.
defined( 'ABSPATH' ) || exit;

/**
 * The changes `wp zt update` cannot make, by the release that introduced them.
 *
 * `wp zt update` prints the notes a plugin needs. The Upgrading pages are built
 * from the same list, so they cannot disagree with it.
 *
 * The list is keyed by release, newest first. A release with nothing to do by
 * hand has no entry.
 *
 * Each note has:
 *
 * - `title`: the heading of its section. Letters, digits, spaces and single
 *   hyphens only, so GitHub and the docs site agree on the link to it.
 * - `summary`: one line of plain text, which is all `update` prints. It must
 *   make sense alone, since a terminal shows nothing else.
 * - `body`: markdown for the page, under the heading. It holds what the reader
 *   must do, and nothing about why it changed.
 * - `modules` (optional): the note concerns only a plugin that has one of these
 *   modules, by `wp zt add` name. Left out, every plugin gets it.
 * - `affects` (optional): who needs the note, as a short phrase for the
 *   "Affects you if" column. Left out, it is read from `modules`, or says that
 *   every plugin is affected.
 * - `do` (optional): the "Do" column, a short imperative. Left out, the page
 *   uses `summary`, and also prints it above the body.
 *
 * Plain data, like `registry.php`, so reading it loads nothing.
 *
 * @rationale
 * A release ships its own notes and every earlier one's. The `update` that runs
 * after `composer update` is the new release's code. A note added to a later
 * release would never reach the plugin crossing the one it is about.
 *
 * @return array<string, array<int, array{title: string, summary: string, body: string, modules?: string[], affects?: string, do?: string}>>
 */
return array(
	'0.7.0' => array(
		array(
			'title'   => 'The plugin starts on plugins loaded',
			'summary' => 'If code calls `get()` on your plugin while plugin files load, move it into a `{slug}_loaded` callback: `run()` now builds the modules on `plugins_loaded`.',
			'affects' => 'code calls `get()` on your plugin before `plugins_loaded`, such as right after `run()` in the entry file',
			'do'      => 'Move that code into a callback on your plugin\'s loaded action.',
			'body'    => "Keep `run()` in your entry file. It now builds the modules on `plugins_loaded`, at priority 0, then fires `{slug}_loaded`. On the activation request it builds them at once, as before.\n\nBetween `run()` and `plugins_loaded`, `get()` throws a `ModuleException`. Move such a call into a callback:\n\n```php\nadd_action( 'acme-plugin_loaded', static function ( Plugin \$plugin ): void {\n\t\$plugin->get( Options::class );\n} );\n```",
		),
		array(
			'title'   => 'Log sends records elsewhere through writers',
			'summary' => 'If you edited `Log::write()` to send records elsewhere, move that code into `$log->add_writer()` in `bootstrap.php`, then run `wp zt update --force` for `Log.php`.',
			'affects' => 'you edited `write()` in your copy of `Log.php`',
			'do'      => 'Move your code from `write()` into `add_writer()`, then replace `Log.php` with `wp zt update --force`.',
			'body'    => 'An edited `Log.php` is kept by `wp zt update`, so it does not get `add_writer()` or later fixes. A writer receives the level, the message, the context and the `Log` module. `format_line()` returns the line `error_log()` gets. See the Log page for a writer that adds each record to a file.',
			'modules' => array( 'log' ),
		),
		array(
			'title'   => 'A plugin slug with a digit keeps it in generated files',
			'summary' => 'If your plugin slug has a digit, such as `cf7-builder`, fix the split `cf-7-builder` in `webpack.config.js` and your shared package names, then rebuild.',
			'affects' => 'your plugin slug has a digit, and you ran `wp zt add assets` or `wp zt make script --shared`',
			'do'      => 'Write your slug where the files have it split, such as `cf-7-builder`, then rebuild.',
			'body'    => "- `webpack.config.js`: set `PLUGIN_SLUG` to your slug, or run `wp zt add assets --force`. Until then, the Assets module refuses the build manifest with a `DiscoveryException`.\n- Each `src/shared/*/package.json`: rename `@cf-7-builder/fields` to `@cf7-builder/fields`, change every import of it, and run `npm install`.\n\nThen run `npm run build`.",
		),
	),
	'0.6.0' => array(
		array(
			'title'   => 'Names your plugin builds join its slug with an underscore',
			'summary' => '`get_namespaced_name()` now joins your slug and a local name with `_`, as in `acme_sync`. Run `wp zt add assets --force`, rebuild, and update anything that names one by hand.',
			'affects' => 'you build names with `get_namespaced_name()`',
			'do'      => 'Run `wp zt add assets --force`, rebuild, and rename every hand-written use of the old names.',
			'body'    => 'Changed: AJAX actions, admin page slugs, cron hooks, script handles, transient keys, meta box and Site Health ids, and the log action. Option names, REST namespaces, abilities and WP-CLI commands stay.'
				. "\n\n"
				. '- **Handles** are `{slug}_{name}` and `{slug}_shared-{name}`. Rename any you write as a string.'
				. "\n"
				. '- **AJAX actions** are `{slug}_{name}`. JavaScript that writes the name out must send it.'
				. "\n"
				. '- **Admin pages** are `?page={slug}_{name}`, with the body class `{base}--{slug}_{name}`. Fix hand-written links and e2e tests.'
				. "\n"
				. '- **Old cron events and transients** stay behind. Delete them with `wp cron event delete {slug}-{name}` and `wp transient delete {slug}-{key}`.'
				. "\n"
				. '- **Other hooks** from `get_namespaced_name()` change too. Rename listeners, or pass `\'-\'` as the second argument to keep the old name.',
		),
		array(
			'title'   => 'File transients live in wp-content',
			'summary' => '`FileTransients` now keeps its PHP files in `wp-content/{slug}/protected/cache/`, one folder per site on multisite. The module no longer reads values stored in uploads.',
			'do'      => 'Make `wp-content/{slug}/` writable, and delete the old private folder.',
			'body'    => 'Nothing to migrate: the first `get()` misses and your code builds the value again. Without write access, `is_available()` is false and `get_unavailable_reason()` says why. The values are not encrypted. wordpress.org may refuse the module outside caching, backup or migration plugins. See [Private files are replaced by protected files](#private-files-are-replaced-by-protected-files).',
			'modules' => array( 'file-transients' ),
		),
		array(
			'title'   => 'Debug mode no longer follows the site address',
			'summary' => 'Without its `{SLUG}_DEBUG` constant, plugin debug mode is on only where the environment type is `local` or `development`. A site at `localhost` or `*.test` without that type has it off.',
			'affects' => 'you set up a local site by hand, without wp-env or Local',
			'do'      => 'Add `define( \'WP_ENVIRONMENT_TYPE\', \'local\' );` to `wp-config.php`, or run `wp zt debug on`.',
			'body'    => 'wp-env and Local set the environment type, so nothing changes there.',
		),
		array(
			'title'   => 'A transient says how long it lives',
			'summary' => '`Transients::set()` and `remember()`, and the same pair on `FileTransients`, now require `$ttl`. A call without it fails. Pass `0` if no expiry is what you meant.',
			'do'      => 'Add a `$ttl` to every `set()` and `remember()` call that omits it.',
			'body'    => 'Pass `0` only for a small value under a key from a fixed set. WordPress loads a transient with no expiry on every request.',
			'modules' => array( 'transients', 'file-transients' ),
		),
		array(
			'title'   => 'Cookies are encrypted with a new key',
			'summary' => 'Cookies and flashes are now encrypted with a key derived from a SHA-256 of the `secure_auth` salt. Every cookie and flash set before the update reads as absent once.',
			'do'      => 'Nothing. Every cookie and flash set earlier reads as absent once.',
			'body'    => 'A visitor sees a notice once more, or is asked again, as after a salt change.',
			'modules' => array( 'cookie' ),
		),
		array(
			'title'   => 'Private files are replaced by protected files',
			'summary' => '`Path::get_plugin_private_dir()`, `put_private_file()` and `get_private_file()` are removed. Store values with the `*_protected_file()` methods, which keep PHP files in `wp-content/{slug}/protected/`.',
			'do'      => 'Replace each `*_private_file()` call with `*_protected_file()`, then delete the old folder and option.',
			'body'    => 'Protected files are PHP files in `wp-content/{slug}/protected/`, one folder per site on multisite.'
				. "\n\n"
				. '- **Rename the calls.** `put_private_file( $name, $contents )` is `put_protected_file( $name, $value )`. `get_private_file( $name )` is `get_protected_file( $name )`, which returns `null`, or your fallback, when nothing is stored. `has_protected_file()` and `delete_protected_file()` complete the set.'
				. "\n"
				. '- **A value may be an array, string, number, boolean or null.** Nothing converts the old files. Write again what you keep.'
				. "\n"
				. '- **Delete the old folder once.** Run `wp option delete {slug}_private_folder`, and delete `wp-content/uploads/{slug}/private-*/`.'
				. "\n"
				. '- **Values are not encrypted.** Keep API keys elsewhere. wordpress.org may refuse the folder outside caching, backup or migration plugins.',
			'modules' => array( 'path' ),
		),
		array(
			'title'   => 'An upload is read from the uploaded files alone',
			'summary' => 'A file property is now filled only from a real upload. A parameter shaped like an upload no longer gets through.',
			'do'      => 'Keep a file with `store()`, or call `is_ok()` before passing `to_array()` to a sideload function.',
			'body'    => 'A file property ignores a parameter of the same name, so a caller cannot point it at a server path. A value that is not an upload is refused at its path.',
			'modules' => array( 'request', 'rest-api', 'ajax' ),
		),
		array(
			'title'   => 'A schema stated below a map or a list is enforced',
			'summary' => 'The module now checks what `args()`, `input_schema()` or the overrides state inside a map or a list. A map that states `properties`, `required` or `additionalProperties: false` refuses any other shape.',
			'do'      => 'Read what each `args()`, `input_schema()` and `parse()` override states for a map or a list.',
			'body'    => 'A wrong shape is a 400 before the permission check. The module refuses a key that `additionalProperties: false` leaves out, a missing `required` key, and an entry of the wrong type. The error names the path, such as `skin.foo`.'
				. "\n\n"
				. '- **A `\'mixed\'` value with a stated schema** is checked as a whole. Its `Each` rule now runs.'
				. "\n"
				. '- **A stated type the declaration does not allow throws,** such as `integer` under `#[MapOf( \'string\' )]`. Narrowing, such as `object` for `\'mixed\'`, is fine.'
				. "\n"
				. '- **A route default its schema refuses** throws in debug mode.'
				. "\n"
				. '- **`public array $meta = array();` with a stated `required` key** refuses every request without `meta`. Declare `public ?array $meta = null;` for "optional, but complete when sent".'
				. "\n"
				. '- **A `Keys` rule that cleans a key** changes matching. Name the key in `properties` as `handle()` sees it.'
				. "\n"
				. '- **Delete a `validate_callback`** that only ran `rest_validate_value_from_schema()`.',
			'modules' => array( 'validation' ),
		),
		array(
			'title'   => 'Update and migration runs take a real lock',
			'summary' => 'Two requests can no longer run an `UpdateHandler` or `run_pending()` at once. `run_pending()` returns false when another run holds the lock.',
			'affects' => 'you have an `UpdateHandler` or call `run_pending()`',
			'do'      => 'Run `wp zt update`, handle a `false` from `run_pending()`, and set `get_stale_run_threshold()` above your longest migration.',
			'body'    => '- **Run `wp zt update`.** The lock is a new kernel class, `Lock`.'
				. "\n"
				. '- **The update check runs only for a user who can `manage_options`,** or from WP-CLI.'
				. "\n"
				. '- **A handler that keeps its version elsewhere** also overrides `forget_recorded_version()`. For an `Options` group, call `reload()` (see [`UpdateHandler`](modules/update-handler.md)).'
				. "\n"
				. '- **`run_pending()` returns a bool.** `false` means another run holds the lock. `wp {slug} migrations run` exits non-zero.'
				. "\n"
				. '- **`get_stale_run_threshold()` bounds one migration.** A longer one is taken over and stops with an exception.',
		),
		array(
			'title'   => 'Store the plugin before running it',
			'summary' => 'In your entry file, store the plugin in the accessor before you call `run()`, and call `run()` once. A second call now throws.',
			'affects' => 'your entry file builds the plugin in an accessor function',
			'do'      => 'Change the accessor to store the plugin before `run()`, and call `run()` once.',
			'body'    => '```php'
				. "\n"
				. 'function acme_plugin(): Plugin {'
				. "\n"
				. '    static $plugin = null;'
				. "\n\n"
				. '    if ( null === $plugin ) {'
				. "\n"
				. '        // Stored first, so a call during run() gets this same plugin.'
				. "\n"
				. '        $plugin = ( new Plugin( __FILE__ ) )->bootstrap();'
				. "\n"
				. '        $plugin->run();'
				. "\n"
				. '    }'
				. "\n\n"
				. '    return $plugin;'
				. "\n"
				. '}'
				. "\n"
				. '```'
				. "\n\n"
				. 'A second `run()` throws a `LogicException` that names the plugin.',
		),
		array(
			'title'   => 'Orphaned cron events are only the ones the module scheduled',
			'summary' => '`Cron::get_orphaned_events()` and `unschedule_orphaned()` now consider only events the module recorded scheduling, in the `{slug}_cron_events` option.',
			'do'      => 'List your events with `wp cron event list`, and delete any that nothing listens to with `wp cron event delete <hook>`.',
			'body'    => 'The module records each event it schedules from now on. An event scheduled before this release is not recorded, so the module does not report it. `unschedule_all()` also clears every recorded event, including one whose file is gone.',
			'modules' => array( 'cron' ),
		),
		array(
			'title'   => 'A rule check sees the cleaned value',
			'summary' => 'A rule\'s `check()` now runs after every `sanitize()` and gets the value `handle()` gets, text included.',
			'do'      => 'Drop clean steps inside a `check()` that a `sanitize()` already does, and re-test checks that relied on raw text.',
			'body'    => 'This holds on routes, AJAX actions, abilities and `parse()`/`validate()`. A `Keys` check gets the cleaned key. Schema keywords such as `Length` still judge what was sent.'
				. "\n\n"
				. '- **Drop the `trim()` in a `check()`** such as `username_exists( trim( $value ) )` when a `sanitize()` cleans the value.'
				. "\n"
				. '- **Three spaces after `Sanitize( \'trim\' )`** arrive as an empty string, which `NotBlank` refuses.'
				. "\n"
				. '- **`Url` accepts `example.com`.** WordPress cleans it to `http://example.com` first.',
			'modules' => array( 'validation' ),
		),
		array(
			'title'   => 'A value of anything reaches an ability as sent',
			'summary' => 'An ability\'s `MapOf( \'mixed\' )` or `ListOf( \'mixed\' )` value is no longer rewritten before `handle()`. Drop any code that undid the rewrite.',
			'do'      => 'Delete code that took the first item back out of a `mixed` list, or joined it.',
			'body'    => 'Every value arrives as sent. The one exception is a whole number written as a float, such as `2.0`, which arrives as `2`. The published input schema lists the same types in another order.',
			'modules' => array( 'abilities' ),
		),
		array(
			'title'   => 'A post type with its own capability type checks whose post it is',
			'summary' => 'Post types now register with `map_meta_cap` on, through `has_mapped_capabilities()`. Grant each role the `_others_`, `_published_` and `_private_` capabilities it needs.',
			'affects' => 'a post type returns its own name from `capability_type()`',
			'do'      => 'Grant each role the `_others_`, `_published_` and `_private_` capabilities it needs.',
			'body'    => 'Holding `edit_book` alone no longer lets a user edit, delete or read every book. A role needs `edit_books`, `edit_others_books`, `edit_published_books`, `edit_private_books`, `publish_books`, `read_private_books` and the matching `delete_*` capabilities. The list is under `capability_type()`.'
				. "\n\n"
				. 'A `get_args()` override that only added `\'map_meta_cap\' => true` can go. If your own `map_meta_cap` filter answers these questions, return `false` from `has_mapped_capabilities()`.',
			'modules' => array( 'post-types' ),
		),
		array(
			'title'   => 'A protected field is read over REST only by someone who can edit',
			'summary' => 'A protected field is now in REST only in the `edit` context. Protected means `is_protected()` returns true, or the key starts with `_`.',
			'do'      => 'Request `context=edit` as a user who can edit the object, or publish the field with `is_shown_in_rest()`.',
			'body'    => 'The block editor asks in the `edit` context, so a panel that edits the field is unaffected. To publish the field to everyone again, return this from `is_shown_in_rest()`:'
				. "\n\n"
				. '```php'
				. "\n"
				. 'array( \'schema\' => array( \'context\' => array( \'view\', \'edit\' ) ) )'
				. "\n"
				. '```',
			'modules' => array( 'fields' ),
		),
		array(
			'title'   => 'A user field is not set by the user it is on',
			'summary' => 'The default `can_edit()` of a user field now refuses a user who edits their own record, without `edit_users`. Override it for a field that users fill in themselves.',
			'do'      => 'Override `can_edit()` on a field that users fill in themselves, such as a bio.',
			'body'    => '```php'
				. "\n"
				. 'public function can_edit( int $object_id, int $user_id ): bool {'
				. "\n"
				. '    return user_can( $user_id, \'edit_user\', $object_id );'
				. "\n"
				. '}'
				. "\n"
				. '```'
				. "\n\n"
				. 'A `can_edit()` that already added `&& current_user_can( \'edit_users\' )` keeps working. The extra condition can go.',
			'modules' => array( 'fields' ),
		),
		array(
			'title'   => 'Editing checks on a field and a meta box take the user',
			'summary' => '`can_edit()` on a field and on a meta box now takes `int $user_id` as a second parameter. Every override must add it, or PHP refuses the class.',
			'do'      => 'Add `int $user_id` to every `can_edit()` override, and ask `user_can()` about it.',
			'body'    => 'Without the parameter, PHP refuses the class on load.'
				. "\n\n"
				. '```php'
				. "\n"
				. '// Before'
				. "\n"
				. 'public function can_edit( int $object_id ): bool {'
				. "\n"
				. '    return parent::can_edit( $object_id ) && current_user_can( \'manage_options\' );'
				. "\n"
				. '}'
				. "\n\n"
				. '// After'
				. "\n"
				. 'public function can_edit( int $object_id, int $user_id ): bool {'
				. "\n"
				. '    return parent::can_edit( $object_id, $user_id ) && user_can( $user_id, \'manage_options\' );'
				. "\n"
				. '}'
				. "\n"
				. '```'
				. "\n\n"
				. 'A call from your own code passes the user: `$field->can_edit( $post_id, get_current_user_id() )`.',
			'modules' => array( 'fields', 'meta-boxes' ),
		),
		array(
			'title'   => 'An admin page nonce has its own field',
			'summary' => 'An admin page now reads its nonce from `{slug}_page_nonce` and not from `_wpnonce`. A form that calls `wp_nonce_field( $nonce )` must pass the field name too, or the page refuses every submit.',
			'do'      => 'Pass `nonce_name` to your template and to `wp_nonce_field()`.',
			'body'    => '- **In each page\'s `render()`,** pass `\'nonce_name\' => $this->get_nonce_field_name(),`.'
				. "\n"
				. '- **In the template,** call `wp_nonce_field( $nonce, $nonce_name );`.'
				. "\n"
				. '- **A form that calls `$this->nonce_field()`** needs no change.',
			'modules' => array( 'admin-pages' ),
		),
		array(
			'title'   => 'The license moved into each copied file docblock',
			'summary' => 'Copied files now carry their SPDX license inside the file docblock, so `Squiz.Commenting.FileComment` passes. You can remove a `WrongStyle` exclusion from your `phpcs.xml`.',
			'affects' => 'you edited a copied file, or your `phpcs.xml` is from 0.4.0 or 0.5.0',
			'do'      => 'Move the license lines into the docblock of each edited copied file, and delete the `WrongStyle` exclusion from `phpcs.xml`.',
			'body'    => '- **`wp zt update` keeps an edited copied file** and lists it as conflicted. Move its three license lines into its docblock, or take the new file with `wp zt update --force`.'
				. "\n"
				. '- **`init` never rewrites `phpcs.xml`,** so delete the `Squiz.Commenting.FileComment.WrongStyle` exclusion yourself.',
		),
		array(
			'title'   => 'A dotted string path always splits in Arr and Options',
			'summary' => '`Arr::get()` and `has()` no longer try a string path as a literal key first. Reach a key with a dot in its name with an array path: `Arr::get( $data, array( \'acme.version\' ) )`.',
			'affects' => 'you read a key with a dot in its name through `Arr` or `Options`',
			'do'      => 'Reach a key with a dot in its name with an array path, as in `Arr::get( $data, array( \'acme.version\' ) )`.',
			'body'    => 'A dot in a string path always means one level down, in `get()`, `has()`, `set()`, `forget()` and `pluck()`. `Options` takes only a string, so `get( \'acme.version\' )` reads `[\'acme\'][\'version\']`. Rename a stored top-level key with a dot, or read it with `get_option()`.',
			'modules' => array( 'options' ),
		),
		array(
			'title'   => 'A network activation sets up one site and the others on their first request',
			'summary' => 'On a network, `activate()` now runs at activation only for the site where it happens. Every other site runs it on its first request afterwards, so it can run on a front-end request.',
			'affects' => 'your plugin is network-activated',
			'do'      => 'Make `activate()` safe on a front-end request: no redirect, and no wp-admin assumed.',
			'body'    => '- **Load `wp-admin/includes/upgrade.php` before `dbDelta()`.**'
				. "\n"
				. '- **Another site is not set up when activation ends.** Wait before you read its tables, or call `activate_site( $site_id )` first.'
				. "\n"
				. '- **A failure on a first request** is a warning under `WP_DEBUG`. The module retries about ten minutes later.'
				. "\n"
				. '- **Deactivation is unchanged,** and skips a network over `wp_is_large_network()`.',
		),
		array(
			'title'   => 'An update handler can return null for not now',
			'summary' => '`UpdateHandler::update()` may return `null`. Nothing failed and no notice shows, but the module does not record the version. It tries again once the lock time has passed.',
			'affects' => 'your `UpdateHandler` calls `Migrations::run_pending()`',
			'do'      => 'Return `null` from `update()` when `run_pending()` returns `false`.',
			'body'    => '```php'
				. "\n"
				. 'if ( ! $this->with( Migrations::class )->run_pending() ) {'
				. "\n"
				. '    return null;'
				. "\n"
				. '}'
				. "\n"
				. '```'
				. "\n\n"
				. 'The module tries again once `get_lock_duration()` has passed. A failure recorded earlier stays on screen until an attempt returns `true`. Widen the return type to `bool|\\WP_Error|null` only if the override returns `null`.',
		),
		array(
			'title'   => 'The loaded hook and two filters keep the slug as written',
			'summary' => 'A plugin whose slug has a dash renames its `{slug}_loaded` hook key, and its listeners on `{slug}_cron_check_schedules` and `{slug}_file_transients_enabled`.',
			'affects' => 'your slug has a dash',
			'do'      => 'Rename the `{slug}_loaded` hook key, the listeners on it and on the two filters, and the test hook key.',
			'body'    => 'A plugin slugged `acme-plugin` fires `acme-plugin_loaded`, not `acme_plugin_loaded`.'
				. "\n\n"
				. '- **In `bootstrap.php`,** rename `\'acme_plugin_loaded\'` to `\'acme-plugin_loaded\'`. A module under the old key is never built.'
				. "\n"
				. '- **In `tests/php/Support/TestCase.php`,** rename the test hook key to `\'acme-plugin-test_loaded\'`. This undoes [The generated test case names a hook nothing fires](#the-generated-test-case-names-a-hook-nothing-fires) from 0.5.0.',
		),
		array(
			'title'   => 'An update handler also runs under WP-CLI',
			'summary' => 'Change your update handler\'s `bootstrap.php` hook key from `\'admin_init\'` to `\'admin_init|cli_init\'`.',
			'affects' => 'you have an update handler listed under `admin_init`',
			'do'      => 'Change its hook key in `bootstrap.php` to `\'admin_init|cli_init\'`.',
			'body'    => 'WP-CLI never fires `admin_init`. A hook key can name several hooks joined by `|`, and the plugin builds the module on whichever fires first. `wp zt make update-handler` writes this key.',
		),
		array(
			'title'   => 'Declaring after run and configuring a built module now throw',
			'summary' => 'Move any `declare()`, `declare_multiple()` or `configure()` call that comes after `run()` to before it.',
			'affects' => 'you call `declare()`, `declare_multiple()` or `configure()` after `run()`',
			'do'      => 'Move those calls to `bootstrap.php`, or to before `run()`.',
			'body'    => 'Both `declare()` and `declare_multiple()` throw a `LogicException` once `run()` has run. `configure()` throws for a module that is already built.',
		),
		array(
			'title'   => 'Set the migration threshold without subclassing',
			'summary' => 'Call `Migrations::set_stale_run_threshold()` in `bootstrap.php` instead of overriding `get_stale_run_threshold()` in a subclass.',
			'affects' => 'you subclass `Migrations` to change its threshold',
			'do'      => 'Delete the subclass, and set the threshold in the module configurator.',
			'body'    => 'A subclass breaks `get( Migrations::class )`, the migrations commands and `wp zt migrations squash`.'
				. "\n\n"
				. '```php'
				. "\n"
				. 'Migrations::class => static fn ( Migrations $m ) => $m->set_stale_run_threshold( 20 * MINUTE_IN_SECONDS ),'
				. "\n"
				. '```',
			'modules' => array( 'migrations' ),
		),
		array(
			'title'   => 'A resumed migration run checks for renames',
			'summary' => '`maybe_resume_interrupted_run()` now refuses a pending migration that looks like a rename of one that already ran.',
			'affects' => 'you rename migration files',
			'do'      => 'If the resume throws `RenamedMigrationException`, fix the file name, or run `wp {slug} migrations run --force`.',
			'body'    => 'The resume now checks for a rename, like any other run.',
			'modules' => array( 'migrations' ),
		),
		array(
			'title'   => 'Cookie names are checked',
			'summary' => '`Cookie` throws `InvalidArgumentException` for a name with anything other than letters, digits, `_` and `-`.',
			'do'      => 'Rename a cookie with any other character, and keep each flash under 64 KB.',
			'body'    => 'A cookie already stored under such a name is no longer read. A flash over 64 KB is refused with a notice and stores nothing. Store the data elsewhere and flash its identifier.',
			'modules' => array( 'cookie' ),
		),
		array(
			'title'   => 'Fields keep backslashes and return their default',
			'summary' => '`Fields::set()` now stores backslashes as given, and `Fields::get()` returns the field\'s default when nothing is stored.',
			'do'      => 'Remove slashing you added by hand, and state `items` on an array field shown in REST.',
			'body'    => '- **`set()` stores `C:\\temp` as written.** Slashing you added by hand now keeps the extra slashes.'
				. "\n"
				. '- **`get()` returns `default_value()`** when nothing is stored and you pass no fallback.'
				. "\n"
				. '- **An array field shown in REST must state `items`.** Discovery throws without it.'
				. "\n"
				. '- **A field WordPress refuses to register is protected.** `Fields` refuses to write it.',
			'modules' => array( 'fields' ),
		),
		array(
			'title'   => 'Duplicates and class rules and args parameters are checked',
			'summary' => 'A `Distinct` list refuses items that match once cleaned, a class rule is held to the property limits, and a typed `args()` parameter is validated.',
			'do'      => 'Check lists with `Distinct`, class rules that state a limit, and typed `args()` parameters.',
			'body'    => '- **A list with `Distinct`** refuses items that become equal once cast or cleaned. `?ids=5,05` is refused.'
				. "\n"
				. '- **A `#[Rule]` on a `Structure` class** throws for a keyword WordPress does not check on objects, such as `maxLength`. It throws too when two class rules state one keyword. Move the limit to a property, or merge the rules.'
				. "\n"
				. '- **A parameter stated only in `args()`** is checked against its schema when it has a `type`. Give it a `validate_callback` to check it yourself.',
			'modules' => array( 'validation' ),
		),
		array(
			'title'   => 'An AJAX error is one object',
			'summary' => 'An AJAX action\'s error now arrives as `data: { code, message, … }`, not as a list. JavaScript that reads `data[0]` needs `data.code` and `data.message`.',
			'do'      => 'Read `response.data.code` and `response.data.message` in your JavaScript.',
			'body'    => 'The error\'s data joins the object, except its `status`:'
				. "\n\n"
				. '```json'
				. "\n"
				. '{"success":false,"data":{"code":"slug_taken","message":"That slug is taken.","field":"slug"}}'
				. "\n"
				. '```',
			'modules' => array( 'ajax' ),
		),
		array(
			'title'   => 'Property takes no description',
			'summary' => '`#[Property]` no longer takes a description, and one passed to it throws. Describe a route\'s parameters in `args()` and an ability\'s input in `input_schema()`.',
			'affects' => 'a `#[Property]` in your code passes a description',
			'do'      => 'Move each description into `args()` or `input_schema()`, or into a docblock where nothing publishes it.',
			'body'    => 'An attribute cannot call `__()`, so a description there was never translated. Now it lives in the schema alone:'
				. "\n\n"
				. '```php'
				. "\n"
				. '#[Property]'
				. "\n"
				. 'public int $order_id;'
				. "\n\n"
				. 'public function input_schema(): array {'
				. "\n"
				. '    return array('
				. "\n"
				. '        \'properties\' => array('
				. "\n"
				. '            \'order_id\' => array( \'description\' => __( \'The order to cancel.\', \'acme\' ) ),'
				. "\n"
				. '        ),'
				. "\n"
				. '    );'
				. "\n"
				. '}'
				. "\n"
				. '```'
				. "\n\n"
				. 'A route\'s `args()` takes the same entry without the `properties` level. An AJAX action and a `parse()` target publish no schema, so a description there was read by nobody: keep it as a docblock on the property. A rule beside the attribute declares the property alone, so `#[Property( \'…\' ), Email]` becomes `#[Email]`.',
			'modules' => array( 'validation' ),
		),
	),
	'0.5.0' => array(
		array(
			'title'   => 'Rules run after the permission check',
			'summary' => 'A rule\'s `check()` now runs only once the caller is allowed in, and a route\'s `permission_check()` can read `$this`: move any decision made on `$request` there.',
			'do'      => 'Decide on `$this` in a route\'s `permission_check()`, and update tests that expect a rule\'s 400 from a caller without permission.',
			'body'    => 'A call is checked in this order: schema and `sanitize()`, your permission check, `check()`, `handle()`. An AJAX action\'s nonce check follows the permission check.'
				. "\n\n"
				. '- **`$request[\'ids\']` is the value as sent,** `"1,2"` for `?ids=1,2`. `$this->ids` is cast as `handle()` sees it.'
				. "\n"
				. '- **A refused caller gets a 401 or 403** where a rule answered with a 400. A value of the wrong type is still a 400.'
				. "\n"
				. '- **A `check()` on an `int`, `float` or `bool` property gets the value cast.** A check typed `string` there fails. So does one testing `is_string()`.'
				. "\n"
				. '- **`sanitize()` must be a pure clean.** Move lookups into `check()`. In debug mode, a `sanitize()` that queries the database or makes a request throws.'
				. "\n"
				. '- **A rule typed for less than its schema accepts** refuses the value with a 400. A callback that cannot be called throws, naming the property.'
				. "\n"
				. '- **A `validate_callback` in `args()`** replaces only the schema check. Rules still run.',
			'modules' => array( 'rest-api', 'ajax', 'abilities' ),
		),
		array(
			'title'   => 'An AJAX action has the same methods as a route and an ability',
			'summary' => 'In an AJAX action, rename `capability_check()` to `permission_check()` and `allow_not_privileged()` to `is_public()`, and have `handle()` return its result instead of calling `wp_send_json_success()`.',
			'do'      => 'In each AJAX action, rename two methods and have `handle()` return its result.',
			'body'    => '- **`capability_check()` becomes `permission_check()`.** It may also return a `WP_Error`, whose message is sent with its `status`, or 403.'
				. "\n"
				. '- **`allow_not_privileged()` becomes `is_public()`.**'
				. "\n"
				. '- **Declare `handle(): mixed` and return the data,** sent as `{"success":true,"data":…}`. Return a `WP_Error` for a failure, sent with its `status`, or 500. `: void` no longer fits.'
				. "\n"
				. '- **`get_slug()` becomes `get_name()`,** and `Ajax::get_slug_of()` becomes `get_name_of()`.'
				. "\n"
				. '- **A route\'s `schema()` is optional.**',
			'modules' => array( 'ajax', 'rest-api' ),
		),
		array(
			'title'   => 'A URL token matches only what its property can hold',
			'summary' => 'A route token bound to an `int` now matches digits only, and one bound to a backed enum only its cases: anything else is a 404 rather than a 400.',
			'do'      => 'Expect a 404 where a token does not fit, and check routes with overlapping patterns.',
			'body'    => 'A `{id}` bound to `public int $id` matches `-?\\d+`. A token bound to a backed enum matches only its cases. Routes register fewest open tokens first.'
				. "\n\n"
				. '- **A client or test expecting a 400 for `/widgets/abc`** gets WordPress\'s `rest_no_route` 404.'
				. "\n"
				. '- **Overlapping patterns** such as `/widgets/{slug}` and `/widgets/special` may reach a different handler. Check that the narrower one wins.',
			'modules' => array( 'rest-api' ),
		),
		array(
			'title'   => 'A field asks about the object it is stored on',
			'summary' => 'A field\'s `can_edit()` now asks `edit_term`, `edit_user` or `edit_comment` for a field on one of those, not `edit_post`; rename the parameter to `$object_id` in an override.',
			'affects' => 'you have a term, user or comment field, or override `can_edit()`',
			'do'      => 'Rename the parameter to `$object_id` in each `can_edit()` override, and re-check fields you restricted.',
			'body'    => 'Only a call by name, or a body using `$post_id`, needs the rename. A role that can edit the term, user or comment may now save its field. Check any field you restricted by relying on the old answer.',
			'modules' => array( 'fields' ),
		),
		array(
			'title'   => 'Cookie encrypted methods are gone and older cookies read as absent',
			'summary' => '`Cookie::set()` and `get()` now take and return any value, so rename `set_encrypted()`/`get_encrypted()` calls to them; a cookie set with 0.4 reads as absent until it is set again.',
			'do'      => 'Rename `set_encrypted()` and `get_encrypted()` calls to `set()` and `get()`.',
			'body'    => 'A string you stored with `set()` comes back as the same string. Each cookie is encrypted with a key of its own, so every older cookie resets once. A flash set just before the update is lost.',
			'modules' => array( 'cookie' ),
		),
		array(
			'title'   => 'Blocks generated with your slug as their text domain',
			'summary' => 'If your text domain is not your plugin slug, a block `wp zt make block` wrote before 0.5.0 translates under the slug; change it to your text domain in its `block.json` and editor script.',
			'affects' => 'your text domain differs from your slug, and `wp zt make block` wrote a block',
			'do'      => 'In each block under `src/blocks/`, set your text domain in `block.json` and in each `__()`.',
			'body'    => '- **`block.json`:** set `"textdomain"`.'
				. "\n"
				. '- **`edit.js` or `edit.tsx`:** set the second argument of each `__()`.',
			'modules' => array( 'blocks' ),
		),
		array(
			'title'   => 'The generated test case names a hook nothing fires',
			'summary' => 'In `tests/php/Support/TestCase.php`, rename the hook key `\'{slug}-test_loaded\'` to the underscored `\'{slug_with_underscores}_test_loaded\'`, or the modules under it never boot in a test that calls `run()`.',
			'affects' => 'your test case came from `wp zt init`',
			'do'      => 'In [`tests/php/Support/TestCase.php`](testing.md), rename the test hook key to your slug with every dash an underscore, then `_test_loaded`.',
			'body'    => '`wp zt init` wrote `\'acme-plugin-test_loaded\'`, but the test plugin fires `acme_plugin_test_loaded`. A test that only calls `get()` never notices. One that calls `run()` boots none of the modules under the key.',
		),
		array(
			'title'   => 'A drain of every queue reads the whole table',
			'summary' => 'Add the queue table\'s new `available` index with a migration, or `process()` without a queue name reads every row to find the next job.',
			'do'      => 'Add the `available` index to your queue table with a migration.',
			'body'    => 'Run `wp zt make migration add-queue-index`. Give its `up()` the `CREATE TABLE` from your `*-create-queue-table.php` migration, with this line added under `KEY claim`:'
				. "\n\n"
				. '```'
				. "\n"
				. 'KEY available (status,available_at),'
				. "\n"
				. '```'
				. "\n\n"
				. 'Pass it to `$this->db_delta()` as that migration does, then run your migrations.',
			'modules' => array( 'queue' ),
		),
		array(
			'title'   => 'A nested admin page needs its folder page',
			'summary' => 'An admin page nested by its folder now throws a `DiscoveryException` when the folder has no page of its own: add `index.php` in it, or `<folder>.php` beside it, or return `parent()`.',
			'do'      => 'Add the folder\'s own page, as `index.php` inside it or `<folder>.php` beside it, or return a `parent()` from the page.',
			'body'    => 'A page in `resources/admin-pages/reports/` nests under the page for `reports`. The exception names the page and the missing parent.',
			'modules' => array( 'admin-pages' ),
		),
		array(
			'title'   => 'A page CSS class for another page matches its body class',
			'summary' => '`get_page_css_classname( \'settings\' )` now returns `{base}--{plugin-slug}-settings`, the class on that page\'s `<body>`, so a stylesheet written for the old `{base}--settings` stops matching.',
			'do'      => 'Change any selector that used `{base}--settings` to the form with the plugin slug.',
			'body'    => 'A call with no argument is unchanged.',
			'modules' => array( 'admin-pages' ),
		),
		array(
			'title'   => 'A meta box skips fields its user may not write',
			'summary' => 'A meta box now saves only the declared fields the current user may write (the field\'s `can_edit()`), and skips the others without a message.',
			'do'      => 'If a field stops saving for some users, widen its `can_edit()`. Or move it to a box only the right users see.',
			'body'    => 'The box asks WordPress\'s `edit_{type}_meta` question for each field before it saves.',
			'modules' => array( 'meta-boxes' ),
		),
		array(
			'title'   => 'Queue retry fails when nothing can answer',
			'summary' => 'Add `--yes` to any `wp {slug} queue retry` line run from cron or CI: with no id, no `--yes` and no answer to read, it now exits with an error instead of retrying nothing and exiting 0.',
			'do'      => 'Add `--yes` to every `wp {slug} queue retry` line run from cron or CI.',
			'body'    => 'Retrying every failed job asks first. With no input to answer, as in a crontab, the command exits non-zero. Retrying one job by id is unchanged.',
			'modules' => array( 'queue' ),
		),
		array(
			'title'   => 'Switched-off schedules and oversized options',
			'summary' => 'A cron schedule whose `is_enabled()` is false is no longer armed or run by name, and an Options row over core\'s autoload size limit now stays off autoload.',
			'do'      => 'Check code that arms or runs a switched-off schedule by name, and code that expects a large option to autoload.',
			'body'    => '- **A switched-off schedule** is skipped by `schedule()` and `run_now()`, and `unschedule_all()` clears it too.'
				. "\n"
				. '- **An option row over WordPress\'s autoload size limit** is saved with autoload off. Reading it costs a query on first use.',
			'modules' => array( 'cron', 'options' ),
		),
	),
	'0.4.0' => array(
		array(
			'title'   => 'Debug mode is on by default on a local site',
			'summary' => 'Without its `{SLUG}_DEBUG` constant, your plugin\'s debug mode is now on for a local site (wp-env, Local, `localhost`, `*.test`); `wp zt debug off` turns it off.',
			'body'    => 'A constant you define in `wp-config.php` still decides, either way. Without one, `$plugin->is_plugin_debug()` follows the site: on where WordPress\'s environment type is `local` or `development`, or the address is `localhost`, `127.0.0.1`, `::1` or a name under `.localhost` or `.test`. A real domain never counts, so `.local` and `.dev` sites stay off.' . "\n\n"
				. '- **What changes on your development site:** anything gated on `is_plugin_debug()` now runs there, yours and the toolkit\'s: the [`icons-library`](modules/icons-library/) module checks every SVG against WordPress\'s sanitizer, and every module that loads files from a folder refuses a folder whose name ends like one of those files (`reports.php/`), naming it.' . "\n"
				. '- **To keep it off locally,** run [`wp zt debug off`](commands/debug.md), which now writes the constant as `false` on such a site rather than removing it.' . "\n"
				. '- **To see what decided it,** run [`wp zt doctor`](commands/doctor.md): its summary names the constant, the environment type or the address.',
		),
	),
	'0.3.0' => array(
		array(
			'title'   => 'Cookies set before the update read as absent',
			'summary' => 'Every cookie is now encrypted, so one your plugin set with 0.2 reads as absent until the next `set()` replaces it.',
			'body'    => 'In [`Cookie`](modules/cookie/), `set()`, `get()` and `has()` now work the way `set_encrypted()` and `get_encrypted()` always did. What to check:' . "\n\n"
				. '- **Long-lived cookies reset once.** A `seen_tour` flag, a dismissed notice or a saved preference comes back for every visitor after the update. If that matters, rewrite them while people still have the old value, or accept the one reset.' . "\n"
				. '- **JavaScript can\'t read them.** It couldn\'t before either, since every cookie was already `HttpOnly`. If a script needs a value, put it in the page with `wp_add_inline_script()`.' . "\n"
				. '- **`set()` refuses a value over `Cookie::MAX_COOKIE_BYTES`.** Encryption makes a value about a third longer, so a string close to the old limit may no longer fit.',
			'modules' => array( 'cookie' ),
		),
		array(
			'title'   => 'Renamed and removed commands',
			'summary' => '`wp zt overwrite` is now `add --force`, `make update` is `make update-handler`, `make entry` and `make shared` are `make script`, and `wp zt tests` is part of `init`.',
			'body'    => '| 0.2 | 0.3 |' . "\n"
				. '| --- | --- |' . "\n"
				. '| `wp zt overwrite <module>` | [`wp zt add <module> --force`](commands/add.md) |' . "\n"
				. '| `wp zt make update <name>` | [`wp zt make update-handler <name>`](commands/make-update-handler.md) |' . "\n"
				. '| `wp zt make entry <name>` | [`wp zt make script <name>`](commands/make-script.md) |' . "\n"
				. '| `wp zt make shared <name>` | [`wp zt make script <name> --shared`](commands/make-script.md) |' . "\n"
				. '| `wp zt tests` | Part of [`wp zt init`](commands/init.md) |' . "\n\n"
				. 'Update any script, CI step or notes that call the old names. Generated files land where they did before, and `enqueue_entry()` and `enqueue_shared()` are unchanged.',
		),
		array(
			'title'   => 'Files an earlier release generated need a fix',
			'summary' => 'A `tests/phpunit.xml.dist` written by `wp zt tests`, and blocks written by `make block --js`, need fixing by hand.',
			'body'    => '- **`tests/phpunit.xml.dist`, if `wp zt tests` wrote it.** PHPUnit refuses to load it, because an XML comment can\'t contain `--`. In the comment near the top, change `tests/php/bootstrap.php -- the` to `tests/php/bootstrap.php: the`.' . "\n"
				. '- **Blocks written by `wp zt make block --js`.** Their `.js` files contain TypeScript (`import type`, `interface`, type annotations), so the build fails on them. Remove the types by hand, or delete the block and generate it again.',
		),
	),
);
