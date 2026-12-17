<?php

declare( strict_types=1 );

namespace Zestry\WPToolkit\Tests\Integration\Modules;

use Zestry\WPToolkit\Modules\Ajax\Ajax;
use Zestry\WPToolkit\Tests\Support\TestCase;

/**
 * End-to-end AJAX dispatch order: capability -> nonce -> handle (review #19, #21).
 *
 * Extends the shared TestCase (transaction-safe) rather than WP_Ajax_UnitTestCase,
 * which cannot share a process with the transaction-rollback tests. wp_send_json_*
 * is intercepted here by installing a wp_die_ajax_handler that throws, and the JSON
 * is captured via ob_start(), so the request is driven without terminating.
 *
 * @covers \Zestry\WPToolkit\Modules\Ajax\Ajax
 */
final class AjaxDispatchTest extends TestCase {

	public function set_up(): void {
		parent::set_up();

		// Look like an admin-ajax request so the module discovers and registers actions.
		add_filter( 'wp_doing_ajax', '__return_true' );

		// Authenticate so a created nonce and its verification share a session token.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// A posted body is only read on a method that carries one, exactly as
		// WP_REST_Request decides it -- and PHP only fills $_POST on a real POST,
		// so a test writing to it has to say so too.
		$_SERVER['REQUEST_METHOD'] = 'POST';

		mkdir( $this->plugin_dir . '/resources/actions', 0777, true );
	}

	public function tear_down(): void {
		remove_filter( 'wp_doing_ajax', '__return_true' );
		unset( $_REQUEST['_wpnonce'], $_POST['_wpnonce'], $_GET['_wpnonce'], $_REQUEST['action'] );
		unset( $_POST['post_id'], $_POST['name'], $_POST['image'], $_GET['post_id'], $_COOKIE['post_id'] );
		unset( $_SERVER['REQUEST_METHOD'], $_SERVER['CONTENT_TYPE'], $GLOBALS['HTTP_RAW_POST_DATA'] );
		parent::tear_down();
	}

	private function ajax(): Ajax {
		return $this->plugin->get( Ajax::class );
	}

	private function set_request_nonce( string $nonce ): void {
		$_POST['_wpnonce']    = $nonce;
		$_GET['_wpnonce']     = $nonce;
		$_REQUEST['_wpnonce'] = $nonce;
	}

	/**
	 * Write an action file, boot the module to register its hooks, and return the slug.
	 *
	 * @param string $name       Action file base name.
	 * @param string $class_body PHP body of the anonymous AjaxAction subclass.
	 * @return string The registered action slug.
	 */
	private function register_action( string $name, string $class_body ): string {
		$this->write_plugin_file(
			"resources/actions/{$name}.php",
			"<?php\nuse Zestry\\WPToolkit\\Modules\\Ajax\\AjaxAction;\nreturn new class extends AjaxAction {\n{$class_body}\n};\n"
		);

		// Only the action a request names is loaded, read as admin-ajax.php
		// reads it. Resolving the module boots it, and init has already fired,
		// so the file written above is registered immediately.
		$_REQUEST['action'] = $this->plugin->get_namespaced_name( $name );

		$ajax = $this->ajax();

		return $ajax->get_action_slug( $name );
	}

	/**
	 * Fire wp_ajax_{slug} and return the decoded JSON the handler emitted.
	 *
	 * wp_send_json_* echoes JSON then calls wp_die(); a throwing die handler stops
	 * execution so the buffered output can be read.
	 *
	 * @param string $slug   The action slug.
	 * @param string $prefix Hook prefix: 'wp_ajax_' (default) or 'wp_ajax_nopriv_'.
	 * @return array{success:bool,data:mixed}
	 */
	private function dispatch( string $slug, string $prefix = 'wp_ajax_' ): array {
		$die_handler = static function (): callable {
			return static function (): void {
				throw new \RuntimeException( '__ajax_die__' );
			};
		};
		add_filter( 'wp_die_ajax_handler', $die_handler );

		ob_start();
		try {
			do_action( $prefix . $slug );
		} catch ( \RuntimeException $e ) {
			if ( '__ajax_die__' !== $e->getMessage() ) {
				throw $e;
			}
		} finally {
			$json = ob_get_clean();
			remove_filter( 'wp_die_ajax_handler', $die_handler );
		}

		return json_decode( (string) $json, true );
	}

