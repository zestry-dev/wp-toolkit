<?php

/**
 * DevTools API: AjaxDevTools class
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
use Zestry\WPToolkit\DevTools\Make\MakeAction;

/**
 * The development tooling of the `ajax` module.
 */
class AjaxDevTools extends ModuleDevTools {

	/**
	 * Every action, as the name `admin-ajax.php` takes.
	 *
	 * @param object $module The plugin's live `Ajax`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$rows = array();

		foreach ( $module->get_discovered_actions() as $name => $action ) {
			$rows[] = $this->row(
				'action',
				$module->get_action_slug( (string) $name ),
				$action->is_public() ? 'public' : 'logged in',
				$this->get_file_of( $action )
			);
		}

		return $rows;
	}

	/**
	 * The `wp zt make` types that write this module's files.
	 *
	 * @return array<int, class-string<\Zestry\WPToolkit\DevTools\Abstracts\MakeCommand>>
	 */
	public function get_make_commands(): array {
		return array( MakeAction::class );
	}
}
