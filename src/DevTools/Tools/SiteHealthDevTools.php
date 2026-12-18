<?php

/**
 * DevTools API: SiteHealthDevTools class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools\Tools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\DevTools\Abstracts\ModuleDevTools;
use Zestry\WPToolkit\DevTools\Make\MakeDebugSection;
use Zestry\WPToolkit\DevTools\Make\MakeHealthCheck;

/**
 * The development tooling of the `site-health` module.
 */
class SiteHealthDevTools extends ModuleDevTools {

	/**
	 * Every check and debug section, by the identifier it registers under.
	 *
	 * @param object $module The plugin's live `SiteHealth`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$rows = array();

		foreach ( $module->get_discovered_checks() as $id => $check ) {
			$rows[] = $this->row( 'health check', (string) $id, '"' . $check->label() . '"', $this->get_file_of( $check ) );
		}

		foreach ( $module->get_discovered_sections() as $id => $section ) {
			$rows[] = $this->row( 'debug section', (string) $id, '"' . $section->label() . '"', $this->get_file_of( $section ) );
		}

		return $rows;
	}

	/**
	 * The `wp zt make` types that write this module's files.
	 *
	 * @return array<int, class-string<\Zestry\WPToolkit\DevTools\Abstracts\MakeCommand>>
	 */
	public function get_make_commands(): array {
		return array( MakeHealthCheck::class, MakeDebugSection::class );
	}
}
