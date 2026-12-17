<?php

/**
 * Request API: Request module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Request;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Modules\Validation\Validation;

/**
 * Fills the properties of a route or an AJAX action from the request.
 *
 * You never call it from a route. You declare properties, and the module that
 * discovered the route fills them before `handle()` runs:
 *
 * ```
 * // In a route's class (see the rest-api page).
 * #[Property( 'The widget to return.' ), Range( min: 1 )]
 * public int $id;
 *
 * public function handle( WP_REST_Request $request ): mixed {
 *     return array( 'id' => $this->id ); // filled from the request
 * }
 * ```
 *
 * [`Validation`](../validation/README.md) owns the declarations: a typed
 * property with [`Property`](../validation/property.md) or a rule. This module
 * adds what only an HTTP request has:
 *
 * - the parameters WordPress registers for a route;
 * - the order a value is looked up in;
 * - uploads.
 *
 * `rest-api` and `ajax` need it. `wp zt add rest-api` adds it for you.
 */
class Request extends Module {

	/**
	 * The REST arg keys that say how to process an arg, not describe it.
	 */
	private const ARG_KEYS = array( 'validate_callback', 'sanitize_callback', 'arg_options' );

	/**
	 * Return the per-parameter `args` array that `register_rest_route()` takes.
	 *
	 * The array is flat. WordPress reads each entry as the schema for one
	 * parameter, so a class becomes one entry of `type => object`.
	 *
	 * {@see Validation} checks each entry in WordPress's own `validate_callback`
	 * slot. Failures are reported as on any other route, keyed by where they are.
	 *
	 * `$overrides` is keyed by parameter name. A name no property declares is
	 * added, not dropped, and is read off the request.
	 *
	 * WordPress checks such a name against its schema when it states a `type`.
	 * A `validate_callback` of its own replaces that check.
	 *
	 * @param object                              $target    The wired route.
	 * @param string[]                            $required  Names required regardless of their default -- a route's URL tokens.
	 * @param array<string, array<string, mixed>> $overrides Partial schemas stated over the derived ones, keyed by name.
	 * @return array<string, array<string, mixed>>
	 * @throws \InvalidArgumentException When a declaration cannot be described.
	 *
	 * @internal
	 */
	public function get_rest_args( object $target, array $required = array(), array $overrides = array() ): array {
		$validation = $this->with( Validation::class );
		$declared   = $validation->get_properties( $target );

		/*
		 * Apply the overrides before anything is derived from the schema. The
		 * check and the published schema then both use the final one: a
		 * translated description changes nothing, and an `enum` worked out at
		 * runtime is enforced.
		 */
		$schema   = $validation->get_schema( $target, array( 'properties' => $overrides ) );
		$required = \array_merge( $schema['required'] ?? array(), $required );

		$validation->assert_defaults_fit( $target, $schema );
		$args = array();

		foreach ( $schema['properties'] ?? array() as $name => $property ) {
			if ( ! isset( $declared[ $name ] ) ) {
				// Nothing declares it, so WordPress checks it as stated. Its own
				// check is skipped once a `sanitize_callback` is set, so it is
				// named here. Without a `type`, WordPress cannot check it at all.
				if ( isset( $property['type'] ) && ! isset( $property['validate_callback'] ) ) {
					$property['validate_callback'] = 'rest_validate_request_arg';
				}

				$args[ $name ] = $property;

				continue;
			}

			// `required: true` on the parameter itself is how a REST arg says it.
			if ( true === ( $property['required'] ?? null ) ) {
				$required[] = $name;
				unset( $property['required'] );
			}

			$handlers = \array_intersect_key( $property, \array_flip( self::ARG_KEYS ) );
			$property = \array_diff_key( $property, $handlers );

			$args[ $name ] = self::get_wordpress_schema( $property );

			if ( \in_array( $name, $required, true ) ) {
				$args[ $name ]['required'] = true;
			}

			/*
			 * A validate_callback replaces WordPress's own schema check and reports
			 * every problem, not only the first. It checks the schema as Validation
			 * states it, not as reshaped for WordPress. WordPress validates before
			 * permission_check(), and a rule's check() may look something up, so the
			 * route runs the rules later, after permission_check().
			 */
			$args[ $name ]['validate_callback'] = $handlers['validate_callback'] ?? function ( $value ) use ( $validation, $target, $name, $property ) {
				$errors = $validation->get_property_errors( $target, $name, $value, $property, false );

				return array() === $errors ? true : $validation->get_refusal( $errors, 'rest_invalid_param', array( 'status' => 400 ) );
			};

			/*
			 * Left as sent: the route's own build step casts every value. Core's
			 * cast would also turn each item of a `mixed` list into an array, by
			 * picking the first type that fits.
			 */
			$args[ $name ]['sanitize_callback'] = $handlers['sanitize_callback'] ?? static function ( $value ) {
				return $value;
			};

			if ( isset( $handlers['arg_options'] ) ) {
				$args[ $name ]['arg_options'] = $handlers['arg_options'];
			}
		}

		return $args;
	}

