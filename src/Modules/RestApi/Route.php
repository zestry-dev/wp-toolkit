<?php

/**
 * REST API: Route value object
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\RestApi;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * Pairs a route's version, URL pattern and HTTP method with its RestRoute.
 *
 * A route file returns one of these, not a bare `RestRoute`. `Route` says
 * where and how the route is reached. [`RestRoute`](rest-route.md) is the
 * class you extend, and it does the work.
 *
 * Build the `Route` with the static constructor for the HTTP method.
 *
 * The file declares its own URL. Its folder and file name play no part in it.
 *
 * ```
 * use Acme\Plugin\Core\Modules\RestApi\Route;
 * use Acme\Plugin\Core\Modules\RestApi\RestRoute;
 * use Acme\Plugin\Core\Modules\Validation\Property;
 * use Acme\Plugin\Core\Modules\Validation\Rules\Range;
 *
 * return Route::get( 'v1', '/widgets/{id}', new class extends RestRoute {
 *     #[Property( 'The widget to return.' ), Range( min: 1 )]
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
 * The property named like a `{token}` in the pattern binds to it, and its type
 * decides what the token matches. See [RestApi](README.md).
 *
 * `$version` is combined with the plugin's slug to form WordPress's REST
 * namespace, `{plugin-slug}/{version}`. For plugin `acme-plugin`, the route
 * above is `/wp-json/acme-plugin/v1/widgets/1`.
 *
 * RestApi registers the routes with the fewest open tokens first. An open token
 * is one whose property is not an `int` or an enum.
 *
 * Routes with equal counts register in filename order. So `/widgets/special`
 * wins over `/widgets/{slug}`.
 *
 * @stub route.php.stub
 *
 * @rationale
 * `{id}` in the pattern is a string, not a filename. The Plugin Check rule
 * `badly_named_files` refuses a file or folder name with `[`, `]`, `(`, `)`,
 * `{` or `}`. It does not apply to the pattern.
 *
 */
final class Route {

	/**
	 * @param string    $method  The WordPress REST `methods` string this route registers under.
	 * @param string    $version The REST namespace version (`v1`, `v2`, ...), combined with the plugin slug.
	 * @param string    $pattern The URL pattern relative to the namespace, e.g. `/widgets/{id}`.
	 * @param RestRoute $route   The wired route instance that handles the request.
	 */
	private function __construct(
		public readonly string $method,
		public readonly string $version,
		public readonly string $pattern,
		public readonly RestRoute $route
	) {}

	/**
	 * Declare a GET route.
	 *
	 * @param string    $version The REST namespace version (`v1`, `v2`, ...).
	 * @param string    $pattern The URL pattern relative to the namespace, e.g. `/widgets/{id}`.
	 * @param RestRoute $route   The route instance that handles the request.
	 * @return self
	 */
	public static function get( string $version, string $pattern, RestRoute $route ): self {
		return new self( \WP_REST_Server::READABLE, $version, $pattern, $route );
	}

	/**
	 * Declare a POST route.
	 *
	 * @param string    $version The REST namespace version (`v1`, `v2`, ...).
	 * @param string    $pattern The URL pattern relative to the namespace, e.g. `/widgets`.
	 * @param RestRoute $route   The route instance that handles the request.
	 * @return self
	 */
	public static function post( string $version, string $pattern, RestRoute $route ): self {
		return new self( \WP_REST_Server::CREATABLE, $version, $pattern, $route );
	}

	/**
	 * Declare a PUT route.
	 *
	 * A PUT route accepts PUT only, independent of any PATCH route on the same
	 * pattern.
	 *
	 * @rationale It registers the string `PUT`, not `WP_REST_Server::EDITABLE`, which means `'POST, PUT, PATCH'`.
	 *
	 * @param string    $version The REST namespace version (`v1`, `v2`, ...).
	 * @param string    $pattern The URL pattern relative to the namespace, e.g. `/widgets/{id}`.
	 * @param RestRoute $route   The route instance that handles the request.
	 * @return self
	 */
	public static function put( string $version, string $pattern, RestRoute $route ): self {
		return new self( 'PUT', $version, $pattern, $route );
	}

	/**
	 * Declare a PATCH route.
	 *
	 * @param string    $version The REST namespace version (`v1`, `v2`, ...).
	 * @param string    $pattern The URL pattern relative to the namespace, e.g. `/widgets/{id}`.
	 * @param RestRoute $route   The route instance that handles the request.
	 * @return self
	 */
	public static function patch( string $version, string $pattern, RestRoute $route ): self {
		return new self( 'PATCH', $version, $pattern, $route );
	}

	/**
	 * Declare a DELETE route.
	 *
	 * @param string    $version The REST namespace version (`v1`, `v2`, ...).
	 * @param string    $pattern The URL pattern relative to the namespace, e.g. `/widgets/{id}`.
	 * @param RestRoute $route   The route instance that handles the request.
	 * @return self
	 */
	public static function delete( string $version, string $pattern, RestRoute $route ): self {
		return new self( \WP_REST_Server::DELETABLE, $version, $pattern, $route );
	}
}
