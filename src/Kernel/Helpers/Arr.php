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
 * come from Laravel's `Arr`.
 *
 * All methods are static, so there is nothing to set up. Call `Arr::get()`
 * directly.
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
 *     // True even when the value is null. `get()` returns null for a null value and for a missing key.
 * }
 *
 * Arr::set( $settings, 'mail.from.name', 'Acme' );
 * ```
 *
 * In `get()`, `has()`, `set()`, `forget()` and `pluck()`, a dot in a string path
 * means one level down. To reach a key that contains a dot, pass the path as an
 * array: `get( $data, array( 'acme.version' ) )`.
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
 */
final class Arr {

	/**
	 * Returns a value from a nested array, found by path.
	 *
	 * A missing step returns `$fallback`. A dot in a string path means one level
	 * down. The class description covers a key that has a dot in its name.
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
	 * `null !== get( ... )` gives a different answer for a key that is present and
	 * holds `null`: true here, false there. Use `has()` to tell a missing field
	 * from an empty one.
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
	 * - It replaces a step that is not an array. `set( $a, 'x.y', 1 )` on
	 *   `array( 'x' => 'text' )` turns `x` into an array.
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
	 * Use it to keep only the fields you expect from `$_POST`.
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
	 * Both arguments take a dotted path, so a nested value needs no loop. Pass
	 * `$key` to key the result by another value of the row.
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
	 * Without a callback, it returns the first value. `$data[0]` fails when the
	 * keys are names.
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
	 * It is true unless the keys are `0, 1, 2…` in that order. An array with gaps
	 * counts as keyed, and so does `array( '1' => 'a', '7' => 'b' )`.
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
	 * Use it to merge configuration. Pass only the values you want to change, and
	 * everything beside them stays as it was.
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
	 * A "keyed map" is anything {@see is_assoc()} accepts. How the method treats a
	 * value depends on its shape:
	 *
	 * - A map over a map merges key by key.
	 * - A list replaces the whole list. PHP's `array_replace_recursive()` would
	 *   replace by position, so `array( 'editor' )` over `array( 'editor', 'author' )`
	 *   would still hold `author`. Here `author` is gone.
	 * - An empty array empties that key.
	 *
	 * Both sides must be maps for the method to descend. An `array_filter()` result
	 * has gaps in its keys, and it still replaces a list whole.
	 *
	 * @param array<array-key, mixed> $data         The array to replace into.
	 * @param array<array-key, mixed> $replacements The values to put on top.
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
	 * `flatten( array( 1, array( 2, array( 3 ) ) ) )` returns `array( 1, 2, 3 )`.
	 * Pass `$depth` to flatten fewer levels.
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
