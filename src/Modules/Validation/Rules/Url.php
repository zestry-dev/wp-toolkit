<?php

/**
 * Validation API: Url rule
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
 * An absolute `http` or `https` address.
 *
 * ```
 * #[Url]
 * public string $website;
 * ```
 *
 * It checks the address once WordPress has cleaned it. Cleaning adds `http://`
 * to an address written without a scheme, so `example.com` passes, as
 * `http://example.com`. The address is not fetched, so a well-formed address
 * that does not answer still passes.
 *
 * @rationale
 * WordPress publishes `format: uri` but only cleans it, with `sanitize_url()`.
 * That function returns an empty string for an address it cannot read, so the
 * rule checks the address itself. It does not use `wp_http_validate_url()`,
 * because that function resolves the host and would make validity depend on DNS.
 */
#[\Attribute( \Attribute::TARGET_PROPERTY )]
final class Url extends Rule {

	/**
	 * The schema keywords the value must meet.
	 *
	 * @return array<string, mixed>
	 */
	public function get_schema(): array {
		return array( 'format' => 'uri' );
	}

	/**
	 * Whether the value is an absolute http or https address.
	 *
	 * @param mixed $value The value to check.
	 * @return string|null Null when the value is fine, or the message saying what is wrong.
	 */
	public function check( mixed $value ): ?string {
		$scheme = \is_string( $value ) ? \wp_parse_url( $value, PHP_URL_SCHEME ) : null;

		if ( false === \filter_var( $value, FILTER_VALIDATE_URL ) || ! \in_array( \strtolower( (string) $scheme ), array( 'http', 'https' ), true ) ) {
			return \__( 'This is not a web address.', 'zestry-toolkit' );
		}

		return null;
	}
}
