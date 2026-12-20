<?php

/**
 * REST API: RestApi module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\RestApi;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Modules\Validation\Validation;
use Zestry\WPToolkit\Modules\Request\Request;

/**
 * Discovers plugin REST API routes and registers them with WordPress.
 *
 * A routes directory contains one PHP file per route. A route's URL comes from
 * the pattern in the file, not from its folder or file name. Folders are only
 * organization.
 *
 * Two classes make a route:
 *
 * - `Route` declares the HTTP method, the namespace version and the URL
 *   pattern, as in `Route::get( 'v1', '/widgets/{id}', ... )`.
 * - `RestRoute` is the class you extend. It holds the `permission_check()` and
 *   `handle()` for that one method.
 *
 * The file returns the `Route` and passes it a `RestRoute`.
 *
 * Before `handle()` runs, the module checks the request against the properties
 * you declare on the `RestRoute`. It sets each property to the cleaned value,
 * so read `$this->id`, not the request. Inside the class, `$this->with()`
 * gives you any module.
 *
 * Each `{name}` token in a pattern is matched by the type of the property of
 * that name:
 *
 * - An `int` property matches digits, so `/widgets/abc` is a 404.
 * - A backed enum matches only its cases.
 * - Any other type matches any run of non-slash characters.
 *
 * A rule that fails gives a 400 instead. The module throws at registration if a
 * token has no property to bind to.
 *
 * > [!NOTE]
 * > **A property bound to a pattern token is always required**, whatever its
 * > declaration says. WordPress refuses a request whose URL does not provide the
 * > token before routing begins.
 *
 * Every other property is required when it has no default. WordPress counts a
 * parameter sent as `null` as not sent, so a client's `null` is handled like
 * this:
 *
 * | Property declared as | When the client sends `null` |
 * | --- | --- |
 * | `?string $note = null` | bound as `null` |
 * | `?string $note = 'x'` | bound as `null`, over the default |
 * | `string $note = 'x'` | counts as not sent, so it keeps `'x'` |
 * | `?string $note`, no default | refused as missing |
 *
 * **To accept `null`, give the property a default**, such as
 * `?string $note = null`.
 *
 * @example A minimal route file
 * ```
 * // resources/routes/widgets/get-one.php
 * use Acme\Plugin\Core\Modules\RestApi\Route;
 * use Acme\Plugin\Core\Modules\RestApi\RestRoute;
 * use Acme\Plugin\Core\Modules\Validation\Property;
 *
 * return Route::get( 'v1', '/widgets/{id}', new class extends RestRoute {
 *     #[Property]
 *     public int $id;
 *
 *     public function permission_check( WP_REST_Request $request ): bool|\WP_Error {
 *         return true;
 *     }
 *
 *     public function handle( WP_REST_Request $request ): mixed {
 *         return new WP_REST_Response( array( 'id' => $this->id ) );
 *     }
 *
 *     public function schema(): ?array {
 *         return null;
 *     }
 * } );
 * ```
 *
 * @example Narrowing what a route accepts
 * The property's type is already a limit: `int $id` makes `/widgets/abc` a 404.
 * Use a [rule](../validation/rule.md) for more, such as a minimum. A client
 * reads every limit a rule publishes, so prefer a rule to a `check`, your own
 * code in `#[Rule( check: ... )]`:
 *
 * ```
 * use Acme\Plugin\Core\Modules\RestApi\Route;
 * use Acme\Plugin\Core\Modules\RestApi\RestRoute;
 * use Acme\Plugin\Core\Modules\Validation\Property;
 * use Acme\Plugin\Core\Modules\Validation\Rule;
 * use Acme\Plugin\Core\Modules\Validation\Rules\OneOf;
 * use Acme\Plugin\Core\Modules\Validation\Rules\Range;
 *
 * return Route::get( 'v1', '/widgets/{id}', new class extends RestRoute {
 *     #[Range( min: 1 )]
 *     public int $id;
 *
 *     #[OneOf( 'json', 'csv' )]
 *     public string $format = 'json';
 *
 *     #[Property]
 *     #[Rule( check: array( self::class, 'is_own_account' ) )]
 *     public int $account_id = 0;
 *
 *     public static function is_own_account( int $value ): ?string {
 *         return 0 === $value || acme_account_belongs_to_user( $value, get_current_user_id() )
 *             ? null
 *             : __( 'That account is not yours.', 'acme' );
 *     }
 *
 *     // ... permission_check(), handle(), schema()
 * } );
 * ```
 *
 * A `check` runs your code. It can say what JSON Schema cannot, such as whether
 * a row exists or a slug is free.
 *
 * - It runs after `permission_check()`, so a caller who is not allowed never
 *   learns whether a record exists.
 * - A returned message refuses the request with a 400 before `handle()` runs.
 *   The shape is core's own for a refused parameter.
 * - The top-level message is `Invalid parameter(s): account_id`. Your message is
 *   the value under that name in `data.params`.
 * - A number reaches the check cast, so `is_own_account()` gets 5 for
 *   `?account_id=5`.
 *
 * To compare two fields, check in `handle()`, where every property is bound.
 * Or declare one property typed as a
 * {@see \Zestry\WPToolkit\Modules\Validation\Structure} with a class rule.
 *
 * @example One route per HTTP method
 * A sibling file can declare the same `/widgets/{id}` pattern under another
 * method, with its own stricter `permission_check()`. Group the files into
 * folders as you like.
 *
 * ```
 * // resources/routes/widgets/delete-one.php
 * return Route::delete( 'v1', '/widgets/{id}', new class extends RestRoute {
 *     #[Property]
 *     public int $id;
 *
 *     // A widget is a post here. Ask about this one, not about widgets in
 *     // general: 'delete_posts' would let any author delete another's.
 *     public function permission_check( WP_REST_Request $request ): bool|\WP_Error {
 *         return current_user_can( 'delete_post', $this->id );
 *     }
 *
 *     // ... handle(), schema()
 * } );
 * ```
 *
 */
