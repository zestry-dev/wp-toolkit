<?php

/**
 * DevTools API: BlocksDevTools class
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
use Zestry\WPToolkit\DevTools\Make\MakeBlock;

/**
 * The development tooling of the `blocks` module.
 */
class BlocksDevTools extends ModuleDevTools {

	/**
	 * Every built block, as the name in its `block.json`.
	 *
	 * @param object $module The plugin's live `Blocks`.
	 * @return array<int, array{kind: string, name: string, detail: string, file: string}>
	 */
	public function get_registrations( object $module ): array {
		$rows = array();

		foreach ( $module->get_discovered_blocks() as $dir => $path ) {
			$file     = $path . '/block.json';
			$metadata = \is_file( $file ) ? \json_decode( (string) \file_get_contents( $file ), true ) : null;
			$metadata = \is_array( $metadata ) ? $metadata : array();

			$rows[] = $this->row(
				'block',
				(string) ( $metadata['name'] ?? $dir ),
				isset( $metadata['title'] ) ? '"' . $metadata['title'] . '"' : '',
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
		return array( MakeBlock::class );
	}
}
