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
 * `wp zt update` prints the ones a plugin needs, and the Upgrading page is built
 * from the same list, so the two cannot disagree. Keyed by release, newest
 * first. A release with nothing to do by hand has no entry.
 *
 * Each note has:
 *
 * - `title`: the heading on the Upgrading page.
 * - `summary`: one line of plain text, which is all `update` prints. It must
 *   make sense alone, since a terminal shows nothing else.
 * - `body`: markdown for the page, under the summary. It never repeats it.
 * - `modules` (optional): the note concerns only a plugin that has one of these
 *   modules, by `wp zt add` name. Left out, every plugin gets it.
 *
 * Plain data, like `registry.php`, so reading it loads nothing.
 *
 * @rationale
 * A release ships its own notes and every earlier one's, because the `update`
 * that runs after `composer update` is the new release's code. A note added to
 * a later release would never reach the plugin crossing the one it is about.
 *
 * @return array<string, array<int, array{title: string, summary: string, body: string, modules?: string[]}>>
 */
return array(
	'0.6.0' => array(
		array(
			'title'   => 'Names your plugin builds join its slug with `_`',
			'summary' => '`get_namespaced_name()` now joins your slug and a local name with `_` (`acme_sync`, not `acme-sync`), so AJAX actions, admin page slugs, cron hooks, script handles, transient keys, meta box and Site Health ids and the log hook all change; run `wp zt add assets --force` and rebuild, and move anything that names one by hand.',
			'body'    => 'A slug may contain dashes, so joining it to a name with a dash let two plugins build one name: `acme` + `pro-sync` and `acme-pro` + `sync` were both `acme-pro-sync`. The default separator is now `_`, which no slug holds. Option names, REST namespaces, abilities and WP-CLI commands already used their own separator and do not change. What to check:' . "\n\n"
				. '- **Rebuild your scripts with a fresh configuration.** Run `wp zt add assets --force` to refresh `webpack.config.js`, then your build: handles become `{slug}_{name}` and `{slug}_shared-{name}`. Until then the module refuses the old manifest and says so. Code naming a handle as a string, in PHP or in another plugin\'s dependencies, needs the new one.' . "\n"
				. '- **AJAX actions are `{slug}_{name}`.** JavaScript that writes the action name out instead of reading it from PHP sends one nothing answers.' . "\n"
				. '- **Admin pages are `?page={slug}_{name}`.** Links from `get_page_url()` follow; a hand-written link, a bookmark or an e2e test does not. The page\'s body class becomes `{base}--{slug}_{name}`, and each user\'s screen options and meta box arrangement for it start over once.' . "\n"
				. '- **Cron events are scheduled again under `{slug}_{name}`.** The event under the old name keeps firing a hook nothing listens to: delete each with `wp cron event delete {slug}-{name}`.' . "\n"
				. '- **Transients are stored under new keys.** The old ones are no longer read; one stored with no expiry stays loaded on every request until you delete it with `wp transient delete {slug}-{key}`.' . "\n"
				. '- **The log action is `{slug}_log`.** A listener of your own on `{slug}-log` hears nothing.' . "\n"
				. '- **A hook you compose with `get_namespaced_name()`** changes too, and anything listening to it by its old name needs the new one. Pass `\'-\'` as the second argument to keep a name as it was.',
		),
		array(
			'title'   => 'File transients live in wp-content',
			'summary' => '`FileTransients` now keeps its PHP files in `wp-content/{slug}/protected/cache/` (one folder per site on multisite), served by OPcache as before; values stored in uploads are no longer read, and wordpress.org may refuse a plugin that writes there.',
			'body'    => 'The files were in the private folder in uploads, which is gone (see [Private files are replaced by protected files](#private-files-are-replaced-by-protected-files)). They are still PHP files that OPcache keeps in memory, now named by the MD5 of the key, and the module still needs OPcache. What to check:' . "\n\n"
				. '- **Nothing to migrate.** The first `get()` after the update is a miss and the value is built again. The old files go when you delete the private folder in uploads.' . "\n"
				. '- **wordpress.org accepts a plugin writing to wp-content outside uploads only when it needs to,** such as a caching, backup or migration plugin. If yours is listed there and is not one, its review may refuse the module.' . "\n"
				. '- **The web server needs write access to `wp-content/{slug}/`.** Where it has none, `is_available()` is false and `get_unavailable_reason()` says so.' . "\n"
				. '- **The values are not encrypted,** and anything else that can write the folder can run code through it: keep secrets out of it.',
			'modules' => array( 'file-transients' ),
		),
		array(
			'title'   => 'Debug mode no longer follows the site\'s address',
			'summary' => 'Without its `{SLUG}_DEBUG` constant, plugin debug mode is now on only where the environment type is `local` or `development`; a site at `localhost` or `*.test` without that type has it off.',
			'body'    => 'Debug mode used to turn on for a site whose address was `localhost`, `127.0.0.1`, `::1` or under `.localhost` or `.test`. Where `WP_HOME` is built from the request\'s host, as some hosts configure it, a visitor sending one of those names got debug mode on a live site. Only the constant and WordPress\'s environment type decide now. wp-env and Local set the type, so nothing changes there. What to check:' . "\n\n"
				. '- **A local site you set up by hand** gets debug mode back with `define( \'WP_ENVIRONMENT_TYPE\', \'local\' );` in `wp-config.php`, or with `wp zt debug on`.',
		),
		array(
			'title'   => 'A transient says how long it lives',
			'summary' => '`Transients::set()` and `remember()`, and the same pair on `FileTransients`, now require their `$ttl`: a call without one fails until you add it, `0` included if no expiry is what you meant.',
			'body'    => 'The `$ttl` defaulted to `0`, no expiry. WordPress keeps such a transient as an option loaded on every request, whatever its size, so a key built from what a request sent grew that load without limit, and nothing in the call said so. What to check:' . "\n\n"
				. '- **Add a `$ttl` to every `set()` and `remember()` call** that left it out. Pick a lifetime; pass `0` only for a small value under a key from a fixed set.',
			'modules' => array( 'transients', 'file-transients' ),
		),
		array(
			'title'   => 'Cookies are sealed with a new key',
			'summary' => 'The key that seals cookies and flashes is now derived from a SHA-256 of the `secure_auth` salt, so a site with a very short salt works; every cookie and flash set before reads as absent once.',
			'body'    => 'Sodium needs a key of 16 to 64 bytes, and the key came from the first 64 bytes of `wp_salt( \'secure_auth\' )`: on a site whose `SECURE_AUTH_KEY` and `SECURE_AUTH_SALT` were very short, every cookie call threw. The salt is now hashed to 32 bytes first, which changes the key on every site. What to check:' . "\n\n"
				. '- **Cookies and flashes set before the update read as absent**, as after a salt change: a visitor sees a notice once fewer, or is asked again.',
			'modules' => array( 'cookie' ),
		),
		array(
			'title'   => 'Private files are replaced by protected files',
			'summary' => '`Path::get_plugin_private_dir()`, `put_private_file()` and `get_private_file()` are removed: store values with `put_protected_file()`, `get_protected_file()`, `has_protected_file()` and `delete_protected_file()`, kept as PHP files in `wp-content/{slug}/protected/`, and delete `uploads/{slug}/private-*` and the `{slug}_private_folder` option once.',
			'body'    => 'Private files lived in a randomly named folder in uploads, encrypted with a key from the site\'s salts, so changing `SECURE_AUTH_KEY` made every one unreadable. Protected files depend on neither: each value is a PHP file returning it, which OPcache keeps in memory, in `wp-content/{slug}/protected/`, with one folder per site on multisite. What to change:' . "\n\n"
				. '- **Each `put_private_file( $name, $contents )` becomes `put_protected_file( $name, $value )`,** and each `get_private_file( $name )` becomes `get_protected_file( $name )`, which returns `null`, or the fallback you pass, when nothing is stored. The value may be any array, string, number, boolean or null, so a string you encoded yourself can now be the array it came from. The name is hashed into the file name, so a slash in it no longer makes a folder.' . "\n"
				. '- **Write again anything you need to keep.** The files written before are not read, and nothing converts them.' . "\n"
				. '- **Delete the old folder and its option once:** `wp-content/uploads/{slug}/private-*/` and `wp option delete {slug}_private_folder`. File transients kept their values in that folder too.' . "\n"
				. '- **For a file of your own, such as an export,** `get_plugin_protected_dir()` gives the folder. Its `.htaccess` refuses every request on Apache only; nginx serves a file there unless it is PHP that exits on its own, as protected files do.' . "\n"
				. '- **The values are not encrypted.** Anyone who can read the server\'s files can read them, and anything else that can write the folder can run code through it. Keep secrets such as API keys elsewhere.' . "\n"
				. '- **wordpress.org accepts a plugin writing to wp-content outside uploads only when it needs to,** such as a caching, backup or migration plugin. If yours is listed there and is not one, its review may refuse protected files.',
			'modules' => array( 'path' ),
		),
		array(
			'title'   => 'An upload is read from the uploaded files alone',
			'summary' => 'A file property is now filled only from a real upload, and an `UploadedFile` PHP did not receive reads as not uploaded: a parameter shaped like an upload no longer gets through.',
			'body'    => 'A file property on a route or an AJAX action used to take an ordinary parameter of the same name when no file was uploaded, and an array shaped like an upload became an `UploadedFile` whose `is_ok()` said yes, pointing at any path on the server. A handler reading `tmp_name`, or passing the file to `media_handle_sideload()`, read or moved a file the caller chose. Sent as plain text, the parameter was a fatal error before your permission check. What changes:' . "\n\n"
				. '- **A file property is filled from the uploads only.** A parameter of the same name is ignored on routes and AJAX actions alike.' . "\n"
				. '- **`is_ok()` asks PHP whether the file arrived in this request.** An entry PHP did not receive reads as `No file was uploaded.`, and `store()` refuses it.' . "\n"
				. '- **A value that is not an upload is refused at its path** (`image must be an uploaded file.`) rather than ending the request.' . "\n"
				. '- **Keep a file with `store()`,** which WordPress checks again. If you hand `to_array()` to the sideload functions instead, ask `is_ok()` first.',
			'modules' => array( 'request', 'rest-api', 'ajax' ),
		),
		array(
			'title'   => 'A schema stated below a map or a list is enforced',
			'summary' => 'What `args()`, `input_schema()` or the overrides state inside a map or a list is now checked: a map that states `properties`, `required` or `additionalProperties: false` refuses any other shape.',
			'body'    => 'A [`MapOf`](modules/validation/map-of.md) property used to check only its declared value type. The `properties`, `patternProperties`, `additionalProperties` and `required` you stated over it were published but not checked, and a `\'mixed\'` value ignored any schema stated for it. Both are now enforced the way `rest_validate_value_from_schema()` enforces them, and a wrong shape is a 400 before the permission check. What to check:' . "\n\n"
				. '- **Read what each `args()`, `input_schema()` and `parse()` override states for a map or a list.** A value it was silently accepting is now refused: a key `additionalProperties: false` leaves out, a missing key `required` names, or an entry of the wrong type. Each is reported at its own path, such as `skin.foo`.' . "\n"
				. '- **A `\'mixed\'` item or value with a stated schema is checked against it whole.** WordPress reports the first problem it finds in its own words, such as `skin.manifest[foo] is not of type string.`, keyed at the `\'mixed\'` value\'s path. It is still kept as sent: nothing casts it.' . "\n"
				. '- **An `Each` rule on a `\'mixed\'` value now runs.** Up to 0.5.0 its `check()` and `sanitize()` never ran, and only its schema keywords applied. Check that a rule you put there does what it says.' . "\n"
				. '- **A schema stated for one key narrows the declared value type.** On `#[MapOf( \'string\' )]`, `\'a\' => array( \'maxLength\' => 3 )` still refuses a number, and needs no `type` of its own.' . "\n"
				. '- **A type stated for an entry or an item that its declaration does not allow now throws**, naming the property, as the route or ability is registered, or when `parse()` or `validate()` is called: `\'type\' => \'integer\'` for a key of `#[MapOf( \'string\' )]`. A stated type may narrow the declared one, such as `object` for `\'mixed\'`, never change it.' . "\n"
				. '- **A route parameter whose default its stated schema refuses now throws in debug mode**, as the route registers. WordPress checks a default as if it were sent, so `public array $meta = array();` with a stated `required` key refuses every request that leaves `meta` out. For "optional, but complete when sent", declare `public ?array $meta = null;`.' . "\n"
				. '- **A key a `Keys` rule cleans is matched as cleaned.** Name it in `properties` the way `handle()` sees it: with a lowercasing rule, `speed` holds `Speed` too.' . "\n"
				. '- **Of two `patternProperties` a key matches, the first decides**, as in WordPress.' . "\n"
				. '- **A `validate_callback` in `args()` that only ran `rest_validate_value_from_schema()` on the stated schema can go.** The declarations now do the same check.',
			'modules' => array( 'validation' ),
		),
		array(
			'title'   => 'Update and migration runs take a real lock',
			'summary' => 'Two requests can no longer run an `UpdateHandler` or `run_pending()` at once; the update check now runs only for a logged-in user or under WP-CLI, and `run_pending()` returns false when another run holds the lock.',
			'body'    => 'An `UpdateHandler` guarded its work with a transient, and `Migrations::run_pending()` with nothing, so two requests arriving together after a release could both run the same update or the same migration. Both now hold a lock that the database gives to one request only, through the new `$plugin->with_lock()`. What to check:' . "\n\n"
				. '- **Run `wp zt update`.** The lock is a new kernel class, `Lock`, which the updated `Migrations` needs.' . "\n"
				. '- **The update check skips logged-out requests.** `admin_init` also fires for a visitor\'s request to `admin-ajax.php` and `admin-post.php`, which used to carry the update. It now runs on the next request from a logged-in user, or from WP-CLI. The failure notice shows only to a user who can `manage_options`.' . "\n"
				. '- **An `UpdateHandler` that keeps its version elsewhere overrides `forget_recorded_version()` too.** The check reads the version again once it holds the lock, and that method makes the read reach the database. For a version kept in an `Options` group, call `reload()` on the group; see [`UpdateHandler`](modules/update-handler.md).' . "\n"
				. '- **`run_pending()` returns a bool.** `false` means another run held the lock and nothing ran here; that run does the work. `wp {slug} migrations run` says so and exits non-zero.' . "\n"
				. '- **`get_stale_run_threshold()` now bounds a single migration.** The lock is renewed after each one, and a run whose migration outlasts it is taken over and stops with an exception. Raise it above your longest migration.',
		),
		array(
			'title'   => 'Store the plugin before running it',
			'summary' => 'In your entry file, store the plugin in the accessor before calling `run()`, and call `run()` once: a second call now throws.',
			'body'    => 'The entry file the docs showed ran the plugin and only then stored it. Running fires `{slug}_loaded`, so anything that called the accessor from there found nothing stored and started a second plugin, which fired the hook again, until PHP ran out of memory. Change the accessor to:' . "\n\n"
				. '```php' . "\n"
				. 'function acme_plugin(): Plugin {' . "\n"
				. '    static $plugin = null;' . "\n\n"
				. '    if ( null === $plugin ) {' . "\n"
				. '        // Stored first, so a call during run() gets this same plugin.' . "\n"
				. '        $plugin = ( new Plugin( __FILE__ ) )->bootstrap();' . "\n"
				. '        $plugin->run();' . "\n"
				. '    }' . "\n\n"
				. '    return $plugin;' . "\n"
				. '}' . "\n"
				. '```' . "\n\n"
				. '`run()` on a plugin that has already run now throws a `LogicException` naming the plugin, instead of binding every module\'s hook a second time.',
		),
		array(
			'title'   => 'Orphaned cron events are only the ones the module scheduled',
			'summary' => '`Cron::get_orphaned_events()` and `unschedule_orphaned()` now consider only events the module recorded scheduling, in the `{slug}_cron_events` option, rather than every event under your prefix.',
			'body'    => 'The orphan check took every event whose hook started with your slug for your own, so it reported, and `unschedule_orphaned()` cleared, events it never scheduled. The module now records each event it schedules and considers only those. What to check:' . "\n\n"
				. '- **An event the module schedules from now on is recorded** as it is scheduled, including the ones it schedules again under their new names (see "Names your plugin builds join its slug with `_`").' . "\n"
				. '- **An event scheduled before this release is not recorded, so it is not reported.** List your plugin\'s events with `wp cron event list` and delete one with nothing listening with `wp cron event delete <hook>`.' . "\n"
				. '- **`unschedule_all()` also clears every recorded event**, including one whose file is gone.',
			'modules' => array( 'cron' ),
		),
		array(
			'title'   => 'A rule\'s check sees the cleaned value',
			'summary' => 'A rule\'s `check()` now runs after every `sanitize()` and gets the value `handle()` gets, text included; a check that cleaned the text itself, or relied on seeing it as sent, needs a look.',
			'body'    => 'A `check()` used to get text exactly as it was sent, while `handle()` got it after each rule\'s `sanitize()`. A check that looked something up was then deciding about a different value: `Victim-Key` found nothing and passed, and `handle()` wrote `victim-key`. Now every rule\'s `sanitize()` runs first and each `check()` gets the result, on routes, AJAX actions, abilities and `parse()`/`validate()` alike, and a `Keys` check gets the cleaned key. The schema keywords (`Length`, `Pattern`, `Range` ...) still judge what was sent. What to check:' . "\n\n"
				. '- **A `check()` that cleaned its value before a lookup**, such as `username_exists( trim( $value ) )`, can drop that step when a `sanitize()` on the same property already does it.' . "\n"
				. '- **A `check()` that relied on seeing the text as sent** now sees it cleaned. Three spaces after `Sanitize( \'trim\' )` arrive as an empty string, which `NotBlank` still refuses.' . "\n"
				. '- **`Url` now accepts an address written without a scheme**, such as `example.com`, because WordPress cleans it to `http://example.com` before the check. `handle()` already got that form.',
			'modules' => array( 'validation' ),
		),
		array(
			'title'   => 'A value of anything reaches an ability as sent',
			'summary' => 'An ability\'s `MapOf( \'mixed\' )` or `ListOf( \'mixed\' )` value is no longer rewritten before `handle()`: text, numbers and booleans used to arrive as lists; drop any code that undid that.',
			'body'    => 'WordPress cleans an ability\'s input against its published schema, taking the first type listed that a value fits. A `\'mixed\'` value was published as `array` first, and any plain value fits a list, so `Hello, world` reached `handle()` as `[ \'Hello\', \'world\' ]` and `5` as `[ \'5\' ]`. It is now published with the plain types first, so every value arrives as it was sent. The one exception is a whole number written as a float, such as `2.0`, which arrives as `2`. What to check:' . "\n\n"
				. '- **Code that took the first item of such a list back out**, or joined it, now gets the value itself. Remove it.' . "\n"
				. '- **The published input schema lists the same types in another order.** A client comparing it as text sees a change, and nothing else does.',
			'modules' => array( 'abilities' ),
		),
		array(
			'title'   => 'A post type with its own capability type checks whose post it is',
			'summary' => 'Post types now register with `map_meta_cap` on (`has_mapped_capabilities()`), so a capability type of your own checks each post\'s author and status; grant the `_others_`, `_published_` and `_private_` capabilities a role needs.',
			'body'    => 'WordPress turns `map_meta_cap` on by itself only for the `post` and `page` capability types. A post type returning its own name from `capability_type()` had it off, so asking whether a user may edit one book checked the plain `edit_book` capability alone: whoever held it could edit, delete and read every book, other people\'s and private ones included. The new `has_mapped_capabilities()` returns `true` and becomes `map_meta_cap`. A post type on the default `post` capability type is unaffected. What to check:' . "\n\n"
				. '- **A role you granted only `edit_book`, `delete_book` or `read_book` loses access** until it gets the capabilities WordPress now checks: `edit_books`, plus `edit_others_books`, `edit_published_books`, `edit_private_books`, `publish_books`, `read_private_books` and the matching `delete_*` ones for what it may do. The list is under `capability_type()`.' . "\n"
				. '- **A `get_args()` override that only added `\'map_meta_cap\' => true`** can go.' . "\n"
				. '- **A post type whose own `map_meta_cap` filter answers these questions** returns `false` from `has_mapped_capabilities()`.',
			'modules' => array( 'post-types' ),
		),
		array(
			'title'   => 'A protected field is read over REST only by someone who can edit',
			'summary' => 'A field marked protected (`is_protected()`, or a key starting with `_`) is now in REST only in the `edit` context, so it is no longer readable by anyone who can read the post, term, user or comment.',
			'body'    => 'WordPress never asks whether a meta key is protected when it reads meta over REST, so a protected field shown in REST was readable by anyone who could read its object: a published post\'s visitors, every visitor for a term, and anyone who can see an author. A protected field is now published with the REST schema `context => [ \'edit\' ]`. WordPress then returns it only to a request in the `edit` context, which needs permission to edit that object. The block editor asks in that context, so a panel editing the field is unaffected. What to check:' . "\n\n"
				. '- **Code that read a protected field from a public REST response** no longer finds it. Request `context=edit` as a user who can edit the object, or stop marking the field protected.' . "\n"
				. '- **To publish it to everyone again,** return a `context` yourself from `is_shown_in_rest()`: `array( \'schema\' => array( \'context\' => array( \'view\', \'edit\' ) ) )`.',
			'modules' => array( 'fields' ),
		),
		array(
			'title'   => 'A user field is not set by the user it is on',
			'summary' => 'A user field\'s default `can_edit()` now refuses a user editing their own record unless they may edit every user (`edit_users`); a field users fill in themselves needs `can_edit()` to allow it.',
			'body'    => 'The default `can_edit()` asked whether the current user could edit the user the field is on. WordPress lets every logged-in user edit their own profile, so any subscriber could set their own value of every user field, over REST too: a plan, a credit balance. A user editing their own record now also needs `edit_users`, which administrators have (network administrators on multisite). What to check:' . "\n\n"
				. '- **A field users should fill in themselves**, such as a bio or a preference, overrides `can_edit()`:' . "\n\n"
				. '  ```php' . "\n"
				. '  public function can_edit( int $object_id, int $user_id ): bool {' . "\n"
				. '      return user_can( $user_id, \'edit_user\', $object_id );' . "\n"
				. '  }' . "\n"
				. '  ```' . "\n"
				. '- **A `can_edit()` that already added `&& current_user_can( \'edit_users\' )` to the parent\'s** keeps working, and the extra condition can go.',
			'modules' => array( 'fields' ),
		),
		array(
			'title'   => 'can_edit() on a field and a meta box takes the user',
			'summary' => '`can_edit()` on a field and on a meta box now takes `int $user_id` as a second parameter; every override must add it, or PHP refuses the class.',
			'body'    => 'WordPress asks `user_can( $editor, \'edit_post_meta\', $id, $key )` about users who are not the one logged in, and `can_edit()` used to answer for the logged-in user whoever was asked about. It now receives the user being asked about. What to change:' . "\n\n"
				. '- **Every override of `can_edit()`** adds the parameter, or PHP refuses the class as incompatible with its parent (a fatal error on load). Ask about `$user_id` with `user_can()` instead of `current_user_can()`:' . "\n\n"
				. '  ```php' . "\n"
				. '  // Before' . "\n"
				. '  public function can_edit( int $object_id ): bool {' . "\n"
				. '      return parent::can_edit( $object_id ) && current_user_can( \'manage_options\' );' . "\n"
				. '  }' . "\n\n"
				. '  // After' . "\n"
				. '  public function can_edit( int $object_id, int $user_id ): bool {' . "\n"
				. '      return parent::can_edit( $object_id, $user_id ) && user_can( $user_id, \'manage_options\' );' . "\n"
				. '  }' . "\n"
				. '  ```' . "\n"
				. '- **A call from your own code** passes the user: `$field->can_edit( $post_id, get_current_user_id() )`.',
			'modules' => array( 'fields', 'meta-boxes' ),
		),
		array(
			'title'   => 'An admin page\'s nonce has its own field',
			'summary' => 'An admin page now reads its nonce from `{slug}_page_nonce` instead of `_wpnonce`; a form that calls `wp_nonce_field( $nonce )` must pass the field name as well, or every submit is refused.',
			'body'    => 'A list table on the page posts its own nonce as `_wpnonce`, and the two refused each other: whichever field came last in the form won. The page\'s nonce now travels in a field of its own, named by `get_nonce_field_name()`. What to change:' . "\n\n"
				. '- **Pass the field name to your template** in each page\'s `render()`: `\'nonce_name\' => $this->get_nonce_field_name(),`.' . "\n"
				. '- **Pass it to `wp_nonce_field()`** in the template: `wp_nonce_field( $nonce, $nonce_name );`.' . "\n"
				. '- **A form that calls `$this->nonce_field()`** already writes the new field and needs no change.',
			'modules' => array( 'admin-pages' ),
		),
		array(
			'title'   => 'The license moved into each copied file\'s docblock',
			'summary' => 'Copied files now carry their SPDX license inside the file docblock, so `Squiz.Commenting.FileComment` passes; a `WrongStyle` exclusion in your `phpcs.xml` can go.',
			'body'    => 'Each file under `lib/Core/` opened with three `//` license lines above its `{Area}: {Subject}` docblock. The `phpcs.xml` that `wp zt init` writes turns on `Squiz.Commenting.FileComment`, which takes the first comment for the file comment, so every copied file failed it with `You must use "/**" style comments for a file comment`. The lines are now the end of the docblock, and `wp zt update` replaces every file you have not edited. What to check:' . "\n\n"
				. '- **A copied file you edited is kept**, and listed as conflicted. Move its three license lines into its docblock by hand, or take the new file with `wp zt update --force`.' . "\n"
				. '- **A `phpcs.xml` written by 0.4.0 or 0.5.0 excludes `Squiz.Commenting.FileComment.WrongStyle`.** `init` never rewrites the file, so delete that `<exclude>` yourself once the update is in: nothing needs it now, and it hides a file comment in the wrong style.',
		),
		array(
			'title'   => 'A dotted string path always splits, in `Arr` and `Options`',
			'summary' => '`Arr::get()` and `has()` no longer try a string path as a literal key first; a key with a dot in its name is now reached with an array path, `Arr::get( $data, array( \'acme.version\' ) )`.',
			'body'    => '`Arr::get()` and `Arr::has()` read `\'a.b\'` as the top-level key `a.b` when the array had one, while `set()` and `forget()` always split it, so a value you wrote at `\'a.b\'` could read back as something else and `forget()` removed nothing. A dot in a string path now always means one level down, in all four. What to change:' . "\n\n"
				. '- **A read of a key that has a dot in its name** passes an array path. Before: `Arr::get( $data, \'acme.version\' )`. After: `Arr::get( $data, array( \'acme.version\' ) )`. The same goes for `has()`, `set()` and `forget()`.' . "\n"
				. '- **`Options` takes only a string**, so `get( \'acme.version\' )` now reads `[\'acme\'][\'version\']`. Rename a stored top-level key that has a dot in it, or read it with `get_option()`.' . "\n"
				. '- **`Arr::pluck()`** reads each row through `get()`, so a dotted key in a row needs an array path too.',
			'modules' => array( 'options' ),
		),
		array(
			'title'   => 'A network activation sets up one site, the others on their first request',
			'summary' => 'On a network, `activate()` now runs at activation only for the site it happens on, and for every other site on its first request afterwards, so it can run on a front-end request; large networks are no longer skipped.',
			'body'    => 'Looping every site in the activation request timed out on a big network, and a network over `wp_is_large_network()` was skipped without a word. Each site now sets itself up the first time it loads, so activation never times out and no site is left out. A network activation again, after a deactivation, sets every site up again. What to check:' . "\n\n"
				. '- **`activate()` can run on a front-end request.** It must not redirect, and must not assume wp-admin is loaded: load `wp-admin/includes/upgrade.php` before `dbDelta()`, for one.' . "\n"
				. '- **Code that expects every site to be set up the moment the network is activated** now meets a site that is not yet. Anything that reads another site\'s tables right after activation should wait, or call `activate_site( $site_id )` first.' . "\n"
				. '- **A failure on a site\'s first request does not break the page.** The exception is reported as a PHP warning under `WP_DEBUG` and the site is tried again about ten minutes later.' . "\n"
				. '- **A large network is set up too.** Nothing to do, but each site pays for `activate()` on its first request, so keep it quick.' . "\n"
				. '- **Deactivation is unchanged:** it runs for every site, except on a network over `wp_is_large_network()`, where it runs for none.',
		),
		array(
			'title'   => 'An update handler can return `null` for "not now"',
			'summary' => '`UpdateHandler::update()` may return `null`: nothing failed and no notice is shown, but the version is not recorded and the update is tried again once the lock\'s time has passed; a handler that calls `run_pending()` should return it when that returns `false`.',
			'body'    => '`Migrations::run_pending()` returns `false` when another run holds the migration lock and nothing ran here. A handler that ignored it returned `true`, so the version was recorded and version-specific work ran before the schema was ready; if the other run then failed, nothing retried it. Returning `false` retried, but showed every administrator an "update failed" notice. `null` is the third answer. What to change:' . "\n\n"
				. '- **A handler that calls `run_pending()`** returns `null` when it returns `false`: `if ( ! $this->with( Migrations::class )->run_pending() ) { return null; }`. It is tried again once `get_lock_duration()` has passed, not on every request.' . "\n"
				. '- **A failure recorded earlier stays** on screen until an attempt returns `true`; `null` does not clear it.' . "\n"
				. '- **Widen the return type to `bool|\\WP_Error|null`** on an override only if it returns `null`. An override typed `bool|\\WP_Error` still compiles.',
		),
	),
	'0.5.0' => array(
		array(
			'title'   => 'Rules run after the permission check',
			'summary' => 'A rule\'s `check()` now runs only once the caller is allowed in, and a route\'s `permission_check()` can read `$this`: move any decision made on `$request` there.',
			'body'    => 'Routes, abilities and AJAX actions now check a call in this order: each value\'s schema and each rule\'s `sanitize()`, then your permission check (an AJAX action\'s nonce check follows it), then each rule\'s `check()`, then `handle()`. A rule used to run before the permission check, so it answered callers who weren\'t allowed in. What to check:' . "\n\n"
				. '- **Decide on `$this` in a route\'s `permission_check()`.** Declared properties are now bound when it runs, cast exactly as `handle()` will see them. `$request[\'ids\']` is the value as sent: a list sent as `?ids=1,2` is still the string `"1,2"` there, so a check that loops over it checks nothing, while `handle()` acts on `array( 1, 2 )`. Read `$this->ids` instead.' . "\n"
				. '- **A refused caller gets a 401 or 403 where a rule used to answer with a 400.** A value of the wrong type is still a 400, before the permission check. Update any test or client that expects a rule\'s message from a caller without permission.' . "\n"
				. '- **A `check()` on an `int`, `float` or `bool` property gets the value cast.** `"42"` from a query string reaches it as `42`, so a callback typed `int` works. One that tested for a string, such as `is_string()`, or one typed `string` on such a property, now fails: type it for the property.' . "\n"
				. '- **A rule\'s `sanitize()` must be a pure clean.** It runs before the permission check and before its own `check()`, on any value the schema accepts. Move a lookup or anything that assumes the check passed into `check()`. While your plugin is in debug mode, one that queries the database or makes a request throws, naming the query or the address.' . "\n"
				. '- **A rule typed for less than its schema accepts refuses the value.** A `check()` or `sanitize()` whose parameter cannot take what it was given used to end the request with an exception; now the value is refused with a 400 and, in debug mode, the rule is reported. A callback that cannot be called, or that needs more than the value, now throws naming the property, rather than when a caller first sends that property: as a route or an ability is registered, and for an AJAX action on the first request that reaches it, since only the requested action is loaded.' . "\n"
				. '- **A `validate_callback` in a route\'s `args()` no longer replaces its rules.** Declaring one for a property used to swap out everything the declarations said about it, so its `#[Rule]` attributes were silently skipped. Now yours replaces only the schema check of that argument, and its rules still run, after your permission check. A callback that repeated a rule\'s work by hand can go.' . "\n"
				. '- **An AJAX action\'s `permission_check()` still reads its bound values.** They have been checked against their schema and cleaned, but not yet checked by their rules.',
			'modules' => array( 'rest-api', 'ajax', 'abilities' ),
		),
		array(
			'title'   => 'An AJAX action has the same methods as a route and an ability',
			'summary' => 'In an AJAX action, rename `capability_check()` to `permission_check()` and `allow_not_privileged()` to `is_public()`, and have `handle()` return its result instead of calling `wp_send_json_success()`.',
			'body'    => 'A [route](modules/rest-api/rest-route.md), an [AJAX action](modules/ajax/ajax-action.md) and an [ability](modules/abilities/ability.md) now read alike: `permission_check()` decides, then `handle()` returns what the caller gets. What to change in each action:' . "\n\n"
				. '- **Rename `capability_check()` to `permission_check()`.** It may now return a `WP_Error` as well as `false`, to tell the caller why: its message is sent, with the `status` in its data, or 403.' . "\n"
				. '- **Rename `allow_not_privileged()` to `is_public()`**, the word an ability uses.' . "\n"
				. '- **Make `handle()` return its result.** Declare it `handle(): mixed` and return the data: it is sent as `{"success":true,"data":…}`. Return a `WP_Error` for a failure, sent with its `status`, or 500. A `handle()` that still calls `wp_send_json_success()` itself keeps working, but `: void` no longer fits.' . "\n"
				. '- **`get_slug()` is now `get_name()`**, as on an ability, and `Ajax::get_slug_of()` is `get_name_of()`.' . "\n"
				. '- **A route\'s `schema()` is optional.** Leave it out to publish no response schema, as an ability leaves out `output_schema()`.',
			'modules' => array( 'ajax', 'rest-api' ),
		),
		array(
			'title'   => 'A URL token matches only what its property can hold',
			'summary' => 'A route token bound to an `int` now matches digits only, and one bound to a backed enum only its cases: anything else is a 404 rather than a 400.',
			'body'    => 'In a [route](modules/rest-api/route.md) pattern, `{id}` bound to `public int $id` used to match any text and then refuse a non-number with a 400. It now matches `-?\\d+`, and a token bound to a backed enum matches only its cases, as core\'s own routes narrow theirs. So `/widgets/{id}` and `/widgets/{slug}` can both exist, and each URL reaches the one whose type fits. Routes also register fewest open tokens first, so of two patterns that both fit a URL, the narrower one wins whatever the files are called; patterns with equally many keep filename order. What to check:' . "\n\n"
				. '- **A client or a test expecting a 400 for `/widgets/abc`** now gets WordPress\'s `rest_no_route` 404, unless another route on that path takes it.' . "\n"
				. '- **A plugin that relied on file order between overlapping patterns**, such as `/widgets/{slug}` and `/widgets/special`, may reach a different handler now: `/widgets/special` takes its own URL. Check that the narrower pattern is the one you meant to win.',
			'modules' => array( 'rest-api' ),
		),
		array(
			'title'   => 'A term, user or comment field asks about its own object',
			'summary' => 'A field\'s `can_edit()` now asks `edit_term`, `edit_user` or `edit_comment` for a field on one of those, not `edit_post`; rename the parameter to `$object_id` in an override.',
			'body'    => '`Field::can_edit()` asked `edit_post` with the object\'s id whatever the field was stored against, so a term\'s, user\'s or comment\'s field was checked against whichever post had the same number, and an administrator could be refused. It now asks `edit_post`, `edit_term`, `edit_user` or `edit_comment` by the field\'s object type. What to check:' . "\n\n"
				. '- **An override of `can_edit()`** takes `int $object_id` where it took `$post_id`. The type is unchanged, so only a call by name, or a body using the old name, needs the rename.' . "\n"
				. '- **A user, term or comment field a role could not save before** may now be saved by a role that can edit that object. Check a field you restricted by relying on the old answer.',
			'modules' => array( 'fields' ),
		),
		array(
			'title'   => '`set_encrypted()` and `get_encrypted()` are gone, and older cookies read as absent',
			'summary' => '`Cookie::set()` and `get()` now take and return any value, so rename `set_encrypted()`/`get_encrypted()` calls to them; a cookie set with 0.4 reads as absent until it is set again.',
			'body'    => 'In [`Cookie`](modules/cookie/), `set()` stores any value and `get()` returns an array or an object as itself and anything else as text, which is what `set_encrypted()` and `get_encrypted()` did. What to change:' . "\n\n"
				. '- **Rename the calls.** `set_encrypted( $name, $value, $lifetime )` becomes `set( $name, $value, $lifetime )`, and `get_encrypted( $name, $fallback )` becomes `get( $name, $fallback )`. A string you stored with `set()` still comes back as the same string.' . "\n"
				. '- **Older cookies reset once.** Each cookie is now encrypted with a key of its own, so a value opens only in the cookie it was written to. As with 0.3, a dismissed notice or a saved preference comes back once for every visitor, and a flash set just before the update is lost.',
			'modules' => array( 'cookie' ),
		),
		array(
			'title'   => 'Blocks generated with your slug as their text domain',
			'summary' => 'If your text domain is not your plugin slug, a block `wp zt make block` wrote before 0.5.0 translates under the slug; change it to your text domain in its `block.json` and editor script.',
			'body'    => '`wp zt make block` wrote the plugin slug where the text domain belongs, so in a plugin whose text domain differs from its slug, the block\'s strings are looked up in a catalogue that does not exist and are never translated. Nothing changes where the two are the same. In each block under `src/blocks/`, change:' . "\n\n"
				. '- **`block.json`:** `"textdomain"` to your text domain.' . "\n"
				. '- **`edit.js` or `edit.tsx`:** the second argument of each `__()` to your text domain.',
			'modules' => array( 'blocks' ),
		),
		array(
			'title'   => 'The generated test case names a hook nothing fires',
			'summary' => 'In `tests/php/Support/TestCase.php`, rename the heading `\'{slug}-test_loaded\'` to the underscored `\'{slug_with_underscores}_test_loaded\'`, or the modules under it never boot in a test that calls `run()`.',
			'body'    => '`wp zt init` headed the modules that act on their own with `\'acme-plugin-test_loaded\'`, but a plugin\'s loaded hook is underscored throughout, so the test plugin fires `acme_plugin_test_loaded`. A test that only declares modules and `get()`s them never noticed; one that calls `run()` boots none of them. In [`tests/php/Support/TestCase.php`](testing.md), change the heading to your slug with every dash an underscore, followed by `_test_loaded`.',
		),
		array(
			'title'   => 'A drain of every queue reads the whole table',
			'summary' => 'Add the queue table\'s new `available` index with a migration, or `process()` without a queue name reads every row to find the next job.',
			'body'    => 'The queue table\'s only index for claiming work started with the queue name, so a drain of every queue at once (`process()`, or `wp {slug} queue work` without `--queue`) could not use it. Nothing breaks, but a long backlog makes each claim slower. A new table gets a second index, `available`. For a table already there, run `wp zt make migration add-queue-index` and give its `up()` the `CREATE TABLE` from your `*-create-queue-table.php` migration, with this line added under `KEY claim`:' . "\n\n"
				. '```' . "\n"
				. 'KEY available (status,available_at),' . "\n"
				. '```' . "\n\n"
				. 'Pass it to `$this->db_delta()` as that migration does: it adds the missing index and leaves the rest of the table alone. Then run your migrations.',
			'modules' => array( 'queue' ),
		),
		array(
			'title'   => 'A nested admin page needs its folder\'s page',
			'summary' => 'An admin page nested by its folder now throws a `DiscoveryException` when the folder has no page of its own: add `index.php` in it, or `<folder>.php` beside it, or return `parent()`.',
			'body'    => 'A page in `resources/admin-pages/reports/` nests under the page for `reports`. If no `reports/index.php` or `reports.php` exists, the page would load by its URL and be listed nowhere; the exception is now thrown when the admin menu is built, naming the page and the missing parent. Either:' . "\n\n"
				. '- **Add the folder\'s own page**, as `index.php` inside the folder or `<folder>.php` beside it.' . "\n"
				. '- **Or return a `parent()`** from the page, naming the menu it belongs in.',
			'modules' => array( 'admin-pages' ),
		),
		array(
			'title'   => 'A page\'s CSS class for another page matches its body class',
			'summary' => '`get_page_css_classname( \'settings\' )` now returns `{base}--{plugin-slug}-settings`, the class on that page\'s `<body>`, so a stylesheet written for the old `{base}--settings` stops matching.',
			'body'    => 'The class given for another page left out the plugin slug, so it never matched anything on that page. It now names the class the page really has. A call with no argument is unchanged. Update any selector that used the short form to the one with the plugin slug.',
			'modules' => array( 'admin-pages' ),
		),
		array(
			'title'   => 'A meta box skips fields its user may not write',
			'summary' => 'A meta box now saves only the declared fields the current user may write (the field\'s `can_edit()`), and skips the others without a message.',
			'body'    => 'A box used to save every field in its `fields()` list once the box\'s own `can_edit()` passed, so a field restricted to administrators could be written by an editor through the box. It now asks WordPress\'s `edit_{type}_meta` question for each field first. If a field stopped saving for some users, that is why: widen its `can_edit()`, or move it into a box only the right users see.',
			'modules' => array( 'meta-boxes' ),
		),
		array(
			'title'   => '`queue retry` without `--yes` fails when nothing can answer',
			'summary' => 'Add `--yes` to any `wp {slug} queue retry` line run from cron or CI: with no id, no `--yes` and no answer to read, it now exits with an error instead of retrying nothing and exiting 0.',
			'body'    => 'Retrying every failed job asks first. When standard input is at its end, as in a crontab or a CI step, nothing can answer, so the command stops with an error and a non-zero exit rather than retrying nothing and reporting success. A `y` piped in still answers. Retrying one job by id is unchanged.',
			'modules' => array( 'queue' ),
		),
		array(
			'title'   => 'Switched-off schedules and oversized options',
			'summary' => 'A cron schedule whose `is_enabled()` is false is no longer armed or run by name, and an Options row over core\'s autoload size limit now stays off autoload.',
			'body'    => 'Two small changes a plugin may notice:' . "\n\n"
				. '- **A switched-off schedule** is skipped by `schedule()` and `run_now()`, and `unschedule_all()` clears it too. Code that armed or ran one by name now does nothing.' . "\n"
				. '- **An option row over WordPress\'s autoload size limit** is saved with autoload off, whatever you asked for. If you read it expecting it in the autoloaded set, it now costs a query on first use.',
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
			'title'   => 'Files 0.2 generated that need a fix',
			'summary' => 'A `tests/phpunit.xml.dist` written by `wp zt tests`, and blocks written by `make block --js`, need fixing by hand.',
			'body'    => '- **`tests/phpunit.xml.dist`, if `wp zt tests` wrote it.** PHPUnit refuses to load it, because an XML comment can\'t contain `--`. In the comment near the top, change `tests/php/bootstrap.php -- the` to `tests/php/bootstrap.php: the`.' . "\n"
				. '- **Blocks written by `wp zt make block --js`.** Their `.js` files contain TypeScript (`import type`, `interface`, type annotations), so the build fails on them. Remove the types by hand, or delete the block and generate it again.',
		),
	),
);