class RestApi extends Module implements Bootable {

	/**
	 * The plugin-relative directory of route files.
	 */
	const ROUTES_ROOT = 'resources/routes';

	/**
	 * What a token matches unless its property is an `int` or a backed enum.
	 *
	 * It matches any one path segment.
	 */
	private const OPEN_TOKEN = '[^/]+';

	/**
	 * The handler key that holds each registered route.
	 *
	 * The module identifies its route by the handler WordPress matched, not by a
	 * callback that another plugin may have wrapped.
	 */
	private const HANDLER_KEY = 'zestry_route';

	/**
	 * What each request in flight has built, by request, then by route.
	 *
	 * @var \WeakMap<\WP_REST_Request, array<string, array{0: array<string, mixed>|\WP_Error, 1: \Closure(): (true|\WP_Error)}>>|null
	 */
	private ?\WeakMap $held_rules = null;

	/**
	 * The route of the handler WordPress validated each request in flight
	 * for, by request.
	 *
	 * @var \WeakMap<\WP_REST_Request, mixed>|null
	 */
	private ?\WeakMap $validated_for = null;

	/**
	 * Every enabled route, keyed by the file it came from, once discovered.
	 *
	 * @var array<string, Route>|null
	 */
	private ?array $discovered = null;

	/**
	 * Discover route files, wire them, and register each with WordPress.
	 *
	 * Runs on `rest_api_init`. WordPress collects every route on that hook, before
	 * it answers a REST request or a route-discovery request. The REST index and
	 * an OPTIONS request are route-discovery requests.
	 *
	 * Unlike `admin_menu` or an AJAX dispatch, the hook is not limited to one
	 * request type.
	 *
	 * @return void
	 * @throws DiscoveryException When a file returns the wrong value.
	 * @throws \InvalidArgumentException When a route's placeholder-to-property binding is invalid.
	 *
	 * @internal
	 */
	public function register_routes(): void {
		$routes = array();

		foreach ( $this->get_discovered_routes() as $route_file => $definition ) {
			$instance = $definition->route;

			$rest_namespace = $this->get_rest_namespace( $definition->version );
			$placeholders   = $this->get_placeholders( $definition->pattern );
			try {
				$this->assert_placeholders_are_bound( $route_file, $placeholders, $instance );
			} catch ( \InvalidArgumentException $exception ) {
				// An add-on's route that cannot bind its tokens is left out, outside plugin debug mode.
				if ( $this->get_plugin()->get_layers()->give_way( $route_file ) ) {
					continue;
				}

				throw $exception;
			}
			$pattern = $this->get_regex_pattern( $definition->pattern, $instance );

			$options = array(
				'methods'             => $definition->method,
				'callback'            => $this->get_handle_callback( $instance ),
				'permission_callback' => $this->get_permission_callback( $instance ),
				// Kept with the handler, which a plugin wrapping the permission
				// callback through `rest_endpoints` leaves as it is.
				self::HANDLER_KEY     => $instance,
				// A URL token is always present on a matching request, because there
				// is no optional path segment. It is required whatever its property
				// declares. args() states what an attribute cannot hold, such as a
				// translated description or a value worked out at runtime.
				'args'                => $this->with( Request::class )->get_rest_args( $instance, $placeholders, $instance->args() ),
			);

			// Only publish a schema callback when the route explicitly returns one
			// from schema(); null means "not published", not "empty schema".
			$schema = $instance->schema();
			if ( null !== $schema ) {
				$options['schema'] = static function () use ( $schema ) {
					return $schema;
				};
			}

			$routes[] = array( $rest_namespace, $pattern, $options );
		}

		/*
		 * Narrowest first: WordPress gives a request to the first registered route
		 * that fits, and an open token fits `/widgets/42` too. Sort by open-token
		 * count, so the order does not depend on filenames. usort() is stable, so
		 * equal routes stay in file order.
		 */
		\usort(
			$routes,
			static function ( array $a, array $b ): int {
				return \substr_count( $a[1], self::OPEN_TOKEN ) <=> \substr_count( $b[1], self::OPEN_TOKEN );
			}
		);

		foreach ( $routes as [ $rest_namespace, $pattern, $options ] ) {
			// The return value is not checked: every refusal that
			// `register_rest_route()` makes calls `_doing_it_wrong()` first.
			\register_rest_route( $rest_namespace, $pattern, $options );
		}
	}

