<?php

/**
 * Core API: WithFolderWalker trait
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel\Traits;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;

/**
 * Finds the files under one folder.
 *
 * Discovery modules read their folder through {@see \Zestry\WPToolkit\Kernel\Layers::find_files()},
 * which walks it in every layer with this trait. Drop a file in the folder and
 * the module finds it.
 *
 * **A file or directory whose name begins with `.` or `-` is private.** The walk
 * skips it. Ship a folder such as `-partials/` or `.disabled/` and no module
 * picks it up.
 */
trait WithFolderWalker {

	/**
	 * Returns the non-hidden files with a requested extension, below a directory.
	 *
	 * Each path is relative to `$root_dir`, so you can prepend your own base path.
	 * An entry whose name begins with `.` or `-` is private and skipped.
	 *
	 * - The walk never descends into a private directory, so `-disabled/` disables
	 *   everything beneath it.
	 * - It does not descend into a symlinked directory, but it finds a symlinked
	 *   file.
	 *
	 * A name ending in a requested extension counts as a file without a check on
	 * the filesystem. Do not name a directory `something.php`: the walk lists it,
	 * and loading it fails.
	 *
	 * In plugin debug mode, the walk checks each such name and throws
	 * `DiscoveryException` for a folder. `wp zt doctor` reports one too.
	 *
	 * The paths are sorted, so discovery order is the same on every machine. A
	 * leaf sorts before its own namespace (`a.php` before `a/b.php`).
	 *
	 * @param string   $root_dir   The root directory to start walking from.
	 * @param string[] $extensions File extensions to include (default: ['php']).
	 * @param int      $depth      Maximum depth to traverse: `1` examines only the
	 *                             root directory, `0` walks all descendants, and any
	 *                             other positive value limits how many directory
	 *                             levels, counting the root, are visited.
	 * @return string[] Relative file paths matching the requested extensions.
	 * @throws \UnexpectedValueException When a directory cannot be read.
	 * @throws DiscoveryException When debugging, and a folder is named like a file.
	 *
	 * @internal
	 */
	protected function walk_folder( string $root_dir, array $extensions = array( 'php' ), int $depth = 0 ): array {
		$result = array();

		$suffixes = array();

		foreach ( $extensions as $extension ) {
			$suffixes[] = '.' . $extension;
		}

		$debugging = $this->is_checking_walked_names();

		$this->scan_folder( \rtrim( $root_dir, '/\\' ), '', $suffixes, $depth, $debugging, $result );

		// Sort the relative paths once, so a leaf sorts before its own namespace.
		// Migrations (run order), PostTypes (menu order) and CLI (collision message) depend on it.
		// Do not use natsort(): it keeps keys, and it hides migration prefixes of different widths.
		\sort( $result );

		return $result;
	}

	/**
	 * Returns whether the walk checks that each name taken for a file is one.
	 *
	 * @return bool True in plugin debug mode, for a module.
	 *
	 * @internal
	 */
	protected function is_checking_walked_names(): bool {
		// Only a module has a plugin to ask; the devtools walk their own stubs.
		return $this instanceof Module && $this->get_plugin()->is_plugin_debug();
	}

	/**
	 * Collect one directory's matching files, then descend into its subdirectories.
	 *
	 * @param string   $dir         Absolute directory, without a trailing slash.
	 * @param string   $prefix      Its path relative to the root, with a trailing slash; empty for the root.
	 * @param string[] $suffixes    File extensions to include, each with its leading dot.
	 * @param int      $levels_left Directory levels still to visit, this one included; `0` for no limit.
	 * @param bool     $debugging   Whether to check that each name taken for a file is one.
	 * @param string[] $result      Relative paths found so far.
	 * @return void
	 * @throws \UnexpectedValueException When the directory cannot be read.
	 * @throws DiscoveryException When debugging, and a folder is named like a file.
	 */
	private function scan_folder( string $dir, string $prefix, array $suffixes, int $levels_left, bool $debugging, array &$result ): void {
		// Unsorted: walk_folder() sorts the whole result once, at the end.
		$names = \is_dir( $dir ) ? \scandir( $dir, \SCANDIR_SORT_NONE ) : false;

		if ( false === $names ) {
			throw new \UnexpectedValueException( 'Cannot read the directory ' . \esc_html( $dir ) );
		}

		foreach ( $names as $name ) {
			// Covers `.` and `..` as well as every private name.
			if ( $this->is_private_name( $name ) ) {
				continue;
			}

			foreach ( $suffixes as $suffix ) {
				if ( \str_ends_with( $name, $suffix ) ) {
					if ( $debugging && ! \is_file( $dir . '/' . $name ) ) {
						throw DiscoveryException::folder_named_like_a_file( \esc_html( $dir . '/' . $name ) );
					}

					$result[] = $prefix . $name;

					continue 2;
				}
			}

			// Check the filesystem only for a name that is not a wanted file: checking every entry took three quarters of the walk.
			$path = $dir . '/' . $name;

			if ( 1 !== $levels_left && \is_dir( $path ) && ! \is_link( $path ) ) {
				$this->scan_folder( $path, $prefix . $name . '/', $suffixes, $levels_left - 1, $debugging, $result );
			}
		}
	}

	/**
	 * Returns whether a file or directory name is private.
	 *
	 * walk_folder() uses this method to decide what to skip.
	 *
	 * A leading underscore is not private, although it is a common convention
	 * elsewhere. WordPress gives it a meaning: a meta key starting with `_` is
	 * protected meta. Treating it as private would make it impossible to name a
	 * file after such a key.
	 *
	 * Use a leading `-` for a file the walker skips.
	 *
	 * @param string $name The base name to test.
	 * @return bool True when the name begins with `.` or `-`.
	 */
	private function is_private_name( string $name ): bool {
		return $name !== '' && ( $name[0] === '.' || $name[0] === '-' );
	}
}
