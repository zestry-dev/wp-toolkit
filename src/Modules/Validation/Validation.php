<?php

/**
 * Validation API: Validation module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Validation;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Helpers\Arr;
use Zestry\WPToolkit\Modules\Request\UploadedFile;

/**
 * Describe data with a class, then check it, clean it and build it.
 *
 * A class with typed, declared properties is the whole description. It gives
 * the schema a caller reads, the checks a value passes and the object you get
 * back.
 *
 * Nothing to register. A value with properties extends {@see Structure}:
 *
 * ```
 * // Inside a module, `$validation` comes from `with()`.
 * $validation = $this->with( Validation::class );
 *
 * final class Guest extends Structure {
 *
 *     #[Property]
 *     public string $name;
 *
 *     #[Email]
 *     public string $email;
 * }
 *
 * final class Booking extends Structure {
 *
 *     #[Property]
 *     public int $workshop_id;
 *
 *     #[ListOf( Guest::class ), Count( max: 8 )]
 *     public array $guests = array();
 *
 *     #[Property]
 *     public ?\DateTimeImmutable $arrives = null;
 * }
 *
 * $booking = $validation->parse( Booking::class, $data );
 *
 * if ( is_wp_error( $booking ) ) {
 *     return $booking; // every problem, keyed by where it is: guests[2].email
 * }
 *
 * $booking->guests[0]->name;
 * ```
 *
 * A route, an ability and an AJAX action use the same declarations on their
 * own properties. They check what arrives before your code runs, so most of
 * the time you declare and never call this. An ability is a WordPress
 * Abilities API operation, see [Abilities](../abilities/README.md).
 *
 * ## Declaring a property
 *
 * A property joins the shape through {@see Property}, {@see ListOf},
 * {@see MapOf} or a rule such as {@see Rules\Email}. Its PHP type says what
 * it holds:
 *
 * | Type | Accepts | You get |
 * | --- | --- | --- |
 * | `string`, `int`, `float`, `bool` | that type, or a string that reads as it, such as `"5"` for an `int` | the type |
 * | an enum | a case's backing value, or a pure enum's case name | the case |
 * | `\DateTimeImmutable`, `\DateTimeInterface` | a date-time string | the date |
 * | a {@see Structure} | an object matching its declarations | an instance |
 * | `array` with {@see ListOf} | a list, or a comma-separated string | a list |
 * | `array` with {@see MapOf} | an object with keys of the caller's choosing | an array keyed by them |
 * | `object`, `\stdClass` | any object | a `\stdClass` |
 * | {@see UploadedFile} | an upload, on a REST route or an AJAX action | the file |
 *
 * **No default makes a property required.** A default makes it optional, and
 * the published schema shows the default. Write `?Type $x = null` for
 * "optional, with no value".
 *
 * **A Structure's constructor is private.** A request or {@see parse()} builds
 * one, and every property has been checked. A test builds one with `parse()` too.
 *
 * ## In what order
 *
 * A {@see Rule} is an attribute with up to three parts. They are a JSON Schema,
 * a `check()` that refuses a value and a `sanitize()` that cleans it. Each
 * value goes through these steps:
 *
 * 1. Its type and the schema of its rules are checked against what was sent.
 * 2. It is cast.
 * 3. Each rule's `sanitize()` runs.
 * 4. Each rule's `check()` runs, in the order written.
 * 5. An enum, a date or an object is built from it.
 *
 * A `check()` therefore sees the value `handle()` gets. A `check()` typed
 * `int` gets 5 where a query string sent `"5"`.
 *
 * A class, a list or a map is checked from the inside out. Every property,
 * item and entry is checked first, then the rules on the whole. If an item
 * fails, the rules on its list, such as `Count`, are skipped.
 *
 * On a route, an ability or an AJAX action, the request runs in this order:
 *
 * 1. The schema is checked. A wrong shape is a 400, before `permission_check()`.
 * 2. Each `sanitize()` runs and the values are bound.
 * 3. `permission_check()` runs.
 * 4. Each `check()` runs, so a caller who is not allowed never learns what exists.
 * 5. `handle()` runs.
 *
 * Every problem is reported, one per place, keyed by a path such as
 * `guests[2].email` or `styles['main.css']`. A refusal is a `WP_Error`:
 *
 * - Its data holds the problems under `errors`, keyed by path.
 * - Its data holds the names of the top-level properties involved under
 *   `params`.
 * - Its code is `rest_invalid_param` from a route or an AJAX action,
 *   `ability_invalid_input` from an ability, `validation_failed` from
 *   {@see parse()}.
 *
 * ## Translating
 *
 * A description lives in the schema, never on an attribute, so `__()` can
 * translate it. Pass a partial schema: `$overrides` here, `args()` on a route
 * and `input_schema()` on an ability:
 *
 * ```
 * array(
 *     'properties' => array(
 *         'email' => array( 'description' => __( 'Where the receipt goes.', 'acme' ) ),
 *     ),
 * )
 * ```
 *
 * Naming one description leaves the type, the rules and the required-ness
 * alone. A list, such as `required` or an `enum`, is replaced whole.
 *
 * @rationale
 * The overrides merge through `Arr::replace_recursive()`. An empty schema
 * changes nothing: `properties` naming nothing, or a property or `items`
 * given as `array()`.
 *
 * What you state is enforced, not only published, at any depth:
 *
 * - `properties`, `patternProperties`, `additionalProperties` and `required`
 *   on a MapOf;
 * - `items` on a ListOf;
 * - any schema on a value declared as `'mixed'`, which WordPress checks whole
 *   and which is kept as sent.
 */
class Validation extends Module {

	/**
	 * How deep a class may nest before it is a cycle rather than a shape.
	 */
	private const MAX_DEPTH = 10;

	/**
	 * The JSON Schema type for each PHP type a value may be declared as.
	 */
	private const SCALAR_TYPES = array(
		'int'    => 'integer',
		'float'  => 'number',
		'string' => 'string',
		'bool'   => 'boolean',
	);

	/**
	 * The keywords WordPress checks on one kind of value only, by that kind.
	 *
	 * Any other rule keyword (`enum`, `anyOf`, `oneOf`, `title`,
	 * `description`) applies to every value.
	 */
	private const KEYWORD_KINDS = array(
		'format'           => 'string',
		'pattern'          => 'string',
		'minLength'        => 'string',
		'maxLength'        => 'string',
		'minimum'          => 'number',
		'maximum'          => 'number',
		'exclusiveMinimum' => 'number',
		'exclusiveMaximum' => 'number',
		'multipleOf'       => 'number',
		'minItems'         => 'array',
		'maxItems'         => 'array',
		'uniqueItems'      => 'array',
		'minProperties'    => 'object',
		'maxProperties'    => 'object',
	);

	/**
	 * Every JSON Schema type, which is what `'mixed'` accepts.
	 *
	 * The order matters. WordPress cleans a value to the first listed type that
	 * it fits. An ability's input is cleaned against what is published.
	 *
	 * - Text fits `array`, because `wp_parse_list()` reads `a, b` as a list.
	 * - `1` fits `boolean`.
	 * - Each type comes before the looser one that would also take its values.
	 *
	 * The value then reaches `handle()` as it was sent.
	 */
	private const ANY_TYPE = array( 'string', 'null', 'integer', 'number', 'boolean', 'array', 'object' );

	/**
	 * The schema keywords a rule may state: those WordPress enforces.
	 */
	private const RULE_KEYWORDS = array(
		'title',
		'description',
		'format',
		'enum',
		'minimum',
		'maximum',
		'exclusiveMinimum',
		'exclusiveMaximum',
		'multipleOf',
		'minLength',
		'maxLength',
		'pattern',
		'minItems',
		'maxItems',
		'uniqueItems',
		'minProperties',
		'maxProperties',
		'anyOf',
		'oneOf',
	);

	/**
	 * The formats WordPress refuses a value for, or cleans one with.
	 */
	private const CHECKED_FORMATS = array( 'email', 'date-time', 'uuid', 'ip', 'hex-color', 'text-field', 'textarea-field' );

	/**
	 * The keywords that describe a container's contents, rather than the
	 * container itself.
	 */
	private const CONTENT_KEYWORDS = array( 'items', 'properties', 'required', 'additionalProperties', 'patternProperties', 'default' );

	/**
	 * The keywords that describe a value without limiting it, keyed for a
	 * lookup. A value declared as anything is checked only when its schema
	 * says more than these.
	 */
	private const DESCRIBING_KEYWORDS = array(
		'type'              => true,
		'title'             => true,
		'description'       => true,
		'default'           => true,
		'examples'          => true,
		'readonly'          => true,
		'context'           => true,
		'required'          => true,
		'arg_options'       => true,
		'validate_callback' => true,
		'sanitize_callback' => true,
	);

	/**
	 * Check nothing: the values were checked already, so only build them.
	 */
	private const CHECK_NOTHING = 0;

	/**
	 * Check each value against its schema, running no rule's `check()` or `sanitize()`.
	 *
	 * The walk's values never reach a handler. WordPress's own checks have no
	 * side effects, while a rule is the plugin's code. It checks a single value
	 * for the platform, for example, or decides whether a method is allowed.
	 */
	private const CHECK_SCHEMA = 1;

	/**
	 * Check each value against its schema, then run every rule.
	 */
	private const CHECK_ALL = 2;

	/**
	 * Check the schema only, running no rule code, and allow a missing top-level required value.
	 *
	 * A route asked whether a request it was not matched to would be allowed
	 * gets this mode. A GET never carries the fields a POST requires, and that
	 * says nothing about whether the caller may POST.
	 */
	private const CHECK_SENT = 3;

	/**
	 * What each class declares, worked out once.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private array $slots = array();

	/**
	 * The rules each class carries on itself.
	 *
	 * @var array<string, Rule[]>
	 */
	private array $class_rules = array();

	/**
	 * The rule checks a walk is holding back, or null when it runs them.
	 *
	 * @var array<int, array{0: Rule, 1: mixed, 2: string}>|null
	 */
	private ?array $held = null;

	/**
	 * Each `patternProperties` pattern, delimited as WordPress delimits it,
	 * keyed by the pattern as written.
	 *
	 * @var array<string, string>
	 */
	private array $patterns = array();

	/**
	 * The properties a class declares, keyed by name.
	 *
	 * Public and protected only: reflection cannot reliably reach a private
	 * property declared on an ancestor.
	 *
	 * @param object|string $target The object, or its class name.
	 * @return array<string, \ReflectionProperty>
	 * @throws \InvalidArgumentException When a declaration cannot be described.
	 */
	public function get_properties( object|string $target ): array {
		return \array_map(
			static function ( array $slot ): \ReflectionProperty {
				return $slot['property'];
			},
			$this->get_slots( \is_object( $target ) ? $target::class : $target )
		);
	}

	/**
	 * The uploads a class declares, and whether each must be present.
	 *
	 * A file is separate from every other property, because no schema can
	 * describe it. Only a REST route or an AJAX action can take one. It is read
	 * from the request's own file params.
	 *
	 * @param object|string $target The object, or its class name.
	 * @return array<string, bool> Whether each file must be present, keyed by name.
	 * @throws \InvalidArgumentException When a declaration cannot be described.
	 *
	 * @internal
	 */
	public function get_file_properties( object|string $target ): array {
		$files = array();

		foreach ( $this->get_slots( \is_object( $target ) ? $target::class : $target ) as $name => $slot ) {
			if ( \in_array( $slot['kind'], array( 'file', 'files' ), true ) ) {
				$files[ $name ] = ! $slot['has_default'];
			}
		}

		return $files;
	}

	/**
	 * The JSON Schema describing everything a class accepts.
	 *
	 * `$overrides` is a partial schema stated over the derived one. It carries
	 * what an attribute cannot, such as a translated description or an `enum`
	 * worked out at runtime.
	 *
	 * - Anything you state wins.
	 * - Everything you leave out keeps what the declarations gave it.
	 * - A file is left out, because no schema can describe one.
	 *
	 * @param object|string        $target    The object, or its class name.
	 * @param array<string, mixed> $overrides A partial schema stated over the derived one.
	 * @return array<string, mixed> A schema, or an empty array when nothing is declared.
	 * @throws \InvalidArgumentException When a declaration cannot be described.
	 */
	public function get_schema( object|string $target, array $overrides = array() ): array {
		$class_name = \is_object( $target ) ? $target::class : $target;
		$schema     = array() === $this->get_slots( $class_name ) ? array() : $this->get_object_schema( $class_name, 0 );
		$overrides  = self::get_stated_overrides( $overrides );

		if ( array() === $overrides ) {
			return $schema;
		}

		$this->assert_stated_types( $class_name, $overrides, 0 );

		return Arr::replace_recursive( $schema, $overrides );
	}