	/**
	 * Every route the plugin's files declare, keyed by the file each came from.
	 *
	 * The routes folder of every layer is read once. A route whose
	 * `is_enabled()` returns false is not here.
	 *
	 * Each `Route` says its method, version and pattern. Its `route` property is
	 * the wired instance that answers the request.
	 *
	 * @return array<string, Route> Routes keyed by absolute file path.
	 * @throws DiscoveryException When a file returns the wrong value.
	 */
	public function get_discovered_routes(): array {
		if ( null !== $this->discovered ) {
			return $this->discovered;
		}

		$routes = array();

		// Every layer's routes. A folder no layer has gives none, which is not an error.
		foreach ( $this->get_plugin()->get_layers()->find_files( self::ROUTES_ROOT, array( 'php' ), 0 ) as $route_file ) {
			$definition = require $route_file;

			if ( ! $definition instanceof Route ) {
				// An add-on's broken file is left out, outside plugin debug mode.
				if ( $this->get_plugin()->get_layers()->give_way( $route_file ) ) {
					continue;
				}

				throw new DiscoveryException(
					\sprintf(
						'The file "%s" must return an instance of %s. Got: %s',
						\esc_html( $route_file ),
						Route::class,
						\esc_html( \is_object( $definition ) ? $definition::class : \gettype( $definition ) )
					)
				);
			}

			$this->get_plugin()->wire( $definition->route );

			// Discovered but switched off: wired first, so is_enabled() can reach a
			// module with `with()`, then nothing about it is registered.
			if ( $definition->route->is_enabled() ) {
				$routes[ $route_file ] = $definition;
			}
		}

		$this->discovered = $routes;

		return $this->discovered;
	}

