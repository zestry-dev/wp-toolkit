<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Modules;

use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Modules\RestApi\RestApi;
use Zestry\WPToolkit\Tests\Support\TestCase;
use WP_REST_Request;
use WP_REST_Server;

/**
 * Route discovery/registration, pattern-to-regex translation, dispatch, and
 * declared-property binding.
 *
 * @covers \Zestry\WPToolkit\Modules\RestApi\RestApi
 * @covers \Zestry\WPToolkit\Modules\RestApi\Route
 * @covers \Zestry\WPToolkit\Modules\Request\Request
 */
final class RestApiTest extends TestCase {

	/**
	 * Each value a recording rule's `check()` was given.
	 *
	 * @var array<int, mixed>
	 */
	public static array $checked = array();

	public function set_up(): void {
		parent::set_up();
		mkdir( $this->plugin_dir . '/resources/routes', 0777, true );

		// A fresh REST server per test, mirroring how WordPress itself resets it
		// on the rest_api_init hook for each request.
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
	}

	public function test_a_route_registers_under_the_plugin_slug_and_version_namespace(): void {
		// An ordinary, unattributed property alongside the route's methods: it
		// is caller-owned state RestApi must not touch, not a bound parameter.
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets',
			"public string \$note = 'unbound';\n" . $this->open_get()
		);

		$this->boot_and_discover();