	/**
	 * Read an object's declared properties out of the current request.
	 *
	 * This method fills an AJAX action's properties, as a route's are filled.
	 * For each property name, the first of these sources that holds it wins. So a
	 * JSON value beats the same name in the query string:
	 *
	 * 1. the **JSON body**, when the `Content-Type` says the body is one;
	 * 2. the **form body**, `$_POST`, on a method that carries one;
	 * 3. the **query string**, `$_GET`.
	 *
	 * An upload is read from `$_FILES`. A name no source holds is left out, so the
	 * property keeps its default. A **cookie and a header are never parameters**.
	 *
	 * @rationale
	 * The method loads the values into a {@see \WP_REST_Request} as
	 * {@see \WP_REST_Server::serve_request()} does. Then
	 * {@see \WP_REST_Request::get_param()} resolves each name.
	 *
	 * - The order is core's `get_parameter_order()` and cannot drift from it.
	 * - Core's own parser reads the JSON body.
	 *
	 * The method does not read `$_REQUEST`:
	 *
	 * - PHP builds it from `request_order`, empty on a stock build.
	 * - It then falls back to `variables_order` (`EGPCS`).
	 * - Cookies are merged last, so a cookie beats a posted value of the same name.
	 * - The server's PHP configuration sets `request_order`. The plugin does not
	 *   control it.
	 *
	 * @param object $target The object declaring the properties.
	 * @return array<string,mixed> The values present, keyed by property name, unslashed and otherwise raw.
	 * @throws \InvalidArgumentException When a declaration cannot be described.
	 */
	public function get_submitted_values( object $target ): array {
		$validation = $this->with( Validation::class );
		$names      = \array_keys( $validation->get_properties( $target ) );

		if ( array() === $names ) {
			return array();
		}

		$request = $this->get_current_request();
		$files   = $request->get_file_params();
		$uploads = $validation->get_file_properties( $target );
		$values  = array();

		foreach ( $names as $name ) {
			// An upload is read from the uploads alone, below: a parameter of
			// the same name is not one, whatever its shape.
			if ( ! isset( $uploads[ $name ] ) && $request->has_param( $name ) ) {
				$values[ $name ] = $request->get_param( $name );
			}
		}

		foreach ( \array_keys( $uploads ) as $name ) {
			if ( isset( $files[ $name ] ) ) {
				$values[ $name ] = $files[ $name ];
			}
		}

		return $values;
	}

	/**
	 * The current request, loaded into the object a route would have been given.
	 *
	 * It makes the same four `set_*()` calls as
	 * {@see \WP_REST_Server::serve_request()}. `get_param()` then resolves a name
	 * as on a route.
	 *
	 * Only `Content-Type` is set, where the server sets every header. It is the
	 * one header that parameter resolution reads. The server's own
	 * `get_headers()` needs `rest_get_server()`, which fires `rest_api_init` and
	 * registers every route on the site to read one string.
	 *
	 * @return \WP_REST_Request The request, ready to be asked for a parameter.
	 */
	private function get_current_request(): \WP_REST_Request {
		/*
		 * phpcs:disable WordPress.Security.NonceVerification -- whoever reads these enforces its own nonce policy; collecting them decides nothing.
		 * phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validation is the sanitising, against the declared schema.
		 */
		$method  = isset( $_SERVER['REQUEST_METHOD'] ) ? \strtoupper( \sanitize_text_field( \wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$request = new \WP_REST_Request( $method );

		$request->set_query_params( \wp_unslash( $_GET ) );
		$request->set_body_params( \wp_unslash( $_POST ) );
		$request->set_file_params( $_FILES );

		if ( isset( $_SERVER['CONTENT_TYPE'] ) ) {
			$request->set_header( 'Content-Type', \sanitize_text_field( \wp_unslash( $_SERVER['CONTENT_TYPE'] ) ) );
		}
		// phpcs:enable

		$request->set_body( \WP_REST_Server::get_raw_data() );

		return $request;
	}

	/**
	 * Move each list of required properties onto the properties themselves.
	 *
	 * A REST arg's own `required` says whether the parameter is sent, so it
	 * has no room for a class's list. Each property carries `required: true`
	 * instead, which WordPress reads at any depth. The move repeats at every
	 * level, because a property marked that way has no list of its own.
	 *
	 * @param array<string, mixed> $schema The schema, as Validation states it.
	 * @return array<string, mixed>
	 */
	private static function get_wordpress_schema( array $schema ): array {
		foreach ( array( 'items', 'additionalProperties' ) as $key ) {
			if ( \is_array( $schema[ $key ] ?? null ) ) {
				$schema[ $key ] = self::get_wordpress_schema( $schema[ $key ] );
			}
		}

		foreach ( \is_array( $schema['patternProperties'] ?? null ) ? $schema['patternProperties'] : array() as $pattern => $values ) {
			$schema['patternProperties'][ $pattern ] = self::get_wordpress_schema( $values );
		}

		if ( ! \is_array( $schema['properties'] ?? null ) ) {
			// A `required` list with nothing described still names keys that
			// have to be published as required, below: left as a list on a
			// parameter, WordPress's route index reads the parameter as required.
			if ( ! \is_array( $schema['required'] ?? null ) || ! \in_array( 'object', (array) ( $schema['type'] ?? 'object' ), true ) ) {
				return $schema;
			}

			$schema['properties'] = array();
		}

		$list = array();

		if ( \is_array( $schema['required'] ?? null ) ) {
			$list = $schema['required'];
			unset( $schema['required'] );
		}

		foreach ( $schema['properties'] as $name => $property ) {
			$property = self::get_wordpress_schema( $property );

			if ( \in_array( $name, $list, true ) ) {
				$property['required'] = true;
			}

			$schema['properties'][ $name ] = $property;
		}

		// A required key nothing describes still has to be published as one,
		// holding what any other key may: the walk enforces it either way.
		foreach ( \array_diff( $list, \array_keys( $schema['properties'] ) ) as $name ) {
			$schema['properties'][ $name ] = \array_merge(
				\is_array( $schema['additionalProperties'] ?? null ) ? $schema['additionalProperties'] : array(),
				array( 'required' => true )
			);
		}

		return $schema;
	}
}