	/**
	 * Build the REST namespace for a version, namespaced under the plugin slug.
	 *
	 * Returns the `{plugin-slug}/{version}` namespace that `register_routes()`
	 * registers under. Every module that namespaces names has a matching accessor,
	 * such as {@see \Zestry\WPToolkit\Modules\Ajax\Ajax::get_action_slug()} and
	 * `Cron::get_schedule_slug()`. Call this method instead of writing the slug in a
	 * JS `fetch()` or a `rest_url()` call.
	 *
	 * @param string $version The route's own namespace version, e.g. `'v1'`.
	 * @return string The full REST namespace, e.g. `'acme-plugin/v1'`.
	 */
	public function get_rest_namespace( string $version ): string {
		return $this->get_plugin()->get_namespaced_name( $version, '/' );
	}

	/**
	 * Build the full URL of a route, like `Ajax::get_action_url()` for an action.
	 *
	 * `$pattern` is the pattern as the route file declares it. The method does not
	 * substitute placeholder tokens. Replace them yourself, with the values only you
	 * know:
	 *
	 * ```
	 * $api->get_route_url( 'v1', '/widgets/42' );
	 * ```
	 *
	 * @param string              $version The route's namespace version, e.g. `'v1'`.
	 * @param string              $pattern The route path, e.g. `'/widgets/42'`.
	 * @param array<string,mixed> $args    Optional query arguments.
	 * @return string The full REST URL.
	 */
	public function get_route_url( string $version, string $pattern, array $args = array() ): string {
		$url = \rest_url( $this->get_rest_namespace( $version ) . '/' . \ltrim( $pattern, '/' ) );

		return empty( $args ) ? $url : \add_query_arg( $args, $url );
	}

	/**
	 * Register the `rest_api_init` hook.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		\add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		// Run last, so a refusal added by any other plugin counts too.
		\add_filter(
			'rest_request_before_callbacks',
			function ( $response, array $handler, \WP_REST_Request $request ) {
				$this->validated_for ??= new \WeakMap();

				if ( \is_wp_error( $response ) ) {
					unset( $this->validated_for[ $request ] );
				} else {
					$this->validated_for[ $request ] = $handler[ self::HANDLER_KEY ] ?? null;
				}

				return $response;
			},
			\PHP_INT_MAX,
			3
		);
	}

	/**
	 * Find every `{name}` token in a route pattern.
	 *
	 * @param string $pattern The URL pattern as declared in the route file, e.g. `/widgets/{id}`.
	 * @return string[] The placeholder names found, e.g. `['id']`.
	 */
	private function get_placeholders( string $pattern ): array {
		\preg_match_all( '/\{(?P<name>[a-zA-Z][a-zA-Z0-9_]*)\}/', $pattern, $matches );

		return $matches['name'];
	}

	/**
	 * Turn a route pattern's `{name}` tokens into named regex capture groups.
	 *
	 * A token matches:
	 *
	 * - an integer for an `int`: `(?P<id>-?\d+)`,
	 * - one of the cases for a backed enum,
	 * - any run of non-slash characters otherwise: `(?P<slug>[^/]+)`.
	 *
	 * Routes register narrowest first, so the open token is tried last.
	 *
	 * @param string    $pattern The URL pattern as declared in the route file, e.g. `/widgets/{id}`.
	 * @param RestRoute $route   The wired route, whose properties the tokens bind to.
	 * @return string The regex pattern `register_rest_route()` expects, e.g. `/widgets/(?P<id>-?\d+)`.
	 */
	private function get_regex_pattern( string $pattern, RestRoute $route ): string {
		$properties = $this->with( Validation::class )->get_properties( $route );

		return (string) \preg_replace_callback(
			'/\{([a-zA-Z][a-zA-Z0-9_]*)\}/',
			static function ( array $token ) use ( $properties ): string {
				$type = isset( $properties[ $token[1] ] ) ? $properties[ $token[1] ]->getType() : null;
				$name = $type instanceof \ReflectionNamedType ? $type->getName() : '';

				if ( 'int' === $name ) {
					$match = '-?\d+';
				} elseif ( \is_subclass_of( $name, \BackedEnum::class ) ) {
					$match = \implode(
						'|',
						\array_map(
							static function ( \BackedEnum $item ): string {
								return \preg_quote( (string) $item->value, '@' );
							},
							$name::cases()
						)
					);
				} else {
					$match = self::OPEN_TOKEN;
				}

				return '(?P<' . $token[1] . '>' . $match . ')';
			},
			$pattern
		);
	}

