<?php

/**
 * DevTools: module registry
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

// Required by the DevTools commands, never requested directly.
defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Modules\Abilities\Abilities;
use Zestry\WPToolkit\Modules\AdminPages\AdminPages;
use Zestry\WPToolkit\Modules\Assets\Assets;
use Zestry\WPToolkit\Modules\Ajax\Ajax;
use Zestry\WPToolkit\Modules\Blocks\Blocks;
use Zestry\WPToolkit\Modules\CLI\CLI;
use Zestry\WPToolkit\Modules\Cron\Cron;
use Zestry\WPToolkit\Modules\Fields\Fields;
use Zestry\WPToolkit\Modules\FileTransients;
use Zestry\WPToolkit\Modules\IconsLibrary\IconsLibrary;
use Zestry\WPToolkit\Modules\Log;
use Zestry\WPToolkit\Modules\MetaBoxes\MetaBoxes;
use Zestry\WPToolkit\Modules\Migrations\Migrations;
use Zestry\WPToolkit\Modules\Options;
use Zestry\WPToolkit\Modules\PostTypes\PostTypes;
use Zestry\WPToolkit\Modules\Queue\Queue;
use Zestry\WPToolkit\Modules\RestApi\RestApi;
use Zestry\WPToolkit\Modules\SiteHealth\SiteHealth;
use Zestry\WPToolkit\Modules\Cookie;
use Zestry\WPToolkit\Modules\Transients;
use Zestry\WPToolkit\Modules\DB;
use Zestry\WPToolkit\Modules\Globals;
use Zestry\WPToolkit\Modules\Path;
use Zestry\WPToolkit\Modules\Request\Request;
use Zestry\WPToolkit\Modules\Validation\Validation;
use Zestry\WPToolkit\Modules\Views;

/**
 * What `wp zt add <name>` can install.
 *
 * One flat list keyed by the name the commands take, matching `bootstrap.php`.
 * Everything here is a module, so `wp zt add path` needs no qualifier.
 *
 * `source` is the class itself. The rest is derived from it and not restated.
 *
 * PSR-4 gives the file (`Zestry\WPToolkit\Modules\Path` ->
 * `src/Modules/Path.php`).
 *
 * A last namespace segment that matches the class name marks a module with a
 * directory of its own:
 *
 * - `Modules\Ajax\Ajax` -> copy `src/Modules/Ajax/`.
 * - `Modules\Path` -> copy the one file.
 *
 * `depends` names other entries that must be copied alongside. `add` resolves
 * the full transitive closure before copying anything. Requesting `rest-api`
 * also brings in `path`, and the caller does not need to know it exists.
 *
 * `requires` is the oldest WordPress the entry works on. An entry that works on
 * any WordPress omits it. The commands compare it with your plugin's own
 * `Requires at least:` header, not with the WordPress on a developer's machine.
 *
 * `wp zt add` refuses an entry that your plugin's header does not cover,
 * including an entry pulled in as a dependency. `wp zt doctor` reports such an
 * entry already on disk.
 *
 * `::class` resolves at compile time from the literal name, so this file loads none of
 * the classes it names. It stays plain data, read before any autoloader for the
 * *target* project necessarily exists.
 *
 * @return array<string, array{source: class-string, requires?: string, depends?: string[]}>
 */
return array(
	'path'            => array(
		'source'  => Path::class,
		'depends' => array(),
	),
	'validation'      => array(
		'source'  => Validation::class,
		'depends' => array(),
	),
	'request'         => array(
		'source'  => Request::class,
		'depends' => array( 'validation' ),
	),
	'cookie'          => array(
		'source'  => Cookie::class,
		// `transients` only for a flash too large to fit in a cookie; the
		// common case never touches the database.
		'depends' => array( 'transients' ),
	),
	'globals'         => array(
		'source'  => Globals::class,
		'depends' => array(),
	),
	'transients'      => array(
		'source'  => Transients::class,
		'depends' => array(),
	),
	'file-transients' => array(
		'source'  => FileTransients::class,
		'depends' => array( 'path' ),
	),
	'db'              => array(
		'source'  => DB::class,
		'depends' => array(),
	),
	'views'           => array(
		'source'  => Views::class,
		'depends' => array( 'path' ),
	),
	'assets'          => array(
		'source'  => Assets::class,
		'depends' => array( 'path' ),
	),
	'log'             => array(
		'source'  => Log::class,
		'depends' => array(),
	),
	'options'         => array(
		'source'  => Options::class,
		'depends' => array(),
	),
	'ajax'            => array(
		'source'  => Ajax::class,
		'depends' => array( 'path', 'request', 'validation' ),
	),
	'admin-pages'     => array(
		'source'  => AdminPages::class,
		// `views` because AdminPage::view() is the default way a page
		// renders, and a page whose markup is a concatenated string
		// stops being reviewable long before it stops growing.
		'depends' => array( 'cookie', 'path', 'views' ),
	),
	'rest-api'        => array(
		'source'  => RestApi::class,
		'depends' => array( 'path', 'request', 'validation' ),
	),
	'cli'             => array(
		'source'  => CLI::class,
		'depends' => array( 'path' ),
	),
	'cron'            => array(
		'source'  => Cron::class,
		'depends' => array( 'path' ),
	),
	'fields'          => array(
		'source'  => Fields::class,
		'depends' => array( 'path' ),
	),
	'post-types'      => array(
		'source'  => PostTypes::class,
		'depends' => array( 'path' ),
	),
	'blocks'          => array(
		'source'  => Blocks::class,
		'depends' => array( 'path' ),
	),
	'meta-boxes'      => array(
		'source'  => MetaBoxes::class,
		'depends' => array( 'path', 'fields' ),
	),
	'site-health'     => array(
		'source'  => SiteHealth::class,
		'depends' => array( 'path' ),
	),
	'abilities'       => array(
		'source'   => Abilities::class,
		'requires' => '7.1',
		'depends'  => array( 'path', 'validation' ),
	),
	'icons-library'   => array(
		'source'   => IconsLibrary::class,
		'requires' => '7.1',
		'depends'  => array( 'path' ),
	),
	'migrations'      => array(
		'source'  => Migrations::class,
		'depends' => array( 'path', 'db', 'options', 'cli' ),
	),
	'queue'           => array(
		'source'  => Queue::class,
		// `migrations` because the queue table is created by a migration this
		// module ships, rather than by a schema change made behind your back.
		'depends' => array( 'path', 'db', 'cli', 'migrations' ),
	),
);
