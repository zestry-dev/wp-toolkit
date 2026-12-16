<?php

/**
 * Core API: Arr
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel\Helpers;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;


/**
 * The array operations you would otherwise write out at every use.
 *
 * The methods read a nested array without four `isset()` calls. They also keep
 * only the keys you accept and pluck one field from a list of rows. The names
 * and the behavior follow Laravel's `Arr`.
 *
 * The class is static, not a {@see \Zestry\WPToolkit\Kernel\Abstracts\Module}. Every
 * method is a pure function of its arguments, so there is nothing to configure
 * or inject.
 *
 * @example Reading a nested value
 * Each call is one line and replaces a chain of `isset()` calls. It returns the
 * fallback, with no warning, when a step along the path is missing.
 *
 * ```
 * use Acme\Plugin\Core\Kernel\Helpers\Arr;
 *
 * $city = Arr::get( $order, 'billing.address.city', '' );
 * $rate = Arr::get( $settings, array( 'tax', 'rates', 0 ), 0.0 );
 *
 * if ( Arr::has( $request, 'meta.consent' ) ) {
 *     // Present, even when its value is null -- which `get() !== null` cannot tell you.
 * }
 *
 * Arr::set( $settings, 'mail.from.name', 'Acme' );
 * ```
 *
 * A dot in a string path always means one level down, in `get()`, `has()`,
 * `set()` and `forget()` alike. A key that itself contains a dot is reached by
 * passing the path as an array: `get( $data, array( 'acme.version' ) )`.
 *
 * @example Shaping a list
 * ```
 * $emails = Arr::pluck( $orders, 'billing.email' );
 * $by_id  = Arr::pluck( $orders, 'total', 'id' );      // keyed
 *
 * $safe   = Arr::only( $_POST, array( 'name', 'email' ) );
 * $rest   = Arr::except( $attributes, array( 'className' ) );
 *
 * // A value that may arrive as one thing or several, which WordPress does often.
 * foreach ( Arr::wrap( $post_types ) as $post_type ) { ... }
 * ```
 *
 * `pluck()` takes a dotted path where Laravel's takes a plain key. It reads a
 * nested field in one call.
 */
final class Arr {

	/**
	 * Returns a value from a nested array, found by path.
	 *
	 * The method splits a string path on every dot. To read a key that has a dot in
	 * its name, pass the path as an array: `get( $data, array( 'acme.version' ) )`.
	 *
	 * @rationale
	 * `get()`, `has()`, `set()` and `forget()` all split a string path on every dot.
	 * If `get()` tried a literal key first, `set( $d, 'a.b', 2 )` would write
	 * `$d['a']['b']`, and `get( $d, 'a.b' )` could read a different, literal
	 * `'a.b'`.
	 *
	 * One rule for all four has one cost: a literal dotted key needs an array path.
	 * Laravel's methods prefer the literal key.
	 *
	 * @param array<array-key, mixed>       $data    The array to read from.
	 * @param string|array<int, string|int> $path    A dotted path, or its segments.
	 * @param mixed                         $fallback Returned when the path does not resolve.
	 * @return mixed The value found, or `$fallback`.
	 */
	public static function get( array $data, string|array $path, mixed $fallback = null ): mixed {
		$cursor = $data;

		foreach ( self::split_path( $path ) as $segment ) {
			if ( ! \is_array( $cursor ) || ! \array_key_exists( $segment, $cursor ) ) {
				return $fallback;
			}

			$cursor = $cursor[ $segment ];
		}

		return $cursor;
	}

	/**
	 * Returns whether a path resolves, whatever value is at the end of it.
	 *
	 * `null !== get( ... )` gives a different answer. A key that is present and
	 * holds `null` returns true here and false there. An unchecked box and an absent
	 * field differ, and only an absent field means the form never had that field.
	 *
	 * The method splits a string path on every dot. Pass an array to name a key
	 * that has a dot in it.
	 *
	 * @param array<array-key, mixed>       $data The array to look in.
	 * @param string|array<int, string|int> $path A dotted path, or its segments.
	 * @return bool
	 */
	public static function has( array $data, string|array $path ): bool {
		$cursor = $data;

		foreach ( self::split_path( $path ) as $segment ) {
			if ( ! \is_array( $cursor ) || ! \array_key_exists( $segment, $cursor ) ) {
				return false;
			}

			$cursor = $cursor[ $segment ];
		}

		return true;
	}

