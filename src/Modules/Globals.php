<?php

/**
 * Globals API: Globals module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;

/**
 * An in-memory registry for values shared during one request.
 *
 * Unlike Options, this module never writes to the database. One module can
 * store a value, and another module can read it later in the same request. No
 * global and no database round trip is needed.
 *
 * @example Sharing a value across one request
 * `has()` tells a stored `null` from an absent key. `get()` returns `null` for
 * both.
 *
 * ```
 * $globals = $plugin->get( Globals::class );
 *
 * $globals->set( 'current_job', $job );
 *
 * // Elsewhere in the same request:
 * if ( $globals->has( 'current_job' ) ) {
 *     $job = $globals->get( 'current_job' );
 * }
 *
 * // get() takes a fallback for a key that was never set:
 * $mode = $globals->get( 'render_mode', 'default' );
 * ```
 */
class Globals extends Module {

	/**
	 * The stored values.
	 *
	 * @var array<string, mixed>
	 */
	private array $registry = array();

	/**
	 * Store a value under a key.
	 *
	 * Setters here do not chain. Only the builder methods of `Plugin` are
	 * fluent.
	 *
	 * @rationale
	 * Every setter here returns void. A setter that returned `$this` would make
	 * `$globals->set(...)->set(...)` work. The same call on the `Options` store
	 * is a fatal error.
	 *
	 * The two stores would read alike and behave differently.
	 *
	 * @param string $key   The registry key.
	 * @param mixed  $value The value to store.
	 * @return void
	 */
	public function set( string $key, $value ): void {
		$this->registry[ $key ] = $value;
	}

	/**
	 * Read a stored value.
	 *
	 * A value stored as null is returned as null. It is not confused with a key
	 * that was never set. The method checks existence with has() and not with a
	 * null comparison.
	 *
	 * @param string $key      The registry key.
	 * @param mixed  $fallback Returned when the key does not exist.
	 * @return mixed The stored value, or `$fallback`.
	 */
	public function get( string $key, $fallback = null ): mixed {
		if ( $this->has( $key ) ) {
			return $this->registry[ $key ];
		}

		return $fallback;
	}

	/**
	 * Whether a value is stored under a key.
	 *
	 * @param string $key The registry key.
	 * @return bool True if the key exists, false otherwise.
	 */
	public function has( string $key ): bool {
		return \array_key_exists( $key, $this->registry );
	}

	/**
	 * Remove a value.
	 *
	 * Removing something that was never there is not an error.
	 *
	 * @param string $key The key to remove.
	 * @return void
	 */
	public function delete( string $key ): void {
		unset( $this->registry[ $key ] );
	}
}
