<?php

/**
 * Validation API: Rule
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
 * A limit on a value, written once and used on any property.
 *
 * A rule narrows a value that already has a shape. It limits how long a string
 * is or which values a number takes. It can also check that a post exists.
 *
 * The shape comes from the property's type, never from a rule.
 *
 * A rule has three parts, and each is optional:
 *
 * - **{@see get_schema()}** returns what JSON Schema can say, such as
 *   `pattern`, `maxLength` and `enum`. The schema is published, so a caller
 *   reads the limit before sending anything. WordPress checks it.
 * - **{@see check()}** covers what a schema cannot say, such as a post that
 *   exists. Return `null` when the value is fine, or the message saying what
 *   is wrong.
 * - **{@see sanitize()}** cleans the value. It never refuses a value, because
 *   refusing is the job of `check()`. The schema is not checked again on the
 *   cleaned value, so leave a valid value valid.
 *
 * **`sanitize()` runs first, and `check()` sees the cleaned value.** That is
 * the value `handle()` gets, so a lookup in `check()` is about the value that
 * is then used.
 *
 * On a route, an ability or an AJAX action, the order around authorization is:
 *
 * - The values are cleaned and bound before the caller is authorized, so the
 *   permission check can decide on them.
 * - Each `check()` waits until the caller is allowed in.
 *
 * A `sanitize()` must therefore be a pure clean of any value its schema
 * accepts:
 *
 * - no lookup and no request;
 * - nothing that assumes a `check()` passed;
 * - no throwing.
 *
 * A lookup belongs in `check()`. The schema is the exception. It is published
 * for callers to check against before sending, so it judges what was sent.
 *
 * In debug mode, a `sanitize()` that queries the database or makes a request
 * throws, naming the query or the address. The query or request may come from
 * a filter that another plugin hooks into a WordPress sanitizer you call.
 *
 * A `check()` or `sanitize()` can be typed for less than its schema accepts.
 * Validation then refuses a value the callback cannot take, as it refuses any
 * bad value. In debug mode it also triggers a `_doing_it_wrong()` notice.
 *
 * The caller chose the value, so it must not end the request.
 *
 * A callback is refused as the declaration is first read when:
 *
 * - it cannot be called;
 * - it needs more than the value.
 *
 * Write your own by extending this class and overriding the parts you need.
 * `wp zt make rule Slug` writes one into `lib/Rules/`:
 *
 * ```
 * #[\Attribute( \Attribute::TARGET_PROPERTY )]
 * final class Slug extends Rule {
 *
 *     public function get_schema(): array {
 *         return array( 'pattern' => '^[a-z][a-z0-9]*(-[a-z0-9]+)*$', 'maxLength' => 64 );
 *     }
 *
 *     public function sanitize( mixed $value ): mixed {
 *         return strtolower( $value );
 *     }
 * }
 * ```
 *
 * Or state one inline, for a limit only one property has:
 *
 * ```
 * #[Rule( check: array( self::class, 'is_open_workshop' ), sanitize: 'sanitize_title' )]
 * public string $workshop;
 *
 * public static function is_open_workshop( string $value ): ?string {
 *     return get_page_by_path( $value, OBJECT, 'acme_workshop' ) ? null : __( 'There is no open workshop by that name.', 'acme' );
 * }
 * ```
 *
 * Once an inline rule appears on a second property, move it into a class.
 *
 * **On a {@see Structure}, a rule checks the finished object.** Declare it with
 * `\Attribute::TARGET_CLASS`, and `check()` receives the object, built and with
 * every property already passed. That suits a limit that spans several
 * properties, such as an end date after a start date.
 *
 * A route, an ability or an AJAX action cannot carry one. It answers calls and
 * is not built from one, so it throws on its first call. Give the rule to a
 * property of the Structure instead.
 *
 * ## What `get_schema()` may say
 *
 * Only what WordPress enforces, so nothing is published unchecked. These
 * keywords are allowed:
 *
 * - `format`, `enum`, `pattern`, `minLength`, `maxLength`;
 * - `minimum`, `maximum`, `exclusiveMinimum`, `exclusiveMaximum`, `multipleOf`;
 * - `minItems`, `maxItems`, `uniqueItems`, `minProperties`, `maxProperties`;
 * - `anyOf`, `oneOf`, `title`, `description`.
 *
 * Anything else is refused with a message naming the rule.
 *
 * `format` is checked for `email`, `date-time`, `uuid`, `ip`, `hex-color`,
 * `text-field` and `textarea-field`. WordPress only cleans `uri`, so a rule
 * that states it must also have a `check()`. {@see Rules\Url} is such a rule.
 *
 * Shape keywords are refused: `type`, `items`, `properties`, `required` and
 * `additionalProperties`. They come from the property's type, {@see ListOf}
 * and {@see MapOf}.
 *
 * Every rule on a property must pass. Two rules may not state the same
 * keyword, because a schema holds one of each.
 *
 * - `#[Slug, Length( max: 100 )]` is refused when `Slug` already states a
 *   `maxLength`.
 * - Keep one, or write the combined limit as one rule.
 * - For "either this or that", state `anyOf` in a single rule.
 *
 * @stub rule.php.stub
 */
