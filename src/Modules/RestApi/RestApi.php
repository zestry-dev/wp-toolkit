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
use Zestry\WPToolkit\Kernel\Traits\WithFolderWalker;
use Zestry\WPToolkit\Modules\Path;
use Zestry\WPToolkit\Modules\Validation\Validation;
use Zestry\WPToolkit\Modules\Request\Request;

/**
 * Discovers plugin REST API routes and registers them with WordPress.
 *
 * A routes directory contains PHP files, one per route -- the same file-based
 * convention Ajax uses for actions and AdminPages for pages. Unlike those two,
 * the directory structure here is purely organizational.
 *
 * A route file returns a {@see Route} value, built with the static constructor
 * matching its HTTP method. It declares its own namespace version and URL
 * pattern as plain strings, so nothing about a route comes from its file's
 * name or location.
 *
 * Each file's RestRoute instance handles exactly one HTTP method. The module
 * wires it, assigning the plugin so `with()` reaches every module, then hands it
 * to {@see \Zestry\WPToolkit\Modules\Request\Request} to turn its declared
 * properties into WordPress's args schema. `handle()` is wrapped, so each
 * validated and sanitized request value is bound onto its property before the
 * method runs. The route's response schema (see {@see RestRoute::schema()}) is
 * published only when the route returns one.
 *
 * Each `{name}` token in a pattern becomes a named regex capture group,
 * matching any run of non-slash characters, unless the bound property's type
 * narrows it: an `int` matches digits only and a backed enum only its cases, so
 * anything else is a 404. A [`#[Property]`](../validation/property.md) or a
 * [rule](../validation/rule.md) refuses further, with a 400. The module throws
 * at registration if a token has no property to bind to.
 *
 * > [!NOTE]
 * > **A property bound to a pattern token is always required**, whatever its
 * > declaration says. WordPress rejects a request whose URL does not provide it
 * > before routing even begins. Every other argument is required only when its
 * > property has no default.
 *
 * **To accept `null`, give the property a default**: `?string $note = null`.
 * WordPress counts a parameter sent as `null` as not sent, so `?string $note`
 * with no default refuses `{"note": null}` as missing. A `null` sent for a
 * property that can hold one is bound as `null`, even over a non-null default;
 * for one that cannot, it is treated as not sent, and the property keeps its
 * default.
 *
 * A `{id}` token is a plain string in PHP, never a filename, so it escapes
 * WordPress.org's Plugin Check rules on special characters. Those reject any
 * file or folder name containing `[`, `]`, `(`, `)`, `{` or `}` as
 * `badly_named_files`.
 *
 * @example A minimal route file
 * ```
 * // resources/routes/widgets/get-one.php
 * use Acme\Plugin\Core\Modules\RestApi\Route;
 * use Acme\Plugin\Core\Modules\RestApi\RestRoute;
 * use Acme\Plugin\Core\Modules\Validation\Property;
 *
 * return Route::get( 'v1', '/widgets/{id}', new class extends RestRoute {
 *     #[Property( 'The widget to return.' )]
 *     public int $id;
 *
 *     public function permission_check( WP_REST_Request $request ): bool {
 *         return true;
 *     }
 *
 *     public function handle( WP_REST_Request $request ): WP_REST_Response {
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
 * The property's type is already a rule -- `int $id` makes the token match
 * digits only, so `/widgets/abc` reaches no route at all (a 404) -- and a rule
 * states the rest. A client can read every limit a rule publishes before
 * calling, which is why those are worth preferring to a check:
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
 *     #[Property( 'The widget to return.' ), Range( min: 1 )]
 *     public int $id;
 *
 *     #[Property( 'How to render it.' ), OneOf( 'json', 'csv' )]
 *     public string $format = 'json';
 *
 *     #[Property( 'Only widgets this account owns.' )]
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
 * A `check` is for what JSON Schema cannot say -- that a row exists, that a
 * slug is free. It runs only once `permission_check()` has let the caller in,
 * so looking something up tells nothing to a caller who may not ask. Returning
 * a message rejects the request with a 400 before `handle()` runs, in the
 * shape core gives any refused parameter: the top-level message is
 * `Invalid parameter(s): account_id`, and your message is the value under that
 * name in `data.params`. A number reaches it cast, so
 * `is_own_account()` gets 5 for `?account_id=5`.
 *
 * A check spanning two fields cannot be a rule on the route itself: a route, an
 * ability or an action carrying a class rule throws on its first call. Put
 * those fields in a {@see \Zestry\WPToolkit\Modules\Validation\Structure} with
 * the rule on it and declare one property of that type, or compare them in
 * `handle()`, where every property is bound.
 *
 * @example One route per HTTP method
 * A sibling file can declare that same `/widgets/{id}` pattern under a
 * different method, with a stricter `permission_check()` of its own. Group them
 * into folders however suits the plugin -- the directory is organizational, and
 * the pattern lives in the file.
 *
 * ```
 * // resources/routes/widgets/delete-one.php
 * return Route::delete( 'v1', '/widgets/{id}', new class extends RestRoute {
 *     #[Property( 'The widget to delete.' )]
 *     public int $id;
 *
 *     // A widget is a post here. Ask about this one, not about widgets in
 *     // general: 'delete_posts' would let any author delete another's.
 *     public function permission_check( WP_REST_Request $request ): bool {
 *         return current_user_can( 'delete_post', $this->id );
 *     }
 *
 *     // ... handle(), schema()
 * } );
 * ```
 *
 */