	/**
	 * Refuse a route whose pattern names something no property binds.
	 *
	 * Nothing would read the value of a `{token}` with no property. The route would
	 * answer every URL the same way.
	 *
	 * @param string    $route_file   Absolute path to the route file, for the message.
	 * @param string[]  $placeholders The pattern's tokens.
	 * @param RestRoute $route        The wired route instance.
	 * @return void
	 * @throws \InvalidArgumentException When a token has no property to bind to.
	 */
	private function assert_placeholders_are_bound( string $route_file, array $placeholders, RestRoute $route ): void {
		$unbound = \array_diff( $placeholders, \array_keys( $this->with( Validation::class )->get_properties( $route ) ) );

		if ( array() === $unbound ) {
			return;
		}

		throw new \InvalidArgumentException(
			\sprintf(
				'The file "%s" has a pattern placeholder with no matching declared property: %s. Give the route a property of that name with #[Property] or a rule.',
				\esc_html( $route_file ),
				\esc_html( \implode( ', ', $unbound ) )
			)
		);
	}

	/**
	 * Build the permission callback: bind what the request sent, then ask the route.
	 *
	 * The bound values are cast as handle() will see them. `$this->ids` is
	 * `array( 1, 2 )` whether the caller sent a list or `1,2`. The callback holds
	 * the rules' checks until the caller is allowed in.
	 *
	 * WordPress also calls it for requests it did not check against this route.
	 * It builds the `Allow` header from every handler on the matched path.
	 *
	 * Unchecked values could throw, such as a date that is no date or a case no
	 * enum has. Anyone could then cause a 500.
	 *
	 * - The callback checks the values against this route's schema first. A refusal
	 *   leaves the method out of the header.
	 * - It skips that check when WordPress passed `rest_request_before_callbacks`
	 *   for this route without an error.
	 * - The handler identifies the route, so a plugin that wraps this callback
	 *   changes nothing.
	 *
	 * @param RestRoute $route The wired route instance.
	 * @return \Closure(\WP_REST_Request): (bool|\WP_Error) The callback to register.
	 */
	private function get_permission_callback( RestRoute $route ): \Closure {
		return function ( \WP_REST_Request $request ) use ( $route ) {
			$validated = ( $this->validated_for[ $request ] ?? null ) === $route;
			$built     = $this->get_prepared( $route, $request, ! $validated )[0];

			// Bound even when nothing is, so the last call's values are gone.
			$this->with( Validation::class )->bind( $route, \is_wp_error( $built ) ? array() : $built );

			if ( \is_wp_error( $built ) ) {
				return $built;
			}

			if ( $validated ) {
				return $route->permission_check( $request );
			}

			/*
			 * Only deciding a method for the Allow header: a request for
			 * another method rarely carries this one's required fields, so a
			 * check reading one finds it unset. That method is then left out,
			 * rather than the answer the caller already has becoming a 500.
			 */
			try {
				return $route->permission_check( $request );
			} catch ( \Error $e ) {
				return false;
			}
		};
	}

