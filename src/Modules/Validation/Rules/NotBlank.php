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
 * Like every rule's check, it judges the value once cleaned, so with
 * `Sanitize( 'trim' )` three spaces reach it as an empty name and are refused.
 * `Length( min: 1 )` cannot do that: a schema keyword judges what was sent.
 * Any kind of space counts as blank, the non-breaking one pasted from a
 * document included.
 *
 * It states no schema keyword, so it combines with `Length` and `Pattern`
 * freely, and a caller learns of it from the refusal rather than the schema.
 * `null` passes where the property's type allows it, and a value that is not
 * a string is left to its type.
 *
 * @rationale
 * Not `Pattern( '\S' )`: it reads like a riddle, takes the one `pattern`
 * slot a property has, and PCRE's `\S` does not count a non-breaking space as
 * a space.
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
