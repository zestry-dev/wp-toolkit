<?php

/**
 * Validation API: MapOf attribute
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Validation;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * Marks an `array` property as a map with the caller's keys and typed values.
 *
 * ```
 * #[MapOf( StyleFile::class ), Keys( new Slug() )]
 * public array $styles = array();
 * ```
 *
 * For keys you know in advance, write a {@see Structure} instead. Its properties
 * can carry rules, and you get a typed object back. A map holds keys you do not
 * know in advance.
 *
 * A value takes the same types as a {@see ListOf} item. Rules for each value go
 * in {@see Each}, rules for each key in {@see Keys}.
 *
 * A route's `args()`, an ability's `input_schema()` and the overrides of
 * {@see Validation::parse()} can state a schema for the map. It is enforced as
 * WordPress enforces it, with each entry on its own schema:
 *
 * - `properties` gives the schema of a key it names.
 * - Otherwise the first `patternProperties` pattern the key matches gives it.
 * - Otherwise `additionalProperties` does, and `false` there refuses the key.
 * - `required` names keys that must be present, and `minProperties` and
 *   `maxProperties` count the entries.
 *
 * A schema stated for a key or a pattern narrows the declared value. It does
 * not replace it: on `#[MapOf( 'string' )]`, `'a' => array( 'maxLength' => 3 )`
 * still refuses a number.
 *
 * Key rules run first:
 *
 * - A key they refuse is reported in their words.
 * - A key they clean is matched as cleaned. Name it in `properties` as
 *   `handle()` will see it.
 * - On an ability, WordPress also checks the published schema itself, against
 *   the keys as sent.
 *
 * On a route, a default is checked as if it were sent. Write an optional map
 * that must be complete when sent as `public ?array $meta = null;`. An empty
 * map would fail its own `required`, and in debug mode that throws as the route
 * registers.
 *
 * ```
 * #[MapOf( 'mixed' )]
 * public array $skin = array();
 *
 * public function args(): array {
 *     return array(
 *         'skin' => array(
 *             'properties'           => array(
 *                 'name'     => array( 'type' => 'string' ),
 *                 'manifest' => array( 'type' => 'object' ),
 *             ),
 *             'required'             => array( 'name' ),
 *             'additionalProperties' => false,
 *         ),
 *     );
 * }
 * ```
 *
 * A list is accepted where a map is declared. PHP decodes `{ "0": "a" }` and
 * `[ "a" ]` to the same array, so `[ "a", "b" ]` is read as
 * `{ "0": "a", "1": "b" }`. An empty one is accepted either way, because `{}`
 * and `[]` decode to the same empty array.
 */
#[\Attribute( \Attribute::TARGET_PROPERTY )]
final class MapOf {

	/**
	 * Declare the map.
	 *
	 * @param string $type What each value is: a class name, or `'string'`, `'int'`, `'float'`, `'bool'`, `'object'`, `'mixed'`.
	 */
	public function __construct(
		public readonly string $type
	) {}
}