		$this->assertArrayHasKey( '/zestry-test/v1/widgets', $GLOBALS['wp_rest_server']->get_routes() );
	}

	public function test_a_pattern_token_becomes_a_non_slash_capture_group(): void {
		$this->write_route( 'get', 'widgets', 'v1', '/widgets/{id}', $this->bound_id() . $this->open_get() );

		$this->boot_and_discover();

		$this->assertArrayHasKey( '/zestry-test/v1/widgets/(?P<id>[^/]+)', $GLOBALS['wp_rest_server']->get_routes() );
	}

	public function test_sibling_verb_files_register_independent_methods_on_the_same_pattern(): void {
		$this->write_route( 'get', 'widgets-get', 'v1', '/widgets/{id}', $this->bound_id() . $this->open_get() );
		$this->write_route(
			'delete',
			'widgets-delete',
			'v1',
			'/widgets/{id}',
			$this->bound_id()
				. "public function permission_check( WP_REST_Request \$request ): bool { return current_user_can( 'manage_options' ); }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( null, 204 ); }\n"
				. 'public function schema(): ?array { return null; }'
		);

		$this->boot_and_discover();

		$methods = array();
		foreach ( $GLOBALS['wp_rest_server']->get_routes()['/zestry-test/v1/widgets/(?P<id>[^/]+)'] as $handler ) {
			$methods += $handler['methods'];
		}

		$this->assertArrayHasKey( 'GET', $methods );
		$this->assertArrayHasKey( 'DELETE', $methods );
	}

	/**
	 * A response schema is optional, as an ability's output_schema() is: a
	 * route that says nothing about it publishes none.
	 */
	public function test_a_route_without_a_response_schema_answers(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets',
			"public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'ok' => true ] ); }"
		);
		$this->boot_and_discover();

		$response = $GLOBALS['wp_rest_server']->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/widgets' ) );

		$this->assertSame( array( 'ok' => true ), $response->get_data() );
		$this->assertArrayNotHasKey( 'schema', $GLOBALS['wp_rest_server']->get_routes()['/zestry-test/v1/widgets'][0] );
	}

	public function test_get_dispatches_to_handle_when_permission_check_allows(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets',
			"public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'widgets' => [] ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$request  = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets' );
		$response = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'widgets' => array() ), $response->get_data() );
	}

	public function test_a_plain_array_from_handle_is_sent_as_json_with_a_200(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets',
			"public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): mixed { return [ 'widgets' => [] ]; }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$response = rest_do_request( new WP_REST_Request( 'GET', '/zestry-test/v1/widgets' ) );

		$this->assertInstanceOf( \WP_REST_Response::class, $response, 'WordPress wraps it; the route need not.' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'widgets' => array() ), $response->get_data() );
	}

	public function test_permission_check_rejecting_short_circuits_before_handle(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets',
			"public function permission_check( WP_REST_Request \$request ): bool { return false; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { \$GLOBALS['zestry_handle_ran'] = true; return new WP_REST_Response( [] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$GLOBALS['zestry_handle_ran'] = false;
		$request                   = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets' );
		$response                  = $GLOBALS['wp_rest_server']->dispatch( $request );

		// WordPress itself picks 401 vs 403 based on login state (rest_authorization_required_code());
		// what this module is responsible for is rejecting the request at all, before handle() runs.
		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertFalse( $GLOBALS['zestry_handle_ran'], 'handle() did not run when permission_check() rejected.' );
		unset( $GLOBALS['zestry_handle_ran'] );
	}

	public function test_a_rest_argument_property_is_bound_from_the_request_before_handle_runs(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets/{id}',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'The widget to return.' )]\npublic int \$id;\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'id' => \$this->id ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$request  = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/42' );
		$response = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'id' => 42 ), $response->get_data(), 'The declared type cast it, and the value was bound.' );
	}

	/**
	 * The published example is `#[Sanitize( 'intval' )]`, and
	 * a bare builtin is the case the arity adapter exists for.
	 *
	 * `intval` is declared `intval( $value, $base = 10 )`, so forwarding its
	 * *declared* count hands the request to `$base` and fatals at
	 * `rest_api_init` -- taking down every route, not just this one. The route
	 * above cannot catch that: its callbacks are class methods whose declared
	 * and required arity agree.
	 */
	public function test_a_bare_builtin_sanitizer_is_called_with_the_value_alone(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets/{id}',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'A widget id.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rules\\Sanitize( 'intval' )]\npublic int \$id;\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'id' => \$this->id ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$request  = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/42' );
		$response = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'id' => 42 ), $response->get_data() );
	}

	/**
	 * A callback declaring an optional second parameter is the quiet version of
	 * the same defect: `trim` would receive the request as its character list
	 * and return a wrong value rather than throwing.
	 */
	public function test_a_builtin_with_an_optional_second_parameter_gets_only_the_value(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets/{name}',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'A widget name.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rules\\Sanitize( 'trim' )]\npublic string \$name;\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'name' => \$this->name ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$request  = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/hello' );
		$response = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'name' => 'hello' ), $response->get_data() );
	}

	/**
	 * A callback declaring more parameters than it is given fails rather than
	 * silently receiving something unexpected: everything is called with the
	 * value alone, so a signature promising a request is a signature that lies.
	 * Every WordPress validator and sanitizer requires exactly one.
	 */
	public function test_a_callback_expecting_a_second_argument_fails_loudly(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets/{id}',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'A widget id.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rule( check: [ self::class, 'needs_two' ] )]\npublic int \$id;\n"
				. "public static function needs_two( \$value, \$request ): bool { return true; }\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'id' => \$this->id ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);

		// Loud as the route is registered, before anyone has sent anything,
		// and it says which argument declared the callback.
		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessageMatches( '/on .*::\\$id calls .*needs_two to check, which needs 2 arguments/' );

		$this->boot_and_discover();
	}

	/**
	 * A sanitizer on an optional property runs only once a caller sends that
	 * property, and before anyone is authorized: had its signature been
	 * checked only when it ran, the first stranger to send it would find the
	 * mistake as a 500.
	 */
	public function test_a_sanitizer_needing_two_arguments_fails_as_the_route_loads(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets',
			"#[Property( 'A note.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rule( sanitize: [ self::class, 'needs_two' ] )]\npublic string \$note = '';\n"
				. "public static function needs_two( string \$value, string \$context ): string { return \$value; }\n"
				. $this->open_get()
		);

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessageMatches( '/on .*::\\$note calls .*needs_two to sanitize, which needs 2 arguments/' );

		$this->boot_and_discover();
	}

	public function test_a_rest_argument_validate_callback_rejects_an_invalid_value_before_handle_runs(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets/{id}',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'An even widget id.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rule( check: [ self::class, 'is_even' ] )]\npublic int \$id;\n"
				. "public static function is_even( \$value ): bool { return 0 === \$value % 2; }\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { \$GLOBALS['zestry_handle_ran'] = true; return new WP_REST_Response( [ 'id' => \$this->id ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$GLOBALS['zestry_handle_ran'] = false;
		$request                   = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/43' );
		$response                  = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertFalse( $GLOBALS['zestry_handle_ran'], 'handle() did not run when validate_callback rejected the value.' );
		unset( $GLOBALS['zestry_handle_ran'] );
	}

	/**
	 * A check that looks a value up has to look up the one handle() gets, or
	 * `Victim-Key` finds nothing, passes, and `victim-key` is then written.
	 */
	public function test_a_rule_checks_the_value_its_sanitizer_cleaned(): void {
		$this->write_route(
			'get',
			'keys',
			'v1',
			'/keys',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'A key.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rules\\Sanitize( 'strtolower' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rule( check: [ self::class, 'is_free' ] )]\npublic string \$key;\n"
				. "public static function is_free( string \$value ): ?string { return 'victim-key' === \$value ? 'That key is taken.' : null; }\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'key' => \$this->key ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$request = new WP_REST_Request( 'GET', '/zestry-test/v1/keys' );
		$request->set_query_params( array( 'key' => 'Victim-Key' ) );
		$response = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertStringContainsString( 'That key is taken.', (string) wp_json_encode( $response->get_data() ) );
	}

	/**
	 * `5` and `05` differ as sent and are one number once cast. Distinct is
	 * about what handle() gets.
	 */
	public function test_distinct_refuses_items_that_are_the_same_once_cast(): void {
		$this->write_route(
			'get',
			'ids',
			'v1',
			'/ids',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\ListOf( 'int' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rules\\Distinct]\npublic array \$ids = array();\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): mixed { return array( 'ids' => \$this->ids ); }\n"
		);
		$this->boot_and_discover();

		$request = new WP_REST_Request( 'GET', '/zestry-test/v1/ids' );
		$request->set_query_params( array( 'ids' => '5,05' ) );
		$response = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( 400, $response->get_status(), (string) wp_json_encode( $response->get_data() ) );
		$this->assertStringContainsString( 'ids has the same item twice once cleaned.', (string) wp_json_encode( $response->get_data() ) );

		$distinct = new WP_REST_Request( 'GET', '/zestry-test/v1/ids' );
		$distinct->set_query_params( array( 'ids' => '5,6' ) );

		$this->assertSame( array( 'ids' => array( 5, 6 ) ), $GLOBALS['wp_rest_server']->dispatch( $distinct )->get_data() );
	}

	/**
	 * WordPress validates arguments before it asks permission_check(), and a
	 * rule's check() is the plugin's own code: run there, it would answer a
	 * caller who may not ask -- "that account is not yours" says it exists.
	 */
	public function test_a_rule_does_not_run_for_a_caller_who_is_refused(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets/{id}',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'A widget id.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rule( check: [ self::class, 'counted' ] )]\npublic int \$id;\n"
				. "public static function counted( \$value ): ?string { \$GLOBALS['zestry_rule_calls']++; return 'Not yours.'; }\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return false; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$GLOBALS['zestry_rule_calls'] = 0;
		$response                     = $GLOBALS['wp_rest_server']->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/42' ) );

		$this->assertContains( $response->get_status(), array( 401, 403 ) );
		$this->assertSame( 0, $GLOBALS['zestry_rule_calls'] );
		unset( $GLOBALS['zestry_rule_calls'] );
	}

	/**
	 * The type is still checked first, as WordPress does for every route: a
	 * malformed value is a 400 whoever sends it.
	 */
	public function test_a_value_of_the_wrong_type_is_refused_before_permission_check(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'How many.' )]\npublic int \$count;\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return false; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$request = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets' );
		$request->set_query_params( array( 'count' => 'abc' ) );

		$this->assertSame( 400, $GLOBALS['wp_rest_server']->dispatch( $request )->get_status() );
	}

	/**
	 * A shape `args()` states below a map's top level is part of its schema, so
	 * a wrong one is a 400 before the permission check, as a wrong type is. A
	 * rule's `check()` still waits for the permission check.
	 */
	public function test_a_stated_map_shape_is_refused_before_permission_check_and_rules_run_after(): void {
		$v = '\\Zestry\\WPToolkit\\Modules\\Validation\\';

		$this->write_route(
			'post',
			'skins',
			'v1',
			'/skins',
			"#[{$v}MapOf( 'string' ), {$v}Each( new {$v}Rule( check: array( '" . self::class . "', 'record_check' ) ) )]\npublic ?array \$skin = null;\n"
				. "public function args(): array { return array( 'skin' => array( 'properties' => array( 'name' => array( 'maxLength' => 10 ) ), 'required' => array( 'name' ), 'additionalProperties' => false ) ); }\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return \$GLOBALS['zestry_skin_allowed']; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( \$this->skin ); }"
		);
		$this->boot_and_discover();

		$send = static function ( string $body ): \WP_REST_Response {
			$request = new WP_REST_Request( 'POST', '/zestry-test/v1/skins' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( $body );

			return rest_ensure_response( $GLOBALS['wp_rest_server']->dispatch( $request ) );
		};

		$GLOBALS['zestry_skin_allowed'] = false;
		self::$checked                  = array();

		foreach ( array( '{"skin":{"name":"Dark","foo":"x"}}', '{"skin":{"title":"x"}}', '{"skin":{"name":"far too long a name"}}', '{"skin":{"name":5}}' ) as $wrong ) {
			$response = $send( $wrong );

			$this->assertSame( 400, $response->get_status(), $wrong . ' is refused before the permission check.' );
			$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
		}

		$refused = $send( '{"skin":{"name":"Dark"}}' );

		$this->assertSame( 401, $refused->get_status(), 'A right shape reaches the permission check.' );
		$this->assertSame( 'rest_forbidden', $refused->get_data()['code'] );
		$this->assertSame( array(), self::$checked, 'No rule ran for a caller who was not allowed in.' );

		$GLOBALS['zestry_skin_allowed'] = true;

		$response = $send( '{"skin":{"name":"Dark"}}' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'name' => 'Dark' ), $response->get_data() );
		$this->assertSame( array( 'Dark' ), self::$checked, 'The rule ran once the caller was allowed in.' );

		unset( $GLOBALS['zestry_skin_allowed'] );
	}

	/**
	 * A key its Keys rule cleans is matched as cleaned on a route too, where
	 * the schema is checked before anything is cleaned: `Speed` is held to
	 * what `speed` states, is not an unknown key, and counts as present.
	 */
	public function test_a_route_matches_a_map_key_once_cleaned(): void {
		$v = '\\Zestry\\WPToolkit\\Modules\\Validation\\';

		$this->write_contents_route(
			"#[{$v}MapOf( 'int' ), {$v}Keys( new {$v}Rules\\Sanitize( 'strtolower' ) )]\npublic ?array \$scores = null;\n"
				. "public function args(): array { return array( 'scores' => array( 'properties' => array( 'speed' => array( 'maximum' => 5 ) ), 'required' => array( 'speed' ), 'additionalProperties' => false ) ); }",
			'',
			'$this->scores'
		);
		$this->boot_and_discover();

		$allowed = $this->post_contents( '{"scores":{"Speed":3}}' );

		$this->assertSame( 200, $allowed->get_status() );
		$this->assertSame( array( 'speed' => 3 ), $allowed->get_data() );

		foreach ( array( '{"scores":{"Speed":7}}' => 'scores.Speed', '{"scores":{"Speed":3,"Other":1}}' => 'scores.Other', '{"scores":{"Pace":1}}' => 'scores.Pace' ) as $body => $where ) {
			$refused = $this->post_contents( $body );

			$this->assertSame( 400, $refused->get_status(), $body );
			$this->assertSame( 'rest_invalid_param', $refused->get_data()['code'], $body );
			$this->assertStringContainsString( $where, (string) wp_json_encode( $refused->get_data()['data'] ), $body );
		}
	}

	/**
	 * A key a map's `required` names but its `properties` do not describe is
	 * published as required, holding what any other key may, as it is enforced.
	 */
	public function test_a_required_map_key_nothing_describes_is_published(): void {
		$v = '\\Zestry\\WPToolkit\\Modules\\Validation\\';

		$this->write_contents_route(
			"#[{$v}MapOf( 'string' )]\npublic ?array \$skin = null;\n"
				. "public function args(): array { return array( 'skin' => array( 'properties' => array( 'title' => array( 'maxLength' => 20 ) ), 'required' => array( 'name' ) ) ); }",
			'',
			'$this->skin'
		);
		$this->boot_and_discover();

		$published = $GLOBALS['wp_rest_server']->get_routes()['/zestry-test/v1/contents'][0]['args']['skin'];

		$this->assertSame(
			array(
				'type'     => 'string',
				'required' => true,
			),
			$published['properties']['name']
		);
		$this->assertArrayNotHasKey( 'required', $published['properties']['title'] );
		$this->assertArrayNotHasKey( 'required', $published, 'The parameter itself stays optional.' );

		$this->assertSame( 400, $this->post_contents( '{"skin":{"title":"x"}}' )->get_status(), 'And it is still enforced.' );
		$this->assertSame( 200, $this->post_contents( '{"skin":{"name":"Dark"}}' )->get_status() );
	}

	/**
	 * A map stating only a `required` list publishes each name as a required
	 * key, and the parameter itself stays optional: left as a list on the
	 * parameter, WordPress's route index read it as a required one.
	 */
	public function test_a_map_stating_only_required_keys_stays_an_optional_parameter(): void {
		$v = '\\Zestry\\WPToolkit\\Modules\\Validation\\';

		$this->write_contents_route(
			"#[{$v}MapOf( 'string' )]\npublic ?array \$meta = null;\n"
				. "public function args(): array { return array( 'meta' => array( 'required' => array( 'name' ) ) ); }",
			'',
			'$this->meta'
		);
		$this->boot_and_discover();

		$server    = $GLOBALS['wp_rest_server'];
		$published = $server->get_routes()['/zestry-test/v1/contents'][0]['args']['meta'];

		$this->assertArrayNotHasKey( 'required', $published );
		$this->assertSame(
			array(
				'type'     => 'string',
				'required' => true,
			),
			$published['properties']['name']
		);
		$this->assertFalse( $server->get_data_for_route( '/zestry-test/v1/contents', $server->get_routes()['/zestry-test/v1/contents'] )['endpoints'][0]['args']['meta']['required'] );

		$this->assertSame( 200, $this->post_contents( '{}' )->get_status(), 'The parameter is optional.' );
		$this->assertSame( 400, $this->post_contents( '{"meta":{}}' )->get_status(), 'A sent map still needs its key.' );
		$this->assertSame( 200, $this->post_contents( '{"meta":{"name":"x"}}' )->get_status() );
	}

	/**
	 * A default its own stated schema refuses would fail every request that
	 * leaves the parameter out, since WordPress checks a default as if it were
	 * sent. In debug mode that is said once, as the route registers.
	 */
	public function test_a_default_its_stated_schema_refuses_throws_as_the_route_registers(): void {
		$this->write_meta_route_defaulting_to_an_empty_map();

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( '$meta has a default its own schema refuses, so every request that leaves meta out is refused: meta.name is required.' );

		$this->boot_and_discover();
	}

	/**
	 * The default is held to both passes a route makes: a map whose key rule
	 * cleans is checked against `required` only in the build, which would
	 * refuse every request leaving it out.
	 */
	public function test_a_default_a_cleaned_map_requires_more_of_throws_as_the_route_registers(): void {
		$v = '\\Zestry\\WPToolkit\\Modules\\Validation\\';

		$this->write_contents_route(
			"#[{$v}MapOf( 'int' ), {$v}Keys( new {$v}Rules\\Sanitize( 'strtolower' ) )]\npublic array \$scores = array();\n"
				. "public function args(): array { return array( 'scores' => array( 'required' => array( 'speed' ) ) ); }"
		);

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( '$scores has a default its own schema refuses, so every request that leaves scores out is refused: scores.speed is required.' );

		$this->boot_and_discover();
	}

	/**
	 * Out of debug mode nothing throws, and WordPress refuses each such
	 * request itself: nothing is let through.
	 */
	public function test_a_default_its_stated_schema_refuses_is_still_refused_out_of_debug(): void {
		$this->turn_off_plugin_debug();
		$this->write_meta_route_defaulting_to_an_empty_map();
		$this->boot_and_discover();

		$this->assertSame( 400, $this->post_contents( '{}' )->get_status() );
		$this->assertSame( 200, $this->post_contents( '{"meta":{"name":"x"}}' )->get_status() );
	}

	/**
	 * A token matches what its property can hold, so one path can carry an id
	 * route and a slug route, and a URL reaches the one whose type fits. Every
	 * URL used to reach the first, which refused a slug as no integer.
	 */
	public function test_a_token_matches_what_its_property_can_hold(): void {
		if ( ! enum_exists( 'ZestryRouteShelf', false ) ) {
			eval( "enum ZestryRouteShelf: string { case Top = 'top'; case Bottom = 'bottom'; }" );
		}

		$this->write_route(
			'get',
			'by-id',
			'v1',
			'/widgets/{id}',
			"#[Property( 'An id.' )]\npublic int \$id;\n" . $this->open_get_returning( "array( 'by' => 'id', 'value' => \$this->id )" )
		);
		$this->write_route(
			'get',
			'by-shelf',
			'v1',
			'/widgets/{shelf}',
			"#[Property( 'A shelf.' )]\npublic \\ZestryRouteShelf \$shelf;\n" . $this->open_get_returning( "array( 'by' => 'shelf', 'value' => \$this->shelf->value )" )
		);
		$this->write_route(
			'get',
			'by-slug',
			'v1',
			'/widgets/{slug}',
			"#[Property( 'A slug.' )]\npublic string \$slug;\n" . $this->open_get_returning( "array( 'by' => 'slug', 'value' => \$this->slug )" )
		);
		$this->boot_and_discover();

		$server = $GLOBALS['wp_rest_server'];

		$this->assertSame( array( 'by' => 'id', 'value' => 42 ), $server->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/42' ) )->get_data() );
		$this->assertSame( array( 'by' => 'shelf', 'value' => 'top' ), $server->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/top' ) )->get_data() );
		$this->assertSame( array( 'by' => 'slug', 'value' => 'blue-ones' ), $server->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/blue-ones' ) )->get_data() );
	}

	/**
	 * WordPress gives a request to the first route that fits, and an open token
	 * fits a number too. The slug route's file sorts first here, so only the
	 * order the module registers in keeps a number from reaching it.
	 */
	public function test_a_narrower_route_wins_whatever_its_file_is_called(): void {
		$this->write_route(
			'get',
			'a-by-slug',
			'v1',
			'/widgets/{slug}',
			"#[Property( 'A slug.' )]\npublic string \$slug;\n" . $this->open_get_returning( "array( 'by' => 'slug' )" )
		);
		$this->write_route(
			'get',
			'b-by-id',
			'v1',
			'/widgets/{id}',
			"#[Property( 'An id.' )]\npublic int \$id;\n" . $this->open_get_returning( "array( 'by' => 'id' )" )
		);
		$this->boot_and_discover();

		$server = $GLOBALS['wp_rest_server'];

		$this->assertSame( array( 'by' => 'id' ), $server->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/42' ) )->get_data() );
		$this->assertSame( array( 'by' => 'slug' ), $server->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/blue-ones' ) )->get_data() );
	}

	/**
	 * A path segment and a query string always arrive as text, and a check
	 * typed `int` used to end the request on a TypeError -- the toolkit's own
	 * example did, for every caller.
	 */
	public function test_a_rule_typed_int_gets_a_number_from_the_url(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets/{id}',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'A widget id.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rule( check: [ self::class, 'is_even' ] )]\npublic int \$id;\n"
				. "public static function is_even( int \$value ): ?string { return 0 === \$value % 2 ? null : 'Must be even.'; }\n"
				. $this->open_get_returning_id()
		);
		$this->boot_and_discover();

		$even = $GLOBALS['wp_rest_server']->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/42' ) );
		$odd  = $GLOBALS['wp_rest_server']->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/43' ) );

		$this->assertSame( array( 'id' => 42 ), $even->get_data() );
		$this->assertSame( 400, $odd->get_status() );
	}

	/**
	 * The rules wait until the caller is allowed in, and still run inside out:
	 * an item that fails its rule is reported, and the rule on the list holding
	 * it never runs.
	 */
	public function test_a_held_rule_that_fails_skips_the_rules_around_it(): void {
		$v = '\\Zestry\\WPToolkit\\Modules\\Validation\\';

		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets',
			"#[{$v}Property( 'Widget ids.' ), {$v}ListOf( 'int' ), {$v}Each( new {$v}Rule( check: [ self::class, 'positive' ] ) ), {$v}Rule( check: [ self::class, 'whole' ] )]\npublic array \$ids;\n"
				. "public static function positive( int \$value ): ?string { return \$value > 0 ? null : 'Must be positive.'; }\n"
				. "public static function whole( array \$value ): ?string { \$GLOBALS['zestry_whole_ran'] = true; return null; }\n"
				. $this->open_get()
		);
		$this->boot_and_discover();

		$GLOBALS['zestry_whole_ran'] = false;

		$request = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets' );
		$request->set_query_params( array( 'ids' => '1,-2' ) );
		$response = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertArrayHasKey( 'ids[1]', $response->get_data()['data']['details']['ids']['data']['errors'] ?? array() );
		$this->assertFalse( $GLOBALS['zestry_whole_ran'] );
		unset( $GLOBALS['zestry_whole_ran'] );
	}

	/**
	 * permission_check() decides on the values handle() acts on. `$request`
	 * keeps a list sent as `1,2` as that string, so a check looping over it
	 * would vouch for nothing while handle() went on to act on both.
	 */
	public function test_permission_check_sees_the_values_handle_acts_on(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Widget ids.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\ListOf( 'int' )]\npublic array \$ids;\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { \$GLOBALS['zestry_seen'] = \$this->ids; return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'ids' => \$this->ids ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$request = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets' );
		$request->set_query_params( array( 'ids' => '1,2' ) );
		$response = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( array( 1, 2 ), $GLOBALS['zestry_seen'] );
		$this->assertSame( array( 'ids' => array( 1, 2 ) ), $response->get_data() );
		unset( $GLOBALS['zestry_seen'] );
	}

	/**
	 * Security and logging plugins wrap a route's permission callback through
	 * `rest_endpoints`. The route is still the one WordPress validated the
	 * request for, so its permission check sees the cleaned values handle()
	 * acts on, not a second, partial build.
	 */
	public function test_a_wrapped_permission_callback_still_sees_the_cleaned_values(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets',
			"#[Property( 'A name.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rule( sanitize: 'strtolower' )]\npublic string \$name = '';\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { \$GLOBALS['zestry_seen'] = \$this->name; return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'name' => \$this->name ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);

		$wrap = static function ( array $endpoints ): array {
			foreach ( $endpoints['/zestry-test/v1/widgets'] ?? array() as $index => $handler ) {
				if ( ! is_array( $handler ) || ! isset( $handler['permission_callback'] ) ) {
					continue;
				}

				$inner = $handler['permission_callback'];

				$endpoints['/zestry-test/v1/widgets'][ $index ]['permission_callback'] = static function ( $request ) use ( $inner ) {
					return $inner( $request );
				};
			}

			return $endpoints;
		};
		add_filter( 'rest_endpoints', $wrap );

		try {
			$this->boot_and_discover();

			$request = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets' );
			$request->set_query_params( array( 'name' => 'ABC' ) );
			$response = $GLOBALS['wp_rest_server']->dispatch( $request );
		} finally {
			remove_filter( 'rest_endpoints', $wrap );
		}

		$this->assertSame( 'abc', $GLOBALS['zestry_seen'] );
		$this->assertSame( array( 'name' => 'abc' ), $response->get_data() );
		unset( $GLOBALS['zestry_seen'] );
	}

	/**
	 * Answering one method, WordPress asks every handler on the path for the
	 * `Allow` header, with values it validated for none of the others. One that
	 * is no date used to be built anyway, and the exception was a 500 anyone
	 * could cause.
	 */
	public function test_the_allow_header_checks_what_another_handler_was_sent(): void {
		$this->write_route( 'get', 'widgets-get', 'v1', '/widgets', $this->open_get() );
		$this->write_route(
			'post',
			'widgets-post',
			'v1',
			'/widgets',
			"#[Property( 'When.' )]\npublic \\DateTimeImmutable \$when;\n" . $this->open_get()
		);
		$this->boot_and_discover();

		$this->assertSame( 'GET', $this->get_allow_header( 'GET', '/zestry-test/v1/widgets', array( 'when' => 'nope' ) ) );
		$this->assertSame( 'GET, POST', $this->get_allow_header( 'GET', '/zestry-test/v1/widgets', array( 'when' => '2026-12-15T10:00:00' ) ) );
	}

	/**
	 * Asking another handler for the `Allow` header runs none of its rules'
	 * code: the request is not one it answers, so a sanitizer there could only
	 * ever expose something -- or, as this one does, throw.
	 */
	public function test_the_allow_header_runs_no_sanitizer_of_another_handler(): void {
		$v = '\\Zestry\\WPToolkit\\Modules\\Validation\\';

		$this->write_route( 'get', 'widgets-get', 'v1', '/widgets', $this->open_get() );
		$this->write_route(
			'post',
			'widgets-post',
			'v1',
			'/widgets',
			"#[Property( 'A name.' ), {$v}Rule( sanitize: [ self::class, 'explode' ] )]\npublic string \$name = '';\n"
				. "public static function explode( string \$value ): string { throw new \\RuntimeException( 'Ran.' ); }\n"
				. $this->open_get()
		);
		$this->boot_and_discover();

		$this->assertSame( 'GET, POST', $this->get_allow_header( 'GET', '/zestry-test/v1/widgets', array( 'name' => 'x' ) ) );
	}

	/**
	 * The handler WordPress matched runs its sanitizer once: WordPress's own
	 * check of each parameter is the schema alone, so nothing of the plugin's
	 * runs there to be thrown away.
	 */
	public function test_a_sanitizer_runs_once_per_request(): void {
		$v = '\\Zestry\\WPToolkit\\Modules\\Validation\\';

		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets',
			"#[Property( 'A name.' ), {$v}Rule( sanitize: [ self::class, 'counted' ] )]\npublic string \$name = '';\n"
				. "public static function counted( string \$value ): string { \$GLOBALS['zestry_sanitized']++; return \$value; }\n"
				. $this->open_get()
		);
		$this->boot_and_discover();

		$GLOBALS['zestry_sanitized'] = 0;
		$this->get_allow_header( 'GET', '/zestry-test/v1/widgets', array( 'name' => 'x' ) );
		$sanitized = $GLOBALS['zestry_sanitized'];
		unset( $GLOBALS['zestry_sanitized'] );

		$this->assertSame( 1, $sanitized );
	}

	/**
	 * A value a rule refuses is reported as WordPress reports one the schema
	 * refuses, so a client reads one shape whichever refused it.
	 */
	public function test_a_rule_refuses_in_the_shape_wordpress_refuses_in(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets/{id}',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'A widget id.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rule( schema: [ 'minimum' => 1 ], check: [ self::class, 'is_even' ] )]\npublic int \$id;\n"
				. "public static function is_even( int \$value ): ?string { return 0 === \$value % 2 ? null : 'Must be even.'; }\n"
				. $this->open_get_returning_id()
		);
		$this->boot_and_discover();

		$by_schema = $GLOBALS['wp_rest_server']->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/0' ) )->get_data();
		$by_rule   = $GLOBALS['wp_rest_server']->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/3' ) )->get_data();

		$this->assertSame( 'rest_invalid_param', $by_rule['code'] );
		$this->assertSame( $by_schema['message'], $by_rule['message'] );
		$this->assertSame( array( 'id' => 'id: Must be even.' ), $by_rule['data']['params'] );
		$this->assertSame( array( 'status', 'params', 'details' ), array_keys( $by_schema['data'] ) );
		$this->assertSame( array_keys( $by_schema['data'] ), array_keys( $by_rule['data'] ) );
		$this->assertSame( array_keys( $by_schema['data']['details']['id'] ), array_keys( $by_rule['data']['details']['id'] ) );
	}

	/**
	 * Which value reaches a rule is the caller's choice, so a rule whose
	 * callback cannot take it refuses the value, at its place, as a 400 --
	 * never a 500 the caller can cause. The developer hears which rule.
	 *
	 * @dataProvider provide_rule_methods
	 *
	 * @param string $method Which part of the rule cannot take the value: check or sanitize.
	 */
	public function test_a_rule_that_cannot_take_the_value_refuses_it( string $method ): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets/{id}',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'A widget id.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rule( {$method}: [ self::class, 'listed' ] )]\npublic int \$id;\n"
				. "public static function listed( array \$value ): mixed { return \$value; }\n"
				. $this->open_get_returning_id()
		);
		$this->boot_and_discover();

		$this->setExpectedIncorrectUsage( \Zestry\WPToolkit\Modules\Validation\Rule::class . '::' . $method );

		$response = $GLOBALS['wp_rest_server']->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/42' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array( 'id' ), array_keys( $response->get_data()['data']['params'] ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provide_rule_methods(): array {
		return array(
			'check'    => array( 'check' ),
			'sanitize' => array( 'sanitize' ),
		);
	}

	/**
	 * WordPress checks the value get_param() finds, which skips a null and
	 * takes the next source down. A null in a JSON body used to hide the
	 * checked value from the build, leaving a required property unset, and
	 * reading it was a fatal error anyone could cause before authorization.
	 */
	public function test_a_null_in_the_body_does_not_hide_the_checked_value(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets/{id}',
			"#[Property( 'A widget id.' )]\npublic int \$id;\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return 5 === \$this->id; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'id' => \$this->id ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$request = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/5' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( '{"id":null}' );

		$response = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'id' => 5 ), $response->get_data() );
	}

	/**
	 * A request is built once while it stays the same. One whose parameters
	 * change before it is dispatched again is built again, so the permission
	 * check and handle() both see what it now carries.
	 */
	public function test_a_request_dispatched_again_after_a_change_is_built_again(): void {
		$this->write_route(
			'post',
			'items',
			'v1',
			'/items',
			"#[Property( 'An id.' )]\npublic int \$id;\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { \$GLOBALS['zestry_seen'][] = \$this->id; return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'id' => \$this->id ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$GLOBALS['zestry_seen'] = array();
		$request                = new WP_REST_Request( 'POST', '/zestry-test/v1/items' );
		$request->set_param( 'id', 1 );
		$GLOBALS['wp_rest_server']->dispatch( $request );
		$request->set_param( 'id', 2 );
		$second = $GLOBALS['wp_rest_server']->dispatch( $request )->get_data();
		$seen   = $GLOBALS['zestry_seen'];
		unset( $GLOBALS['zestry_seen'] );

		$this->assertSame( array( 'id' => 2 ), $second );
		$this->assertSame( array( 1, 2 ), $seen );
	}

	/**
	 * A GET or an OPTIONS request never carries what a POST on the same path
	 * requires, and that says nothing about whether the caller may POST: the
	 * block editor reads `Allow` to decide whether a user can create. A check
	 * that reads such a field leaves its method out rather than failing.
	 */
	public function test_the_allow_header_lists_a_method_whose_required_fields_were_not_sent(): void {
		$this->write_route( 'get', 'widgets-get', 'v1', '/widgets', $this->open_get() );
		$this->write_route( 'post', 'widgets-post', 'v1', '/widgets', "#[Property( 'A name.' )]\npublic string \$name;\n" . $this->open_get() );
		$this->write_route(
			'delete',
			'widgets-delete',
			'v1',
			'/widgets',
			"#[Property( 'A reason.' )]\npublic string \$reason;\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return '' !== \$this->reason; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( null, 204 ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$this->assertSame( 'GET, POST', $this->get_allow_header( 'GET', '/zestry-test/v1/widgets', array() ) );

		$options  = new WP_REST_Request( 'OPTIONS', '/zestry-test/v1/widgets' );
		$response = apply_filters( 'rest_post_dispatch', rest_ensure_response( $GLOBALS['wp_rest_server']->dispatch( $options ) ), $GLOBALS['wp_rest_server'], $options );

		$this->assertSame( 'GET, POST', $response->get_headers()['Allow'] ?? null );
	}

	/**
	 * A request built in PHP may carry a parameter that cannot be serialized.
	 * It is still answered, rather than ending on the key the toolkit keeps
	 * its values under.
	 */
	public function test_a_request_carrying_a_closure_is_answered(): void {
		$this->write_route( 'get', 'widgets', 'v1', '/widgets', $this->open_get() );
		$this->boot_and_discover();

		$request = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets' );
		$request->set_param( 'callback', static function () {} );

		$this->assertSame( 200, $GLOBALS['wp_rest_server']->dispatch( $request )->get_status() );
	}

	/**
	 * WordPress names the matched route on a response refusing its parameters
	 * too, so the `Allow` header reaches the very handler whose values were
	 * just refused.
	 */
	public function test_the_allow_header_checks_what_a_refused_request_sent(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets',
			"#[Property( 'When.' )]\npublic \\DateTimeImmutable \$when;\n" . $this->open_get()
		);
		$this->boot_and_discover();

		$request  = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets' );
		$request->set_query_params( array( 'when' => 'nope' ) );
		$response = apply_filters( 'rest_post_dispatch', $GLOBALS['wp_rest_server']->dispatch( $request ), $GLOBALS['wp_rest_server'], $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertArrayNotHasKey( 'Allow', $response->get_headers() );
	}

	public function test_an_argument_with_no_default_rejects_a_missing_value_before_handle_runs(): void {
		$this->write_route(
			'post',
			'widgets',
			'v1',
			'/widgets',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'The widget name.' )]\npublic string \$name;\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { \$GLOBALS['zestry_handle_ran'] = true; return new WP_REST_Response( [] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$GLOBALS['zestry_handle_ran'] = false;
		$request                   = new WP_REST_Request( 'POST', '/zestry-test/v1/widgets' );
		$response                  = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertFalse( $GLOBALS['zestry_handle_ran'], 'handle() did not run when a required argument was missing.' );
		unset( $GLOBALS['zestry_handle_ran'] );
	}

	public function test_a_property_bound_to_a_pattern_token_is_required_even_with_a_default(): void {
		// A URL token is required whatever the property declares.
		$this->write_route( 'get', 'widgets', 'v1', '/widgets/{id}', $this->bound_id() . $this->open_get() );
		$this->write_route(
			'post',
			'gizmos',
			'v1',
			'/gizmos',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'A gizmo name.' )]\npublic string \$name = '';\n" . $this->open_get()
		);

		$this->boot_and_discover();

		$routes = $GLOBALS['wp_rest_server']->get_routes();

		$this->assertTrue(
			$routes['/zestry-test/v1/widgets/(?P<id>[^/]+)'][0]['args']['id']['required'],
			'a property bound to a {id} pattern token is required even though it has a default.'
		);
		$this->assertArrayNotHasKey(
			'required',
			$routes['/zestry-test/v1/gizmos'][0]['args']['name'],
			'a body-bound property with a default is not marked required.'
		);
	}

	/**
	 * `__()` cannot go inside an attribute, and a route's descriptions are
	 * published — a client reads them back with an `OPTIONS` request. args() is
	 * where that sentence gets finished, and stating one part of an argument must
	 * leave the rest of the declaration standing.
	 */
	public function test_args_states_what_the_attribute_could_not_hold(): void {
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets/{id}',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'The widget to return.' )]\npublic int \$id;\n"
				. "#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'How to sort.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rules\\OneOf( 'date', 'title', 'slug' )]\n"
				. "public string \$order_by = 'date';\n"
				. "public function args(): array {\n"
				. "    return array(\n"
				. "        'id'       => array( 'description' => 'Widgetul cerut.' ),\n"
				. "        'order_by' => array( 'enum' => array( 'date' ) ),\n"
				. "    );\n"
				. "}\n"
				. $this->open_get_returning_id()
		);
		$this->boot_and_discover();

		$args = $GLOBALS['wp_rest_server']->get_routes()['/zestry-test/v1/widgets/(?P<id>-?\d+)'][0]['args'];

		$this->assertSame( 'Widgetul cerut.', $args['id']['description'] );
		$this->assertSame( 'integer', $args['id']['type'], 'The declaration still says the type.' );
		$this->assertTrue( $args['id']['required'], 'And a URL token is still required.' );
		$this->assertSame( array( 'date' ), $args['order_by']['enum'], 'A list is taken whole.' );
		$this->assertSame( 'date', $args['order_by']['default'], 'The rest of that argument is left alone.' );

		$request  = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/42' );
		$response = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( array( 'id' => 42 ), $response->get_data(), 'And the value still binds.' );
	}

	/**
	 * A name args() describes but no property declares is still a parameter
	 * WordPress validates — it simply binds nowhere, so the route reads it off
	 * the request.
	 */
	public function test_args_may_describe_a_parameter_no_property_declares(): void {
		$this->write_route(
			'get',
			'gizmos',
			'v1',
			'/gizmos',
			"public function args(): array { return array( 'page' => array( 'type' => 'integer', 'minimum' => 1 ) ); }\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'page' => \$request->get_param( 'page' ) ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$this->assertSame(
			1,
			$GLOBALS['wp_rest_server']->get_routes()['/zestry-test/v1/gizmos'][0]['args']['page']['minimum']
		);

		$request = new WP_REST_Request( 'GET', '/zestry-test/v1/gizmos' );
		$request->set_query_params( array( 'page' => '0' ) );

		$this->assertGreaterThanOrEqual(
			400,
			$GLOBALS['wp_rest_server']->dispatch( $request )->get_status(),
			'WordPress enforces it like any other arg.'
		);
	}

	/**
	 * WordPress skips its own schema check once an arg has a sanitize_callback.
	 * An undeclared arg is still checked against what it states.
	 */
	public function test_an_undeclared_parameter_is_checked_beside_its_own_sanitize_callback(): void {
		$this->write_route(
			'get',
			'gadgets',
			'v1',
			'/gadgets',
			"public function args(): array {\n"
				. "    return array(\n"
				. "        'page' => array( 'type' => 'integer', 'minimum' => 1, 'sanitize_callback' => 'absint' ),\n"
				. "        'note' => array( 'description' => 'Anything.', 'sanitize_callback' => 'sanitize_text_field' ),\n"
				. "    );\n"
				. "}\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): mixed { return array( 'page' => \$request->get_param( 'page' ), 'note' => \$request->get_param( 'note' ) ); }\n"
		);
		$this->boot_and_discover();

		$args = $GLOBALS['wp_rest_server']->get_routes()['/zestry-test/v1/gadgets'][0]['args'];

		$this->assertArrayNotHasKey( 'validate_callback', $args['note'], 'With no type there is nothing to check against.' );

		$refused = new WP_REST_Request( 'GET', '/zestry-test/v1/gadgets' );
		$refused->set_query_params( array( 'page' => '0' ) );

		$this->assertSame( 400, $GLOBALS['wp_rest_server']->dispatch( $refused )->get_status() );

		$accepted = new WP_REST_Request( 'GET', '/zestry-test/v1/gadgets' );
		$accepted->set_query_params(
			array(
				'page' => '3',
				'note' => ' hi ',
			)
		);

		$this->assertSame(
			array(
				'page' => 3,
				'note' => 'hi',
			),
			$GLOBALS['wp_rest_server']->dispatch( $accepted )->get_data()
		);
	}

	/**
	 * A validate_callback of the route's own replaces the schema check.
	 */
	public function test_an_undeclared_parameter_keeps_its_own_validate_callback(): void {
		$this->write_route(
			'get',
			'doohickeys',
			'v1',
			'/doohickeys',
			"public function args(): array { return array( 'page' => array( 'type' => 'integer', 'minimum' => 1, 'validate_callback' => '__return_true', 'sanitize_callback' => 'absint' ) ); }\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): mixed { return array( 'page' => \$request->get_param( 'page' ) ); }\n"
		);
		$this->boot_and_discover();

		$request = new WP_REST_Request( 'GET', '/zestry-test/v1/doohickeys' );
		$request->set_query_params( array( 'page' => '0' ) );

		$this->assertSame( array( 'page' => 0 ), $GLOBALS['wp_rest_server']->dispatch( $request )->get_data() );
	}

	public function test_a_string_builtin_callable_is_passed_directly_without_argument_count_error(): void {
		// 'is_numeric' and 'absint' each declare exactly one parameter --
		// RestApi must forward only the value, not WordPress's full 3-tuple.
		$this->write_route(
			'get',
			'widgets',
			'v1',
			'/widgets/{id}',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'A widget id.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rule( check: 'is_numeric' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rules\\Sanitize( 'absint' )]\npublic int \$id;\n" . $this->open_get_returning_id()
		);
		$this->boot_and_discover();

		$request  = new WP_REST_Request( 'GET', '/zestry-test/v1/widgets/42' );
		$response = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'id' => 42 ), $response->get_data() );
	}

	public function test_an_uploaded_file_is_bound_from_the_request(): void {
		$this->write_route(
			'post',
			'uploads',
			'v1',
			'/uploads',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'The image to attach.' )]\npublic \\Zestry\\WPToolkit\\Modules\\Request\\UploadedFile \$image;\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'name' => \$this->image->name, 'ok' => \$this->image->is_ok() ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$request = new WP_REST_Request( 'POST', '/zestry-test/v1/uploads' );
		$request->set_file_params(
			array(
				'image' => array(
					'name'     => 'logo.png',
					'type'     => 'image/png',
					'tmp_name' => '/tmp/php123',
					'error'    => UPLOAD_ERR_OK,
					'size'     => 1024,
				),
			)
		);

		$response = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );

		// No test can produce a file PHP really received, so under WordPress's
		// PHPUnit bootstrap (DIR_TESTDATA, as in core's attachments controller)
		// the entry is taken as sent. The is_uploaded_file() guard a forged upload
		// meets outside a test is not reachable from here.
		$this->assertSame( array( 'name' => 'logo.png', 'ok' => true ), $response->get_data() );
	}

	/**
	 * An upload is read from the uploads alone. A parameter of the same name,
	 * shaped like an upload and pointing at a file on the server, is not one;
	 * sent as plain text it is not a fatal error before the permission check.
	 */
	public function test_a_parameter_cannot_stand_in_for_an_upload(): void {
		$this->write_route(
			'post',
			'uploads',
			'v1',
			'/uploads',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'The image, if any.' )]\npublic ?\\Zestry\\WPToolkit\\Modules\\Request\\UploadedFile \$image = null;\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'image' => null === \$this->image ? null : \$this->image->tmp_name ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		foreach ( array( '{"image":{"name":"x.php","type":"text/plain","tmp_name":"' . ABSPATH . 'wp-config.php","error":0,"size":1}}', '{"image":"text"}' ) as $body ) {
			$request = new WP_REST_Request( 'POST', '/zestry-test/v1/uploads' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( $body );

			$response = rest_ensure_response( $GLOBALS['wp_rest_server']->dispatch( $request ) );

			$this->assertSame( 200, $response->get_status(), $body );
			$this->assertSame( array( 'image' => null ), $response->get_data(), $body );
		}
	}

	/**
	 * WordPress cannot check this one: an upload is not a parameter, so nothing
	 * in `args` could have declared it required.
	 */
	public function test_a_missing_required_file_is_refused_before_handle_runs(): void {
		$this->write_route(
			'post',
			'uploads',
			'v1',
			'/uploads',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'The image to attach.' )]\npublic \\Zestry\\WPToolkit\\Modules\\Request\\UploadedFile \$image;\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { \$GLOBALS['zestry_handle_ran'] = true; return new WP_REST_Response( [] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$GLOBALS['zestry_handle_ran'] = false;
		$response                  = $GLOBALS['wp_rest_server']->dispatch( new WP_REST_Request( 'POST', '/zestry-test/v1/uploads' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_missing_callback_param', $response->get_data()['code'] );
		$this->assertFalse( $GLOBALS['zestry_handle_ran'] );
		unset( $GLOBALS['zestry_handle_ran'] );
	}

	/**
	 * A `schema:` key is not decoration: WordPress enforces every keyword it
	 * recognises, and a pattern is checked before handle() runs.
	 */
	public function test_a_schema_pattern_is_enforced_on_a_route(): void {
		$this->write_route(
			'get',
			'shipping',
			'v1',
			'/shipping',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Two-letter country code.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rules\\Pattern( '^[A-Z]{2}\$' )]\n"
				. "public string \$country = 'GB';\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { \$GLOBALS['zestry_handle_ran'] = true; return new WP_REST_Response( [ 'country' => \$this->country ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$this->assertSame(
			'^[A-Z]{2}$',
			$GLOBALS['wp_rest_server']->get_routes()['/zestry-test/v1/shipping'][0]['args']['country']['pattern'],
			'The pattern reaches the published args, so a client can read it.'
		);

		$GLOBALS['zestry_handle_ran'] = false;

		$refused = new WP_REST_Request( 'GET', '/zestry-test/v1/shipping' );
		$refused->set_param( 'country', 'gb' );
		$response = $GLOBALS['wp_rest_server']->dispatch( $refused );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
		$this->assertFalse( $GLOBALS['zestry_handle_ran'], 'handle() did not run.' );

		$accepted = new WP_REST_Request( 'GET', '/zestry-test/v1/shipping' );
		$accepted->set_param( 'country', 'FR' );

		$this->assertSame( array( 'country' => 'FR' ), $GLOBALS['wp_rest_server']->dispatch( $accepted )->get_data() );

		unset( $GLOBALS['zestry_handle_ran'] );
	}

	/**
	 * The schema is still checked when an argument declares only a sanitizer,
	 * which is the case where declaring one takes the check away.
	 */
	public function test_a_schema_is_still_enforced_alongside_a_sanitize_callback(): void {
		$this->write_route(
			'get',
			'shipping',
			'v1',
			'/shipping',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Country code.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rules\\Sanitize( 'strtoupper' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rules\\Pattern( '^[A-Za-z]{2}\$' )]\n"
				. "public string \$country = 'GB';\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'country' => \$this->country ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$refused = new WP_REST_Request( 'GET', '/zestry-test/v1/shipping' );
		$refused->set_param( 'country', 'britain' );

		$this->assertSame( 400, $GLOBALS['wp_rest_server']->dispatch( $refused )->get_status() );

		$accepted = new WP_REST_Request( 'GET', '/zestry-test/v1/shipping' );
		$accepted->set_param( 'country', 'fr' );

		$this->assertSame(
			array( 'country' => 'FR' ),
			$GLOBALS['wp_rest_server']->dispatch( $accepted )->get_data(),
			'And the sanitizer still ran.'
		);
	}

	public function test_an_open_object_argument_is_bound_from_a_json_body(): void {
		$this->write_route(
			'post',
			'settings',
			'v1',
			'/settings',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Whatever the caller keeps here.' )]\npublic \\stdClass \$params;\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'colour' => \$this->params->colour, 'deep' => \$this->params->nested->level ] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$this->assertSame(
			'object',
			$GLOBALS['wp_rest_server']->get_routes()['/zestry-test/v1/settings'][0]['args']['params']['type']
		);

		$request = new WP_REST_Request( 'POST', '/zestry-test/v1/settings' );
		$request->set_body_params(
			array(
				'params' => array(
					'colour' => 'blue',
					'nested' => array( 'level' => 'deep' ),
				),
			)
		);

		$response = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'colour' => 'blue', 'deep' => 'deep' ), $response->get_data() );
	}

	public function test_schema_is_published_only_when_the_route_returns_one(): void {
		$this->write_route( 'get', 'widgets', 'v1', '/widgets', $this->open_get() );
		$this->write_route(
			'get',
			'gizmos',
			'v1',
			'/gizmos',
			"public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [] ); }\n"
				. "public function schema(): ?array { return [ 'title' => 'gizmo', 'type' => 'object' ]; }"
		);

		$this->boot_and_discover();

		$routes = $GLOBALS['wp_rest_server']->get_routes();

		$this->assertArrayNotHasKey( 'schema', $routes['/zestry-test/v1/widgets'][0] );
		$this->assertSame(
			array(
				'title' => 'gizmo',
				'type'  => 'object',
			),
			( $routes['/zestry-test/v1/gizmos'][0]['schema'] )()
		);
	}

	public function test_two_versions_can_share_the_same_pattern(): void {
		// The version comes entirely from the Route:: call, not the folder --
		// two files can declare the same URL under different namespace versions.
		$this->write_route( 'get', 'widgets-v1', 'v1', '/widgets', $this->open_get() );
		$this->write_route( 'get', 'widgets-v2', 'v2', '/widgets', $this->open_get() );

		$this->boot_and_discover();

		$routes = $GLOBALS['wp_rest_server']->get_routes();
		$this->assertArrayHasKey( '/zestry-test/v1/widgets', $routes );
		$this->assertArrayHasKey( '/zestry-test/v2/widgets', $routes );
	}

	/**
	 * The namespace accessor every other namespacing module already exposes.
	 *
	 * Without it the `{plugin-slug}/{version}` join was built inline inside
	 * register_routes(), so a consumer writing a JS fetch() or a rest_url()
	 * call had to hardcode the slug and reproduce the join by hand.
	 */
	public function test_get_rest_namespace_prefixes_the_version_with_the_plugin_slug(): void {
		$rest_api = $this->plugin->get( RestApi::class );

		$this->assertSame( 'zestry-test/v1', $rest_api->get_rest_namespace( 'v1' ) );
		$this->assertSame( 'zestry-test/v2', $rest_api->get_rest_namespace( 'v2' ) );
	}

	public function test_get_route_url_builds_a_full_url_through_the_namespace(): void {
		$rest_api = $this->plugin->get( RestApi::class );

		$url = $rest_api->get_route_url( 'v1', '/widgets/42' );

		$this->assertStringContainsString( 'zestry-test/v1/widgets/42', $url );
		$this->assertSame(
			$url,
			$rest_api->get_route_url( 'v1', 'widgets/42' ),
			'A leading slash on the pattern is optional.'
		);

		$with_args = $rest_api->get_route_url( 'v1', '/widgets', array( 'per_page' => 5 ) );
		$this->assertStringContainsString( 'per_page=5', $with_args );
	}

	/**
	 * The registered route must use the same namespace the accessor reports,
	 * so the accessor cannot drift from what register_routes() actually
	 * registers.
	 */
	public function test_registered_namespace_matches_the_accessor(): void {
		$this->write_route( 'get', 'widgets', 'v1', '/widgets', $this->open_get() );

		$rest_api = $this->plugin->get( RestApi::class );
		do_action( 'rest_api_init', $GLOBALS['wp_rest_server'] );

		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/' . $rest_api->get_rest_namespace( 'v1' ) . '/widgets', $routes );
	}

	public function test_a_route_file_returning_the_wrong_type_throws(): void {
		$this->write_plugin_file( 'resources/routes/bad.php', "<?php\nreturn 42;\n" );
		$this->plugin->get( RestApi::class );

		$this->expectException( DiscoveryException::class );
		$this->expectExceptionMessage( 'must return an instance of' );
		do_action( 'rest_api_init', $GLOBALS['wp_rest_server'] );
	}

	public function test_an_unbound_placeholder_throws(): void {
		// {id} appears in the pattern, but no declared property named
		// "id" binds to it -- the value would silently go nowhere.
		$this->write_route( 'get', 'widgets', 'v1', '/widgets/{id}', $this->open_get() );
		$this->plugin->get( RestApi::class );

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'no matching' );
		do_action( 'rest_api_init', $GLOBALS['wp_rest_server'] );
	}

	/**
	 * An unbound placeholder reaches the handler checked by the pattern alone,
	 * so it is refused with debug mode off too.
	 */
	public function test_an_unbound_placeholder_throws_with_debug_mode_off(): void {
		$this->turn_off_plugin_debug();
		$this->write_route( 'get', 'widgets', 'v1', '/widgets/{id}', $this->open_get() );
		$this->plugin->get( RestApi::class );

		$this->expectException( \InvalidArgumentException::class );
		$this->expectExceptionMessage( 'no matching' );
		do_action( 'rest_api_init', $GLOBALS['wp_rest_server'] );
	}

	/**
	 * What a list, a map or a class holds is checked, not only that it is one.
	 *
	 * Each case once reached handle(): `["abc"]` for a list of ints was cast to
	 * `[0]`, `"nope"` in a list of dates threw out of the build as a 500, and a
	 * nested class came back missing a required property. The arg WordPress
	 * hands a validate_callback carries `items` and `properties`, and the check
	 * had been dropping them along with the callbacks.
	 *
	 * @dataProvider provide_contents_a_route_refuses
	 *
	 * @param string $declaration The property, with its attributes.
	 * @param string $prelude     Anything it names, declared ahead of the route.
	 * @param array  $body        The JSON body sent.
	 * @param string $path        Where the problem is reported.
	 */
	public function test_a_route_checks_what_a_container_holds( string $declaration, string $prelude, array $body, string $path ): void {
		unset( $GLOBALS['zestry_handle_ran'] );
		$this->write_contents_route( $declaration, $prelude );
		$this->boot_and_discover();

		$request = new WP_REST_Request( 'POST', '/zestry-test/v1/contents' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );

		$response = $GLOBALS['wp_rest_server']->dispatch( $request );
		$name     = (string) array_key_first( $body );

		$this->assertSame( 400, $response->get_status(), 'Refused as a bad request, not run and not a 500.' );
		$this->assertArrayNotHasKey( 'zestry_handle_ran', $GLOBALS );
		$this->assertArrayHasKey( $path, $response->get_data()['data']['details'][ $name ]['data']['errors'] ?? array() );
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: string}>
	 */
	public static function provide_contents_a_route_refuses(): array {
		$v = '\\Zestry\\WPToolkit\\Modules\\Validation\\';

		return array(
			'an item of the wrong type'          => array( "#[{$v}ListOf( 'int' )]\npublic array \$ids;", '', array( 'ids' => array( 1, 'abc' ) ), 'ids[1]' ),
			'an item breaking an Each rule'      => array( "#[{$v}ListOf( 'string' ), {$v}Each( new {$v}Rules\\Length( max: 3 ) )]\npublic array \$tags;", '', array( 'tags' => array( 'ok', 'too long' ) ), 'tags[1]' ),
			'a map value of the wrong type'      => array( "#[{$v}MapOf( 'int' )]\npublic array \$counts;", '', array( 'counts' => array( 'a' => 'x' ) ), 'counts.a' ),
			'an item that is no case'            => array(
				"#[{$v}ListOf( \\ZestryRouteSize::class )]\npublic array \$sizes;",
				"if ( ! enum_exists( 'ZestryRouteSize', false ) ) { enum ZestryRouteSize: string { case Small = 'small'; } }",
				array( 'sizes' => array( 'huge' ) ),
				'sizes[0]',
			),
			'an item that is no date'            => array( "#[{$v}ListOf( \\DateTimeImmutable::class )]\npublic array \$dates;", '', array( 'dates' => array( 'nope' ) ), 'dates[0]' ),
			'a property missing two levels down' => array(
				"#[{$v}Property]\npublic \\ZestryRouteOuter \$o;",
				"if ( ! class_exists( 'ZestryRouteInner', false ) ) { final class ZestryRouteInner extends \\Zestry\\WPToolkit\\Modules\\Validation\\Structure { #[{$v}Property] public string \$name; } final class ZestryRouteOuter extends \\Zestry\\WPToolkit\\Modules\\Validation\\Structure { #[{$v}Property] public ZestryRouteInner \$inner; } }",
				array( 'o' => array( 'inner' => array( 'x' => 1 ) ) ),
				'o.inner.name',
			),
			'a nested class missing a property'  => array(
				"#[{$v}Property]\npublic \\ZestryRouteAddress \$address;",
				"if ( ! class_exists( 'ZestryRouteAddress', false ) ) { final class ZestryRouteAddress extends \\Zestry\\WPToolkit\\Modules\\Validation\\Structure { #[{$v}Property] public string \$city; } }",
				array( 'address' => array() ),
				'address.city',
			),
		);
	}

	/**
	 * Sent as null is a value: a nullable property told null holds null, rather
	 * than keeping the default it would have had if nothing was sent.
	 */
	public function test_an_explicit_null_is_bound_rather_than_the_default(): void {
		$this->write_contents_route( "#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property]\npublic ?string \$note = 'default';", '', "array( 'note' => \$this->note )" );
		$this->boot_and_discover();

		$request = new WP_REST_Request( 'POST', '/zestry-test/v1/contents' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( '{"note":null}' );

		$response = $GLOBALS['wp_rest_server']->dispatch( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'note' => null ), $response->get_data() );
	}

	/**
	 * WordPress reads a parameter with isset(), so for a sent null it checked
	 * the default -- and the null itself, cast, used to be what was bound.
	 */
	public function test_a_null_sent_for_a_property_that_cannot_hold_one_keeps_the_default(): void {
		$v = '\\Zestry\\WPToolkit\\Modules\\Validation\\';
		$this->write_contents_route(
			"#[{$v}Rules\\Range( min: 1 )]\npublic int \$page = 1;\n#[{$v}Property]\npublic \\ZestryRouteStatus \$status = \\ZestryRouteStatus::Open;",
			"if ( ! enum_exists( 'ZestryRouteStatus', false ) ) { enum ZestryRouteStatus: string { case Open = 'open'; } }",
			"array( 'page' => \$this->page, 'status' => \$this->status->value )"
		);
		$this->boot_and_discover();

		$response = $this->post_contents( '{"page":null,"status":null}' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'page' => 1, 'status' => 'open' ), $response->get_data() );
	}

	/**
	 * Core's cast picks the first type a value fits, and every value fits an
	 * array -- so each item came back wrapped in one.
	 */
	public function test_a_list_of_anything_is_bound_as_sent(): void {
		$this->write_contents_route( "#[\\Zestry\\WPToolkit\\Modules\\Validation\\ListOf( 'mixed' )]\npublic array \$tags;", '', "array( 'tags' => \$this->tags )" );
		$this->boot_and_discover();

		$response = $this->post_contents( '{"tags":[1,"a",true]}' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'tags' => array( 1, 'a', true ) ), $response->get_data() );
	}

	/**
	 * A `required` list stated in args() describes the class's own properties;
	 * it must not stand in for whether the parameter itself was sent.
	 */
	public function test_a_required_list_in_args_leaves_the_parameter_required(): void {
		$this->write_contents_route(
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property]\npublic \\ZestryRouteStreet \$address;\n#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property]\npublic ?\\ZestryRouteStreet \$billing = null;\npublic function args(): array { return array( 'address' => array( 'required' => array( 'street' ) ), 'billing' => array( 'required' => array( 'street' ) ) ); }",
			"if ( ! class_exists( 'ZestryRouteStreet', false ) ) { final class ZestryRouteStreet extends \\Zestry\\WPToolkit\\Modules\\Validation\\Structure { #[\\Zestry\\WPToolkit\\Modules\\Validation\\Property] public string \$street = ''; } }"
		);
		$this->boot_and_discover();

		$this->assertSame( 400, $this->post_contents( '{}' )->get_status(), 'The parameter is still required.' );
		$this->assertSame( 400, $this->post_contents( '{"address":{}}' )->get_status(), 'And so is the property the list names.' );
		$this->assertSame( 200, $this->post_contents( '{"address":{"street":"Main"}}' )->get_status(), 'A list does not make an optional parameter required.' );
		$this->assertSame( 400, $this->post_contents( '{"address":{"street":"Main"},"billing":{}}' )->get_status(), 'It names what is required inside it.' );

		$args = $GLOBALS['wp_rest_server']->get_routes()['/zestry-test/v1/contents'][0]['args'];

		$this->assertTrue( $args['address']['required'] );
		$this->assertFalse( $args['billing']['required'] ?? false );
		$this->assertTrue( $args['billing']['properties']['street']['required'] );
	}

	/**
	 * What is published is what is enforced: an optional class is not required,
	 * and the properties inside it say for themselves which are.
	 */
	public function test_the_published_args_say_what_is_required_at_every_level(): void {
		$v = '\\Zestry\\WPToolkit\\Modules\\Validation\\';
		$this->write_contents_route(
			"#[{$v}Property]\npublic ?\\ZestryRouteOuter \$optional = null;\n#[{$v}Property]\npublic \\ZestryRouteOuter \$needed;",
			"if ( ! class_exists( 'ZestryRouteInner', false ) ) { final class ZestryRouteInner extends \\Zestry\\WPToolkit\\Modules\\Validation\\Structure { #[{$v}Property] public string \$name; } final class ZestryRouteOuter extends \\Zestry\\WPToolkit\\Modules\\Validation\\Structure { #[{$v}Property] public ZestryRouteInner \$inner; } }"
		);
		$this->boot_and_discover();

		$args = $GLOBALS['wp_rest_server']->get_routes()['/zestry-test/v1/contents'][0]['args'];

		$this->assertFalse( $args['optional']['required'] ?? false );
		$this->assertTrue( $args['needed']['required'] );
		$this->assertTrue( $args['needed']['properties']['inner']['required'] );
		$this->assertTrue( $args['needed']['properties']['inner']['properties']['name']['required'] );
		$this->assertTrue( $args['optional']['properties']['inner']['properties']['name']['required'] );
	}

	/**
	 * POST a JSON body to /contents.
	 *
	 * @param string $body The body.
	 * @return \WP_REST_Response
	 */
	private function post_contents( string $body ): \WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/zestry-test/v1/contents' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( $body );

		return rest_ensure_response( $GLOBALS['wp_rest_server']->dispatch( $request ) );
	}

	/**
	 * A POST route at /contents whose handle() returns its declared values.
	 *
	 * @param string $declaration The property, with its attributes.
	 * @param string $prelude     Anything it names, declared ahead of the route.
	 * @param string $returns     What handle() responds with, as PHP.
	 */
	private function write_contents_route( string $declaration, string $prelude = '', string $returns = "array( 'ok' => true )" ): void {
		$this->write_plugin_file(
			'resources/routes/contents.php',
			"<?php\nuse Zestry\\WPToolkit\\Modules\\RestApi\\Route;\nuse Zestry\\WPToolkit\\Modules\\RestApi\\RestRoute;\n{$prelude}\n"
				. "return Route::post( 'v1', '/contents', new class extends RestRoute {\n{$declaration}\n"
				. "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { \$GLOBALS['zestry_handle_ran'] = true; return new WP_REST_Response( {$returns} ); }\n"
				. "public function schema(): ?array { return null; }\n} );\n"
		);
	}

	/**
	 * A POST route at /contents whose optional `meta` map defaults to empty
	 * while what is stated for it requires a `name` key.
	 */
	private function write_meta_route_defaulting_to_an_empty_map(): void {
		$this->write_contents_route(
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\MapOf( 'string' )]\npublic array \$meta = array();\n"
				. "public function args(): array { return array( 'meta' => array( 'required' => array( 'name' ) ) ); }"
		);
	}

	/**
	 * Resolve the module (running its on_boot(), which attaches the
	 * rest_api_init listener) and then fire that hook to trigger discovery.
	 *
	 * @return RestApi
	 */
	private function boot_and_discover(): RestApi {
		$rest_api = $this->plugin->get( RestApi::class );
		do_action( 'rest_api_init', $GLOBALS['wp_rest_server'] );

		return $rest_api;
	}

	/**
	 * Write a route file returning a Route value wrapping an anonymous
	 * RestRoute subclass.
	 *
	 * @param string $http_method    One of get/post/put/patch/delete -- the Route:: static constructor to use.
	 * @param string $relative_name  Route file name relative to routes/, without extension (organizational only).
	 * @param string $version        The REST namespace version passed to Route::.
	 * @param string $pattern        The URL pattern passed to Route::.
	 * @param string $class_body     PHP body of the anonymous RestRoute subclass.
	 * @return void
	 */
	private function write_route( string $http_method, string $relative_name, string $version, string $pattern, string $class_body ): void {
		$this->write_plugin_file(
			"resources/routes/{$relative_name}.php",
			// WP_REST_Request/WP_REST_Response are already global names, so a "use"
			// for them here would be a no-op PHP warns about; only the toolkit's
			// own classes need one.
			"<?php\nuse Zestry\\WPToolkit\\Modules\\RestApi\\Route;\nuse Zestry\\WPToolkit\\Modules\\RestApi\\RestRoute;\n"
				. "use Zestry\\WPToolkit\\Modules\\Validation\\Property;\n"
				. "return Route::{$http_method}( '{$version}', '{$pattern}', new class extends RestRoute {\n{$class_body}\n} );\n"
		);
	}

	/**
	 * Dispatch a request and return the `Allow` header WordPress adds after.
	 *
	 * @param string               $method The HTTP method.
	 * @param string               $path   The route path.
	 * @param array<string, mixed> $query  The query string.
	 * @return string|null The header, or null when none was added.
	 */
	private function get_allow_header( string $method, string $path, array $query ): ?string {
		$request = new WP_REST_Request( $method, $path );
		$request->set_query_params( $query );

		$response = apply_filters( 'rest_post_dispatch', $GLOBALS['wp_rest_server']->dispatch( $request ), $GLOBALS['wp_rest_server'], $request );
		$this->assertSame( 200, $response->get_status() );

		return $response->get_headers()['Allow'] ?? null;
	}

	private function open_get(): string {
		return "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
			. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'ok' => true ] ); }\n"
			. 'public function schema(): ?array { return null; }';
	}

	private function open_get_returning( string $data ): string {
		return "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
			. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( {$data} ); }";
	}

	private function open_get_returning_id(): string {
		return "public function permission_check( WP_REST_Request \$request ): bool { return true; }\n"
			. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [ 'id' => \$this->id ] ); }\n"
			. 'public function schema(): ?array { return null; }';
	}

	/**
	 * An `$id` argument carrying a default, so that anything asserting it is
	 * required is asserting the URL-token rule rather than the property's own.
	 *
	 * @return string
	 */
	private function bound_id(): string {
		return "#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'A widget id.' )]\npublic string \$id = '';\n";
	}

	/**
	 * The default is core's own code, unprefixed: a client written to handle
	 * `rest_forbidden` generically keeps working against a route built here.
	 * Prefixing it with the plugin slug would have broken exactly that.
	 */
	public function test_a_refusal_defaults_to_cores_own_forbidden_code(): void {
		$this->write_route(
			'get',
			'reports',
			'v1',
			'/reports',
			"public function permission_check( WP_REST_Request \$request ): bool|\\WP_Error { return \$this->deny( 'Nope.' ); }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$response = $GLOBALS['wp_rest_server']->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/reports' ) );

		$this->assertSame( 'rest_forbidden', $response->get_data()['code'] );
		$this->assertSame( 'Nope.', $response->get_data()['message'] );
	}

	/**
	 * A client branches on `code`, never on `message` -- messages are
	 * translated. So two refusals a caller must tell apart need two codes, and
	 * they pass through verbatim: the route already sits under the plugin's own
	 * namespace, so the caller knows whose code it is reading.
	 */
	public function test_a_refusal_can_carry_its_own_code(): void {
		$this->write_route(
			'get',
			'reports',
			'v1',
			'/reports',
			"public function permission_check( WP_REST_Request \$request ): bool|\\WP_Error { return \$this->deny( 'Trial over.', 'trial_expired' ); }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$response = $GLOBALS['wp_rest_server']->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/reports' ) );

		$this->assertSame( 'trial_expired', $response->get_data()['code'] );
	}

	/**
	 * The same refusal, at both statuses. Getting this wrong is the reason to
	 * call deny() rather than build the WP_Error by hand.
	 */
	public function test_a_refusal_is_401_logged_out_and_403_logged_in(): void {
		$this->write_route(
			'get',
			'reports',
			'v1',
			'/reports',
			"public function permission_check( WP_REST_Request \$request ): bool|\\WP_Error { return \$this->deny( 'Nope.' ); }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		wp_set_current_user( 0 );
		$logged_out = $GLOBALS['wp_rest_server']->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/reports' ) );
		$this->assertSame( 401, $logged_out->get_status(), 'Authenticate and retry.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$logged_in = $GLOBALS['wp_rest_server']->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/reports' ) );
		$this->assertSame( 403, $logged_in->get_status(), 'Authenticated already; retrying will not help.' );
	}

	/**
	 * An ordinary request used no application password, and the helper has to
	 * say so rather than throwing on the absent global.
	 */
	public function test_a_request_without_an_application_password_reports_none(): void {
		$this->write_route(
			'get',
			'reports',
			'v1',
			'/reports',
			"public function permission_check( WP_REST_Request \$request ): bool|\\WP_Error { \$GLOBALS['zestry_app_password'] = \$this->is_application_password(); return true; }\n"
				. "public function handle( WP_REST_Request \$request ): WP_REST_Response { return new WP_REST_Response( [] ); }\n"
				. 'public function schema(): ?array { return null; }'
		);
		$this->boot_and_discover();

		$GLOBALS['zestry_app_password'] = null;
		$GLOBALS['wp_rest_server']->dispatch( new WP_REST_Request( 'GET', '/zestry-test/v1/reports' ) );

		$this->assertFalse( $GLOBALS['zestry_app_password'] );
	}

	/**
	 * A rule's `check()` that records the value it was given and passes it.
	 *
	 * @param mixed $value The value.
	 * @return null
	 */
	public static function record_check( mixed $value ): ?string {
		self::$checked[] = $value;

		return null;
	}
}
