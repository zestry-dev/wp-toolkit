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
 * Says an `array` property is a map with keys of the caller's choosing, and
 * what each value is.
 *
 * ```
 * #[MapOf( StyleFile::class ), Keys( new Slug() )]
 * public array $styles = array();
 * ```
 *
 * For keys you know in advance, write a {@see Structure} instead: its properties can
 * carry rules, and you get a typed object back. A map is for keys you do not.
 *
 * A value takes the same types as a {@see ListOf} item. Rules for each value go
 * in {@see Each}, rules for each key in {@see Keys}.
 *
 * What a route's `args()`, an ability's `input_schema()` or the overrides of
 * {@see Validation::parse()} state about the map is enforced as WordPress
 * enforces it, each entry with its own schema:
 *
 * - `properties` gives the schema of a key it names.
 * - Otherwise the first `patternProperties` pattern the key matches gives it.
 * - Otherwise `additionalProperties` does, and `false` there refuses the key.
 * - `required` names keys that must be present, and `minProperties` and
 *   `maxProperties` count the entries.
 *
 * A schema stated for a key or a pattern narrows the declared value rather
 * than replacing it: on `#[MapOf( 'string' )]`, `'a' => array( 'maxLength' => 3 )`
 * still refuses a number. Key rules run first, so a key they refuse is
 * reported in their words, and a key they clean is matched as cleaned: name
 * it in `properties` the way `handle()` will see it. On an ability, WordPress
 * also checks the published schema itself, against the keys as sent.
 *
 * On a route, a default is checked as if it were sent. A map that is optional
 * but must be complete when sent is `public ?array $meta = null;`: an empty
 * map would fail its own `required`, and in debug mode that throws as the
 * route registers.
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
 * A list is accepted where a map is declared, since PHP decodes `{ "0": "a" }`
 * and `[ "a" ]` to the same array: `[ "a", "b" ]` is read as
 * `{ "0": "a", "1": "b" }`. An empty one is accepted either way, since `{}`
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
