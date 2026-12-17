<?php

/**
 * Transients API: Transients module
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
 * Reads and writes transients, under keys namespaced to your plugin.
 *
 * WordPress decides where a transient is stored. An external object cache
 * holds it when the site has one, and the options table when it does not. You
 * get the same API either way.
 *
 * Pass keys unprefixed. Every plugin's transients share one namespace, so
 * `Transients` stores `'rates'` as `{plugin-slug}_rates`, which cannot collide
 * with another plugin's `rates`.
 *
 * Values come back exactly as you stored them, `false` and `null` included. You
 * can store "we asked and there was nothing", and {@see has()} tells that apart
 * from never having asked.
 *
 * > [!CAUTION]
 * > **Treat every transient value as optional.** An object cache can evict a
 * > transient before its expiry, and a deploy can clear the cache. Store
 * > anything you cannot recompute in [`Options`](../options/README.md).
 *
 * A value that only has to survive the current request is cheaper in
 * [`Globals`](../globals/README.md).
 *
 * @example Storing something expensive to work out
 * `remember()` returns the stored value on a hit. On a miss it runs the
 * callback, stores the result and returns it.
 *
 * ```
 * public function get_summary(): array {
 *     return $this->with( Transients::class )->remember(
 *         'summary',
 *         fn () => $this->build_summary(),
 *         HOUR_IN_SECONDS
 *     );
 * }
 * ```
 *
 * @example Reading and writing directly
 * ```
 * $this->with( Transients::class )->set( 'rates', $rates, 15 * MINUTE_IN_SECONDS );
 *
 * $rates = $this->with( Transients::class )->get( 'rates', array() );
 *
 * $this->with( Transients::class )->delete( 'rates' );
 * ```
 */
class Transients extends Module {

	/**
	 * The longest a key may be once prefixed. Keep keys short.
	 *
	 * @rationale Without an object cache a transient is two options, `_transient_{key}` and
	 * `_transient_timeout_{key}`, and `option_name` is `varchar(191)`. The
	 * longer prefix is 19 characters, so 172 is what remains.
	 */
	public const MAX_KEY_LENGTH = 172;

	/**
	 * The key every value is wrapped under before storing.
	 *
	 * WordPress returns `false` from `get_transient()` for a missing key, so a
	 * stored `false` would look like a miss.
	 *
	 * It would also differ between sites. An object cache returns the `false`
	 * you stored, and the options table turns it into `''`. With the wrapper,
	 * the presence of this key is the answer, and the value beneath it is
	 * whatever you stored.
	 *
	 * @internal Storage detail. Read values through {@see get()}, not by calling
	 * `get_transient()` yourself.
	 */
	protected const VALUE_KEY = 'v';

	/**
	 * Read a stored value.
	 *
	 * @param string $key     Your own key, unprefixed.
	 * @param mixed  $fallback Returned when nothing is stored. Defaults to null.
	 * @return mixed The stored value, or `$fallback`.
	 * @throws \InvalidArgumentException When the key is empty or too long.
	 */
	public function get( string $key, mixed $fallback = null ): mixed {
		$stored = \get_transient( $this->get_prefixed_key( $key ) );

		return $this->is_stored( $stored ) ? $stored[ self::VALUE_KEY ] : $fallback;
	}

	/**
	 * Store a value.
	 *
	 * Any serializable value, `false` and `null` included.
	 *
	 * @param string $key   Your own key, unprefixed.
	 * @param mixed  $value Anything serializable.
	 * @param int    $ttl   Seconds to keep it. 0 means no expiry. WordPress then autoloads it on every request, so use it only for small values with a fixed key.
	 * @return void
	 * @throws \InvalidArgumentException When the key is empty or too long.
	 */
	public function set( string $key, mixed $value, int $ttl ): void {
		\set_transient(
			$this->get_prefixed_key( $key ),
			array( self::VALUE_KEY => $value ),
			$ttl
		);
	}

	/**
	 * Whether a value is stored under this key.
	 *
	 * Unlike `null !== get()`, it tells a stored `null` from a missing key.
	 *
	 * @param string $key Your own key, unprefixed.
	 * @return bool True when something is stored, whatever its value.
	 * @throws \InvalidArgumentException When the key is empty or too long.
	 */
	public function has( string $key ): bool {
		return $this->is_stored( \get_transient( $this->get_prefixed_key( $key ) ) );
	}

	/**
	 * Delete a stored value.
	 *
	 * Deleting a key that was never stored is not an error.
	 *
	 * There is no "delete all": keep your own list of keys, or use a short `$ttl`.
	 *
	 * @param string $key Your own key, unprefixed.
	 * @return void
	 * @throws \InvalidArgumentException When the key is empty or too long.
	 */
	public function delete( string $key ): void {
		\delete_transient( $this->get_prefixed_key( $key ) );
	}

	/**
	 * Read a value, or work it out, store it and return it.
	 *
	 * The callback runs only on a miss. Whatever it returns is stored, `null` and
	 * `false` included, so "there was nothing" is remembered too.
	 *
	 * To skip storing on failure, throw from the callback. The exception reaches
	 * your caller and nothing is stored. A returned `WP_Error` is a value like
	 * any other and is kept for the whole `$ttl`.
	 *
	 * @param string   $key      Your own key, unprefixed.
	 * @param callable $callback Works the value out. Called with no arguments.
	 * @param int      $ttl      Seconds to keep it. 0 means no expiry and autoloading, as for {@see set()}.
	 * @return mixed The stored value, or what the callback returned.
	 * @throws \InvalidArgumentException When the key is empty or too long.
	 */
	public function remember( string $key, callable $callback, int $ttl ): mixed {
		$stored = \get_transient( $this->get_prefixed_key( $key ) );

		if ( $this->is_stored( $stored ) ) {
			return $stored[ self::VALUE_KEY ];
		}

		$value = $callback();

		$this->set( $key, $value, $ttl );

		return $value;
	}

	/**
	 * Whether what came back from WordPress is one of ours.
	 *
	 * @param mixed $stored Whatever `get_transient()` returned.
	 * @return bool True when it is a stored value rather than a miss.
	 */
	protected function is_stored( mixed $stored ): bool {
		return \is_array( $stored ) && \array_key_exists( self::VALUE_KEY, $stored );
	}

	/**
	 * Your key with the plugin's prefix, checked for length.
	 *
	 * It throws for a key that is too long, because the database truncates an
	 * over-long transient key. Two different keys could then become one and return
	 * each other's values.
	 *
	 * @param string $key Your own key, unprefixed.
	 * @return string The prefixed key WordPress will store under.
	 * @throws \InvalidArgumentException When the key is empty or too long.
	 */
	protected function get_prefixed_key( string $key ): string {
		if ( '' === \trim( $key ) ) {
			throw new \InvalidArgumentException( 'A transient key cannot be empty.' );
		}

		$prefixed = $this->get_plugin()->get_namespaced_name( $key );

		if ( \strlen( $prefixed ) > self::MAX_KEY_LENGTH ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'The transient key "%1$s" becomes %2$d characters once prefixed, and the limit is %3$d. Shorten it, or hash it with md5().',
					\esc_html( $key ),
					(int) \strlen( $prefixed ),
					(int) self::MAX_KEY_LENGTH
				)
			);
		}

		return $prefixed;
	}
}
