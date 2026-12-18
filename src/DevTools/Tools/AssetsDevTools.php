<?php

/**
 * DevTools API: AssetsDevTools class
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
use Zestry\WPToolkit\DevTools\Make\MakeScript;

/**
 * The development tooling of the `assets` module.
 */
class AssetsDevTools extends ModuleDevTools {

	/**
	 * Every built entry and shared package, as the handle WordPress has.
	 *
	 * @param object $module The plugin's live `Assets`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$layers = $module->get_plugin()->get_layers();
		$build  = \trim( $module->get_build_root(), '/' );
		$rows   = array();

		foreach ( $module->get_build_manifest() as $handle => $fields ) {
			$built = (string) ( $fields['js'] ?? $fields['css'] ?? '' );
			$file  = '' === $built ? '' : ( $layers->get_paths( $build . '/' . $built )[ $fields['layer'] ?? 'base' ] ?? '' );

			$rows[] = $this->row(
				'shared' === ( $fields['source'] ?? '' ) ? 'shared package' : 'entry',
				(string) $handle,
				\sprintf( '%s%s', (string) ( $fields['kind'] ?? 'script' ), isset( $fields['js'] ) ? '' : ', style only' ),
				$file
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
		return array( MakeScript::class );
	}
}
