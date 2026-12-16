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
 * Provides recursive, depth-limited, convention-based file discovery.
 *
 * A module using this trait can enumerate the PHP (or other) files under one
 * of its own folders without hand-rolling directory recursion. Discovery
 * honors a simple naming convention instead of a manifest or config file: any
 * file or directory whose name begins with `.` or `-` is treated as
 * private and excluded, which lets a module ship a folder such as
 * `-partials/` or `.disabled/` that is never picked up as a discoverable
 * unit. This is the shared file-walking primitive behind every file-discovery
 * module, each of which finds its own units by scanning a folder rather than
 * requiring explicit registration.
 */
trait WithFolderWalker {

	/**
	 * Recursively enumerate non-hidden files with one of the requested extensions.
	 *
	 * Results are relative to `$root_dir`, which lets callers safely prepend their
	 * own base path. Any entry whose name begins with `.` or `-` is treated as
	 * private and pruned: a private directory is never descended into, so
	 * `-disabled/` genuinely disables everything beneath it. A symlinked
	 * directory is not descended into either; a symlinked file is found.
	 *
	 * A name ending in a requested extension is taken to be a file without
	 * asking the filesystem, so name no directory `something.php`: it would be
	 * listed, and loading it fails. While a module's plugin is in debug mode, each
	 * such name is checked and a folder throws `DiscoveryException`; `wp zt
	 * doctor` reports one too.
	 *
	 * Results are sorted, so discovery order is deterministic across machines.
	 * A leaf sorts before its own namespace (`a.php` before `a/b.php`).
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

		// Only a module has a plugin to ask; the devtools walk their own stubs.
		$debugging = $this instanceof Module && $this->get_plugin()->is_plugin_debug();

		$this->scan_folder( \rtrim( $root_dir, '/\\' ), '', $suffixes, $depth, $debugging, $result );

		// scandir() is asked not to sort; one sort over the whole
		// relative paths is what puts a leaf before its own namespace.
		// Migrations depends on this sort for correctness (the timestamp prefix
		// is the run order), PostTypes for admin-menu ordering, CLI for a
		// reproducible collision message. Not natsort(): it preserves keys
		// (breaking the string[] contract) and silently rescues mismatched
		// migration prefix widths that should fail visibly.
		\sort( $result );

		return $result;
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

			// Asked only of a name that is not a file wanted: checking every
			// entry was three quarters of the walk.
			$path = $dir . '/' . $name;

			if ( 1 !== $levels_left && \is_dir( $path ) && ! \is_link( $path ) ) {
				$this->scan_folder( $path, $prefix . $name . '/', $suffixes, $levels_left - 1, $debugging, $result );
			}
		}
	}

	/**
	 * Determine whether a file or directory name is conventionally private.
	 *
	 * This is the single source of truth for the naming convention that
	 * walk_folder() uses to decide what to skip; keeping the rule here (rather
	 * than inline in the filter callback) makes it reusable and independently
	 * testable.
	 *
	 * A leading underscore is **not** private, despite being a common convention
	 * elsewhere. WordPress gives it meaning of its own -- a meta key starting
	 * with `_` is protected meta -- and a file named for what it registers
	 * cannot then be named at all. Use a leading `-` for a file the walker
	 * should skip.
	 *
	 * @param string $name The base name to test.
	 * @return bool True when the name begins with `.` or `-`.
	 */
	private function is_private_name( string $name ): bool {
		return $name !== '' && ( $name[0] === '.' || $name[0] === '-' );
	}
}