	/**
	 * An action can name itself, which is what a log line or an error response
	 * needs -- the slug is what JavaScript sent, and the action never sees its
	 * own filename otherwise.
	 */
	public function test_an_action_can_ask_what_it_is_registered_as(): void {
		$slug = $this->register_action(
			'whoami',
			'public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { wp_send_json_success( array( "slug" => $this->get_name() ) ); }'
		);

		$response = $this->dispatch( $slug );

		$this->assertSame( 'zestry-test_whoami', $response['data']['slug'] );
	}

	/**
	 * An action declares what it takes the same way a route and an ability do,
	 * and never reads a superglobal itself.
	 */
	public function test_declared_arguments_are_checked_and_bound(): void {
		$slug = $this->register_action(
			'save-draft',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Which post.' )]\n"
				. "public int \$post_id;\n"
				. "#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Whether to notify.' )]\n"
				. "public bool \$notify = false;\n"
				. 'public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { wp_send_json_success( array( "id" => $this->post_id, "notify" => $this->notify ) ); }'
		);

		$_POST['post_id'] = '42';

		$response = $this->dispatch( $slug );

		$this->assertTrue( $response['success'] );
		$this->assertSame( 42, $response['data']['id'], 'A request carries strings; the declaration says what it is.' );
		$this->assertFalse( $response['data']['notify'], 'An argument left out keeps its default.' );
	}