	/**
	 * Check data against a class, and name every problem.
	 *
	 * @param string               $class_name     The class describing the data.
	 * @param mixed                $data      The data, as it arrived.
	 * @param array<string, mixed> $overrides A partial schema stated over the derived one.
	 * @return array<string, string> Each problem's message, keyed by its path. Empty when the data passed.
	 * @throws \InvalidArgumentException When a declaration cannot be described.
	 */
	public function validate( string $class_name, mixed $data, array $overrides = array() ): array {
		$errors = array();

		$this->walk_holding(
			null,
			function () use ( $class_name, $data, $overrides, &$errors ) {
				return $this->walk( $this->get_root_node( $class_name ), $data, $this->get_schema( $class_name, $overrides ), '', self::CHECK_ALL, $errors );
			}
		);

		return $errors;
	}

	/**
	 * Check data against a class, and build an instance of it.
	 *
	 * ```
	 * $booking = $validation->parse( Booking::class, json_decode( $body, true ) );
	 *
	 * if ( is_wp_error( $booking ) ) {
	 *     wp_send_json_error( $booking->get_error_data()['errors'], 400 );
	 * }
	 * ```
	 *
	 * The refusal's message reads every problem as one sentence. Its code is
	 * `validation_failed`. Its data carries the problems under `errors`, keyed by
	 * path, and the top-level names involved under `params`.
	 *
	 * @template T of object
	 * @param class-string<T>      $class_name     The class describing the data.
	 * @param mixed                $data      The data, as it arrived.
	 * @param array<string, mixed> $overrides A partial schema stated over the derived one.
	 * @return T|\WP_Error The instance, checked and cleaned, or the refusal.
	 * @throws \InvalidArgumentException When a declaration cannot be described.
	 */
	public function parse( string $class_name, mixed $data, array $overrides = array() ): object {
		$errors = array();

		[ [ $passed, $built ] ] = $this->walk_holding(
			null,
			function () use ( $class_name, $data, $overrides, &$errors ) {
				return $this->walk( $this->get_root_node( $class_name ), $data, $this->get_schema( $class_name, $overrides ), '', self::CHECK_ALL, $errors );
			}
		);

		return $passed ? $built : $this->get_refusal( $errors, 'validation_failed' );
	}

	/**
	 * Check and build the values for an object's declared properties.
	 *
	 * It returns the values instead of assigning them, so the object is
	 * untouched when they fail. {@see bind()} then assigns them. A route, an
	 * ability or an action is built once and answers many calls, so it uses
	 * this pair.
	 *
	 * Pass `$check` false when the platform has already checked the values. Only
	 * the casting, cleaning and building is then left.
	 *
	 * @param object               $target     The object declaring the properties.
	 * @param array<string, mixed> $values     The values, as they arrived.
	 * @param string               $error_code The code a refusal carries.
	 * @param array<string, mixed> $overrides  A partial schema stated over the derived one.
	 * @param bool                 $check      Whether to check the values, or only build them.
	 * @return array<string, mixed>|\WP_Error The values, ready to bind, or the refusal.
	 * @throws \InvalidArgumentException When a declaration cannot be described, or the object carries a rule of its own.
	 *
	 * @internal
	 */
	public function resolve( object $target, array $values, string $error_code = 'validation_failed', array $overrides = array(), bool $check = true ) {
		return $this->resolve_holding( null, $target, $values, $error_code, $overrides, $check ? self::CHECK_ALL : self::CHECK_NOTHING )[0];
	}

	/**
	 * Check and build an object's values, holding each rule's `check()` until authorization.
	 *
	 * It makes one walk, as {@see resolve()} does. A rule's `check()` is the
	 * plugin's own code and may look something up. The walk holds it with the
	 * value it would have seen, and does not run it.
	 *
	 * The second item of the result runs what was held, once the caller is
	 * allowed in. A value that fails its rule there skips the rules on whatever
	 * contains it, as the walk would have.
	 *
	 * @param object               $target     The object declaring the properties.
	 * @param array<string, mixed> $values     The values, as they arrived.
	 * @param string               $error_code The code a refusal carries.
	 * @param array<string, mixed> $overrides  A partial schema stated over the derived one.
	 * @param bool                 $check      Whether to check the values against their schema, or only build them.
	 * @return array{0: array<string, mixed>|\WP_Error, 1: \Closure(): (true|\WP_Error)} The values or the refusal, and what runs the rules.
	 * @throws \InvalidArgumentException When a declaration cannot be described, or the object carries a rule of its own.
	 *
	 * @internal
	 */
	public function resolve_holding_rules( object $target, array $values, string $error_code = 'validation_failed', array $overrides = array(), bool $check = true ): array {
		[ $built, $held ] = $this->resolve_holding( array(), $target, $values, $error_code, $overrides, $check ? self::CHECK_ALL : self::CHECK_NOTHING );

		return array(
			$built,
			function () use ( $held, $error_code ) {
				return $this->run_held( $held, $error_code );
			},
		);
	}

	/**
	 * Check an object's values against their schema and build them, running no rule.
	 *
	 * The values only decide something and are never handled. A route asked
	 * whether a request it was not matched to would be allowed is an example.
	 *
	 * - Neither a rule's `check()` nor its `sanitize()` runs. The plugin's code
	 *   has no reason to see a request it will not answer.
	 * - A required property that was not sent is left unset, not refused.
	 *
	 * @param object               $target     The object declaring the properties.
	 * @param array<string, mixed> $values     The values, as they arrived.
	 * @param string               $error_code The code a refusal carries.
	 * @param array<string, mixed> $overrides  A partial schema stated over the derived one.
	 * @return array<string, mixed>|\WP_Error The values, ready to bind, or the refusal.
	 * @throws \InvalidArgumentException When a declaration cannot be described, or the object carries a rule of its own.
	 *
	 * @internal
	 */
	public function resolve_without_rules( object $target, array $values, string $error_code = 'validation_failed', array $overrides = array() ) {
		return $this->resolve_holding( null, $target, $values, $error_code, $overrides, self::CHECK_SENT )[0];
	}

	/**
	 * Check one property's value, and name every problem in it.
	 *
	 * @param object|string        $target The object, or its class name.
	 * @param string               $name   The property's name.
	 * @param mixed                $value  The value, as it arrived.
	 * @param array<string, mixed> $schema The property's schema, as the platform holds it.
	 * @param bool                 $rules  Whether to run each rule's `check()` as well as the schema.
	 * @return array<string, string> Each problem's message, keyed by its path.
	 * @throws \InvalidArgumentException When a declaration cannot be described.
	 *
	 * @internal
	 */
	public function get_property_errors( object|string $target, string $name, mixed $value, array $schema, bool $rules = true ): array {
		$slots = $this->get_slots( \is_object( $target ) ? $target::class : $target );

		if ( ! isset( $slots[ $name ] ) ) {
			return array();
		}

		$errors = array();

		/*
		 * The arg as the platform registered it: a schema plus how to process
		 * it. Only the processing half is removed. `items`, `properties` and a
		 * class's `required` list are what the walk checks the contents against.
		 */
		$schema = \array_diff_key( $schema, \array_flip( array( 'validate_callback', 'sanitize_callback', 'arg_options' ) ) );

		$this->walk_holding(
			null,
			function () use ( $slots, $name, $value, $schema, $rules, &$errors ) {
				return $this->walk( $slots[ $name ], $value, $schema, $name, $rules ? self::CHECK_ALL : self::CHECK_SCHEMA, $errors );
			}
		);

		return $errors;
	}

	/**
	 * In plugin debug mode, throw for a default its own schema refuses.
	 *
	 * WordPress checks a REST parameter's default as if it were sent. A default
	 * its own schema refuses therefore fails every request that leaves the
	 * parameter out. `public array $meta = array()` with a stated `required` key
	 * is one.
	 *
	 * Throwing once, as the route registers, beats a 400 for every caller. Out
	 * of debug mode WordPress still refuses each such request, so nothing is let
	 * through.
	 *
	 * The method checks the schema only. No rule's code runs, since a route
	 * registers on every REST request.
	 *
	 * - A map with key-cleaning rules is checked for its `required` keys after
	 *   its keys are cleaned, in the build.
	 * - An empty map has no keys to clean, so it is checked at once.
	 * - `= array()` is the default this method is about.
	 *
	 * @param object|string        $target The object, or its class name.
	 * @param array<string, mixed> $schema The schema it publishes, overrides and all.
	 * @return void
	 * @throws \InvalidArgumentException When a default does not fit, in debug mode.
	 *
	 * @internal
	 */
	public function assert_defaults_fit( object|string $target, array $schema ): void {
		if ( ! $this->get_plugin()->is_plugin_debug() ) {
			return;
		}

		$class_name = \is_object( $target ) ? $target::class : $target;

		foreach ( $this->get_slots( $class_name ) as $name => $slot ) {
			if ( ! $slot['has_default'] || null === $slot['default'] || ! \is_array( $schema['properties'][ $name ] ?? null ) ) {
				continue;
			}

			$errors   = array();
			$property = $schema['properties'][ $name ];
			$default  = $this->to_array( $slot['default'] );

			$this->walk_holding(
				null,
				function () use ( $slot, $default, $property, $name, &$errors ) {
					return $this->walk( $slot, $default, $property, (string) $name, self::CHECK_SCHEMA, $errors );
				}
			);

			if ( array() !== $errors ) {
				throw new \InvalidArgumentException(
					\sprintf(
						'%1$s has a default its own schema refuses, so every request that leaves %3$s out is refused: %2$s Give it a default that fits, or make it nullable with a null default.',
						\esc_html( $slot['property']->class . '::$' . $name ),
						\esc_html( \implode( ' ', $errors ) ),
						\esc_html( (string) $name )
					)
				);
			}
		}
	}

	/**
	 * Return an object's declared properties to what a first call would see.
	 *
	 * A route, an ability and an action are each built once and answer many
	 * calls. Without this, a property left out of the second call still holds
	 * what the first one sent.
	 *
	 * - A property with a default goes back to it.
	 * - A property without one goes back to uninitialized. A required one that
	 *   is missing then fails as on a first call, and never reuses a stale
	 *   value.
	 *
	 * {@see bind()} calls this first, so binding is enough on its own.
	 *
	 * @internal
	 * @param object $target The object whose properties to clear.
	 * @return void
	 * @throws \InvalidArgumentException When a declaration cannot be described.
	 */
	public function reset( object $target ): void {
		foreach ( $this->get_slots( $target::class ) as $name => $slot ) {
			if ( $slot['property']->isReadOnly() ) {
				// Left alone. PHP refuses to unset an initialized readonly
				// property, and assign() refuses one with a message saying what to
				// do. Clearing it here would replace that message with a fatal.
				continue;
			}

			if ( $slot['has_default'] ) {
				$this->assign( $target, $slot['property'], $name, $slot['default'] );

				continue;
			}

			$this->unset_property( $target, $name );
		}
	}

	/**
	 * Assign built values onto an object's declared properties.
	 *
	 * The values are taken as they are: {@see resolve()} is what builds them. A
	 * property the values leave out goes back to its default, or to
	 * uninitialized; {@see reset()} runs first.
	 *
	 * @internal
	 * @param object              $target The object to fill.
	 * @param array<string,mixed> $values The built values, keyed by property name.
	 * @return void
	 * @throws \InvalidArgumentException When a declaration cannot be described, or a property will not take its value.
	 */
	public function bind( object $target, array $values ): void {
		$this->reset( $target );

		foreach ( $this->get_slots( $target::class ) as $name => $slot ) {
			if ( \array_key_exists( $name, $values ) ) {
				$this->assign( $target, $slot['property'], $name, $values[ $name ] );
			} elseif ( $slot['has_default'] && ! $slot['property']->isInitialized( $target ) ) {
				$this->assign( $target, $slot['property'], $name, $slot['default'] );
			}
		}
	}