	/**
	 * Build the callback WordPress invokes: run the held rules, then handle().
	 *
	 * The permission callback has already built and bound the values.
	 *
	 * @param RestRoute $route The wired route instance.
	 * @return callable(\WP_REST_Request): mixed The callback to register.
	 */
	private function get_handle_callback( RestRoute $route ): callable {
		return function ( \WP_REST_Request $request ) use ( $route ) {
			[ $built, $rules ] = $this->get_prepared( $route, $request, false );

			if ( \is_wp_error( $built ) ) {
				return $built;
			}

			$verdict = $rules();

			if ( \is_wp_error( $verdict ) ) {
				return $verdict;
			}

			$this->with( Validation::class )->bind( $route, $built );

			return $route->handle( $request );
		};
	}

	/**
	 * The values one request sent for one route, built once.
	 *
	 * For one request WordPress calls the permission callback, the handler, then the
	 * permission callback again for the `Allow` header. The module keeps the values
	 * per request, route and request contents, so it builds them once. It builds
	 * again if the parameters change before the next dispatch.
	 *
	 * A build checked here is kept apart from one WordPress checked. It ran no
	 * sanitizer and holds no rule, so it must never reach handle().
	 *
	 * @param RestRoute        $route   The wired route instance.
	 * @param \WP_REST_Request $request The current request.
	 * @param bool             $check   Whether to check the values against this route's schema first.
	 * @return array{0: array<string, mixed>|\WP_Error, 1: \Closure(): (true|\WP_Error)}
	 */
	private function get_prepared( RestRoute $route, \WP_REST_Request $request, bool $check ): array {
		$prepared = $this->get_held_rules();
		$for      = $prepared[ $request ] ?? array();
		$id       = \spl_object_id( $route ) . ':' . self::get_params_key( $request ) . ( $check ? ':checked' : '' );

		if ( ! isset( $for[ $id ] ) ) {
			$for[ $id ]           = $this->get_values( $route, $request, $check );
			$prepared[ $request ] = $for;
		}

		return $for[ $id ];
	}

	/**
	 * What each request in flight has built, by request, then by route.
	 *
	 * The map is weak: each entry goes with its request.
	 *
	 * @return \WeakMap<\WP_REST_Request, array<string, array{0: array<string, mixed>|\WP_Error, 1: \Closure(): (true|\WP_Error)}>>
	 */
	private function get_held_rules(): \WeakMap {
		return $this->held_rules ??= new \WeakMap();
	}

	/**
	 * Build the values a request sent for a route's declared properties.
	 *
	 * The rules' checks are held. When `$check` is false, the method skips the
	 * schema check, because WordPress already did it for the matched handler.
	 *
	 * A build with `$check` true only decides whether a method is allowed. It runs
	 * no rule code, and its held closure refuses.
	 *
	 * @param RestRoute        $route   The wired route instance.
	 * @param \WP_REST_Request $request The current request.
	 * @param bool             $check   Whether to check the values against the route's schema.
	 * @return array{0: array<string, mixed>|\WP_Error, 1: \Closure(): (true|\WP_Error)} The values or the refusal, and what runs the rules.
	 */
	private function get_values( RestRoute $route, \WP_REST_Request $request, bool $check ): array {
		$validation = $this->with( Validation::class );
		$values     = array();

		$params  = $request->get_params();
		$uploads = $validation->get_file_properties( $route );

		foreach ( $validation->get_properties( $route ) as $name => $property ) {
			// An upload is read from the uploads alone, below. A parameter of the
			// same name is not an upload, whatever its shape.
			if ( isset( $uploads[ $name ] ) ) {
				continue;
			}

			/*
			 * Read the value WordPress checked. get_param() skips a null and takes the
			 * next source, where get_params() lets a null in the body hide a value in
			 * the URL. Reading get_params() would leave a property that WordPress had
			 * checked unset, and reading it would be a fatal error anyone could cause.
			 */
			$value = $request->get_param( $name );

			/*
			 * A null the caller sent, for a property that can hold null.
			 * get_params() lays each source over the next in WordPress's order, so a
			 * null there was sent, or is the default, which binds the same.
			 */
			if ( ( $property->getType()?->allowsNull() ?? false ) && \array_key_exists( $name, $params ) && null === $params[ $name ] ) {
				$values[ $name ] = null;
			} elseif ( null !== $value ) {
				$values[ $name ] = $value;
			}
		}

		/*
		 * Uploads are not parameters. WordPress leaves them out of a request's
		 * parameter order, so the loop above does not find them and WordPress could
		 * not check an arg declared for one. Read them from their own place and check
		 * here that a required one is present.
		 */
		$files = $request->get_file_params();

		foreach ( $uploads as $name => $is_required ) {
			if ( isset( $files[ $name ] ) ) {
				$values[ $name ] = $files[ $name ];
				continue;
			}

			if ( $is_required ) {
				$missing = new \WP_Error(
					'rest_missing_callback_param',
					\sprintf(
						/* translators: %s: file parameter name. */
						\__( 'Missing file parameter: %s', 'zestry-toolkit' ),
						$name
					),
					array(
						'status' => 400,
						'params' => array( $name ),
					)
				);

				return array(
					$missing,
					static function () {
						return true;
					},
				);
			}
		}

		if ( $check ) {
			return array(
				$this->get_core_refusal( $validation->resolve_without_rules( $route, $values, 'rest_invalid_param', array( 'properties' => $route->args() ) ) ),
				static function () {
					return new \WP_Error( 'rest_invalid_param', \__( 'These values were never checked for this route.', 'zestry-toolkit' ), array( 'status' => 500 ) );
				},
			);
		}

		[ $built, $rules ] = $validation->resolve_holding_rules( $route, $values, 'rest_invalid_param', array( 'properties' => $route->args() ), false );

		return array(
			$this->get_core_refusal( $built ),
			function () use ( $rules ) {
				return $this->get_core_refusal( $rules() );
			},
		);
	}

