<?php

/**
 * DevTools: rewriting a JSON file without losing its empty objects
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * Encodes a changed `composer.json` or `package.json` with its empty objects
 * still objects.
 *
 * Decoded to arrays, `{}` and `[]` are both `array()`, and encoding writes
 * `[]` for both. Composer refuses `"require-dev": []` and npm refuses
 * `"scripts": []`. Every empty object of the original file stays `{}` here,
 * as long as the change left it empty.
 */
final class JsonFile {

	/**
	 * Encode changed data, keeping the original file's empty objects.
	 *
	 * @param array<string, mixed> $data     The data to write.
	 * @param string               $original The file's text before the change; empty for a new file.
	 * @return string|false The JSON, pretty-printed, or false when encoding fails.
	 */
	public static function encode( array $data, string $original ): string|false {
		$original = self::strip_bom( $original );
		$decoded  = '' === $original ? null : \json_decode( $original );

		foreach ( self::get_empty_object_paths( $decoded ) as $path ) {
			$data = self::restore_object( $data, $path );
		}

		return \json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Decode a JSON object file's text, past a byte order mark.
	 *
	 * @param string $text The file's text.
	 * @return array<string, mixed>|null Null when it is not a JSON object or array.
	 */
	public static function decode( string $text ): ?array {
		$data = \json_decode( self::strip_bom( $text ), true );

		return \is_array( $data ) ? $data : null;
	}

	/**
	 * The text without a leading UTF-8 byte order mark.
	 *
	 * @param string $text The file's text.
	 * @return string
	 */
	private static function strip_bom( string $text ): string {
		return \str_starts_with( $text, "\xEF\xBB\xBF" ) ? \substr( $text, 3 ) : $text;
	}

	/**
	 * The key paths of every empty object in decoded JSON.
	 *
	 * @param mixed    $value  A value decoded with objects as `stdClass`.
	 * @param string[] $prefix The keys leading to it.
	 * @return array<int, string[]>
	 */
	private static function get_empty_object_paths( mixed $value, array $prefix = array() ): array {
		if ( $value instanceof \stdClass ) {
			$properties = \get_object_vars( $value );

			if ( array() === $properties ) {
				return array( $prefix );
			}

			$paths = array();

			foreach ( $properties as $key => $child ) {
				$paths = \array_merge( $paths, self::get_empty_object_paths( $child, \array_merge( $prefix, array( (string) $key ) ) ) );
			}

			return $paths;
		}

		if ( \is_array( $value ) ) {
			$paths = array();

			foreach ( $value as $index => $child ) {
				$paths = \array_merge( $paths, self::get_empty_object_paths( $child, \array_merge( $prefix, array( (string) $index ) ) ) );
			}

			return $paths;
		}

		return array();
	}

	/**
	 * Put an empty object back at a path, if the value there is still empty.
	 *
	 * @param mixed    $data The data, or the part of it the path continues in.
	 * @param string[] $path The keys leading to the empty object.
	 * @return mixed
	 */
	private static function restore_object( mixed $data, array $path ): mixed {
		if ( array() === $path ) {
			return array() === $data ? new \stdClass() : $data;
		}

		$key = \array_shift( $path );

		if ( ! \is_array( $data ) || ! \array_key_exists( $key, $data ) ) {
			return $data;
		}

		$data[ $key ] = self::restore_object( $data[ $key ], $path );

		return $data;
	}
}