	/**
	 * Reduce an object to the data that would build it again.
	 *
	 * - An enum becomes its value.
	 * - A date becomes an RFC 3339 string.
	 * - An object of a declared class becomes an array of its declared
	 *   properties.
	 *
	 * The result is what a caller would send, and what JSON can carry.
	 *
	 * @param mixed $value The object, or any value.
	 * @return mixed
	 * @throws \InvalidArgumentException When a declaration cannot be described.
	 */
	public function to_array( mixed $value ): mixed {
		if ( $value instanceof \BackedEnum ) {
			return $value->value;
		}

		if ( $value instanceof \UnitEnum ) {
			return $value->name;
		}

		if ( $value instanceof \DateTimeInterface ) {
			return $value->format( \DateTimeInterface::RFC3339 );
		}

		if ( \is_array( $value ) ) {
			return \array_map( array( $this, 'to_array' ), $value );
		}

		if ( $value instanceof \stdClass ) {
			return \array_map( array( $this, 'to_array' ), (array) $value );
		}

		if ( ! \is_object( $value ) || $value instanceof UploadedFile ) {
			return $value instanceof UploadedFile ? $value->to_array() : $value;
		}

		$data = array();

		foreach ( $this->get_slots( $value::class ) as $name => $slot ) {
			if ( $slot['property']->isInitialized( $value ) ) {
				$data[ $name ] = $this->to_array( $slot['property']->getValue( $value ) );
			}
		}

		return $data;
	}

	/**
	 * The error that names every problem.
	 *
	 * @param array<string, string> $errors Each problem's message, keyed by its path.
	 * @param string                $code   The error code to carry.
	 * @param array<string, mixed>  $data   Anything to attach, such as a status.
	 * @return \WP_Error
	 *
	 * @internal
	 */
	public function get_refusal( array $errors, string $code, array $data = array() ): \WP_Error {
		$params = array();

		foreach ( \array_keys( $errors ) as $path ) {
			$name = (string) \preg_replace( '/[.\[].*$/', '', (string) $path );

			if ( '' !== $name ) {
				$params[ $name ] = $name;
			}
		}

		$messages = array();

		foreach ( $errors as $path => $message ) {
			// A rule's own message is about the value, not where it is.
			$messages[] = '' === (string) $path || \str_starts_with( $message, (string) $path . ' ' )
				? $message
				: \sprintf(
					/* translators: 1: where the value is, such as guests[0].email; 2: what is wrong with it. */
					\__( '%1$s: %2$s', 'zestry-toolkit' ),
					$path,
					$message
				);
		}

		return new \WP_Error(
			$code,
			\implode( ' ', $messages ),
			\array_merge(
				$data,
				array(
					'errors' => $errors,
					'params' => \array_values( $params ),
				)
			)
		);
	}

	/**
	 * What one class declares, worked out once.
	 *
	 * @param string $class_name The class name.
	 * @return array<string, array<string, mixed>> Each declared property, keyed by name.
	 * @throws \InvalidArgumentException When a declaration cannot be described.
	 */
	private function get_slots( string $class_name ): array {
		if ( isset( $this->slots[ $class_name ] ) ) {
			return $this->slots[ $class_name ];
		}

		$reflection = new \ReflectionClass( $class_name );
		$slots      = array();

		foreach ( $reflection->getProperties( \ReflectionProperty::IS_PUBLIC | \ReflectionProperty::IS_PROTECTED ) as $property ) {
			$slot = $this->get_slot( $property );

			if ( null !== $slot ) {
				$slots[ $property->getName() ] = $slot;
			}
		}

		$class_rules = array();

		foreach ( $reflection->getAttributes( Rule::class, \ReflectionAttribute::IS_INSTANCEOF ) as $attribute ) {
			$class_rules[] = $this->get_checked_rule( $attribute->newInstance(), $class_name );
		}

		// A class's rules are held to what a property's are held to.
		$this->assert_one_rule_per_keyword( $class_rules, $class_name );
		$this->assert_rules_fit(
			array(
				'kind' => 'class',
				'type' => $class_name,
			),
			$class_rules,
			$class_name
		);

		$this->class_rules[ $class_name ] = $class_rules;
		$this->slots[ $class_name ]       = $slots;

		return $slots;
	}

	/**
	 * What one property declares, or null when it is not part of the shape.
	 *
	 * @param \ReflectionProperty $property The property.
	 * @return array<string, mixed>|null
	 * @throws \InvalidArgumentException When the declaration cannot be described.
	 */
	private function get_slot( \ReflectionProperty $property ): ?array {
		// `class` is the declaring class's name, read without building a
		// ReflectionClass for it.
		$label    = $property->class . '::$' . $property->name;
		$declared = null;
		$list     = null;
		$map      = null;
		$each     = null;
		$keys     = null;
		$rules    = array();

		// One read of the attributes, sorted by class: asking for each kind
		// separately was six reads per property, and most of the cost.
		foreach ( $property->getAttributes() as $attribute ) {
			switch ( $attribute->getName() ) {
				case Property::class:
					if ( array() !== $attribute->getArguments() ) {
						throw new \InvalidArgumentException(
							\sprintf(
								'%s: #[Property] takes no description. State it in args() on a route or input_schema() on an ability, where __() can translate it.',
								\esc_html( $label )
							)
						);
					}

					$declared ??= $attribute->newInstance();
					break;
				case ListOf::class:
					$list ??= $attribute->newInstance();
					break;
				case MapOf::class:
					$map ??= $attribute->newInstance();
					break;
				case Each::class:
					$each ??= $attribute->newInstance();
					break;
				case Keys::class:
					$keys ??= $attribute->newInstance();
					break;
				default:
					if ( \is_a( $attribute->getName(), Rule::class, true ) ) {
						$rules[] = $this->get_checked_rule( $attribute->newInstance(), $label );
					}
			}
		}

		$this->assert_one_rule_per_keyword( $rules, $label );

		// A property is part of the shape only when something declares it.
		if ( null === $declared && null === $list && null === $map && null === $each && null === $keys && array() === $rules ) {
			return null;
		}

		if ( $property->isStatic() ) {
			// One value shared by every instance, so filling it would carry one
			// caller's value into the next one's call.
			throw new \InvalidArgumentException(
				\sprintf( '%s is static. A declared property belongs to one value, and a static one belongs to every value at once.', \esc_html( $label ) )
			);
		}

		$type = $property->getType();

		if ( ! $type instanceof \ReflectionNamedType || 'mixed' === $type->getName() ) {
			throw new \InvalidArgumentException(
				\sprintf( '%s needs a single declared type. A union, `mixed` or an untyped property cannot be described to a caller.', \esc_html( $label ) )
			);
		}

		$name = match ( $type->getName() ) {
			// Reflection names these as written, not as the class they mean.
			'self'   => $property->getDeclaringClass()->getName(),
			'parent' => (string) $property->getDeclaringClass()->getParentClass()?->getName(),
			default  => $type->getName(),
		};

		if ( null !== $list && null !== $map ) {
			throw new \InvalidArgumentException( \sprintf( '%s says it is both a list and a map. Keep one of ListOf and MapOf.', \esc_html( $label ) ) );
		}

		if ( 'array' !== $name && ( null !== $list || null !== $map ) ) {
			throw new \InvalidArgumentException( \sprintf( '%s is typed %s, so ListOf or MapOf describes nothing. Type it as an array, or remove them.', \esc_html( $label ), \esc_html( $name ) ) );
		}

		if ( null !== $each && null === $list && null === $map ) {
			throw new \InvalidArgumentException( \sprintf( '%s has Each without ListOf or MapOf, so there are no items for it to apply to.', \esc_html( $label ) ) );
		}

		if ( null !== $keys && null === $map ) {
			throw new \InvalidArgumentException( \sprintf( '%s has Keys without MapOf. Only a map has keys of the caller\'s choosing.', \esc_html( $label ) ) );
		}

		if ( 'array' === $name ) {
			if ( null === $list && null === $map ) {
				throw new \InvalidArgumentException(
					\sprintf(
						'%s is an array that does not say what it holds. Add #[ListOf( Thing::class )] for a list, or #[MapOf( Thing::class )] for keys of the caller\'s choosing. For fixed keys, write a Structure.',
						\esc_html( $label )
					)
				);
			}

			$item = $this->get_item_node( ( $list ?? $map )->type, null !== $each ? $each->rules : array(), $label );

			if ( null !== $map && \in_array( $item['kind'], array( 'file', 'files' ), true ) ) {
				throw new \InvalidArgumentException( \sprintf( '%s is a map of files. Uploads arrive as a list: use ListOf.', \esc_html( $label ) ) );
			}

			$key_rules = null !== $keys ? $this->get_checked_rules( $keys->rules, $label ) : array();

			$node = array(
				'kind'        => null !== $list ? ( 'file' === $item['kind'] ? 'files' : 'list' ) : 'map',
				'type'        => 'array',
				'item'        => $item,
				'keys'        => $key_rules,
				'cleans_keys' => $this->has_cleaning( $key_rules ),
			);
		} else {
			$node = $this->get_type_node( $name, $label );
		}

		$this->assert_rules_fit( $node, $rules, $label );

		if ( array() !== $node['keys'] ) {
			// A key is always a string, whatever the map holds.
			$this->assert_rules_fit(
				array(
					'kind' => 'scalar',
					'type' => 'string',
				),
				$node['keys'],
				$label
			);
		}

		[ $has_default, $default ] = $this->get_declared_default( $property );

		return \array_merge(
			$node,
			array(
				'property'    => $property,
				'nullable'    => $type->allowsNull(),
				'rules'       => $rules,
				'has_default' => $has_default,
				'default'     => $default,
			)
		);
	}

	/**
	 * Throw for a stated type its map entries or list items do not allow.
	 *
	 * A stated schema may narrow what was declared, such as `object` for a
	 * `mixed` value or `integer` for a `float`. It may never change it, because
	 * the built array would then hold what the property says it never does.
	 *
	 * @param string               $class_name The class the overrides are stated over.
	 * @param array<string, mixed> $overrides  What is stated for it.
	 * @param int                  $depth      How deep this call already is.
	 * @return void
	 * @throws \InvalidArgumentException When a stated type is outside the declared one.
	 */
	private function assert_stated_types( string $class_name, array $overrides, int $depth ): void {
		if ( $depth > self::MAX_DEPTH || ! \is_array( $overrides['properties'] ?? null ) ) {
			return;
		}

		$slots = $this->get_slots( $class_name );

		foreach ( $overrides['properties'] as $name => $stated ) {
			if ( isset( $slots[ $name ] ) && \is_array( $stated ) ) {
				$this->assert_stated_contents( $slots[ $name ], $stated, $class_name . '::$' . $name, $depth );
			}
		}
	}

	/**
	 * Refuse a type stated inside one node that its declaration does not allow.
	 *
	 * @param array<string, mixed> $node   The node.
	 * @param array<string, mixed> $stated What is stated for it.
	 * @param string               $label  The property, for a message.
	 * @param int                  $depth  How deep this call already is.
	 * @return void
	 * @throws \InvalidArgumentException When a stated type is outside the declared one.
	 */
	private function assert_stated_contents( array $node, array $stated, string $label, int $depth ): void {
		$inside = array();

		if ( 'map' === $node['kind'] ) {
			foreach ( array( 'properties', 'patternProperties' ) as $keyword ) {
				foreach ( \is_array( $stated[ $keyword ] ?? null ) ? $stated[ $keyword ] : array() as $key => $entry ) {
					$inside[ $label . '[' . $key . ']' ] = $entry;
				}
			}

			$inside[ $label . '[*]' ] = $stated['additionalProperties'] ?? null;
		} elseif ( 'list' === $node['kind'] ) {
			$inside[ $label . '[]' ] = $stated['items'] ?? null;
		} elseif ( 'class' === $node['kind'] ) {
			$this->assert_stated_types( $node['type'], $stated, $depth + 1 );

			return;
		}

		foreach ( $inside as $where => $entry ) {
			if ( ! \is_array( $entry ) ) {
				continue;
			}

			if ( isset( $entry['type'] ) ) {
				$declared = (array) $this->get_slot_schema( $node['item'], 0 )['type'];

				foreach ( (array) $entry['type'] as $type ) {
					if ( ! \in_array( $type, $declared, true ) && ! ( 'integer' === $type && \in_array( 'number', $declared, true ) ) ) {
						throw new \InvalidArgumentException(
							\sprintf(
								'%1$s is stated as %2$s, which its declaration (%3$s) does not allow. A stated schema can narrow the declared type, never change it.',
								\esc_html( $where ),
								\esc_html( \implode( '|', (array) $entry['type'] ) ),
								\esc_html( \implode( '|', $declared ) )
							)
						);
					}
				}
			}

			$this->assert_stated_contents( $node['item'], $entry, $where, $depth + 1 );
		}
	}