	/**
	 * Give a refusal the shape WordPress gives one for a parameter it refused.
	 *
	 * A client then reads one shape for every refused parameter, as in core's refusal.
	 * One message names the parameters. `params` maps each to what is wrong, and
	 * `details` holds each parameter's own error.
	 *
	 * @param mixed $result What the build or the rules returned.
	 * @return mixed The result, reshaped when it is a refusal naming paths.
	 */
	private function get_core_refusal( mixed $result ): mixed {
		if ( ! \is_wp_error( $result ) || ! \is_array( $result->get_error_data()['errors'] ?? null ) ) {
			return $result;
		}

		$validation = $this->with( Validation::class );
		$by_param   = array();

		foreach ( $result->get_error_data()['errors'] as $path => $message ) {
			$by_param[ (string) \preg_replace( '/[.\[].*$/', '', (string) $path ) ][ $path ] = $message;
		}

		$params  = array();
		$details = array();

		foreach ( $by_param as $name => $errors ) {
			$error            = $validation->get_refusal( $errors, $result->get_error_code(), array( 'status' => 400 ) );
			$params[ $name ]  = $error->get_error_message();
			$details[ $name ] = \rest_convert_error_to_response( $error )->get_data();
		}

		return new \WP_Error(
			$result->get_error_code(),
			/* translators: %s: the parameters refused, separated by commas. */
			\sprintf( \__( 'Invalid parameter(s): %s', 'zestry-toolkit' ), \implode( ', ', \array_keys( $params ) ) ),
			array(
				'status'  => 400,
				'params'  => $params,
				'details' => $details,
			)
		);
	}

	/**
	 * A key for what a request carries.
	 *
	 * A changed request that is dispatched again gets a new key and is built again.
	 *
	 * A request that carries something unserializable, such as a closure, gets a new
	 * key each time and is built again.
	 *
	 * @param \WP_REST_Request $request The current request.
	 * @return string
	 */
	private static function get_params_key( \WP_REST_Request $request ): string {
		try {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- hashed, never stored or read back.
			return \md5( \serialize( array( $request->get_params(), $request->get_file_params() ) ) );
		} catch ( \Throwable $e ) {
			return \uniqid( 'unkeyed-', true );
		}
	}
}