class RestApi extends Module implements Bootable {

	use WithFolderWalker;

	/**
	 * The plugin-relative directory of route files.
	 */
	const ROUTES_ROOT = 'resources/routes';

	/**
	 * What a token matches when its property is not an `int` or a backed enum:
	 * any one path segment.
	 */
	private const OPEN_TOKEN = '[^/]+';

	/**
	 * The handler key each registered route is kept under, so the module knows
	 * its route by the handler WordPress matched rather than by a callback
	 * another plugin may have wrapped.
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
	 * Discover route files, wire them, and register each with WordPress.
	 *
	 * Runs on `rest_api_init`, the hook WordPress itself uses to collect every
	 * route before answering a REST request or a route-discovery request (the
	 * REST index, an OPTIONS request), so — unlike admin_menu or an AJAX
	 * dispatch — this is not gated to a particular request type: it must run on
	 * every request that reaches `rest_api_init`.
	 *
	 * @return void
	 * @throws DiscoveryException When a file returns the wrong value.
	 * @throws \InvalidArgumentException When a route's placeholder-to-property binding is invalid.
	 *
	 * @internal
	 */
	public function register_routes(): void {
		$root_dir = $this->with( Path::class )->get_plugin_path( self::ROUTES_ROOT );

		if ( ! \is_dir( $root_dir ) ) {
			// Absent: this plugin has none of these yet, which is not an error.
			return;
		}

		$files  = $this->walk_folder( $root_dir, array( 'php' ), 0 );
		$routes = array();

		foreach ( $files as $file ) {
			$route_file = $root_dir . '/' . $file;
			$definition = require $route_file;

			if ( ! $definition instanceof Route ) {
				throw new DiscoveryException(
					\sprintf(
						'The file "%s" must return an instance of %s. Got: %s',
						\esc_html( $route_file ),
						Route::class,
						\esc_html( \is_object( $definition ) ? $definition::class : \gettype( $definition ) )
					)
				);
			}

			$instance = $definition->route;
			$this->get_plugin()->wire( $instance );

			// Discovered but switched off: wired first, so is_enabled() can read an
			// module reached with `with()`, then nothing about it is registered.
			if ( ! $instance->is_enabled() ) {
				continue;
			}

			$rest_namespace = $this->get_rest_namespace( $definition->version );
			$placeholders   = $this->get_placeholders( $definition->pattern );
			$this->assert_placeholders_are_bound( $route_file, $placeholders, $instance );
			$pattern = $this->get_regex_pattern( $definition->pattern, $instance );

			$options = array(
				'methods'             => $definition->method,
				'callback'            => $this->get_handle_callback( $instance ),
				'permission_callback' => $this->get_permission_callback( $instance ),
				// Kept with the handler, which a plugin wrapping the permission
				// callback through `rest_endpoints` leaves as it is.
				self::HANDLER_KEY     => $instance,
				// A URL token is always present on a matching request -- there is
				// no optional path segment -- so it is required whatever its
				// property declares. And args() states whatever the attribute
				// could not hold: a translated description, or anything else
				// this request works out rather than declares.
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
		 * Narrowest first. WordPress hands a request to the first route whose
		 * pattern fits, in the order they were registered, and an open token
		 * fits a number as well as a word: registered first, `/widgets/{slug}`
		 * would take `/widgets/42` from `/widgets/{id}`. Counting the open
		 * tokens orders every route on a path the same way, whatever its file
		 * is called; usort() is stable, so routes alike stay in file order.
		 */
		\usort(
			$routes,
			static function ( array $a, array $b ): int {
				return \substr_count( $a[1], self::OPEN_TOKEN ) <=> \substr_count( $b[1], self::OPEN_TOKEN );
			}
		);

		foreach ( $routes as [ $rest_namespace, $pattern, $options ] ) {
			// The return is deliberately not checked: every refusal
			// `register_rest_route()` can make calls `_doing_it_wrong()` first,
			// so WordPress has already reported it.
			\register_rest_route( $rest_namespace, $pattern, $options );
		}
	}

	/**
	 * Build the REST namespace for a version, namespaced under the plugin slug.
	 *
	 * The single source of truth for the `{plugin-slug}/{version}` shape that
	 * `register_routes()` registers under, matching the accessor every other
	 * namespacing module exposes
	 * ({@see \Zestry\WPToolkit\Modules\Ajax\Ajax::get_action_slug()},
	 * `Cron::get_schedule_slug()`, `AdminPages::get_page_slug()`,
	 * `Assets::get_asset_slug()`). Ask for it rather than hardcoding the slug
	 * in a JS `fetch()` or a `rest_url()` call and reproducing the join.
	 *
	 * @param string $version The route's own namespace version, e.g. `'v1'`.
	 * @return string The full REST namespace, e.g. `'acme-plugin/v1'`.
	 */
	public function get_rest_namespace( string $version ): string {
		return $this->get_plugin()->get_namespaced_name( $version, '/' );
	}

	/**
	 * Build the full URL for a route, the counterpart to `Ajax::get_action_url()`.
	 *
	 * `$pattern` is the route's own pattern exactly as the route file declares
	 * it. Placeholder tokens are not substituted -- a caller that needs a
	 * concrete URL replaces them itself, since only the caller knows the values:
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
	 * Register the WordPress rest_api_init hook.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		\add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		// Last, so a refusal any other plugin adds counts too.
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
	 * Translate a route pattern's `{name}` tokens into named regex capture
	 * groups.
	 *
	 * Each token matches what the property bound to it can hold: digits for an
	 * `int` (`(?P<id>-?\d+)`), one of the cases for a backed enum, and any run
	 * of non-slash characters for anything else (`(?P<slug>[^/]+)`). So
	 * `/widgets/{id}` and `/widgets/{slug}` are two routes, and a URL reaches
	 * the one whose type fits rather than being refused by the first: routes
	 * are registered narrowest first, so the open one is tried last.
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
	 * A `{token}` with no matching property is not a smaller route, it is a
	 * broken one: WordPress captures the value and nothing reads it, so the
	 * route silently answers every URL the same way.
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
	 * Build the permission callback for this route: bind what the request sent,
	 * then ask the route.
	 *
	 * The values bound here are cast and built exactly as handle() will see
	 * them -- `$this->ids` is `array( 1, 2 )` whether the caller sent a list or
	 * `1,2`, which `$request['ids']` is not. The rules' checks are held: they
	 * are the plugin's own code, and run once the caller is allowed in.
	 *
	 * WordPress also calls this for a request it did not validate against this
	 * route: answering any request, it asks every handler on the matched path
	 * for the `Allow` header, and it does so after refusing a request's
	 * parameters too. Built unchecked, such a request's values threw -- a date
	 * that is no date, a case no enum has -- and anyone could make that a 500.
	 * So unless WordPress passed `rest_request_before_callbacks` for this very
	 * route without an error -- known by the handler, so a plugin wrapping this
	 * callback changes nothing -- the values are checked against this route's
	 * schema first, and a refusal leaves the method out.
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
	 * Build the callback WordPress invokes for this route: run the rules held
	 * for this request, then the route's own handle().
	 *
	 * The values were built and bound by the permission callback, which
	 * WordPress runs first for the same request; nothing is read or built
	 * again here.
	 *
	 * @param RestRoute $route The wired route instance.
	 * @return callable(\WP_REST_Request): (\WP_REST_Response|\WP_Error) The callback to register.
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
	 * WordPress asks the permission callback, then the handler, and then the
	 * permission callback again for the `Allow` header, all for one request;
	 * kept per request, route and what the request carries, so the values are
	 * built the first time only -- and again for a request whose parameters
	 * changed before it was dispatched again. A build checked here is kept
	 * apart from one WordPress checked: it ran no sanitizer and holds no rule,
	 * so it must never reach handle().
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
	 * Weak, so each entry goes with its request.
	 *
	 * @return \WeakMap<\WP_REST_Request, array<string, array{0: array<string, mixed>|\WP_Error, 1: \Closure(): (true|\WP_Error)}>>
	 */
	private function get_held_rules(): \WeakMap {
		return $this->held_rules ??= new \WeakMap();
	}

	/**
	 * Build the values a request sent for a route's declared properties.
	 *
	 * The rules' checks are held. Checked against the route's schema only when
	 * asked: WordPress has already done that for the handler it matched. Such a
	 * build only decides whether a method is allowed, so it runs none of the
	 * rules' code, and what it holds refuses.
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
			// An upload is read from the uploads alone, below: a parameter of
			// the same name is not one, whatever its shape.
			if ( isset( $uploads[ $name ] ) ) {
				continue;
			}

			/*
			 * The value WordPress checked: get_param() skips a null and takes
			 * the next source down, where get_params() lets a null in the
			 * body hide a value in the URL. Read the other way, a property
			 * WordPress had checked was left unset, and reading it was a
			 * fatal error anyone could cause.
			 */
			$value = $request->get_param( $name );

			/*
			 * A null the caller sent, where null is a value the property holds.
			 * get_params() lays each source over the next in WordPress's order,
			 * so a null there was sent -- or is the default, which binds the same.
			 */
			if ( ( $property->getType()?->allowsNull() ?? false ) && \array_key_exists( $name, $params ) && null === $params[ $name ] ) {
				$values[ $name ] = null;
			} elseif ( null !== $value ) {
				$values[ $name ] = $value;
			}
		}

		/*
		 * Uploads are not parameters: WordPress leaves them out of a request's
		 * parameter order entirely, so nothing above finds them and no arg
		 * declared for one could have been validated. They are read from
		 * their own place, and their presence is checked here because
		 * WordPress cannot check it there.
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
	 * A rule refuses after WordPress has checked the schema, and a client
	 * should not need two ways to read which parameter was wrong: one message
	 * naming the parameters, `params` mapping each to what is wrong with it,
	 * and `details` holding each one's own error, as core's own refusal does.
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
	 * A key for what a request carries, so a request changed and dispatched
	 * again is built again.
	 *
	 * A request built in PHP may carry what cannot be serialized, a closure
	 * say; such a request gets a key of its own each time, and is simply built
	 * again rather than ending on an exception.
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