	/**
	 * Writes a value into a nested array by path and creates what is missing.
	 *
	 * The method takes the array by reference and returns nothing.
	 *
	 * - It creates a step that does not exist.
	 * - It replaces a step that exists and is not an array. The path you give is
	 *   the path you get.
	 * - It splits a string path on every dot, so `set()` and `get()` agree on
	 *   `'a.b'`. Pass an array to write a key that has a dot in its name.
	 *
	 * @param array<array-key, mixed>       $data  The array to write into, by reference.
	 * @param string|array<int, string|int> $path  A dotted path, or its segments.
	 * @param mixed                         $value What to store at the end of it.
	 * @return void
	 */
	public static function set( array &$data, string|array $path, mixed $value ): void {
		$cursor = &$data;

		foreach ( self::split_path( $path ) as $segment ) {
			if ( ! isset( $cursor[ $segment ] ) || ! \is_array( $cursor[ $segment ] ) ) {
				$cursor[ $segment ] = array();
			}

			$cursor = &$cursor[ $segment ];
		}

		$cursor = $value;
	}

	/**
	 * Removes a value from a nested array by path.
	 *
	 * A path that does not resolve is not an error, and the array stays as it is.
	 * The method splits a string path on every dot. Pass an array to remove a key
	 * that has a dot in its name.
	 *
	 * @param array<array-key, mixed>       $data The array to remove from, by reference.
	 * @param string|array<int, string|int> $path A dotted path, or its segments.
	 * @return void
	 */
	public static function forget( array &$data, string|array $path ): void {
		$segments = self::split_path( $path );
		$last     = \array_pop( $segments );

		if ( null === $last ) {
			return;
		}

		$cursor = &$data;

		foreach ( $segments as $segment ) {
			if ( ! isset( $cursor[ $segment ] ) || ! \is_array( $cursor[ $segment ] ) ) {
				return;
			}

			$cursor = &$cursor[ $segment ];
		}

		unset( $cursor[ $last ] );
	}

	/**
	 * Returns the array with only the named keys.
	 *
	 * Use it before you write request input anywhere: it lists what you accept.
	 *
	 * @param array<array-key, mixed>  $data The array to filter.
	 * @param array<int, string|int>   $keys The keys to keep.
	 * @return array<array-key, mixed>
	 */
	public static function only( array $data, array $keys ): array {
		return \array_intersect_key( $data, \array_flip( $keys ) );
	}

	/**
	 * Returns the array without the named keys.
	 *
	 * @param array<array-key, mixed> $data The array to filter.
	 * @param array<int, string|int>  $keys The keys to remove.
	 * @return array<array-key, mixed>
	 */
	public static function except( array $data, array $keys ): array {
		return \array_diff_key( $data, \array_flip( $keys ) );
	}

	/**
	 * Returns one value from every row.
	 *
	 * Both arguments take a path, so a nested value needs no loop. Pass `$key` to
	 * key the result by another value of the row.
	 *
	 * ```
	 * Arr::pluck( $orders, 'billing.email' );
	 * Arr::pluck( $orders, 'total', 'id' );
	 * ```
	 *
	 * @param array<array-key, mixed>            $rows  The rows to read.
	 * @param string|array<int, string|int>      $value Path to the value wanted.
	 * @param string|array<int, string|int>|null $key   Path to key the result by, if any.
	 * @return array<array-key, mixed>
	 */
	public static function pluck( array $rows, string|array $value, string|array|null $key = null ): array {
		$plucked = array();

		foreach ( $rows as $row ) {
			if ( ! \is_array( $row ) ) {
				continue;
			}

			if ( null === $key ) {
				$plucked[] = self::get( $row, $value );

				continue;
			}

			$plucked[ self::get( $row, $key ) ] = self::get( $row, $value );
		}

		return $plucked;
	}

	/**
	 * Returns the first value that passes the test, or `$fallback` when none does.
	 *
	 * Without a callback, it returns the first value, which `$data[0]` does not give
	 * for a keyed array.
	 *
	 * @param array<array-key, mixed>                 $data     The array to search.
	 * @param callable(mixed, array-key): bool|null   $matches  The test, or null for the first of anything.
	 * @param mixed                                   $fallback  Returned when nothing matches.
	 * @return mixed
	 */
	public static function first( array $data, ?callable $matches = null, mixed $fallback = null ): mixed {
		foreach ( $data as $key => $value ) {
			if ( null === $matches || $matches( $value, $key ) ) {
				return $value;
			}
		}

		return $fallback;
	}

	/**
	 * Returns the last value, or the last one that passes a test.
	 *
	 * It mirrors {@see first()}.
	 *
	 * @param array<array-key, mixed> $data    The array to read.
	 * @param callable|null           $matches Optional test; the last value passing it wins.
	 * @param mixed                   $fallback Returned when nothing matches.
	 * @return mixed
	 */
	public static function last( array $data, ?callable $matches = null, mixed $fallback = null ): mixed {
		return self::first( \array_reverse( $data, true ), $matches, $fallback );
	}