	/**
	 * The node for each item of a list, or each value of a map.
	 *
	 * @param string $type  What ListOf or MapOf named.
	 * @param Rule[] $rules The rules in Each.
	 * @param string $label The property, for a message.
	 * @return array<string, mixed>
	 * @throws \InvalidArgumentException When the type cannot be described.
	 */
	private function get_item_node( string $type, array $rules, string $label ): array {
		if ( 'mixed' === $type ) {
			$node = array( 'kind' => 'mixed' );
		} else {
			$node = $this->get_type_node( $type, $label );
		}

		$this->assert_rules_fit( $node, $this->get_checked_rules( $rules, $label ), $label );

		return \array_merge(
			array(
				'type'     => $type,
				'item'     => null,
				'keys'     => array(),
				'nullable' => false,
				'rules'    => $rules,
			),
			$node
		);
	}

	/**
	 * The node for a value of one type.
	 *
	 * @param string $type  A scalar type name, `object`, or a class name.
	 * @param string $label The property, for a message.
	 * @return array<string, mixed>
	 * @throws \InvalidArgumentException When the type cannot be described.
	 */
	private function get_type_node( string $type, string $label ): array {
		$kind = match ( true ) {
			isset( self::SCALAR_TYPES[ $type ] )                         => 'scalar',
			'object' === $type || \stdClass::class === $type             => 'object',
			\enum_exists( $type )                                        => 'enum',
			\is_a( $type, \DateTimeInterface::class, true )              => 'date',
			\is_a( $type, UploadedFile::class, true )                    => 'file',
			\is_a( $type, Structure::class, true ) && ! ( new \ReflectionClass( $type ) )->isAbstract() => 'class',
			default                                                      => null,
		};

		if ( null === $kind ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'%s is typed %s, which is neither string, int, float, bool, an enum, a date, nor a Structure.',
					\esc_html( $label ),
					\esc_html( $type )
				)
			);
		}

		return array(
			'kind' => $kind,
			'type' => $type,
			'item' => null,
			'keys' => array(),
		);
	}

	/**
	 * The node a whole class is walked from.
	 *
	 * @param string $class_name The class name.
	 * @return array<string, mixed>
	 * @throws \InvalidArgumentException When the class is not a Structure, or declares no properties.
	 */
	private function get_root_node( string $class_name ): array {
		if ( ! \is_a( $class_name, Structure::class, true ) ) {
			throw new \InvalidArgumentException(
				\sprintf( '%1$s is not a Structure. Extend %2$s to build one from an array.', \esc_html( $class_name ), Structure::class )
			);
		}

		if ( array() === $this->get_slots( $class_name ) ) {
			// Nothing to check against, so every value would pass.
			throw new \InvalidArgumentException(
				\sprintf( '%s declares no properties, so nothing describes it. Give its properties #[Property] or a rule.', \esc_html( $class_name ) )
			);
		}

		return array(
			'kind'     => 'class',
			'type'     => $class_name,
			'item'     => null,
			'keys'     => array(),
			'nullable' => false,
			'rules'    => array(),
		);
	}

	/**
	 * Throw for a rule schema WordPress ignores, or a callback needing more than the value.
	 *
	 * A callback is checked here, as the declaration is read, not when it first
	 * runs. A sanitizer on an optional property runs only when sent, so a
	 * mistake no test reached would ship.
	 *
	 * @param Rule   $rule  The rule.
	 * @param string $label Where it was declared, for a message.
	 * @return Rule The same rule.
	 * @throws \InvalidArgumentException When the schema has a keyword or format that would not be checked, or a callback cannot be called with the value alone.
	 */
	private function get_checked_rule( Rule $rule, string $label ): Rule {
		foreach ( $rule->get_callbacks() as $method => $callback ) {
			if ( ! \is_callable( $callback, false, $name ) ) {
				throw new \InvalidArgumentException(
					\sprintf(
						'The rule %1$s on %2$s is given %3$s as its %4$s callback, which cannot be called. Give a function name or array( self::class, \'method\' ).',
						$rule::class,
						\esc_html( $label ),
						\esc_html( \is_string( $name ) ? $name : \gettype( $callback ) ),
						\esc_html( $method )
					)
				);
			}

			$required = ( new \ReflectionFunction( \Closure::fromCallable( $callback ) ) )->getNumberOfRequiredParameters();

			if ( $required > 1 ) {
				throw new \InvalidArgumentException(
					\sprintf(
						'The rule %1$s on %2$s calls %3$s to %4$s, which needs %5$d arguments. A rule\'s callback is given the value alone.',
						$rule::class,
						\esc_html( $label ),
						\esc_html( $name ),
						\esc_html( $method ),
						\esc_html( (string) $required )
					)
				);
			}
		}

		$schema  = $rule->get_schema();
		$unknown = \array_diff( \array_keys( $schema ), self::RULE_KEYWORDS );

		if ( array() !== $unknown ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'The rule %1$s on %2$s states "%3$s", which a rule cannot say. A rule may state only %4$s; declare the shape with the property\'s type, ListOf or MapOf.',
					$rule::class,
					\esc_html( $label ),
					\esc_html( \implode( '", "', $unknown ) ),
					\esc_html( \implode( ', ', self::RULE_KEYWORDS ) )
				)
			);
		}

		$format = $schema['format'] ?? null;

		if ( null !== $format && ! \in_array( $format, self::CHECKED_FORMATS, true ) && ! ( 'uri' === $format && $rule->has_check() ) ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'The rule %1$s on %2$s states the format "%3$s", which WordPress does not check. Checked formats are %4$s; "uri" is allowed in a rule with a check() of its own.',
					$rule::class,
					\esc_html( $label ),
					\esc_html( \is_scalar( $format ) ? (string) $format : \gettype( $format ) ),
					\esc_html( \implode( ', ', self::CHECKED_FORMATS ) )
				)
			);
		}

		return $rule;
	}

	/**
	 * Refuse any of several rules whose schema says something WordPress never checks.
	 *
	 * @param Rule[] $rules The rules.
	 * @param string $label Where they were declared, for a message.
	 * @return Rule[] The same rules.
	 * @throws \InvalidArgumentException When a schema has a keyword or format that would not be checked.
	 */
	private function get_checked_rules( array $rules, string $label ): array {
		foreach ( $rules as $rule ) {
			$this->get_checked_rule( $rule, $label );
		}

		$this->assert_one_rule_per_keyword( $rules, $label );

		return $rules;
	}

	/**
	 * Refuse two rules on one value that state the same keyword.
	 *
	 * @param Rule[] $rules The rules on one value.
	 * @param string $label Where they were declared, for a message.
	 * @return void
	 * @throws \InvalidArgumentException When two rules state one keyword.
	 *
	 * @rationale
	 * A schema has one slot per keyword, so merging two rules would keep the
	 * last. `#[Slug, Length( max: 100 )]` would publish 100 over Slug's 64 and
	 * lose the tighter limit.
	 *
	 * Keeping the stricter value needs an answer per keyword, and two patterns
	 * have none. WordPress does not check `allOf`, which would keep both. The
	 * declaration is therefore refused.
	 */
	private function assert_one_rule_per_keyword( array $rules, string $label ): void {
		$stated_by = array();

		foreach ( $rules as $rule ) {
			foreach ( \array_keys( $rule->get_schema() ) as $keyword ) {
				if ( isset( $stated_by[ $keyword ] ) ) {
					throw new \InvalidArgumentException(
						\sprintf(
							'The rules %1$s and %2$s on %3$s both state "%4$s", and a schema holds one. Keep one of them, or write the combined limit as one rule.',
							\esc_html( $stated_by[ $keyword ]::class ),
							$rule::class,
							\esc_html( $label ),
							\esc_html( $keyword )
						)
					);
				}

				$stated_by[ $keyword ] = $rule;
			}
		}
	}

	/**
	 * Refuse a rule whose keywords WordPress would never check on this value.
	 *
	 * @param array<string, mixed> $node  What the value was declared as.
	 * @param Rule[]               $rules The rules on it.
	 * @param string               $label Where they were declared, for a message.
	 * @return void
	 * @throws \InvalidArgumentException When a keyword does not apply to the value, or restates what its type says.
	 *
	 * @rationale
	 * WordPress checks `maxLength` on strings, `minimum` on numbers and
	 * `minItems` on arrays, and skips each on other types.
	 * `#[Length( max: 3 )] public int $code` would be published and never
	 * enforced, so it throws.
	 *
	 * A rule also may not restate what the type already says. `#[Email]` on a
	 * date would replace its `date-time` format, and the value would fail to
	 * become a date.
	 */
	private function assert_rules_fit( array $node, array $rules, string $label ): void {
		$kind = $this->get_keyword_kind( $node );

		foreach ( $rules as $rule ) {
			foreach ( $rule->get_schema() as $keyword => $stated ) {
				if ( 'date' === $node['kind'] && 'format' === $keyword ) {
					throw new \InvalidArgumentException(
						\sprintf(
							'The rule %1$s on %2$s states a format, and the property\'s type already makes it "date-time". Remove the rule, or type the property as a string.',
							$rule::class,
							\esc_html( $label )
						)
					);
				}

				if ( 'enum' === $node['kind'] && 'enum' === $keyword ) {
					$cases   = $this->get_enum_schema( $node['type'] )['enum'];
					$foreign = \array_diff( (array) $stated, $cases );

					if ( array() !== $foreign ) {
						throw new \InvalidArgumentException(
							\sprintf(
								'The rule %1$s on %2$s allows "%3$s", which is not a case of %4$s. A rule can narrow an enum\'s cases, never add to them.',
								$rule::class,
								\esc_html( $label ),
								\esc_html( \implode( '", "', \array_map( 'strval', $foreign ) ) ),
								\esc_html( $node['type'] )
							)
						);
					}

					continue;
				}

				$applies_to = self::KEYWORD_KINDS[ $keyword ] ?? null;

				if ( null === $applies_to || 'any' === $kind || $applies_to === $kind ) {
					continue;
				}

				// A count on a map is a count of its entries, and is published as one.
				if ( 'map' === $node['kind'] && \in_array( $keyword, array( 'minItems', 'maxItems' ), true ) ) {
					continue;
				}

				throw new \InvalidArgumentException(
					\sprintf(
						'The rule %1$s on %2$s states "%3$s", which WordPress checks only on %4$s values, so on %5$s it would be published and never enforced. Remove the rule, or change the property\'s type.',
						$rule::class,
						\esc_html( $label ),
						\esc_html( $keyword ),
						\esc_html( $applies_to ),
						\esc_html( $this->get_kind_label( $node ) )
					)
				);
			}
		}
	}

	/**
	 * Which of the keyword families in KEYWORD_KINDS a value answers to.
	 *
	 * @param array<string, mixed> $node What the value was declared as.
	 * @return string `string`, `number`, `array`, `object`, `any`, or `none`.
	 */
	private function get_keyword_kind( array $node ): string {
		return match ( $node['kind'] ) {
			'scalar' => match ( $node['type'] ) {
				'string'       => 'string',
				'int', 'float' => 'number',
				default        => 'none',
			},
			'date'   => 'string',
			'list'   => 'array',
			'map', 'object', 'class' => 'object',
			'mixed'  => 'any',
			default  => 'none',
		};
	}

	/**
	 * A value's kind, as a message names it.
	 *
	 * @param array<string, mixed> $node What the value was declared as.
	 * @return string
	 */
	private function get_kind_label( array $node ): string {
		return match ( $node['kind'] ) {
			'scalar'         => ( 'int' === $node['type'] ? 'an ' : 'a ' ) . $node['type'],
			'list'           => 'a list',
			'map'            => 'a map',
			'date'           => 'a date',
			'enum'           => 'an enum',
			'file', 'files'  => 'an upload',
			default          => 'an object',
		};
	}

	/**
	 * The schema for one class.
	 *
	 * @param string $class_name The class name.
	 * @param int    $depth How deep this call already is.
	 * @return array<string, mixed>
	 * @throws \InvalidArgumentException When a declaration cannot be described, or the nesting does not end.
	 */
	private function get_object_schema( string $class_name, int $depth ): array {
		if ( $depth > self::MAX_DEPTH ) {
			throw new \InvalidArgumentException(
				\sprintf( '%s nests more than %d deep. A class that contains itself has no schema.', \esc_html( $class_name ), (int) self::MAX_DEPTH )
			);
		}

		$properties = array();
		$required   = array();

		foreach ( $this->get_slots( $class_name ) as $name => $slot ) {
			if ( \in_array( $slot['kind'], array( 'file', 'files' ), true ) ) {
				// No schema can describe an upload, and WordPress keeps them out
				// of a request's parameters: only a route reads one, apart.
				continue;
			}

			$properties[ $name ] = $this->get_slot_schema( $slot, $depth );

			if ( $slot['has_default'] ) {
				$default = $this->to_array( $slot['default'] );

				// An empty array is `[]` in JSON, which no object schema accepts.
				$properties[ $name ]['default'] = array() === $default && \in_array( 'object', (array) ( $properties[ $name ]['type'] ?? array() ), true ) ? (object) array() : $default;
			} else {
				$required[] = $name;
			}
		}

		$schema = array( 'type' => 'object' );

		foreach ( $this->class_rules[ $class_name ] as $rule ) {
			$schema = \array_merge( $schema, $rule->get_schema() );
		}

		$schema['properties'] = $properties;

		if ( array() !== $required ) {
			$schema['required'] = $required;
		}

		return $schema;
	}

	/**
	 * The schema for one node: a property, or an item of one.
	 *
	 * @param array<string, mixed> $node  The node.
	 * @param int                  $depth How deep this call already is.
	 * @return array<string, mixed>
	 * @throws \InvalidArgumentException When a declaration cannot be described.
	 */
	private function get_slot_schema( array $node, int $depth ): array {
		$schema = match ( $node['kind'] ) {
			'scalar' => array( 'type' => self::SCALAR_TYPES[ $node['type'] ] ),
			'mixed'  => array( 'type' => self::ANY_TYPE ),
			'object' => array( 'type' => 'object' ),
			'enum'   => $this->get_enum_schema( $node['type'] ),
			'date'   => array(
				'type'   => 'string',
				'format' => 'date-time',
			),
			'list'   => array(
				'type'  => 'array',
				'items' => $this->get_slot_schema( $node['item'], $depth ),
			),
			'map'    => $this->get_map_schema( $node, $depth ),
			default  => $this->get_class_schema( $node['type'], $depth ),
		};

		foreach ( $node['rules'] as $rule ) {
			$stated = $rule->get_schema();

			if ( 'map' === $node['kind'] ) {
				// A count on a map is a count of its entries, which JSON Schema
				// spells differently.
				foreach ( array(
					'minItems' => 'minProperties',
					'maxItems' => 'maxProperties',
				) as $from => $to ) {
					if ( isset( $stated[ $from ] ) ) {
						$stated[ $to ] = $stated[ $from ];
						unset( $stated[ $from ] );
					}
				}
			}

			$schema = \array_merge( $schema, $stated );
		}

		if ( $node['nullable'] ) {
			$schema['type'] = array( $schema['type'], 'null' );

			if ( isset( $schema['enum'] ) ) {
				$schema['enum'][] = null;
			}
		}

		return $schema;
	}

	/**
	 * The schema for a property typed as a class.
	 *
	 * @param string $class_name The class name.
	 * @param int    $depth How deep this call already is.
	 * @return array<string, mixed>
	 * @throws \InvalidArgumentException When the class declares nothing.
	 */
	private function get_class_schema( string $class_name, int $depth ): array {
		if ( array() === $this->get_slots( $class_name ) ) {
			// A schema saying "an object" and nothing more would accept anything
			// and build an empty instance. Throwing is better than publishing one.
			throw new \InvalidArgumentException(
				\sprintf(
					'%s declares no properties, so nothing describes it. Give its properties #[Property] or a rule, or type the value as object.',
					\esc_html( $class_name )
				)
			);
		}

		return $this->get_object_schema( $class_name, $depth + 1 );
	}

	/**
	 * The schema for a map.
	 *
	 * @param array<string, mixed> $node  The map's node.
	 * @param int                  $depth How deep this call already is.
	 * @return array<string, mixed>
	 */
	private function get_map_schema( array $node, int $depth ): array {
		$values  = $this->get_slot_schema( $node['item'], $depth );
		$pattern = $this->get_keys_pattern( $node['keys'] );

		if ( null === $pattern ) {
			return array(
				'type'                 => 'object',
				'additionalProperties' => $values,
			);
		}

		return array(
			'type'                 => 'object',
			'patternProperties'    => array( $pattern => $values ),
			'additionalProperties' => false,
		);
	}

	/**
	 * The schema for an enum: the values it accepts, and nothing else.
	 *
	 * A backed enum sends its backing value; a pure enum its case names.
	 *
	 * @param string $enum_name The enum's class name.
	 * @return array<string, mixed>
	 */
	private function get_enum_schema( string $enum_name ): array {
		$backing = ( new \ReflectionEnum( $enum_name ) )->getBackingType();

		return array(
			'type' => $backing instanceof \ReflectionNamedType ? self::SCALAR_TYPES[ $backing->getName() ] : 'string',
			'enum' => \array_map(
				static function ( \UnitEnum $member ) {
					return $member instanceof \BackedEnum ? $member->value : $member->name;
				},
				$enum_name::cases()
			),
		);
	}

	/**
	 * Check, clean and build one value.
	 *
	 * @param array<string, mixed>  $node   What the value was declared as.
	 * @param mixed                 $value  The value, as it arrived.
	 * @param array<string, mixed>  $schema The value's schema.
	 * @param string                $path   Where the value is, for a message.
	 * @param int                   $check  How much to check, one of the CHECK_* constants.
	 * @param array<string, string> $errors Collects every problem, keyed by path.
	 * @return array{0: bool, 1: mixed} Whether it passed, and the value built.
	 */
	private function walk( array $node, mixed $value, array $schema, string $path, int $check, array &$errors ): array {
		if ( null === $value && $node['nullable'] ) {
			return array( true, null );
		}

		$label = '' === $path ? \__( 'The value', 'zestry-toolkit' ) : $path;

		$container = \in_array( $node['kind'], array( 'list', 'map', 'class' ), true );

		if ( $check && 'mixed' !== $node['kind'] ) {
			// A container's type only, for now: its own limits wait until
			// everything in it has been checked, so a list one item too long
			// still reports what is wrong inside it.
			$valid = \rest_validate_value_from_schema( $value, $container ? \array_intersect_key( $schema, array( 'type' => true ) ) : $schema, $label );

			if ( \is_wp_error( $valid ) ) {
				return $this->fail( $errors, $path, $valid->get_error_message() );
			}
		}

		if ( 'mixed' === $node['kind'] ) {
			return $this->walk_mixed( $node, $value, $schema, $path, $label, $check, $errors );
		}

		switch ( $node['kind'] ) {
			case 'list':
				[ $passed, $built ] = $this->walk_list( $node, $value, $schema, $path, $check, $errors );
				break;

			case 'map':
				[ $passed, $built ] = $this->walk_map( $node, $value, $schema, $path, $check, $errors );
				break;

			case 'class':
				[ $passed, $built ] = $this->walk_object( $node['type'], $value, $schema, $path, $check, $errors );
				break;

			default:
				$cast = \rest_sanitize_value_from_schema( $value, $schema, $label );

				if ( \is_wp_error( $cast ) ) {
					return $this->fail( $errors, $path, $cast->get_error_message() );
				}

				/*
				 * A value with no contents: checking it as a whole is all there
				 * is. The rules check what the handler will get: cast, since a
				 * query string sends `"5"` for 5, and cleaned. A lookup in a
				 * check is therefore about the value that is then used.
				 */
				[ $cleaned, $cast ] = $this->get_cleaned_value( $node['rules'], $cast, $path, $check, $errors );

				if ( ! $cleaned ) {
					return array( false, null );
				}

				$message = $this->get_rules_verdict( $node['rules'], $cast, $path, $check );

				if ( null !== $message ) {
					return $this->fail( $errors, $path, $message );
				}

				return array( true, $this->get_converted_value( $node, $cast ) );
		}

		if ( ! $passed ) {
			return array( false, null );
		}

		// A container is checked as a whole only once everything in it passed,
		// and is handed to its rules built.
		if ( $check ) {
			$valid = \rest_validate_value_from_schema( $value, $this->get_node_schema( $schema ), $label );

			if ( \is_wp_error( $valid ) ) {
				return $this->fail( $errors, $path, $valid->get_error_message() );
			}
		}

		[ $cleaned, $built ] = $this->get_cleaned_value( $node['rules'], $built, $path, $check, $errors );

		if ( ! $cleaned ) {
			return array( false, null );
		}

		// Casting and cleaning can make two items one, as `5` and `05` do. The
		// check runs in every mode, since a route's build checks nothing else.
		if ( 'list' === $node['kind'] && ! empty( $schema['uniqueItems'] ) && ! \rest_validate_array_contains_unique_items( $this->to_array( $built ) ) ) {
			/* translators: %s: where the value is, such as ids. */
			return $this->fail( $errors, $path, \sprintf( \__( '%s has the same item twice once cleaned.', 'zestry-toolkit' ), $label ) );
		}

		$message = $this->get_rules_verdict( $node['rules'], $built, $path, $check );

		return null === $message ? array( true, $built ) : $this->fail( $errors, $path, $message );
	}

	/**
	 * Check, clean and build each item of a list.
	 *
	 * @param array<string, mixed>  $node   The list's node.
	 * @param mixed                 $value  The list, as it arrived.
	 * @param array<string, mixed>  $schema The list's schema.
	 * @param string                $path   Where the list is.
	 * @param int                   $check  How much to check, one of the CHECK_* constants.
	 * @param array<string, string> $errors Collects every problem.
	 * @return array{0: bool, 1: mixed}
	 */
	private function walk_list( array $node, mixed $value, array $schema, string $path, int $check, array &$errors ): array {
		$passed = true;
		$built  = array();

		// A list in a query string arrives as `a,b`, and one with gaps in its
		// keys is still a list: both come back indexed from 0.
		foreach ( \rest_sanitize_array( $value ) as $index => $item ) {
			[ $item_passed, $item_built ] = $this->walk( $node['item'], $item, $schema['items'] ?? array(), $path . '[' . $index . ']', $check, $errors );

			$passed  = $passed && $item_passed;
			$built[] = $item_built;
		}

		return array( $passed, $built );
	}

	/**
	 * Check, clean and build each entry of a map.
	 *
	 * Each key is first checked and cleaned by the map's Keys rules. The key they
	 * leave picks the entry's schema, as WordPress picks it:
	 *
	 * - `properties` by name;
	 * - else the first `patternProperties` pattern the key matches;
	 * - else `additionalProperties`, where `false` refuses the key.
	 *
	 * Every key that `required` names must then be present. The caller checks
	 * the map as a whole, against what is left of its schema.
	 *
	 * @param array<string, mixed>  $node   The map's node.
	 * @param mixed                 $value  The map, as it arrived.
	 * @param array<string, mixed>  $schema The map's schema.
	 * @param string                $path   Where the map is.
	 * @param int                   $check  How much to check, one of the CHECK_* constants.
	 * @param array<string, string> $errors Collects every problem.
	 * @return array{0: bool, 1: mixed}
	 */
	private function walk_map( array $node, mixed $value, array $schema, string $path, int $check, array &$errors ): array {
		/*
		 * PHP decodes `{ "0": "a", "1": "b" }` and `[ "a", "b" ]` to the same
		 * array, so nothing here can tell the two apart. Refusing both would
		 * refuse a map whose keys happen to be numbers.
		 */
		$entries = \rest_sanitize_object( $value );
		$named   = \is_array( $schema['properties'] ?? null ) ? $schema['properties'] : array();
		$matched = \is_array( $schema['patternProperties'] ?? null ) ? $schema['patternProperties'] : array();
		$others  = $schema['additionalProperties'] ?? array();

		// The pattern the Keys rules already held every key to, so a key that
		// got this far needs no second match against it.
		$keyed = array() === $matched ? null : $this->get_keys_pattern( $node['keys'] );

		/*
		 * A key its Keys rules clean is matched as cleaned. A pass that checks
		 * the schema alone runs no rule, so it cannot know that key: it holds
		 * each entry to the declared values only, and the build, which cleans
		 * it, checks it against the schema its cleaned key picks.
		 */
		$cleaned_later = ! empty( $node['cleans_keys'] ) && ( self::CHECK_SCHEMA === $check || self::CHECK_SENT === $check );
		$checked_now   = ! empty( $node['cleans_keys'] ) && self::CHECK_NOTHING === $check;

		$declared = null;
		$present  = array();
		$passed   = true;
		$built    = array();

		foreach ( $entries as $key => $entry ) {
			$key        = (string) $key;
			$entry_path = self::get_entry_path( $path, $key );

			$message = $this->get_key_problem( $node['keys'], $key, $entry_path, $check );

			if ( null !== $message ) {
				$this->fail( $errors, $entry_path, $message );
				$passed = false;

				continue;
			}

			[ $cleaned, $key ] = $this->get_cleaned_value( $node['keys'], $key, $entry_path, $check, $errors );

			if ( ! $cleaned ) {
				$passed = false;

				continue;
			}

			$key     = (string) $key;
			$message = $this->get_rules_verdict( $node['keys'], $key, $entry_path, $check );

			if ( null !== $message ) {
				$this->fail( $errors, $entry_path, $message );
				$passed = false;

				continue;
			}

			$present[ $key ] = true;

			if ( $cleaned_later ) {
				$entry_schema = $declared ??= $this->get_slot_schema( $node['item'], 0 );
			} else {
				$entry_schema = $this->get_entry_schema( $node, $key, $named, $matched, $others, $keyed, $declared );
			}

			if ( null === $entry_schema ) {
				if ( $check || $checked_now ) {
					/* translators: %s: where the value is, such as skin.manifest.foo. */
					$this->fail( $errors, $entry_path, \sprintf( \__( '%s is not a valid property.', 'zestry-toolkit' ), $entry_path ) );
					$passed = false;

					continue;
				}

				$entry_schema = array();
			}

			// Only what the schema pass could not see: an entry the cleaned key
			// gives no schema beyond the declared one was checked there.
			if ( $checked_now ) {
				$declared ??= $this->get_slot_schema( $node['item'], 0 );
			}

			if ( $checked_now && $entry_schema !== $declared ) {
				$scratch = array();

				[ $entry_valid ] = $this->walk( $node['item'], $entry, $entry_schema, $entry_path, self::CHECK_SCHEMA, $scratch );

				if ( ! $entry_valid ) {
					foreach ( $scratch as $where => $problem ) {
						$this->fail( $errors, $where, $problem );
					}

					$passed = false;

					continue;
				}
			}

			if ( \array_key_exists( $key, $built ) ) {
				// Two keys that clean to one would keep only the last entry.
				$this->fail(
					$errors,
					$entry_path,
					/* translators: 1: where the value is, such as styles['Main.css']; 2: the key once cleaned. */
					\sprintf( \__( '%1$s is the same key as another once cleaned: %2$s.', 'zestry-toolkit' ), $entry_path, $key )
				);
				$passed = false;

				continue;
			}

			[ $entry_passed, $entry_built ] = $this->walk( $node['item'], $entry, $entry_schema, $entry_path, $check, $errors );

			$passed        = $passed && $entry_passed;
			$built[ $key ] = $entry_built;
		}

		// An empty map has no key to clean, so the pass that cannot clean one
		// still knows what is missing from it.
		if ( ( $cleaned_later && array() !== $entries ) || ! ( $checked_now || $this->is_presence_checked( $check, $path ) ) || ( array() === $named && ! isset( $schema['required'] ) ) ) {
			return array( $passed, $built );
		}

		foreach ( self::get_required_names( $schema, $named ) as $name ) {
			// Present once cleaned, or sent and refused for something else.
			if ( ! isset( $present[ (string) $name ] ) && ! \array_key_exists( $name, $entries ) ) {
				$child = self::get_entry_path( $path, (string) $name );

				/* translators: %s: where the value is, such as skin.name. */
				$this->fail( $errors, $child, \sprintf( \__( '%s is required.', 'zestry-toolkit' ), $child ) );
				$passed = false;
			}
		}

		return array( $passed, $built );
	}

	/**
	 * Check a value declared as anything, and keep it as sent.
	 *
	 * Free while its schema only describes it. A schema that limits it is
	 * checked whole by WordPress, since nothing was declared to walk it by.
	 *
	 * WordPress never cleans it. Otherwise a `format` would rewrite text inside
	 * it, `"5"` would become 5, and `additionalProperties: false` would drop
	 * keys. What reached `handle()` would no longer be what was sent.
	 *
	 * Its own rules still run, as on any other value. They are the plugin's
	 * explicit choice.
	 *
	 * @param array<string, mixed>  $node   What the value was declared as.
	 * @param mixed                 $value  The value, as it arrived.
	 * @param array<string, mixed>  $schema The value's schema.
	 * @param string                $path   Where the value is.
	 * @param string                $label  How a message names it.
	 * @param int                   $check  How much to check, one of the CHECK_* constants.
	 * @param array<string, string> $errors Collects every problem.
	 * @return array{0: bool, 1: mixed}
	 */
	private function walk_mixed( array $node, mixed $value, array $schema, string $path, string $label, int $check, array &$errors ): array {
		if ( $check && $this->is_limiting( $schema ) ) {
			$valid = \rest_validate_value_from_schema( $value, $schema, $label );

			if ( \is_wp_error( $valid ) ) {
				return $this->fail( $errors, $path, $valid->get_error_message() );
			}
		}

		if ( array() === $node['rules'] ) {
			return array( true, $value );
		}

		[ $cleaned, $value ] = $this->get_cleaned_value( $node['rules'], $value, $path, $check, $errors );

		if ( ! $cleaned ) {
			return array( false, null );
		}

		$message = $this->get_rules_verdict( $node['rules'], $value, $path, $check );

		return null === $message ? array( true, $value ) : $this->fail( $errors, $path, $message );
	}

	/**
	 * Whether a schema says more about a value than what it may be.
	 *
	 * @param array<string, mixed> $schema The schema.
	 * @return bool
	 */
	private function is_limiting( array $schema ): bool {
		if ( \is_array( $schema['required'] ?? null ) || array() !== \array_diff_key( $schema, self::DESCRIBING_KEYWORDS ) ) {
			return true;
		}

		$type = $schema['type'] ?? null;

		// Every type, with or without null, is no limit at all.
		return null !== $type && array() !== \array_diff( self::ANY_TYPE, (array) $type );
	}

	/**
	 * The schema for one map entry, or null when the map refuses its key.
	 *
	 * A schema stated for a key or a pattern is laid over the one the map's
	 * values were declared with. It narrows an entry without retyping it:
	 * `properties` saying `maxLength` on a map of strings still wants a string.
	 *
	 * A pattern the map's Keys rules state is tried after every other pattern.
	 * Those rules already held each key to it, so it would match them all.
	 *
	 * The key is the one its Keys rules cleaned, which is the key `handle()`
	 * sees. WordPress has no such cleaning to follow.
	 *
	 * @param array<string, mixed>      $node    The map's node.
	 * @param string                    $key     The key, as sent.
	 * @param array<string, mixed>      $named   The map's `properties`.
	 * @param array<string, mixed>      $matched The map's `patternProperties`.
	 * @param mixed                     $others  The map's `additionalProperties`.
	 * @param string|null               $keyed   The pattern every key already matched, if any.
	 * @param array<string, mixed>|null $declared The values' declared schema, worked out on first use.
	 * @return array<string, mixed>|null
	 */
	private function get_entry_schema( array $node, string $key, array $named, array $matched, mixed $others, ?string $keyed, ?array &$declared ): ?array {
		$stated = null;

		if ( isset( $named[ $key ] ) ) {
			$stated = $named[ $key ];
		} else {
			foreach ( $matched as $pattern => $values ) {
				$pattern = (string) $pattern;

				// Skipped here and taken last: the declaration's own pattern
				// comes first in the merged schema, and every key matches it.
				if ( $pattern !== $keyed && 1 === \preg_match( $this->get_compiled_pattern( $pattern ), $key ) ) {
					$stated = $values;
					break;
				}
			}

			if ( null === $stated && null !== $keyed && isset( $matched[ $keyed ] ) ) {
				// Its values already are the declared schema, with anything
				// stated for that same pattern laid over them.
				return \is_array( $matched[ $keyed ] ) ? $matched[ $keyed ] : array();
			}
		}

		if ( null === $stated ) {
			if ( false === $others ) {
				return null;
			}

			if ( \is_array( $others ) ) {
				// Stated over the declared one already, when the overrides were.
				return $others;
			}

			// `true`: any other key, holding what the map declares.
			return $declared ??= $this->get_slot_schema( $node['item'], 0 );
		}

		$declared ??= $this->get_slot_schema( $node['item'], 0 );

		return \is_array( $stated ) ? Arr::replace_recursive( $declared, $stated ) : $declared;
	}

	/**
	 * Return the pattern a map's Keys rules hold each key to, if any.
	 *
	 * It is the last pattern stated, as the published schema has it.
	 *
	 * @param Rule[] $rules The rules in Keys.
	 * @return string|null
	 */
	private function get_keys_pattern( array $rules ): ?string {
		$pattern = null;

		foreach ( $rules as $rule ) {
			$pattern = $rule->get_schema()['pattern'] ?? $pattern;
		}

		return null === $pattern ? null : (string) $pattern;
	}

	/**
	 * Whether any of these rules changes the value it is given.
	 *
	 * A rule does when it states an inline `sanitize`, or when its own class
	 * overrides `sanitize()`.
	 *
	 * @param Rule[] $rules The rules.
	 * @return bool
	 */
	private function has_cleaning( array $rules ): bool {
		foreach ( $rules as $rule ) {
			if ( isset( $rule->get_callbacks()['sanitize'] ) || Rule::class !== ( new \ReflectionMethod( $rule, 'sanitize' ) )->getDeclaringClass()->getName() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Return a `patternProperties` pattern, delimited as
	 * `rest_validate_json_schema_pattern()` delimits it.
	 *
	 * The result is cached per pattern.
	 *
	 * @param string $pattern The pattern, as written.
	 * @return string
	 */
	private function get_compiled_pattern( string $pattern ): string {
		return $this->patterns[ $pattern ] ??= '#' . \str_replace( '#', '\\#', $pattern ) . '#u';
	}

	/**
	 * Check a value against a class, and build an instance of it.
	 *
	 * @param string                $class_name  The class name.
	 * @param mixed                 $value  The value, as it arrived.
	 * @param array<string, mixed>  $schema The class's schema.
	 * @param string                $path   Where the value is.
	 * @param int                   $check  How much to check, one of the CHECK_* constants.
	 * @param array<string, string> $errors Collects every problem.
	 * @return array{0: bool, 1: mixed}
	 */
	private function walk_object( string $class_name, mixed $value, array $schema, string $path, int $check, array &$errors ): array {
		if ( \is_object( $value ) && $value instanceof $class_name ) {
			return array( true, $value );
		}

		[ $passed, $values ] = $this->walk_properties( $class_name, \rest_sanitize_object( $value ), $schema, $path, $check, $errors );

		if ( ! $passed ) {
			return array( false, null );
		}

		// Structure's constructor is private and empty, so nothing is skipped.
		$instance = ( new \ReflectionClass( $class_name ) )->newInstanceWithoutConstructor();

		foreach ( $this->get_slots( $class_name ) as $name => $slot ) {
			if ( \array_key_exists( $name, $values ) ) {
				$this->assign( $instance, $slot['property'], $name, $values[ $name ] );
			}
		}

		[ $cleaned, $instance ] = $this->get_cleaned_value( $this->class_rules[ $class_name ], $instance, $path, $check, $errors );

		if ( ! $cleaned ) {
			return array( false, null );
		}

		$message = $this->get_rules_verdict( $this->class_rules[ $class_name ], $instance, $path, $check );

		if ( null !== $message ) {
			return $this->fail( $errors, $path, $message );
		}

		return array( true, $instance );
	}

	/**
	 * Check, clean and build each declared property of a class.
	 *
	 * @param string                $class_name  The class name.
	 * @param array<string, mixed>  $values The values, as they arrived.
	 * @param array<string, mixed>  $schema The class's schema.
	 * @param string                $path   Where the values are.
	 * @param int                   $check  How much to check, one of the CHECK_* constants.
	 * @param array<string, string> $errors Collects every problem.
	 * @return array{0: bool, 1: array<string, mixed>}
	 */
	private function walk_properties( string $class_name, array $values, array $schema, string $path, int $check, array &$errors ): array {
		$slots      = $this->get_slots( $class_name );
		$properties = \is_array( $schema['properties'] ?? null ) ? $schema['properties'] : array();
		$required   = \is_array( $schema['required'] ?? null ) ? $schema['required'] : array();
		$prefix     = '' === $path ? '' : $path . '.';

		// Also said per property, as `required: true`: the only form a REST arg
		// has room for, since the arg's own `required` is whether it was sent.
		foreach ( $properties as $name => $property ) {
			if ( true === ( $property['required'] ?? null ) ) {
				$required[] = $name;
			}
		}
		$passed = true;
		$built  = array();

		foreach ( $slots as $name => $slot ) {
			$child = $prefix . $name;

			if ( ! \array_key_exists( $name, $values ) ) {
				$is_file = \in_array( $slot['kind'], array( 'file', 'files' ), true );

				if ( $this->is_presence_checked( $check, $path ) && ( \in_array( $name, $required, true ) || ( $is_file && ! $slot['has_default'] ) ) ) {
					/* translators: %s: where the value is, such as guests[0].name. */
					$this->fail( $errors, $child, \sprintf( \__( '%s is required.', 'zestry-toolkit' ), $child ) );
					$passed = false;
				}

				continue;
			}

			if ( \in_array( $slot['kind'], array( 'file', 'files' ), true ) ) {
				[ $file_passed, $file_built ] = $this->get_uploaded_value( $slot['kind'], $values[ $name ], $child, $errors );

				if ( $file_passed ) {
					$built[ $name ] = $file_built;
				}

				$passed = $passed && $file_passed;

				continue;
			}

			[ $slot_passed, $slot_built ] = $this->walk( $slot, $values[ $name ], $properties[ $name ] ?? $this->get_slot_schema( $slot, 0 ), $child, $check, $errors );

			if ( $slot_passed ) {
				$built[ $name ] = $slot_built;
			}

			$passed = $passed && $slot_passed;
		}

		if ( ! $check ) {
			return array( $passed, $built );
		}

		// What an override describes but no property declares is still checked:
		// it was published, so a caller was told it would be.
		foreach ( \array_diff_key( $properties, $slots ) as $name => $property_schema ) {
			$child = $prefix . $name;

			if ( ! \array_key_exists( $name, $values ) ) {
				if ( $this->is_presence_checked( $check, $path ) && \in_array( $name, $required, true ) ) {
					/* translators: %s: where the value is, such as guests[0].name. */
					$this->fail( $errors, $child, \sprintf( \__( '%s is required.', 'zestry-toolkit' ), $child ) );
					$passed = false;
				}

				continue;
			}

			$valid = \rest_validate_value_from_schema( $values[ $name ], $property_schema, $child );

			if ( \is_wp_error( $valid ) ) {
				$this->fail( $errors, $child, $valid->get_error_message() );
				$passed = false;
			}
		}

		if ( false === ( $schema['additionalProperties'] ?? null ) ) {
			foreach ( \array_diff_key( $values, $properties, $slots ) as $name => $unused ) {
				$child = $prefix . $name;

				/* translators: %s: where the value is, such as guests[0].nickname. */
				$this->fail( $errors, $child, \sprintf( \__( '%s is not a valid property.', 'zestry-toolkit' ), $child ) );
				$passed = false;
			}
		}

		return array( $passed, $built );
	}

	/**
	 * What the schema finds wrong with one key of a map, as sent, if anything.
	 *
	 * Its rules' checks run on the key once cleaned, as they do on a value.
	 *
	 * @param Rule[] $rules The rules in Keys.
	 * @param string $key   The key.
	 * @param string $path  Where the entry is, for a message.
	 * @param int    $check How much to check, one of the CHECK_* constants.
	 * @return string|null
	 */
	private function get_key_problem( array $rules, string $key, string $path, int $check ): ?string {
		if ( $check ) {
			$schema = array( 'type' => 'string' );

			foreach ( $rules as $rule ) {
				$schema = \array_merge( $schema, $rule->get_schema() );
			}

			$valid = \rest_validate_value_from_schema( $key, $schema, $path );

			if ( \is_wp_error( $valid ) ) {
				return $valid->get_error_message();
			}
		}

		return null;
	}

	/**
	 * A node's schema, without the keywords that describe its contents.
	 *
	 * A container's contents are walked one by one. Each problem in them is
	 * reported where it is, and not as the first one WordPress stops at.
	 *
	 * @param array<string, mixed> $schema The schema.
	 * @return array<string, mixed>
	 */
	private function get_node_schema( array $schema ): array {
		return \array_diff_key(
			$schema,
			\array_flip( self::CONTENT_KEYWORDS ),
			\array_flip( array( 'validate_callback', 'sanitize_callback', 'arg_options' ) )
		);
	}

	/**
	 * Build the value of a file property from what the uploads hold.
	 *
	 * Only an array can be one, as `$_FILES` holds it. Building it asks PHP
	 * whether the file arrived ({@see UploadedFile::from_array()}). An
	 * `UploadedFile` your own code built is taken as it is.
	 *
	 * @param string                $kind   `file`, or `files` for a list.
	 * @param mixed                 $value  The value.
	 * @param string                $path   Where the value is.
	 * @param array<string, string> $errors Collects every problem.
	 * @return array{0: bool, 1: mixed}
	 */
	private function get_uploaded_value( string $kind, mixed $value, string $path, array &$errors ): array {
		if ( 'file' === $kind && $value instanceof UploadedFile ) {
			return array( true, $value );
		}

		if ( 'files' === $kind && \is_array( $value ) && array() !== $value && \array_is_list( $value ) ) {
			$built = true;

			foreach ( $value as $item ) {
				$built = $built && $item instanceof UploadedFile;
			}

			if ( $built ) {
				return array( true, $value );
			}
		}

		if ( ! \is_array( $value ) ) {
			/* translators: %s: where the value is, such as image. */
			return $this->fail( $errors, $path, \sprintf( \__( '%s must be an uploaded file.', 'zestry-toolkit' ), $path ) );
		}

		// PHP transposes a multi-file field, so `files` is one entry rather
		// than a list of them.
		return array( true, 'file' === $kind ? UploadedFile::from_array( $value ) : UploadedFile::from_multiple( $value ) );
	}

	/**
	 * Turn a cast value into what its node was declared as.
	 *
	 * @param array<string, mixed> $node  The node.
	 * @param mixed                $value The cast value.
	 * @return mixed
	 */
	private function get_converted_value( array $node, mixed $value ): mixed {
		if ( null === $value ) {
			return null;
		}

		switch ( $node['kind'] ) {
			case 'enum':
				foreach ( $node['type']::cases() as $case ) {
					if ( ( $case instanceof \BackedEnum ? $case->value : $case->name ) === $value ) {
						return $case;
					}
				}

				return $value;

			case 'date':
				if ( $value instanceof \DateTimeInterface ) {
					return $value;
				}

				$concrete = \DateTimeInterface::class === $node['type'] ? \DateTimeImmutable::class : $node['type'];

				return new $concrete( (string) $value );

			case 'object':
				return $this->get_object_value( $value, true );

			default:
				return $value;
		}
	}

	/**
	 * Turn a decoded JSON object back into an object.
	 *
	 * `{}` and `[]` both decode to an empty array, so `$declared` carries what
	 * the declaration knows. Where it says object, the value is cast whatever
	 * its shape. A nested value that nothing declared stays a list when it is
	 * one.
	 *
	 * @param mixed $value    The value.
	 * @param bool  $declared Whether a declared type says this is an object.
	 * @return mixed
	 */
	private function get_object_value( mixed $value, bool $declared = false ): mixed {
		if ( ! \is_array( $value ) ) {
			return $value;
		}

		$converted = \array_map(
			function ( $item ) {
				return \is_array( $item ) ? $this->get_object_value( $item ) : $item;
			},
			$value
		);

		return ! $declared && \array_is_list( $converted ) ? $converted : (object) $converted;
	}

	/**
	 * Check and build an object's values, holding its rules' checks or not.
	 *
	 * @param array<int, mixed>|null $held       An empty list to hold the rules' checks in, or null to run them.
	 * @param object                 $target     The object declaring the properties.
	 * @param array<string, mixed>   $values     The values, as they arrived.
	 * @param string                 $error_code The code a refusal carries.
	 * @param array<string, mixed>   $overrides  A partial schema stated over the derived one.
	 * @param int                    $check      How much to check, one of the CHECK_* constants.
	 * @return array{0: array<string, mixed>|\WP_Error, 1: array<int, array{0: Rule, 1: mixed, 2: string}>}
	 * @throws \InvalidArgumentException When a declaration cannot be described, or the object carries a rule of its own.
	 */
	private function resolve_holding( ?array $held, object $target, array $values, string $error_code, array $overrides, int $check ): array {
		$class_name = $target::class;

		$this->get_slots( $class_name );

		if ( array() !== $this->class_rules[ $class_name ] ) {
			// A rule on the class checks the finished object, and this one is
			// never built here. It is the handler, filled in by bind().
			throw new \InvalidArgumentException(
				\sprintf(
					'%s carries a rule of its own, and it answers calls rather than being built from one. Move the properties into a Structure, and the rule onto that.',
					\esc_html( $class_name )
				)
			);
		}

		$errors = array();

		[ [ $passed, $built ], $held ] = $this->walk_holding(
			$held,
			function () use ( $class_name, $values, $overrides, $check, &$errors ) {
				return $this->walk_properties( $class_name, $values, $this->get_schema( $class_name, $overrides ), '', $check, $errors );
			}
		);

		return array( $passed ? $built : $this->get_refusal( $errors, $error_code, array( 'status' => 400 ) ), $held );
	}

	/**
	 * Run a walk, holding the rules' checks it reaches or not.
	 *
	 * The list is swapped in and back out. A rule that parses something
	 * mid-walk therefore runs its own rules and does not add to these.
	 *
	 * @param array<int, mixed>|null $held An empty list to hold the checks in, or null to run them.
	 * @param \Closure               $walk The walk.
	 * @return array{0: mixed, 1: array<int, array{0: Rule, 1: mixed, 2: string}>} What the walk returned, and the checks held.
	 */
	private function walk_holding( ?array $held, \Closure $walk ): array {
		$outer      = $this->held;
		$this->held = $held;

		try {
			return array( $walk(), $this->held ?? array() );
		} finally {
			$this->held = $outer;
		}
	}

	/**
	 * Run the rules' checks a walk held back, and name every problem.
	 *
	 * They run in the order the walk reached them, which is inside out. A value
	 * that fails skips the rules on whatever contains it, and on anything inside
	 * it.
	 *
	 * @param array<int, array{0: Rule, 1: mixed, 2: string}> $held       What was held: each rule, the value it would have seen, and where.
	 * @param string                                          $error_code The code a refusal carries.
	 * @return true|\WP_Error
	 */
	private function run_held( array $held, string $error_code ) {
		$errors = array();

		foreach ( $held as [ $rule, $subject, $path ] ) {
			if ( $this->has_failed_near( $errors, $path ) ) {
				continue;
			}

			$message = $this->get_rule_message( $rule, $subject, $path );

			if ( null !== $message ) {
				$this->fail( $errors, $path, $message );
			}
		}

		return array() === $errors ? true : $this->get_refusal( $errors, $error_code, array( 'status' => 400 ) );
	}

	/**
	 * Whether a problem was found at a place, inside it, or around it.
	 *
	 * @param array<string, string> $errors The problems found, keyed by path.
	 * @param string                $path   The place.
	 * @return bool
	 */
	private function has_failed_near( array $errors, string $path ): bool {
		foreach ( \array_keys( $errors ) as $failed ) {
			$failed = (string) $failed;

			if ( $failed === $path || self::is_within( $failed, $path ) || self::is_within( $path, $failed ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Run each rule's check in the order written, hold them, or skip them.
	 *
	 * @param Rule[] $rules   The rules.
	 * @param mixed  $subject The value they check, cleaned.
	 * @param string $path    Where the value is.
	 * @param int    $check   How much to check, one of the CHECK_* constants.
	 * @return string|null The first problem, or null when there is none yet.
	 */
	private function get_rules_verdict( array $rules, mixed $subject, string $path, int $check ): ?string {
		foreach ( $rules as $rule ) {
			$message = $this->get_rule_verdict( $rule, $subject, $path, $check );

			if ( null !== $message ) {
				return $message;
			}
		}

		return null;
	}

	/**
	 * Run, hold or skip a rule's check, by how much to check.
	 *
	 * @param Rule   $rule    The rule.
	 * @param mixed  $subject The value it checks.
	 * @param string $path    Where the value is.
	 * @param int    $check   How much to check, one of the CHECK_* constants.
	 * @return string|null The problem, or null when there is none yet.
	 */
	private function get_rule_verdict( Rule $rule, mixed $subject, string $path, int $check ): ?string {
		if ( null !== $this->held ) {
			$this->held[] = array( $rule, $subject, $path );

			return null;
		}

		return self::CHECK_ALL === $check ? $this->get_rule_message( $rule, $subject, $path ) : null;
	}

	/**
	 * Run a rule's check, refusing a value it cannot take.
	 *
	 * The caller chooses which values reach a rule. A value its callback is not
	 * typed for is refused like any other bad value. It does not end the
	 * request.
	 *
	 * In plugin debug mode it also triggers a `_doing_it_wrong()` notice.
	 *
	 * The declaration check refuses a callback that needs more than the value.
	 * A callback can still call a function that does, and the `TypeError` from
	 * there is refused the same way.
	 *
	 * @param Rule   $rule  The rule.
	 * @param mixed  $value The value.
	 * @param string $path  Where the value is.
	 * @return string|null
	 */
	private function get_rule_message( Rule $rule, mixed $value, string $path ): ?string {
		try {
			$result = $rule->check( $value );

			return \is_wp_error( $result ) ? $result->get_error_message() : $result;
		} catch ( \TypeError | \ValueError $e ) {
			$this->report_rule_mistake(
				$rule,
				'check',
				\sprintf(
					/* translators: 1: where the value is, such as guests[0].email; 2: PHP's own message. */
					\__( 'The rule on "%1$s" cannot check a value its schema accepts, so the value was refused: %2$s', 'zestry-toolkit' ),
					$path,
					$e->getMessage()
				)
			);

			return \__( 'This value cannot be accepted.', 'zestry-toolkit' );
		}
	}

	/**
	 * Whether a required value that was not sent is refused here.
	 *
	 * @param int    $check How much to check, one of the CHECK_* constants.
	 * @param string $path  Where the values are; empty at the top level.
	 * @return bool
	 */
	private function is_presence_checked( int $check, string $path ): bool {
		return self::CHECK_NOTHING !== $check && ! ( self::CHECK_SENT === $check && '' === $path );
	}

	/**
	 * Run each rule's `sanitize()` on a value, in the order written.
	 *
	 * None runs in a walk that checks only the schema.
	 *
	 * A sanitizer that cannot take a value its schema accepted refuses the value
	 * and does not end the request. This may run before the caller is
	 * authorized, and an exception there is a 500 anyone could cause. In plugin
	 * debug mode the plugin's mistake is reported to its developer.
	 *
	 * @param Rule[]                $rules  The rules.
	 * @param mixed                 $value  The value.
	 * @param string                $path   Where the value is.
	 * @param int                   $check  How much to check, one of the CHECK_* constants.
	 * @param array<string, string> $errors Collects every problem.
	 * @return array{0: bool, 1: mixed} Whether it could be cleaned, and the cleaned value.
	 * @throws \LogicException When a sanitizer queried the database or made a request, in debug mode.
	 */
	private function get_cleaned_value( array $rules, mixed $value, string $path, int $check, array &$errors ): array {
		if ( self::CHECK_SCHEMA === $check || self::CHECK_SENT === $check ) {
			return array( true, $value );
		}

		foreach ( $rules as $rule ) {
			try {
				$value = $this->get_watched_value( $rule, $value, $path );
			} catch ( \TypeError | \ValueError $e ) {
				$this->report_rule_mistake(
					$rule,
					'sanitize',
					\sprintf(
						/* translators: 1: where the value is, such as guests[0].email; 2: PHP's own message. */
						\__( 'The rule on "%1$s" cannot clean a value its schema accepts, so the value was refused: %2$s', 'zestry-toolkit' ),
						$path,
						$e->getMessage()
					)
				);

				return $this->fail( $errors, $path, \__( 'This value cannot be accepted.', 'zestry-toolkit' ) );
			}
		}

		return array( true, $value );
	}

	/**
	 * Run one rule's `sanitize()`, and stop when it did more than clean.
	 *
	 * A sanitizer may run before the caller is authorized. A query or request it
	 * makes would answer callers with no permission.
	 *
	 * Only debug mode watches for this. It throws, naming the query or the
	 * address. A filter another plugin hooks into `sanitize_title()` may be the
	 * one querying, and the message has to make that visible.
	 *
	 * @param Rule   $rule  The rule.
	 * @param mixed  $value The value.
	 * @param string $path  Where the value is.
	 * @return mixed The cleaned value.
	 * @throws \TypeError When the rule cannot take the value.
	 * @throws \LogicException When the sanitizer queried the database or made a request, in debug mode.
	 */
	private function get_watched_value( Rule $rule, mixed $value, string $path ): mixed {
		if ( ! $this->get_plugin()->is_plugin_debug() ) {
			return $rule->sanitize( $value );
		}

		global $wpdb;

		$queries = $wpdb->num_queries;
		$fetched = null;
		$watch   = static function ( $response, $args, $url ) use ( &$fetched ) {
			$fetched ??= (string) $url;

			return $response;
		};

		\add_filter( 'pre_http_request', $watch, \PHP_INT_MAX, 3 );

		try {
			$value = $rule->sanitize( $value );
		} finally {
			\remove_filter( 'pre_http_request', $watch, \PHP_INT_MAX );
		}

		if ( $wpdb->num_queries > $queries || null !== $fetched ) {
			throw new \LogicException(
				\sprintf(
					'The rule %1$s on "%2$s" %3$s while cleaning a value, itself or through a filter on a WordPress sanitizer it calls. A sanitizer can run before the permission check, so look things up in check(), which runs after it.',
					\esc_html( $rule::class ),
					\esc_html( $path ),
					null !== $fetched
						? 'requested ' . \esc_html( $fetched )
						: 'ran the query ' . \esc_html( (string) $wpdb->last_query )
				)
			);
		}

		return $value;
	}

	/**
	 * Tell the plugin's developer one of a rule's methods is at fault.
	 *
	 * @param Rule   $rule    The rule.
	 * @param string $method  Which method: check or sanitize.
	 * @param string $message What went wrong.
	 * @return void
	 */
	private function report_rule_mistake( Rule $rule, string $method, string $message ): void {
		if ( ! $this->get_plugin()->is_plugin_debug() ) {
			return;
		}

		\_doing_it_wrong( \esc_html( $rule::class . '::' . $method ), \esc_html( $message ), '0.5.0' );
	}

	/**
	 * Record a problem, keeping the first one found at each place.
	 *
	 * @param array<string, string> $errors  Collects every problem.
	 * @param string                $path    Where the problem is.
	 * @param string                $message What it is.
	 * @return array{0: false, 1: null}
	 */
	private function fail( array &$errors, string $path, string $message ): array {
		$errors[ $path ] ??= $message;

		return array( false, null );
	}

	/**
	 * Put one value onto its property, saying which one if it will not go.
	 *
	 * The value is assigned from the declaring class's own scope. A readonly
	 * property on a freshly built object can then be filled as its constructor
	 * would.
	 *
	 * @param object              $target   The object.
	 * @param \ReflectionProperty $property The property.
	 * @param string              $name     The property's name.
	 * @param mixed               $value    The value.
	 * @return void
	 * @throws \InvalidArgumentException When the property will not take the value.
	 */
	private function assign( object $target, \ReflectionProperty $property, string $name, mixed $value ): void {
		if ( $property->isReadOnly() && $property->isInitialized( $target ) ) {
			// A route or an ability is built once and answers many calls, so a
			// readonly property would be filled for the first caller and refuse
			// every one after.
			throw new \InvalidArgumentException(
				\sprintf(
					'"%s" is readonly on an object that answers more than one call, so it can only ever be set once. Drop readonly, or move it into a Structure of its own.',
					\esc_html( $name )
				)
			);
		}

		try {
			\Closure::bind(
				static function ( object $target, string $name, mixed $value ): void {
					$target->$name = $value;
				},
				null,
				$property->getDeclaringClass()->getName()
			)( $target, $name, $value );
		} catch ( \TypeError $e ) {
			throw new \InvalidArgumentException(
				\sprintf( 'The value given for "%s" is not what it was declared as: %s', \esc_html( $name ), \esc_html( $e->getMessage() ) )
			);
		}
	}

	/**
	 * Return a typed property to uninitialized.
	 *
	 * `unset()` obeys the visibility of the scope it runs in, so a protected
	 * property is out of reach from here. The closure runs in the object's own
	 * scope.
	 *
	 * @param object $target The object.
	 * @param string $name   The property's name.
	 * @return void
	 */
	private function unset_property( object $target, string $name ): void {
		( function ( string $property ): void {
			unset( $this->$property );
		} )->call( $target, $name );
	}

	/**
	 * The default a property declares, if it declares one.
	 *
	 * @param \ReflectionProperty $property The property.
	 * @return array{0: bool, 1: mixed} Whether there is one, and what it is.
	 */
	private function get_declared_default( \ReflectionProperty $property ): array {
		if ( $property->hasDefaultValue() ) {
			return array( true, $property->getDefaultValue() );
		}

		return array( false, null );
	}

	/**
	 * Remove the empty schemas and maps from the overrides.
	 *
	 * An empty array replaces whole, which is what lets `'enum' => array()`
	 * empty an enum. An empty schema or map of names would empty its key the
	 * same way, but it means "nothing to change".
	 *
	 * For a route with no args, `array( 'properties' => $route->args() )` is
	 * `array( 'properties' => array() )`. An empty schema is therefore removed,
	 * not merged. That includes a schema left empty after its own empty parts
	 * are removed.
	 *
	 * @param array<string, mixed> $overrides A partial schema.
	 * @return array<string, mixed>
	 */
	private static function get_stated_overrides( array $overrides ): array {
		foreach ( array( 'items', 'additionalProperties' ) as $key ) {
			if ( \is_array( $overrides[ $key ] ?? null ) ) {
				$overrides[ $key ] = self::get_stated_overrides( $overrides[ $key ] );

				if ( array() === $overrides[ $key ] ) {
					unset( $overrides[ $key ] );
				}
			}
		}

		foreach ( array( 'properties', 'patternProperties' ) as $key ) {
			if ( ! \is_array( $overrides[ $key ] ?? null ) ) {
				continue;
			}

			foreach ( $overrides[ $key ] as $name => $property ) {
				if ( \is_array( $property ) ) {
					$overrides[ $key ][ $name ] = self::get_stated_overrides( $property );

					if ( array() === $overrides[ $key ][ $name ] ) {
						unset( $overrides[ $key ][ $name ] );
					}
				}
			}

			if ( array() === $overrides[ $key ] ) {
				unset( $overrides[ $key ] );
			}
		}

		return $overrides;
	}

	/**
	 * Whether one path lies inside another: `guests[1].email` inside `guests`.
	 *
	 * @param string $inner The path that may be inside.
	 * @param string $outer The path that may contain it.
	 * @return bool
	 */
	private static function is_within( string $inner, string $outer ): bool {
		return '' === $outer
			? '' !== $inner
			: \str_starts_with( $inner, $outer . '.' ) || \str_starts_with( $inner, $outer . '[' );
	}

	/**
	 * Return the path of one map entry, such as `skin.name` or `styles['main.css']`.
	 *
	 * A key that is not a plain name goes in brackets.
	 *
	 * @param string $path Where the map is.
	 * @param string $key  The entry's key.
	 * @return string
	 */
	private static function get_entry_path( string $path, string $key ): string {
		return $path . ( \preg_match( '/^[A-Za-z_][A-Za-z0-9_-]*$/', $key ) ? '.' . $key : "['" . $key . "']" );
	}

	/**
	 * Return the keys a map's schema requires.
	 *
	 * WordPress reads two forms: a `required` list, or `required: true` on a
	 * named key.
	 *
	 * @param array<string, mixed> $schema The map's schema.
	 * @param array<string, mixed> $named  Its `properties`.
	 * @return array<int, int|string>
	 */
	private static function get_required_names( array $schema, array $named ): array {
		$required = \is_array( $schema['required'] ?? null ) ? $schema['required'] : array();

		foreach ( $named as $name => $property ) {
			if ( \is_array( $property ) && true === ( $property['required'] ?? null ) ) {
				$required[] = $name;
			}
		}

		return \array_unique( $required );
	}
}