#[\Attribute( \Attribute::TARGET_PROPERTY | \Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE )]
class Rule {

	/**
	 * The inline schema, for a rule stated with `#[Rule( schema: ... )]`.
	 *
	 * @var array<string, mixed>
	 */
	private array $schema = array();

	/**
	 * The inline check, for a rule stated with `#[Rule( check: ... )]`.
	 *
	 * @var callable|null
	 */
	private mixed $check = null;

	/**
	 * The inline sanitizer, for a rule stated with `#[Rule( sanitize: ... )]`.
	 *
	 * @var callable|null
	 */
	private mixed $sanitize = null;

	/**
	 * State a rule inline.
	 *
	 * A rule class of your own does not need to call this: every part defaults
	 * to doing nothing.
	 *
	 * @param array<string, mixed> $schema   Schema keywords the value must meet.
	 * @param callable|null        $check    Called with the value. Returns `null` when it is fine, or the message.
	 *                                       A function name or `array( self::class, 'method' )`.
	 * @param callable|null        $sanitize Called with the value once it passed its schema, before `check()` and, on a route, an ability or an AJAX action, before the permission check. Returns the cleaned value.
	 */
	public function __construct( array $schema = array(), mixed $check = null, mixed $sanitize = null ) {
		$this->schema   = $schema;
		$this->check    = $check;
		$this->sanitize = $sanitize;
	}

	/**
	 * The schema keywords the value must meet.
	 *
	 * @return array<string, mixed>
	 */
	public function get_schema(): array {
		return $this->schema;
	}

	/**
	 * Whether the value is fine.
	 *
	 * `$value` is what `handle()` gets:
	 *
	 * - It has passed the schema.
	 * - An `int`, `float` or `bool` has been cast.
	 * - Every rule's `sanitize()` has cleaned it.
	 * - For an object, a list or a map, it is what was built from it.
	 *
	 * Return the message, or a `WP_Error` a WordPress function already gave
	 * you: its message is what the caller reads.
	 *
	 * @param mixed $value The value to check.
	 * @return string|\WP_Error|null Null when the value is fine, or what is wrong.
	 */
	public function check( mixed $value ): string|\WP_Error|null {
		if ( null === $this->check ) {
			return null;
		}

		$result = \call_user_func( $this->check, $value );

		if ( \is_wp_error( $result ) ) {
			return $result->get_error_message();
		}

		// A check that answers in a bool still refuses, rather than passing
		// everything because it never returned a string.
		if ( false === $result ) {
			return \__( 'This value is not valid.', 'zestry-toolkit' );
		}

		return \is_string( $result ) ? $result : null;
	}

	/**
	 * Clean a value that passed its schema.
	 *
	 * It runs before {@see check()}, which sees what it returns. On a route, an
	 * ability or an AJAX action, it also runs before the permission check.
	 *
	 * Keep it a pure clean of any value the schema accepts: no lookup, and no
	 * assumption that a check passed.
	 *
	 * @param mixed $value The value to clean.
	 * @return mixed The cleaned value.
	 */
	public function sanitize( mixed $value ): mixed {
		return null === $this->sanitize ? $value : \call_user_func( $this->sanitize, $value );
	}

	/**
	 * The callbacks this rule was given, by the method that calls them.
	 *
	 * @return array<string, mixed> `check` and `sanitize`, for those that were given.
	 *
	 * @internal
	 */
	public function get_callbacks(): array {
		return \array_filter(
			array(
				'check'    => $this->check,
				'sanitize' => $this->sanitize,
			),
			static function ( $callback ): bool {
				return null !== $callback;
			}
		);
	}

	/**
	 * Whether this rule checks anything in code.
	 *
	 * @return bool
	 *
	 * @internal
	 */
	public function has_check(): bool {
		return null !== $this->check
			|| self::class !== ( new \ReflectionMethod( $this, 'check' ) )->getDeclaringClass()->getName();
	}
}