	/**
	 * Returns whether the array is keyed by name and not numbered.
	 *
	 * It tells you how to walk an array: you loop a numbered list and read a keyed
	 * array by name.
	 *
	 * "Numbered" means PHP's `array_is_list()`: the keys are `0, 1, 2…` in that
	 * order and nothing else. These arrays are associative here:
	 *
	 * - an array with gaps or out-of-order keys
	 * - **a map keyed by id**: PHP casts a numeric string key to an integer, so
	 *   `array( '1' => 'a', '7' => 'b' )` has integer keys. You read it by name
	 *
	 * WordPress's `wp_is_numeric_array()` asks only whether any key is a string, so
	 * it calls that map numeric.
	 *
	 * An empty array is a list, so it is not associative.
	 *
	 * @param array<array-key, mixed> $data The array to test.
	 * @return bool
	 */
	public static function is_assoc( array $data ): bool {
		return ! \array_is_list( $data );
	}

	/**
	 * Replaces values in a nested array and descends only into keyed maps.
	 *
	 * Use it to merge configuration. State the one value you change, at its depth,
	 * and everything beside it stays as it was.
	 *
	 * ```
	 * $settings = Arr::replace_recursive(
	 *     array(
	 *         'mail'  => array( 'from' => array( 'name' => 'Acme', 'email' => 'no-reply@acme.test' ) ),
	 *         'roles' => array( 'editor', 'author' ),
	 *     ),
	 *     array(
	 *         'mail'  => array( 'from' => array( 'name' => 'Acme Support' ) ),
	 *         'roles' => array( 'editor' ),
	 *     )
	 * );
	 *
	 * // The `email` beside the renamed `name` survives, and `roles` is exactly
	 * // array( 'editor' ).
	 * ```
	 *
	 * PHP's `array_replace_recursive()` differs in one way: it also descends into
	 * **lists** and replaces them by position. `array( 'editor' )` over
	 * `array( 'editor', 'author' )` leaves both values, because nothing replaced
	 * index 1.
	 *
	 * A value you meant to drop stays in the array, and nothing tells you. This
	 * method takes a list as a value, as written.
	 *
	 * A "keyed map" is anything {@see is_assoc()} accepts. The method descends into a
	 * map keyed by id as it does into a map keyed by name.
	 *
	 * An empty array is a list, so **stating an empty array empties that key**.
	 * `array( 'default' => array() )` leaves `default` as `array()` whatever was
	 * there, and does not merge into nothing.
	 *
	 * Both sides must be maps for the method to descend. That keeps a real list
	 * safe from a replacement whose keys have gaps. `array_filter()` leaves gaps,
	 * and its result stated over `array( 'a', 'b' )` is still taken whole.
	 *
	 * @param array<array-key, mixed> $data         The array to replace into.
	 * @param array<array-key, mixed> $replacements The values to state over it.
	 * @return array<array-key, mixed>
	 */
	public static function replace_recursive( array $data, array $replacements ): array {
		foreach ( $replacements as $key => $value ) {
			$descends = \is_array( $value )
				&& isset( $data[ $key ] )
				&& \is_array( $data[ $key ] )
				&& self::is_assoc( $value )
				&& self::is_assoc( $data[ $key ] );

			$data[ $key ] = $descends ? self::replace_recursive( $data[ $key ], $value ) : $value;
		}

		return $data;
	}

	/**
	 * Wraps a value in an array unless it already is one.
	 *
	 * Many WordPress arguments take one value or several under the same name.
	 * `null` becomes an empty array, not an array holding `null`.
	 *
	 * @param mixed $value Anything.
	 * @return array<array-key, mixed>
	 */
	public static function wrap( mixed $value ): array {
		if ( null === $value ) {
			return array();
		}

		return \is_array( $value ) ? $value : array( $value );
	}

	/**
	 * Flattens nested arrays into one level.
	 *
	 * @param array<array-key, mixed> $data  The array to flatten.
	 * @param int                     $depth How many levels to descend; default all of them.
	 * @return array<int, mixed>
	 */
	public static function flatten( array $data, int $depth = PHP_INT_MAX ): array {
		$flat = array();

		foreach ( $data as $value ) {
			if ( ! \is_array( $value ) || $depth < 1 ) {
				$flat[] = $value;

				continue;
			}

			foreach ( self::flatten( $value, $depth - 1 ) as $nested ) {
				$flat[] = $nested;
			}
		}

		return $flat;
	}

	/**
	 * Returns a path as segments, whichever form it was given in.
	 *
	 * @param string|array<int, string|int> $path A dotted path, or its segments.
	 * @return array<int, string|int>
	 */
	private static function split_path( string|array $path ): array {
		return \is_array( $path ) ? \array_values( $path ) : \explode( '.', $path );
	}
}
