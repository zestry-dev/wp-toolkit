<?php

/**
 * Validation API: NotBlank rule
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Validation\Rules;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Modules\Validation\Rule;

/**
 * A string with at least one character that is not a space.
 *
 * ```
 * #[Property( 'Your name.' ), NotBlank, Length( max: 80 ), Sanitize( 'trim' )]
 * public string $name;
 * ```
 *
 * Like every rule's check, it judges the value once cleaned. With
 * `Sanitize( 'trim' )`, three spaces reach it as an empty name and are refused.
 * `Length( min: 1 )` cannot do that, because a schema keyword judges what was
 * sent.
 *
 * Any kind of space counts as blank, including the non-breaking space pasted
 * from a document.
 *
 * - It states no schema keyword, so it combines with `Length` and `Pattern`.
 * - A caller learns of it from the refusal, not from the schema.
 * - `null` passes where the property's type allows it.
 * - A value that is not a string is left to its type.
 *
 * @rationale
 * The rule is not `Pattern( '\S' )`. That pattern reads like a riddle and takes
 * the one `pattern` slot a property has. PCRE's `\S` also does not count a
 * non-breaking space as a space.
 */
#[\Attribute( \Attribute::TARGET_PROPERTY )]
final class NotBlank extends Rule {

	/**
	 * Refuse an empty string, or one made only of spaces.
	 *
	 * @param mixed $value The value, once cleaned.
	 * @return string|null Null when the value is fine, or the message saying what is wrong.
	 */
	public function check( mixed $value ): ?string {
		if ( \is_string( $value ) && 1 !== \preg_match( '/[^\s\p{Z}]/u', $value ) ) {
			return \__( 'This must not be blank.', 'zestry-toolkit' );
		}

		return null;
	}
}
