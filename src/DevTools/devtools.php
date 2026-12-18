<?php

/**
 * DevTools: the development tooling of each module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

// Required by the DevTools commands, never requested directly.
defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\DevTools\Tools\AbilitiesDevTools;
use Zestry\WPToolkit\DevTools\Tools\AdminPagesDevTools;
use Zestry\WPToolkit\DevTools\Tools\AjaxDevTools;
use Zestry\WPToolkit\DevTools\Tools\AssetsDevTools;
use Zestry\WPToolkit\DevTools\Tools\BlocksDevTools;
use Zestry\WPToolkit\DevTools\Tools\CLIDevTools;
use Zestry\WPToolkit\DevTools\Tools\CronDevTools;
use Zestry\WPToolkit\DevTools\Tools\FieldsDevTools;
use Zestry\WPToolkit\DevTools\Tools\IconsLibraryDevTools;
use Zestry\WPToolkit\DevTools\Tools\KernelDevTools;
use Zestry\WPToolkit\DevTools\Tools\MetaBoxesDevTools;
use Zestry\WPToolkit\DevTools\Tools\MigrationsDevTools;
use Zestry\WPToolkit\DevTools\Tools\PostTypesDevTools;
use Zestry\WPToolkit\DevTools\Tools\QueueDevTools;
use Zestry\WPToolkit\DevTools\Tools\RestApiDevTools;
use Zestry\WPToolkit\DevTools\Tools\SiteHealthDevTools;
use Zestry\WPToolkit\DevTools\Tools\ValidationDevTools;
use Zestry\WPToolkit\DevTools\Tools\ViewsDevTools;
use Zestry\WPToolkit\Kernel\Plugin;
use Zestry\WPToolkit\Modules\Abilities\Abilities;
use Zestry\WPToolkit\Modules\AdminPages\AdminPages;
use Zestry\WPToolkit\Modules\Ajax\Ajax;
use Zestry\WPToolkit\Modules\Assets\Assets;
use Zestry\WPToolkit\Modules\Blocks\Blocks;
use Zestry\WPToolkit\Modules\CLI\CLI;
use Zestry\WPToolkit\Modules\Cron\Cron;
use Zestry\WPToolkit\Modules\Fields\Fields;
use Zestry\WPToolkit\Modules\IconsLibrary\IconsLibrary;
use Zestry\WPToolkit\Modules\MetaBoxes\MetaBoxes;
use Zestry\WPToolkit\Modules\Migrations\Migrations;
use Zestry\WPToolkit\Modules\PostTypes\PostTypes;
use Zestry\WPToolkit\Modules\Queue\Queue;
use Zestry\WPToolkit\Modules\RestApi\RestApi;
use Zestry\WPToolkit\Modules\SiteHealth\SiteHealth;
use Zestry\WPToolkit\Modules\Validation\Validation;
use Zestry\WPToolkit\Modules\Views;

/**
 * Each module's development tooling: module class => its `ModuleDevTools` class.
 *
 * The `wp zt` commands ask every class here for its part. A module absent from
 * the map has no tooling, and the commands skip it. `Plugin` stands for the
 * kernel, which owns the `make` types no module does.
 *
 * A plugin's own `.dev-tools.config.php` has the same shape. Its entries add to
 * this map, or replace an entry for the same module.
 *
 * @rationale
 * Apart from `registry.php`, which says what `wp zt add` can install. This map
 * says how to inspect what is installed, and will name modules the registry
 * never copies.
 */
return array(
	Plugin::class       => KernelDevTools::class,
	Abilities::class    => AbilitiesDevTools::class,
	AdminPages::class   => AdminPagesDevTools::class,
	Ajax::class         => AjaxDevTools::class,
	Assets::class       => AssetsDevTools::class,
	Blocks::class       => BlocksDevTools::class,
	CLI::class          => CLIDevTools::class,
	Cron::class         => CronDevTools::class,
	Fields::class       => FieldsDevTools::class,
	IconsLibrary::class => IconsLibraryDevTools::class,
	MetaBoxes::class    => MetaBoxesDevTools::class,
	Migrations::class   => MigrationsDevTools::class,
	PostTypes::class    => PostTypesDevTools::class,
	Queue::class        => QueueDevTools::class,
	RestApi::class      => RestApiDevTools::class,
	SiteHealth::class   => SiteHealthDevTools::class,
	Validation::class   => ValidationDevTools::class,
	Views::class        => ViewsDevTools::class,
);
