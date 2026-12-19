<?php

/**
 * DevTools API: ModuleDevTools base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Abstracts;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;

/**
 * The development tooling of one module: what the `wp zt` commands ask it.
 *
 * Each module that has something to report names one of these in the DevTools
 * map. The commands stay generic: `describe` lists what every module registers,
 * and `doctor` collects every module's problems. A module without tooling is
 * skipped.
 *
 * Every part has an empty default, so a class overrides only the parts it has.
 *
 * The module passed in is the plugin's live instance. It is usually the plugin's
 * copy of the toolkit class, so `instanceof` against this package's class is
 * false. Call only its public methods.
 *
 * @rationale
 * One class per module, not one per command (Iulian, Dec 2026). A module's
 * describe, doctor and make parts change together, and the commands stay small.
 * The class lives in the DevTools and is never copied, so no release zip
 * carries it.
 */
abstract class ModuleDevTools implements PluginAware {

	use WithPlugin;

	/**
	 * What the module registers, one row per name it registered.
	 *
	 * `kind` says what the row is, such as `route` or `page`. `name` is what
	 * WordPress knows it by. `detail` is one short line about it.
	 *
	 * `file` is the absolute path of the file it came from, or empty. `describe`
	 * turns it into the layer and a path relative to the plugin.
	 *
	 * @param object $module The plugin's live instance of the module.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		unset( $module );

		return array();
	}

	/**
	 * What is wrong with the module on this site, one row per problem.
	 *
	 * Report only what fails without an error at runtime.
	 *
	 * `title` is one sentence naming what is wrong. `detail` says what it causes
	 * and what to do. `where` is a path relative to the plugin, or empty.
	 *
	 * @param object $module The plugin's live instance of the module.
	 * @return array<int, array{title: string, detail: string, where: string}>
	 */
	public function get_problems( object $module ): array {
		unset( $module );

		return array();
	}

	/**
	 * The `wp zt make` types this module adds, each a `MakeCommand` subclass.
	 *
	 * Each class registers as `wp zt make <type>`, where the type is its
	 * `get_type()`. Its `handle()` docblock is what `wp help` prints.
	 *
	 * @return array<int, class-string<MakeCommand>>
	 */
	public function get_make_commands(): array {
		return array();
	}

	/**
	 * Return the file a discovered instance was declared in.
	 *
	 * A discovered file returns `new class() extends ...`, so the class of the
	 * instance is declared in that file.
	 *
	 * @param object $instance A discovered instance.
	 * @return string The absolute path, or empty for a class with no file.
	 */
	protected function get_file_of( object $instance ): string {
		$file = ( new \ReflectionObject( $instance ) )->getFileName();

		return false === $file ? '' : $file;
	}

	/**
	 * Find a file through the plugin's layers, as its module would.
	 *
	 * @param object $module The plugin's own copy of the module.
	 * @param string $path   A path under a layer, such as `resources/jobs/sync.php`.
	 * @return string|null The absolute path of the copy in use, or null when no layer has it.
	 */
	protected function locate_file( object $module, string $path ): ?string {
		return $module->get_plugin()->get_layers()->locate( $path );
	}

	/**
	 * Build one registration row.
	 *
	 * @param string $kind   What the row is, such as `route`.
	 * @param string $name   What WordPress knows it by.
	 * @param string $detail One short line about it.
	 * @param string $file   The absolute path of the file it came from, or empty.
	 * @return array{kind: string, name: string, detail: string, file: string}
	 */
	protected function row( string $kind, string $name, string $detail = '', string $file = '' ): array {
		return array(
			'kind'   => $kind,
			'name'   => $name,
			'detail' => $detail,
			'file'   => $file,
		);
	}

	/**
	 * Build one problem row.
	 *
	 * @param string $title  One sentence naming what is wrong.
	 * @param string $detail What it causes, and what to do.
	 * @param string $where  A path relative to the plugin, or empty.
	 * @return array{title: string, detail: string, where: string}
	 */
	protected function problem( string $title, string $detail, string $where = '' ): array {
		return array(
			'title'  => $title,
			'detail' => $detail,
			'where'  => $where,
		);
	}
}