	/**
	 * An upload is read from the uploads alone. A posted field of the same
	 * name, shaped like an upload and pointing at a file on the server, is not
	 * one; and posted as plain text it is not a fatal error either.
	 */
	public function test_a_posted_field_cannot_stand_in_for_an_upload(): void {
		$slug = $this->register_action(
			'attach',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'The image.' )]\n"
				. "public ?\\Zestry\\WPToolkit\\Modules\\Request\\UploadedFile \$image = null;\n"
				. 'public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { return array( "image" => null === $this->image ? null : $this->image->tmp_name ); }'
		);

		$_POST['image'] = array(
			'name'     => 'x.php',
			'type'     => 'text/plain',
			'tmp_name' => ABSPATH . 'wp-config.php',
			'error'    => '0',
			'size'     => '1',
		);

		$response = $this->dispatch( $slug );

		$this->assertTrue( $response['success'] );
		$this->assertNull( $response['data']['image'] );

		$_POST['image'] = 'text';

		$response = $this->dispatch( $slug );

		$this->assertTrue( $response['success'], 'Plain text is not a fatal error.' );
		$this->assertNull( $response['data']['image'] );
	}

	/**
	 * WordPress slashes the superglobals on the way in and never undoes it for an AJAX
	 * hook, unlike a REST route. Forgetting that turns O'Brien into O\'Brien.
	 */
	public function test_a_bound_value_is_unslashed(): void {
		$slug = $this->register_action(
			'save-name',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'A name.' )]\n"
				. "public string \$name;\n"
				. 'public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { wp_send_json_success( array( "name" => $this->name ) ); }'
		);

		// As WordPress leaves it for the hook.
		$_POST['name'] = addslashes( "O'Brien" );

		$response = $this->dispatch( $slug );

		$this->assertSame( "O'Brien", $response['data']['name'] );
	}

	/**
	 * The reason the values go through a WP_REST_Request rather than `$_REQUEST`.
	 * PHP builds that superglobal from `request_order`, which is empty on a stock
	 * build and falls back to `variables_order` -- `EGPCS`, cookies included and
	 * merged last, so a cookie of the same name would beat the posted value. A
	 * route has never been able to read one, and now neither can an action.
	 */
	public function test_a_cookie_cannot_supply_a_declared_argument(): void {
		$slug = $this->register_action(
			'cookie-proof',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Which post.' )]\n"
				. "public int \$post_id;\n"
				. 'public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { wp_send_json_success( array( "id" => $this->post_id ) ); }'
		);

		$_POST['post_id']   = '42';
		$_COOKIE['post_id'] = '999';

		$response = $this->dispatch( $slug );

		$this->assertSame( 42, $response['data']['id'], 'The posted value wins; the cookie is never read.' );
	}

	/**
	 * What routing the values through a WP_REST_Request buys that hand-reading the
	 * superglobals did not: PHP fills `$_POST` for form encodings only, so a
	 * `fetch()` sending `application/json` -- the ordinary way to call
	 * `admin-ajax.php` from a block or a modern script -- used to arrive as nothing
	 * at all. Core's own parser reads it, and the declared type still applies.
	 */
	public function test_a_json_body_supplies_declared_arguments(): void {
		$slug = $this->register_action(
			'json-body',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Which post.' )]\n"
				. "public int \$post_id;\n"
				. 'public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { wp_send_json_success( array( "id" => $this->post_id ) ); }'
		);

		// WP_REST_Server::get_raw_data() reads php://input once and caches it here,
		// which is how core's own tests stand a body up.
		$_SERVER['CONTENT_TYPE']       = 'application/json';
		$GLOBALS['HTTP_RAW_POST_DATA'] = wp_json_encode( array( 'post_id' => 42 ) );

		$response = $this->dispatch( $slug );

		$this->assertSame( 42, $response['data']['id'] );
	}

	/**
	 * The order a route resolves a parameter in, minus the sources a form POST
	 * cannot carry: the body first, then the query string.
	 */
	public function test_the_body_wins_over_the_query_string(): void {
		$slug = $this->register_action(
			'body-first',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Which post.' )]\n"
				. "public int \$post_id;\n"
				. 'public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { wp_send_json_success( array( "id" => $this->post_id ) ); }'
		);

		$_GET['post_id']  = '7';
		$_POST['post_id'] = '42';

		$response = $this->dispatch( $slug );

		$this->assertSame( 42, $response['data']['id'] );
	}

	/**
	 * A sanitizer that cannot take the value it was sent refuses it, rather
	 * than ending the request before anyone was authorized.
	 */
	public function test_a_sanitizer_that_cannot_take_the_value_refuses_it(): void {
		$slug = $this->register_action(
			'clean',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Which post.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rule( sanitize: [ self::class, 'listed' ] )]\n"
				. "public int \$post_id;\n"
				. "public static function listed( array \$value ): array { return \$value; }\n"
				. 'public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { $GLOBALS["zestry_handle_ran"] = true; wp_send_json_success( array() ); }'
		);

		$this->setExpectedIncorrectUsage( \Zestry\WPToolkit\Modules\Validation\Rule::class . '::sanitize' );
		$GLOBALS['zestry_handle_ran'] = false;
		$_POST['post_id']       = '7';

		$response = $this->dispatch( $slug );

		$this->assertFalse( $response['success'] );
		$this->assertSame( array( 'post_id' ), $response['data']['params'] );
		$this->assertFalse( $GLOBALS['zestry_handle_ran'] );

		unset( $GLOBALS['zestry_handle_ran'] );
	}

	/**
	 * And the query string still answers when the body does not, which is what a
	 * link-shaped AJAX call sends.
	 */
	public function test_the_query_string_answers_when_the_body_does_not(): void {
		$slug = $this->register_action(
			'query-only',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Which post.' )]\n"
				. "public int \$post_id;\n"
				. 'public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { wp_send_json_success( array( "id" => $this->post_id ) ); }'
		);

		$_GET['post_id'] = '7';

		$response = $this->dispatch( $slug );

		$this->assertSame( 7, $response['data']['id'] );
	}

	public function test_an_argument_that_does_not_fit_is_refused_before_handle_runs(): void {
		$slug = $this->register_action(
			'typed',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Which post.' )]\n"
				. "public int \$post_id;\n"
				. 'public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { $GLOBALS["zestry_handle_ran"] = true; wp_send_json_success( array() ); }'
		);

		$GLOBALS['zestry_handle_ran'] = false;
		$_POST['post_id']       = 'not-a-number';

		$response = $this->dispatch( $slug );

		$this->assertFalse( $response['success'] );
		$this->assertSame( array( 'post_id' ), $response['data']['params'] );
		$this->assertFalse( $GLOBALS['zestry_handle_ran'] );

		unset( $GLOBALS['zestry_handle_ran'] );
	}

	public function test_a_missing_required_argument_is_refused(): void {
		$slug = $this->register_action(
			'needs-one',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Which post.' )]\n"
				. "public int \$post_id;\n"
				. 'public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { wp_send_json_success( array() ); }'
		);

		$response = $this->dispatch( $slug );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'rest_invalid_param', $response['data']['code'] );
		$this->assertSame( array( 'post_id' => 'post_id is required.' ), $response['data']['errors'] );
	}

	/**
	 * Bound before the capability check, so a check can name what it is deciding
	 * about rather than reaching into the request for it.
	 */
	public function test_arguments_are_bound_before_the_permission_check(): void {
		$slug = $this->register_action(
			'guarded-by-arg',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Which post.' )]\n"
				. "public int \$post_id;\n"
				. 'public function permission_check(): bool { return 1 === $this->post_id; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { wp_send_json_success( array( "ok" => true ) ); }'
		);

		$_POST['post_id'] = '2';
		$this->assertFalse( $this->dispatch( $slug )['success'] );

		$_POST['post_id'] = '1';
		$this->assertTrue( $this->dispatch( $slug )['success'] );
	}

	/**
	 * A rule's check() is the plugin's own code and may look something up, so
	 * it runs only once the capability and nonce checks have let the caller in.
	 * The type is still checked first, which is what lets permission_check()
	 * read the value.
	 *
	 * @dataProvider provide_refusals_before_the_rules
	 *
	 * @param bool $capable Whether permission_check() allows the call.
	 * @param bool $nonced  Whether the request carries a valid nonce.
	 */
	public function test_a_rule_does_not_run_for_a_caller_who_is_refused( bool $capable, bool $nonced ): void {
		$slug = $this->register_action(
			'ruled',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'Which post.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rule( check: [ self::class, 'counted' ] )]\n"
				. "public int \$post_id;\n"
				. "public static function counted( int \$value ): ?string { \$GLOBALS['zestry_rule_calls']++; return null; }\n"
				. 'public function permission_check(): bool { return ' . ( $capable ? 'true' : 'false' ) . '; }
			 public function handle(): mixed { wp_send_json_success( array( "ran" => true ) ); }'
		);

		$this->set_request_nonce( $nonced ? $this->ajax()->create_action_nonce( 'ruled' ) : 'not-a-valid-nonce' );
		$_POST['post_id']             = '7';
		$GLOBALS['zestry_rule_calls'] = 0;

		$response = $this->dispatch( $slug );

		$this->assertSame( $capable && $nonced, $response['success'] );
		$this->assertSame( $capable && $nonced ? 1 : 0, $GLOBALS['zestry_rule_calls'] );
		unset( $GLOBALS['zestry_rule_calls'] );
	}

	/**
	 * @return array<string, array{0: bool, 1: bool}>
	 */
	public static function provide_refusals_before_the_rules(): array {
		return array(
			'capability refused' => array( false, true ),
			'nonce refused'      => array( true, false ),
			'both allowed'       => array( true, true ),
		);
	}

	/**
	 * A check that looks a value up has to look up the one handle() gets.
	 */
	public function test_a_rule_checks_the_value_its_sanitizer_cleaned(): void {
		$slug = $this->register_action(
			'keyed',
			"#[\\Zestry\\WPToolkit\\Modules\\Validation\\Property( 'A key.' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rules\\Sanitize( 'strtolower' ), \\Zestry\\WPToolkit\\Modules\\Validation\\Rule( check: [ self::class, 'is_free' ] )]\n"
				. "public string \$key;\n"
				. "public static function is_free( string \$value ): ?string { return 'victim-key' === \$value ? 'That key is taken.' : null; }\n"
				. 'public function permission_check(): bool { return true; }
			 public function handle(): mixed { return array( "key" => $this->key ); }'
		);

		$this->set_request_nonce( $this->ajax()->create_action_nonce( 'keyed' ) );
		$_POST['key'] = 'Victim-Key';

		$response = $this->dispatch( $slug );

		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( 'That key is taken.', (string) wp_json_encode( $response['data'] ) );
	}

	/**
	 * An action returns what the caller gets, as a route and an ability do,
	 * and the module sends it: no action has to remember to end the request.
	 */
	public function test_what_handle_returns_is_sent(): void {
		$slug = $this->register_action(
			'returns',
			'public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { return array( "saved" => 3 ); }'
		);

		$response = $this->dispatch( $slug );

		$this->assertSame( array( 'success' => true, 'data' => array( 'saved' => 3 ) ), $response );
	}

	/**
	 * A WP_Error from handle() reaches the caller, as a route's does.
	 */
	public function test_an_error_handle_returns_is_sent(): void {
		$slug = $this->register_action(
			'fails',
			"public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { return new WP_Error( 'taken', 'That name is taken.', array( 'status' => 409 ) ); }"
		);

		$response = $this->dispatch( $slug );

		$this->assertSame( array( 'success' => false, 'data' => array( 'code' => 'taken', 'message' => 'That name is taken.' ) ), $response );
	}

	/**
	 * The status an action's error is sent with: the one its data names, or
	 * the module's own for that step. Read directly, since a test's output
	 * has already started and status_header() sends nothing after that.
	 *
	 * @dataProvider provide_error_statuses
	 *
	 * @param mixed $data     The error's data.
	 * @param int   $fallback The module's own status for the step.
	 * @param int   $expected The status sent.
	 */
	public function test_an_action_error_is_sent_with_the_status_its_data_names( mixed $data, int $fallback, int $expected ): void {
		$status = ( new \ReflectionMethod( Ajax::class, 'get_error_status' ) )->invoke( null, new \WP_Error( 'x', 'X.', $data ), $fallback );

		$this->assertSame( $expected, $status );
	}

	/**
	 * @return array<string, array{0: mixed, 1: int, 2: int}>
	 */
	public static function provide_error_statuses(): array {
		return array(
			'its own status'          => array( array( 'status' => 409 ), 500, 409 ),
			'none, from handle()'     => array( '', 500, 500 ),
			'none, from a refusal'    => array( array( 'reason' => 'x' ), 403, 403 ),
			'not a number'            => array( array( 'status' => '409' ), 403, 403 ),
		);
	}

	/**
	 * permission_check() may say why it refuses, as a route's can: the
	 * caller gets the message and the status, and handle() never runs.
	 */
	public function test_a_refusal_with_a_reason_reaches_the_caller(): void {
		$slug = $this->register_action(
			'quota',
			"public function permission_check(): bool|\\WP_Error { return new WP_Error( 'no_quota', 'Out of quota.', array( 'status' => 429 ) ); }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { return array( 'ran' => true ); }"
		);

		$response = $this->dispatch( $slug );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'no_quota', $response['data']['code'] );
		$this->assertSame( 'Out of quota.', $response['data']['message'] );
	}

	/**
	 * Every error has one shape, an object, as a refused argument has. Core's
	 * own wp_send_json_error( $wp_error ) sent a list and dropped the data.
	 */
	public function test_an_error_from_handle_keeps_its_data_in_one_object(): void {
		$slug = $this->register_action(
			'taken',
			"public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { return new WP_Error( 'slug_taken', 'That slug is taken.', array( 'status' => 409, 'field' => 'slug' ) ); }"
		);

		$response = $this->dispatch( $slug );

		$this->assertFalse( $response['success'] );
		$this->assertSame(
			array(
				'code'    => 'slug_taken',
				'message' => 'That slug is taken.',
				'field'   => 'slug',
			),
			$response['data'],
			'The status is the response\'s own, so it is not repeated in the body.'
		);
	}

	public function test_denied_capability_returns_403_before_handle_runs(): void {
		$slug = $this->register_action(
			'guarded',
			'public function permission_check(): bool { return false; }
			 public function is_nonce_required(): bool { return false; }
			 public function handle(): mixed { wp_send_json_success( array( "ran" => true ) ); }'
		);

		$response = $this->dispatch( $slug );

		$this->assertFalse( $response['success'], 'Unauthorized request must fail.' );
		$this->assertArrayNotHasKey( 'ran', (array) $response['data'], 'handle() must not run.' );
	}

	public function test_capability_passes_but_bad_nonce_returns_403(): void {
		$slug = $this->register_action(
			'nonced',
			'public function permission_check(): bool { return true; }
			 public function handle(): mixed { wp_send_json_success( array( "ran" => true ) ); }'
		);

		$this->set_request_nonce( 'not-a-valid-nonce' );
		$response = $this->dispatch( $slug );

		$this->assertFalse( $response['success'], 'A bad nonce must be rejected.' );
	}

	public function test_capability_and_nonce_pass_then_handle_runs(): void {
		$slug = $this->register_action(
			'ok',
			'public function permission_check(): bool { return true; }
			 public function handle(): mixed { wp_send_json_success( array( "ran" => true ) ); }'
		);

		$this->set_request_nonce( $this->ajax()->create_action_nonce( 'ok' ) );
		$response = $this->dispatch( $slug );

		$this->assertTrue( $response['success'], 'Authorized, valid-nonce request runs.' );
		$this->assertTrue( $response['data']['ran'] );
	}

	public function test_nopriv_request_is_forbidden_by_default(): void {
		$slug = $this->register_action(
			'members-only',
			'public function permission_check(): bool { return true; }
			 public function handle(): mixed { wp_send_json_success(); }'
		);

		// The unauthenticated hook rejects the request (is_public() is false).
		$response = $this->dispatch( $slug, 'wp_ajax_nopriv_' );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'forbidden', $response['data']['code'] );
	}

	public function test_nopriv_request_is_allowed_when_the_action_opts_in(): void {
		$slug = $this->register_action(
			'public-ping',
			'public function permission_check(): bool { return true; }
			 public function is_nonce_required(): bool { return false; }
			 public function is_public(): bool { return true; }
			 public function handle(): mixed { wp_send_json_success( array( "public" => true ) ); }'
		);

		$response = $this->dispatch( $slug, 'wp_ajax_nopriv_' );

		$this->assertTrue( $response['success'] );
		$this->assertTrue( $response['data']['public'] );
	}
}
