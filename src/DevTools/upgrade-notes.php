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
 * `wp zt update` prints the notes a plugin needs. The Upgrading page is built
 * from the same list, so the two cannot disagree.
 *
 * The list is keyed by release, newest first. A release with nothing to do by
 * hand has no entry.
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
 * A release ships its own notes and every earlier one's. The `update` that runs
 * after `composer update` is the new release's code. A note added to a later
 * release would never reach the plugin crossing the one it is about.
 *
 * @return array<string, array<int, array{title: string, summary: string, body: string, modules?: string[]}>>
 */
return array(
	'0.6.0' => array(
		array(
			'title'   => 'Names your plugin builds join its slug with `_`',
			'summary' => '`get_namespaced_name()` now joins your slug and a local name with `_`, as in `acme_sync`. Run `wp zt add assets --force`, rebuild, and update anything that names one by hand.',
			'body'    => 'A slug may contain dashes, so a dash let two plugins build one name. `acme` + `pro-sync` and `acme-pro` + `sync` were both `acme-pro-sync`. The default separator is now `_`, which no slug holds.' . "\n\n"
				. 'AJAX actions, admin page slugs, cron hooks and script handles change. Transient keys, meta box ids, Site Health ids and the log hook change too. Option names, REST namespaces, abilities and WP-CLI commands already used their own separator and do not change.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **Rebuild your scripts with a fresh configuration.** Run `wp zt add assets --force` to refresh `webpack.config.js`, then run your build. Handles become `{slug}_{name}` and `{slug}_shared-{name}`, and the module refuses the old manifest until then.' . "\n"
				. '- **Code that names a handle as a string needs the new name.** This applies in PHP and in another plugin\'s dependencies.' . "\n"
				. '- **AJAX actions are `{slug}_{name}`.** JavaScript that writes the action name out, instead of reading it from PHP, sends an action nothing answers.' . "\n"
				. '- **Admin pages are `?page={slug}_{name}`.** Links from `get_page_url()` follow. A hand-written link, a bookmark or an e2e test does not.' . "\n"
				. '- **The body class of a page becomes `{base}--{slug}_{name}`.** Each user\'s screen options for the page start over once.' . "\n"
				. '- **Cron events are scheduled again under `{slug}_{name}`.** The event under the old name keeps firing a hook nothing listens to. Delete each one with `wp cron event delete {slug}-{name}`.' . "\n"
				. '- **Transients are stored under new keys.** WordPress no longer reads the old ones. Delete an old one that has no expiry with `wp transient delete {slug}-{key}`, or it stays loaded on every request.' . "\n"
				. '- **The log action is `{slug}_log`.** A listener of your own on `{slug}-log` hears nothing.' . "\n"
				. '- **A hook you compose with `get_namespaced_name()` changes too.** Anything listening to it by its old name needs the new name. Pass `\'-\'` as the second argument to keep the old name.',
		),
		array(
			'title'   => 'File transients live in wp-content',
			'summary' => '`FileTransients` now keeps its PHP files in `wp-content/{slug}/protected/cache/`, one folder per site on multisite. The module no longer reads values stored in uploads.',
			'body'    => 'The files were in the private folder in uploads, which is gone (see [Private files are replaced by protected files](#private-files-are-replaced-by-protected-files)). They are still PHP files that OPcache keeps in memory, and the module still needs OPcache. The file name is now the MD5 of the key.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **Nothing to migrate.** The first `get()` after the update is a miss, and your code builds the value again. The old files go when you delete the private folder in uploads.' . "\n"
				. '- **wordpress.org may refuse the module.** It accepts a write to wp-content outside uploads only from a caching, backup or migration plugin. Another plugin listed there may be refused in review.' . "\n"
				. '- **The web server needs write access to `wp-content/{slug}/`.** Without it, `is_available()` is false and `get_unavailable_reason()` gives the reason.' . "\n"
				. '- **The values are not encrypted.** Anything else that can write the folder can run code through it. Keep secrets out of it.',
			'modules' => array( 'file-transients' ),
		),
		array(
			'title'   => 'Debug mode no longer follows the site\'s address',
			'summary' => 'Without its `{SLUG}_DEBUG` constant, plugin debug mode is on only where the environment type is `local` or `development`. A site at `localhost` or `*.test` without that type has it off.',
			'body'    => 'Debug mode used to turn on for a site whose address was `localhost`, `127.0.0.1`, `::1` or under `.localhost` or `.test`. Some hosts build `WP_HOME` from the host of the request. A visitor who sent one of those names then got debug mode on a live site.' . "\n\n"
				. 'Only the constant and the WordPress environment type decide now. wp-env and Local set the type, so nothing changes there.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **A local site you set up by hand** gets debug mode back in either of two ways. Add `define( \'WP_ENVIRONMENT_TYPE\', \'local\' );` to `wp-config.php`, or run `wp zt debug on`.',
		),
		array(
			'title'   => 'A transient says how long it lives',
			'summary' => '`Transients::set()` and `remember()`, and the same pair on `FileTransients`, now require `$ttl`. A call without it fails. Pass `0` if no expiry is what you meant.',
			'body'    => 'The `$ttl` defaulted to `0`, which means no expiry. WordPress keeps such a transient as an option that loads on every request, whatever its size. A key built from what a request sent grew that load without limit, and nothing in the call showed it.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **Add a `$ttl` to every `set()` and `remember()` call** that left it out. Pick a lifetime. Pass `0` only for a small value under a key from a fixed set.',
			'modules' => array( 'transients', 'file-transients' ),
		),
		array(
			'title'   => 'Cookies are encrypted with a new key',
			'summary' => 'Cookies and flashes are now encrypted with a key derived from a SHA-256 of the `secure_auth` salt. Every cookie and flash set before the update reads as absent once.',
			'body'    => 'Sodium needs a key of 16 to 64 bytes. The key came from the first 64 bytes of `wp_salt( \'secure_auth\' )`. On a site with a very short `SECURE_AUTH_KEY` and `SECURE_AUTH_SALT`, every cookie call threw.' . "\n\n"
				. 'The salt is now hashed to 32 bytes first. This changes the key on every site.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **Cookies and flashes set before the update read as absent,** as after a salt change. A visitor sees a notice once fewer, or is asked again.',
			'modules' => array( 'cookie' ),
		),
		array(
			'title'   => 'Private files are replaced by protected files',
			'summary' => '`Path::get_plugin_private_dir()`, `put_private_file()` and `get_private_file()` are removed. Store values with the `*_protected_file()` methods, which keep PHP files in `wp-content/{slug}/protected/`.',
			'body'    => 'The replacements are `put_protected_file()`, `get_protected_file()`, `has_protected_file()` and `delete_protected_file()`. Delete `uploads/{slug}/private-*` and the `{slug}_private_folder` option once.' . "\n\n"
				. 'Private files lived in a randomly named folder in uploads. They were encrypted with a key from the salts of the site. Changing `SECURE_AUTH_KEY` made every one unreadable.' . "\n\n"
				. 'Protected files depend on neither. Each value is a PHP file that returns it, and OPcache keeps it in memory.' . "\n\n"
				. 'The files live in `wp-content/{slug}/protected/`, one folder per site on multisite.' . "\n\n"
				. 'What to change:' . "\n\n"
				. '- **Each `put_private_file( $name, $contents )` becomes `put_protected_file( $name, $value )`.** Each `get_private_file( $name )` becomes `get_protected_file( $name )`. It returns `null`, or the fallback you pass, when nothing is stored.' . "\n"
				. '- **The value may be any array, string, number, boolean or null.** A string you encoded yourself can now be the array it came from. The name is hashed into the file name, so a slash in it no longer makes a folder.' . "\n"
				. '- **Write again anything you need to keep.** The module does not read the files written before, and nothing converts them.' . "\n"
				. '- **Delete the old folder and its option once.** Run `wp option delete {slug}_private_folder` and delete `wp-content/uploads/{slug}/private-*/`. File transients kept their values in that folder too.' . "\n"
				. '- **For a file of your own, such as an export,** `get_plugin_protected_dir()` returns the folder. Its `.htaccess` works on Apache only. nginx serves a file there, unless it is PHP that exits on its own.' . "\n"
				. '- **The values are not encrypted.** Anyone who can read the server\'s files can read them. Anything that can write the folder can run code through it.' . "\n"
				. '- **Keep secrets such as API keys elsewhere.**' . "\n"
				. '- **wordpress.org may refuse protected files.** It accepts a write to wp-content outside uploads only from a caching, backup or migration plugin. Another plugin listed there may be refused in review.',
			'modules' => array( 'path' ),
		),
		array(
			'title'   => 'An upload is read from the uploaded files alone',
			'summary' => 'A file property is now filled only from a real upload. A parameter shaped like an upload no longer gets through.',
			'body'    => 'A file property on a route or an AJAX action used to take an ordinary parameter of the same name. This happened when no file was uploaded. An array shaped like an upload became an `UploadedFile`, and its `is_ok()` said yes for any path on the server.' . "\n\n"
				. 'A handler that read `tmp_name`, or passed the file to `media_handle_sideload()`, read or moved a file the caller chose. A parameter sent as plain text caused a fatal error before your permission check. What changes:' . "\n\n"
				. '- **A file property is filled from the uploads only.** Routes and AJAX actions ignore a parameter of the same name.' . "\n"
				. '- **`is_ok()` asks PHP whether the file arrived in this request.** An entry PHP did not receive reads as `No file was uploaded.`, and `store()` refuses it.' . "\n"
				. '- **A value that is not an upload is refused at its path,** as in `image must be an uploaded file.`. It does not end the request.' . "\n"
				. '- **Keep a file with `store()`,** which WordPress checks again. If you pass `to_array()` to the sideload functions instead, ask `is_ok()` first.',
			'modules' => array( 'request', 'rest-api', 'ajax' ),
		),
		array(
			'title'   => 'A schema stated below a map or a list is enforced',
			'summary' => 'The module now checks what `args()`, `input_schema()` or the overrides state inside a map or a list. A map that states `properties`, `required` or `additionalProperties: false` refuses any other shape.',
			'body'    => 'A [`MapOf`](modules/validation/map-of.md) property used to check only its declared value type. It published the `properties`, `patternProperties`, `additionalProperties` and `required` you stated over it, but did not check them. A `\'mixed\'` value ignored any schema stated for it.' . "\n\n"
				. 'The module now enforces both, as `rest_validate_value_from_schema()` does. A wrong shape is a 400 before the permission check.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **Read what each `args()`, `input_schema()` and `parse()` override states for a map or a list.** The module now refuses three cases it accepted before:

  - A key that `additionalProperties: false` leaves out.
  - A missing key that `required` names.
  - An entry of the wrong type.

  The error names the path, such as `skin.foo`.' . "\n"
				. '- **A `\'mixed\'` item or value with a stated schema is checked against that schema as a whole.** WordPress reports the first problem it finds, in its own words, at the path of the value, such as `skin.manifest[foo] is not of type string.`. Nothing casts the value.' . "\n"
				. '- **An `Each` rule on a `\'mixed\'` value now runs.** Up to 0.5.0 its `check()` and `sanitize()` never ran, and only its schema keywords applied. Check that a rule you put there does what it says.' . "\n"
				. '- **A schema stated for one key narrows the declared value type.** On `#[MapOf( \'string\' )]`, `\'a\' => array( \'maxLength\' => 3 )` still refuses a number. It needs no `type` of its own.' . "\n"
				. '- **A stated type that the declaration does not allow now throws,** for example `\'type\' => \'integer\'` for a key of `#[MapOf( \'string\' )]`. The exception names the property. A stated type may narrow the declared one, such as `object` for `\'mixed\'`.' . "\n"
				. '- **The exception is thrown at one of two moments.** It is thrown as the route or ability is registered, or when `parse()` or `validate()` is called.' . "\n"
				. '- **A route parameter whose default its stated schema refuses now throws in debug mode,** as the route registers. WordPress checks a default as if it were sent.' . "\n"
				. '- **`public array $meta = array();` with a stated `required` key refuses every request without `meta`.** For "optional, but complete when sent", declare `public ?array $meta = null;`.' . "\n"
				. '- **A `Keys` rule that cleans a key changes how the key is matched.** Name the key in `properties` as `handle()` sees it. With a lowercasing rule, `speed` holds `Speed` too.' . "\n"
				. '- **When a key matches two `patternProperties`, the first decides,** as in WordPress.' . "\n"
				. '- **A `validate_callback` in `args()` that only ran `rest_validate_value_from_schema()` on the stated schema can go.** The declarations now do the same check.',
			'modules' => array( 'validation' ),
		),
		array(
			'title'   => 'Update and migration runs take a real lock',
			'summary' => 'Two requests can no longer run an `UpdateHandler` or `run_pending()` at once. `run_pending()` returns false when another run holds the lock.',
			'body'    => 'An `UpdateHandler` guarded its work with a transient, and `Migrations::run_pending()` had no guard. Two requests that arrived together after a release could both run the same update or the same migration.' . "\n\n"
				. 'Both now hold a lock that the database gives to one request only, through the new `$plugin->with_lock()`.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **Run `wp zt update`.** The lock is a new kernel class, `Lock`, which the updated `Migrations` needs.' . "\n"
				. '- **The update check runs only for a user who can `manage_options`.** `admin_init` also fires for any user\'s request to `admin-ajax.php` and `admin-post.php`, so a visitor or a subscriber used to carry the update. The check now runs on the next request from an administrator, or from WP-CLI.' . "\n"
				. '- **The failure notice shows only to a user who can `manage_options`.**' . "\n"
				. '- **An `UpdateHandler` that keeps its version elsewhere also overrides `forget_recorded_version()`.** The check reads the version again once it holds the lock, and that method makes the read reach the database. For a version kept in an `Options` group, call `reload()` on the group (see [`UpdateHandler`](modules/update-handler.md)).' . "\n"
				. '- **`run_pending()` returns a bool.** `false` means another run held the lock, and that run does the work. `wp {slug} migrations run` says so and exits non-zero.' . "\n"
				. '- **`get_stale_run_threshold()` now bounds a single migration.** The lock is renewed after each migration. Set it above your longest migration, or that run is taken over and stops with an exception.',
		),
		array(
			'title'   => 'Store the plugin before running it',
			'summary' => 'In your entry file, store the plugin in the accessor before you call `run()`, and call `run()` once. A second call now throws.',
			'body'    => 'The entry file shown in the docs ran the plugin, then stored it. Running fires `{slug}_loaded`. Anything that called the accessor from that hook found nothing stored and started a second plugin.' . "\n\n"
				. 'That plugin fired the hook again, until PHP ran out of memory.' . "\n\n"
				. 'Change the accessor to:' . "\n\n"
				. '```php' . "\n"
				. 'function acme_plugin(): Plugin {' . "\n"
				. '    static $plugin = null;' . "\n"
				. '' . "\n"
				. '    if ( null === $plugin ) {' . "\n"
				. '        // Stored first, so a call during run() gets this same plugin.' . "\n"
				. '        $plugin = ( new Plugin( __FILE__ ) )->bootstrap();' . "\n"
				. '        $plugin->run();' . "\n"
				. '    }' . "\n"
				. '' . "\n"
				. '    return $plugin;' . "\n"
				. '}' . "\n"
				. '```' . "\n\n"
				. '`run()` on a plugin that has already run now throws a `LogicException` that names the plugin. It no longer binds the hook of every module a second time.',
		),
		array(
			'title'   => 'Orphaned cron events are only the ones the module scheduled',
			'summary' => '`Cron::get_orphaned_events()` and `unschedule_orphaned()` now consider only events the module recorded scheduling, in the `{slug}_cron_events` option.',
			'body'    => 'The orphan check treated every event whose hook started with your slug as your own. It reported events it never scheduled, and `unschedule_orphaned()` cleared them.' . "\n\n"
				. 'The module now records each event it schedules and considers only those.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **The module records every event it schedules from now on.** This includes events it schedules again under new names (see "Names your plugin builds join its slug with `_`").' . "\n"
				. '- **An event scheduled before this release is not recorded, so the module does not report it.** List your plugin\'s events with `wp cron event list`. Delete an event with nothing listening with `wp cron event delete <hook>`.' . "\n"
				. '- **`unschedule_all()` also clears every recorded event,** including one whose file is gone.',
			'modules' => array( 'cron' ),
		),
		array(
			'title'   => 'A rule\'s check sees the cleaned value',
			'summary' => 'A rule\'s `check()` now runs after every `sanitize()` and gets the value `handle()` gets, text included.',
			'body'    => 'A `check()` used to get text exactly as it was sent, and `handle()` got it after each `sanitize()`. A check that looked something up decided about a different value. `Victim-Key` found nothing and passed, and `handle()` wrote `victim-key`.' . "\n\n"
				. 'Now every `sanitize()` runs first and each `check()` gets the result. This holds on routes, AJAX actions, abilities and `parse()`/`validate()`. A `Keys` check gets the cleaned key.' . "\n\n"
				. 'The schema keywords (`Length`, `Pattern`, `Range` and others) still judge what was sent.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **A `check()` that cleaned its value before a lookup** can drop that step, such as `username_exists( trim( $value ) )`. Drop it when a `sanitize()` on the same property already cleans the value.' . "\n"
				. '- **A `check()` that relied on seeing the text as sent** now sees it cleaned. Three spaces after `Sanitize( \'trim\' )` arrive as an empty string, which `NotBlank` still refuses.' . "\n"
				. '- **`Url` now accepts an address written without a scheme,** such as `example.com`. WordPress cleans it to `http://example.com` before the check, and `handle()` already got that form.',
			'modules' => array( 'validation' ),
		),
		array(
			'title'   => 'A value of anything reaches an ability as sent',
			'summary' => 'An ability\'s `MapOf( \'mixed\' )` or `ListOf( \'mixed\' )` value is no longer rewritten before `handle()`. Drop any code that undid the rewrite.',
			'body'    => 'WordPress cleans the input of an ability against its published schema, using the first listed type that a value fits. The module published a `\'mixed\'` value as `array` first, and any plain value fits a list. `Hello, world` reached `handle()` as `[ \'Hello\', \'world\' ]`.' . "\n\n"
				. '`5` reached it as `[ \'5\' ]`.' . "\n\n"
				. 'The module now publishes the plain types first, so every value arrives as it was sent. The one exception is a whole number written as a float, such as `2.0`, which arrives as `2`.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **Code that took the first item of such a list back out, or joined it,** now gets the value itself. Remove that code.' . "\n"
				. '- **The published input schema lists the same types in another order.** A client that compares it as text sees a change, and nothing else does.',
			'modules' => array( 'abilities' ),
		),
		array(
			'title'   => 'A post type with its own capability type checks whose post it is',
			'summary' => 'Post types now register with `map_meta_cap` on, through `has_mapped_capabilities()`. Grant each role the `_others_`, `_published_` and `_private_` capabilities it needs.',
			'body'    => 'WordPress turns `map_meta_cap` on by itself only for the `post` and `page` capability types. A post type that returned its own name from `capability_type()` had it off. Asking whether a user may edit one book then checked the plain `edit_book` capability alone.' . "\n\n"
				. 'Whoever held `edit_book` could edit, delete and read every book, other people\'s and private ones included.' . "\n\n"
				. 'The new `has_mapped_capabilities()` returns `true` and becomes `map_meta_cap`. A post type on the default `post` capability type is unaffected.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **A role you granted only `edit_book`, `delete_book` or `read_book` loses access** until it gets the capabilities WordPress now checks. These are `edit_books`, `edit_others_books`, `edit_published_books`, `edit_private_books`, `publish_books` and `read_private_books`, plus the matching `delete_*` capabilities. The list is under `capability_type()`.' . "\n"
				. '- **A `get_args()` override that only added `\'map_meta_cap\' => true`** can go.' . "\n"
				. '- **A post type whose own `map_meta_cap` filter answers these questions** returns `false` from `has_mapped_capabilities()`.',
			'modules' => array( 'post-types' ),
		),
		array(
			'title'   => 'A protected field is read over REST only by someone who can edit',
			'summary' => 'A protected field is now in REST only in the `edit` context. Protected means `is_protected()` returns true, or the key starts with `_`.',
			'body'    => 'WordPress does not ask whether a meta key is protected when it reads meta over REST. A protected field shown in REST was readable by anyone who could read its object. That meant the visitors of a published post, every visitor for a term, and anyone who can see an author.' . "\n\n"
				. 'The module now publishes a protected field with the REST schema `context => [ \'edit\' ]`. WordPress returns it only to a request in the `edit` context, which needs permission to edit that object.' . "\n\n"
				. 'The block editor asks in that context, so a panel that edits the field is unaffected.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **Code that read a protected field from a public REST response** no longer finds it. Request `context=edit` as a user who can edit the object, or stop marking the field protected.' . "\n"
				. '- **To publish the field to everyone again,** return a `context` from `is_shown_in_rest()`: `array( \'schema\' => array( \'context\' => array( \'view\', \'edit\' ) ) )`.',
			'modules' => array( 'fields' ),
		),
		array(
			'title'   => 'A user field is not set by the user it is on',
			'summary' => 'The default `can_edit()` of a user field now refuses a user who edits their own record, without `edit_users`. Override it for a field that users fill in themselves.',
			'body'    => 'The default `can_edit()` asked whether the current user could edit the user the field is on. WordPress lets every logged-in user edit their own profile.' . "\n\n"
				. 'Any subscriber could set their own value of every user field, over REST too. A plan or a credit balance is an example.' . "\n\n"
				. 'A user who edits their own record now also needs `edit_users`, which administrators have. On multisite, network administrators have it.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **A field that users should fill in themselves,** such as a bio or a preference, overrides `can_edit()`:' . "\n\n"
				. '  ```php' . "\n"
				. '  public function can_edit( int $object_id, int $user_id ): bool {' . "\n"
				. '      return user_can( $user_id, \'edit_user\', $object_id );' . "\n"
				. '  }' . "\n"
				. '  ```' . "\n"
				. '- **A `can_edit()` that already added `&& current_user_can( \'edit_users\' )` to the parent\'s** keeps working. The extra condition can go.',
			'modules' => array( 'fields' ),
		),
		array(
			'title'   => 'can_edit() on a field and a meta box takes the user',
			'summary' => '`can_edit()` on a field and on a meta box now takes `int $user_id` as a second parameter. Every override must add it, or PHP refuses the class.',
			'body'    => 'WordPress asks `user_can( $editor, \'edit_post_meta\', $id, $key )` about users who are not the one logged in. `can_edit()` used to answer for the logged-in user, whoever was asked about.' . "\n\n"
				. 'It now receives the user being asked about.' . "\n\n"
				. 'What to change:' . "\n\n"
				. '- **Every override of `can_edit()`** adds the parameter. Otherwise PHP refuses the class as incompatible with its parent, a fatal error on load. Ask about `$user_id` with `user_can()` and not `current_user_can()`:' . "\n\n"
				. '  ```php' . "\n"
				. '  // Before' . "\n"
				. '  public function can_edit( int $object_id ): bool {' . "\n"
				. '      return parent::can_edit( $object_id ) && current_user_can( \'manage_options\' );' . "\n"
				. '  }' . "\n"
				. '' . "\n"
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
			'summary' => 'An admin page now reads its nonce from `{slug}_page_nonce` and not from `_wpnonce`. A form that calls `wp_nonce_field( $nonce )` must pass the field name too, or the page refuses every submit.',
			'body'    => 'A list table on the page posts its own nonce as `_wpnonce`. The two nonces refused each other, and the field that came last in the form won.' . "\n\n"
				. 'The nonce of the page now travels in a field of its own, named by `get_nonce_field_name()`.' . "\n\n"
				. 'What to change:' . "\n\n"
				. '- **Pass the field name to your template** in the `render()` of each page: `\'nonce_name\' => $this->get_nonce_field_name(),`.' . "\n"
				. '- **Pass it to `wp_nonce_field()`** in the template: `wp_nonce_field( $nonce, $nonce_name );`.' . "\n"
				. '- **A form that calls `$this->nonce_field()`** already writes the new field and needs no change.',
			'modules' => array( 'admin-pages' ),
		),
		array(
			'title'   => 'The license moved into each copied file\'s docblock',
			'summary' => 'Copied files now carry their SPDX license inside the file docblock, so `Squiz.Commenting.FileComment` passes. You can remove a `WrongStyle` exclusion from your `phpcs.xml`.',
			'body'    => 'Each file under `lib/Core/` opened with three `//` license lines above its `{Area}: {Subject}` docblock. The `phpcs.xml` that `wp zt init` writes turns on `Squiz.Commenting.FileComment`. That sniff takes the first comment as the file comment.' . "\n\n"
				. 'Every copied file therefore failed it with `You must use "/**" style comments for a file comment`. The license lines are now the end of the docblock.' . "\n\n"
				. '`wp zt update` replaces every file you have not edited.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **`wp zt update` keeps a copied file you edited** and lists it as conflicted. Move its three license lines into its docblock by hand, or take the new file with `wp zt update --force`.' . "\n"
				. '- **A `phpcs.xml` written by 0.4.0 or 0.5.0 excludes `Squiz.Commenting.FileComment.WrongStyle`.** `init` never rewrites the file, so delete that `<exclude>` yourself once the update is in. Nothing needs it now, and it hides a file comment in the wrong style.',
		),
		array(
			'title'   => 'A dotted string path always splits, in `Arr` and `Options`',
			'summary' => '`Arr::get()` and `has()` no longer try a string path as a literal key first. Reach a key with a dot in its name with an array path: `Arr::get( $data, array( \'acme.version\' ) )`.',
			'body'    => '`Arr::get()` and `Arr::has()` read `\'a.b\'` as the top-level key `a.b` when the array had one. `set()` and `forget()` always split it. A value you wrote at `\'a.b\'` could read back as something else, and `forget()` removed nothing.' . "\n\n"
				. 'A dot in a string path now always means one level down, in all four methods.' . "\n\n"
				. 'What to change:' . "\n\n"
				. '- **A read of a key that has a dot in its name** passes an array path, as in `Arr::get( $data, array( \'acme.version\' ) )`. Before, `Arr::get( $data, \'acme.version\' )` read it. The same applies to `has()`, `set()` and `forget()`.' . "\n"
				. '- **`Options` takes only a string,** so `get( \'acme.version\' )` now reads `[\'acme\'][\'version\']`. Rename a stored top-level key that has a dot in it, or read it with `get_option()`.' . "\n"
				. '- **`Arr::pluck()`** reads each row through `get()`, so a dotted key in a row needs an array path too.',
			'modules' => array( 'options' ),
		),
		array(
			'title'   => 'A network activation sets up one site, the others on their first request',
			'summary' => 'On a network, `activate()` now runs at activation only for the site where it happens. Every other site runs it on its first request afterwards, so it can run on a front-end request.',
			'body'    => 'Looping over every site in the activation request timed out on a big network. A network over `wp_is_large_network()` was skipped without a message.' . "\n\n"
				. 'Each site now sets itself up the first time it loads. Activation never times out and no site is left out.' . "\n\n"
				. 'A second network activation after a deactivation sets every site up again.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **`activate()` can run on a front-end request.** It must not redirect and must not assume that wp-admin is loaded. For example, load `wp-admin/includes/upgrade.php` before `dbDelta()`.' . "\n"
				. '- **Activation no longer sets up every site.** Wait before you read another site\'s tables, or call `activate_site( $site_id )` first.' . "\n"
				. '- **A failure on the first request of a site does not break the page.** PHP reports the exception as a warning under `WP_DEBUG`. The module tries the site again about ten minutes later.' . "\n"
				. '- **A large network is set up too.** Nothing to do, but each site pays for `activate()` on its first request, so keep it quick.' . "\n"
				. '- **Deactivation is unchanged.** It runs for every site, except on a network over `wp_is_large_network()`, where it runs for none.',
		),
		array(
			'title'   => 'An update handler can return `null` for "not now"',
			'summary' => '`UpdateHandler::update()` may return `null`. Nothing failed and no notice shows, but the module does not record the version. It tries again once the lock time has passed.',
			'body'    => '`Migrations::run_pending()` returns `false` when another run holds the migration lock and nothing ran here. A handler that ignored the result returned `true`.' . "\n\n"
				. 'The module then recorded the version, and version-specific work ran before the schema was ready. If the other run failed, nothing retried it.' . "\n\n"
				. 'Returning `false` retried, but showed every administrator an "update failed" notice. `null` is the third answer.' . "\n\n"
				. 'What to change:' . "\n\n"
				. '- **A handler that calls `run_pending()`** returns `null` when it returns `false`: `if ( ! $this->with( Migrations::class )->run_pending() ) { return null; }`. The module tries again once `get_lock_duration()` has passed, not on every request.' . "\n"
				. '- **A failure recorded earlier stays** on screen until an attempt returns `true`. `null` does not clear it.' . "\n"
				. '- **Widen the return type to `bool|\\WP_Error|null`** on an override only if it returns `null`. An override typed `bool|\\WP_Error` still compiles.',
		),
		array(
			'title'   => 'The loaded hook and two filters keep the slug as written',
			'summary' => 'A plugin whose slug has a dash renames its `{slug}_loaded` heading, and its listeners on `{slug}_cron_check_schedules` and `{slug}_file_transients_enabled`.',
			'body'    => 'These three names are now built like every other name: the slug as written, `_`, then the name. A plugin slugged `acme-plugin` fires `acme-plugin_loaded`, not `acme_plugin_loaded`. A slug without a dash changes nothing.' . "\n\n"
				. 'What to change, with a dash in the slug:' . "\n\n"
				. '- **In `bootstrap.php`, rename the heading.** `\'acme_plugin_loaded\'` becomes `\'acme-plugin_loaded\'`. A module left under the old heading is never built, and `get()` throws.' . "\n"
				. '- **Rename your own listeners.** This covers each `add_action()` on the loaded hook, and each `add_filter()` on the two filters.' . "\n"
				. '- **In `tests/php/Support/TestCase.php`, rename the test heading too.** It becomes `\'acme-plugin-test_loaded\'`. This undoes the 0.5.0 note [The generated test case names a hook nothing fires](#the-generated-test-case-names-a-hook-nothing-fires).',
		),
		array(
			'title'   => 'An update handler also runs under WP-CLI',
			'summary' => 'Change your update handler\'s `bootstrap.php` heading from `\'admin_init\'` to `\'admin_init|cli_init\'`.',
			'body'    => 'WP-CLI never fires `admin_init`. A handler listed there never ran its check under WP-CLI, and `get( Update::class )` threw from a command.' . "\n\n"
				. 'A heading can now name several hooks joined by `|`. The plugin builds the module on whichever fires first. `wp zt make update-handler` writes `\'admin_init|cli_init\' => array( Update::class ),`.' . "\n\n"
				. 'Two more changes need no action:' . "\n\n"
				. '- **The check waits for `wp_loaded`** when its heading fires earlier. Listed under the loaded hook, it used to stop every request with a fatal error.' . "\n"
				. '- **The check skips the request that activates the plugin.** So `update()` never runs before `activate()`.',
		),
		array(
			'title'   => 'Declaring after run() and configuring a built module now throw',
			'summary' => 'Move any `declare()`, `declare_multiple()` or `configure()` call that comes after `run()` to before it.',
			'body'    => '`Plugin::declare()` and `declare_multiple()` throw a `LogicException` once `run()` has run. A module declared that late was never built on its hook, and `get()` built it early.' . "\n\n"
				. '`configure()` throws for a module that is already built, because its callback would never run. Configuring a module before it is built still works.' . "\n\n"
				. 'Declare and configure every module in `bootstrap.php`, or in the entry file before `run()`.',
		),
		array(
			'title'   => 'Set the migration threshold without subclassing',
			'summary' => 'Call `Migrations::set_stale_run_threshold()` in `bootstrap.php` instead of overriding `get_stale_run_threshold()` in a subclass.',
			'body'    => 'The threshold is how long one migration may run before another run takes over. A subclass of `Migrations` broke `get( Migrations::class )`, the migrations commands and `wp zt migrations squash`.' . "\n\n"
				. 'Delete the subclass, and set the threshold in the module\'s configurator:' . "\n\n"
				. '```php' . "\n"
				. 'Migrations::class => static fn ( Migrations $m ) => $m->set_stale_run_threshold( 20 * MINUTE_IN_SECONDS ),' . "\n"
				. '```' . "\n\n"
				. 'Without a subclass there is nothing to change. The default stays five minutes.',
			'modules' => array( 'migrations' ),
		),
		array(
			'title'   => 'A resumed migration run checks for renames',
			'summary' => '`maybe_resume_interrupted_run()` now refuses a pending migration that looks like a rename of one that already ran.',
			'body'    => 'The resume used to force the run, which skipped the rename check. A migration renamed in the next release then ran a second time.' . "\n\n"
				. 'The resume now throws `RenamedMigrationException`, like any other run. Fix the file name, or run `wp {slug} migrations run --force` by hand.',
			'modules' => array( 'migrations' ),
		),
		array(
			'title'   => 'Cookie names are checked',
			'summary' => '`Cookie` throws `InvalidArgumentException` for a name with anything other than letters, digits, `_` and `-`.',
			'body'    => 'PHP reads a `.` in a cookie name back as `_`, so such a cookie never read back. A space, `;` or `=` made `setcookie()` throw.' . "\n\n"
				. 'What to check:' . "\n\n"
				. '- **Rename a cookie with another character.** A cookie already stored under such a name is no longer read.' . "\n"
				. '- **Keep a flash under 64 KB.** A larger flash is refused with a notice and stored nothing. Store the data elsewhere and flash its identifier.',
			'modules' => array( 'cookie' ),
		),
		array(
			'title'   => 'Fields keep backslashes, and return their default',
			'summary' => '`Fields::set()` now stores backslashes as given, and `Fields::get()` returns the field\'s default when nothing is stored.',
			'body'    => '`Fields::set()` used to drop backslashes, so `C:\\temp` was stored as `C:temp`. A value you slashed by hand to work around it now keeps the extra slashes.' . "\n\n"
				. 'What else changed:' . "\n\n"
				. '- **`get()` returns `default_value()`** when nothing is stored and you pass no fallback.' . "\n"
				. '- **An array field shown in REST must state `items`** in its schema. Discovery now throws without it, since WordPress refused to register the field.' . "\n"
				. '- **A field WordPress refuses to register is protected.** No user can edit it through the meta screens, and `Fields` refuses to write it. A debug notice names the field.',
			'modules' => array( 'fields' ),
		),
		array(
			'title'   => 'Duplicates, class rules and `args()` parameters are checked',
			'summary' => 'A `Distinct` list refuses items that match once cleaned, a class rule is held to the property limits, and a typed `args()` parameter is validated.',
			'body'    => 'What may now refuse a value or a declaration:' . "\n\n"
				. '- **A list with `Distinct` refuses items that become equal once cast or cleaned.** `?ids=5,05` used to reach `handle()` as `[5, 5]`.' . "\n"
				. '- **A `#[Rule]` on a `Structure` class throws for a keyword WordPress does not check on objects,** such as `maxLength`. It also throws when two class rules state one keyword. Move the limit to a property, or merge the rules.' . "\n"
				. '- **A parameter stated only in `RestRoute::args()` is checked against its schema** when it has a `type`, even with its own `sanitize_callback`. Give it a `validate_callback` to check it yourself.',
			'modules' => array( 'validation' ),
		),
		array(
			'title'   => 'An AJAX error is one object',
			'summary' => 'An AJAX action\'s error now arrives as `data: { code, message, … }`, not as a list. JavaScript that reads `data[0]` needs `data.code` and `data.message`.',
			'body'    => 'A `WP_Error` from `handle()` or `permission_check()`, and the module\'s own 403, came as a list of `{ code, message }`, and the error\'s data was dropped. A refused argument already came as one object. Now every error has that shape:' . "\n\n"
				. '```json' . "\n"
				. '{"success":false,"data":{"code":"slug_taken","message":"That slug is taken.","field":"slug"}}' . "\n"
				. '```' . "\n\n"
				. 'The error\'s data joins the object, except its `status`, which is the response\'s own status. Read `response.data.code` and `response.data.message` in your JavaScript.',
			'modules' => array( 'ajax' ),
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
			'body'    => '`wp zt make block` wrote the plugin slug where the text domain belongs, so in a plugin whose text domain differs from its slug, the block\'s strings are looked up in a catalog that does not exist and are never translated. Nothing changes where the two are the same. In each block under `src/blocks/`, change:' . "\n\n"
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
