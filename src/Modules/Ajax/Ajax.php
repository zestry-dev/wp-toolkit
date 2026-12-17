<?php

/**
 * AJAX API: Ajax module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Ajax;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Traits\WithFolderWalker;
use Zestry\WPToolkit\Modules\Path;
use Zestry\WPToolkit\Modules\Request\Request;
use Zestry\WPToolkit\Modules\Validation\Validation;

/**
 * Discovers plugin AJAX actions and registers their WordPress hooks.
 *
 * An action directory contains PHP files named after the action, such as
 * `resources/actions/save-profile.php`. Each file returns an AjaxAction
 * instance. During an AJAX request the module maps the file to the hook
 * `wp_ajax_{plugin-slug}_{action}`.
 *
 * It always registers the `wp_ajax_nopriv_` hook too. That hook runs the action
 * only when `is_public()` returns true.
 *
 * The module loads only the action that the request names, because
 * `admin-ajax.php` answers one action per request:
 *
 * - A request for `{plugin-slug}_save-profile` loads `save-profile.php` and no
 *   other file.
 * - A request for anything else, such as WordPress's heartbeat or another
 *   plugin's action, loads no file.
 *
 * So an action that calls another action finds no hooks of the other registered.
 *
 * ## Reach for a REST route first
 *
 * For a new feature, a {@see \Zestry\WPToolkit\Modules\RestApi\Route} is usually
 * the better choice. The difference is more than the transport:
 *
 * - **A route publishes what it accepts.** Both take `#[Property]` on a typed
 *   property, checked and bound before your code runs. Only a route turns it
 *   into a schema that a client can read.
 * - **A route is callable by anything.** `admin-ajax.php` answers one URL with an
 *   `action` parameter, a WordPress convention. A route is an ordinary HTTP
 *   endpoint with a versioned namespace.
 * - **A route composes with the rest of this toolkit.** An
 *   {@see \Zestry\WPToolkit\Modules\Abilities\Ability} is reachable over REST,
 *   from an AI agent and from your own PHP at once. An AJAX action cannot take
 *   part.
 *
 * An action is served by `admin-ajax.php`, which WordPress's heartbeat and many
 * existing admin screens already call.
 *
 * @setup-hook init
 */
class Ajax extends Module implements Bootable {

	use WithFolderWalker;

	/**
	 * The `WP_Error` code of the module's own refusals.
	 *
	 * Three refusals use this code, and only the message differs:
	 *
	 * - A `permission_check()` that returns `false`.
	 * - A failed nonce check.
	 * - An unprivileged request to an action that does not allow one.
	 *
	 * A `WP_Error` returned from `permission_check()` is sent with its own code and
	 * message instead.
	 */
	const FORBIDDEN_ERROR_CODE = 'forbidden';

	/**
	 * The plugin-relative directory of action files.
	 */
	const ACTIONS_ROOT = 'resources/actions';

	/**
	 * Priority for the generated `wp_ajax_*`/`wp_ajax_nopriv_*` handlers.
	 *
	 * Any plugin can attach to `wp_ajax_{action}`. Running first lets this
	 * module's capability and nonce checks decide the request. Another callback
	 * could otherwise call `wp_send_json_*()` and `die()`, which skips them.
	 */
	private const HANDLER_PRIORITY = 1;

	/**
	 * Discovered actions by local name, once the directory has been walked.
	 *
	 * @var array<string, AjaxAction>|null
	 */
	private ?array $discovered = null;

	/**
	 * Every action file loaded so far, enabled or not, by local name.
	 *
	 * @var array<string, AjaxAction>
	 */
	private array $loaded = array();

	/**
	 * Determine whether the current request is handled by admin-ajax.php.
	 *
	 * Calls `wp_doing_ajax()`, not the `DOING_AJAX` constant, so the result passes
	 * through the `wp_doing_ajax` filter.
	 *
	 * @return bool True for an AJAX request.
	 */
	public function is_ajax_request(): bool {
		return \wp_doing_ajax();
	}

	/**
	 * Build the WordPress action name, namespaced to your plugin.
	 *
	 * @param string $name The local action name.
	 * @return string The namespaced action name.
	 */
	public function get_action_slug( string $name ): string {
		return $this->get_plugin()->get_namespaced_name( $name );
	}

	/**
	 * Create a nonce for an action and optional context.
	 *
	 * `$context` accepts an int as well as a string, such as a post ID. The method
	 * appends it to the action name either way, so `123` and `'123'` produce the same
	 * nonce.
	 *
	 * Only `null` and `''` mean "no context". A context of `0` scopes the nonce
	 * like any other value.
	 *
	 * @rationale
	 * Both guards test `null` and `''` only, so a post ID of `0` scopes the
	 * nonce. They have to test the same way, or minting and verifying disagree.
	 *
	 * @param string          $name The local action name.
	 * @param string|int|null $context The optional nonce context.
	 * @return string The generated nonce.
	 */
	public function create_action_nonce( string $name, string|int|null $context = null ): string {
		$action = $this->get_action_slug( $name );

		if ( null !== $context && '' !== $context ) {
			$action .= '_' . $context;
		}

		return \wp_create_nonce( $action );
	}

	/**
	 * Build the admin-ajax.php URL for an action.
	 *
	 * Pass `$context_key` to scope the nonce to one of the request arguments.
	 * `get_action_url( 'edit', array( 'post_id' => 123 ), 'post_id' )` creates the
	 * nonce against `123`, and the action's {@see AjaxAction::get_nonce_context()}
	 * must return `123` for verification to pass.
	 *
	 * @param string      $name The local action name.
	 * @param array       $args Request arguments.
	 * @param string|null $context_key Argument key whose value scopes the nonce.
	 * @return string The action URL.
	 * @throws \InvalidArgumentException When the named argument is not a string or an int.
	 */
	public function get_action_url( string $name, array $args = array(), ?string $context_key = null ): string {
		// The optional context argument must match the verifier's context value.
		$context = null !== $context_key && isset( $args[ $context_key ] ) ? $args[ $context_key ] : null;

		/*
		 * The value goes into a `string|int|null` parameter. An array or a float
		 * would raise a TypeError that names neither the key nor the call, so throw
		 * an InvalidArgumentException naming the key, as Path, Cron and RestApi do.
		 */
		if ( null !== $context && ! \is_string( $context ) && ! \is_int( $context ) ) {
			throw new \InvalidArgumentException(
				\sprintf(
					'Nonce context "%s" must be a string or an int, %s given.',
					\esc_html( $context_key ),
					\esc_html( \gettype( $context ) )
				)
			);
		}

		$nonce = $this->create_action_nonce( $name, $context );

		$args['_wpnonce'] = $nonce;
		$args['action']   = $this->get_action_slug( $name );
		return \add_query_arg( $args, \admin_url( 'admin-ajax.php' ) );
	}

	/**
	 * Verify the nonce supplied with the current request.
	 *
	 * `$context` must be the value the nonce was created with. As when creating, only
	 * `null` and `''` mean "no context". See {@see create_action_nonce()}.
	 *
	 * @param string          $name The local action name.
	 * @param string|int|null $context The optional nonce context.
	 * @return int|false The nonce age or false when invalid.
	 */
	public function verify_action_nonce( string $name, string|int|null $context = null ): int|false {
		$action = $this->get_action_slug( $name );

		if ( null !== $context && '' !== $context ) {
			$action .= '_' . $context;
		}

		$request_value = isset( $_REQUEST['_wpnonce'] ) ? \sanitize_text_field( \wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';

		return \wp_verify_nonce( $request_value, $action );
	}

	/**
	 * Load the requested action's file and register its WordPress hooks.
	 *
	 * Files directly below the root are actions. The basename is the action
	 * suffix: `delete-item.php` maps to the plugin slug, an underscore and
	 * `delete-item`.
	 *
	 * - The module loads only the file that the request's `action` names.
	 * - A request for another plugin's action registers nothing.
	 *
	 * The generated `wp_ajax_*` handler runs the action's `permission_check()`
	 * before it verifies the nonce. A nonce proves the request was intended, not
	 * that the requester may make it. So an unauthorized caller is refused
	 * whatever the nonce says.
	 *
	 * Logged-out access is opt-in per action:
	 *
	 * - The `wp_ajax_nopriv_` hook is always registered.
	 * - It reaches the real handler only when `is_public()` returns true.
	 * - Otherwise a handler that refuses with a 403 answers it.
	 *
	 * @rationale
	 * Registering every action loaded every file on every `admin-ajax.php`
	 * request, heartbeat included. A request reaches at most one action, and
	 * 500 actions added 2.2 MB to each heartbeat (measured Dec 2026). Loading
	 * one file also keeps a broken sibling from taking the others down.
	 *
	 * @return void
	 * @throws DiscoveryException When the requested file returns the wrong value.
	 *
	 * @internal
	 */
	public function register_actions(): void {
		$name = $this->get_requested_name();

		if ( null === $name ) {
			return;
		}

		$instance = $this->load_action( $name );

		if ( null !== $instance ) {
			$this->register_action( $name, $instance );
		}
	}

	/**
	 * The name an action is registered under, from the file it was discovered in.
	 *
	 * @param AjaxAction $action The instance to look up.
	 * @return string The `{plugin-slug}_{name}` name it is registered under.
	 * @throws \InvalidArgumentException When the instance was not discovered by this module.
	 */
	public function get_name_of( AjaxAction $action ): string {
		$name = \array_search( $action, $this->get_discovered_actions(), true );

		if ( false === $name ) {
			throw new \InvalidArgumentException(
				\sprintf( 'The given %s instance was not discovered by this Ajax module.', AjaxAction::class )
			);
		}

		return $this->get_action_slug( $name );
	}

	/**
	 * Every discovered action, keyed by its local name.
	 *
	 * The module keeps the instances, so {@see get_name_of()} compares against the
	 * instances a caller holds.
	 *
	 * @return array<string, AjaxAction> Wired instances keyed by local name.
	 * @throws DiscoveryException When a file returns the wrong value.
	 */
	public function get_discovered_actions(): array {
		if ( null !== $this->discovered ) {
			return $this->discovered;
		}

		$root_dir = $this->with( Path::class )->get_plugin_path( self::ACTIONS_ROOT );

		if ( ! \is_dir( $root_dir ) ) {
			$this->discovered = array();

			return $this->discovered;
		}

		$instances = array();

		foreach ( $this->walk_folder( $root_dir, array( 'php' ), 1 ) as $file ) {
			$name     = \basename( $file, '.php' );
			$instance = $this->load_action( $name );

			if ( null !== $instance ) {
				$instances[ $name ] = $instance;
			}
		}

		$this->discovered = $instances;

		return $this->discovered;
	}

	/**
	 * Register the requested action's handlers on an AJAX request.
	 *
	 * Other requests skip discovery. The module is built on the hook that
	 * `bootstrap.php` lists it under: `init` by default (its `@setup-hook`).
	 * That is before any wp_ajax_* dispatch.
	 *
	 * If the hook has already fired, registration happens immediately. This
	 * happens when your plugin runs late.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		if ( ! $this->is_ajax_request() ) {
			return;
		}

		$this->register_actions();
	}

	/**
	 * Read this action's declared arguments out of the request and onto it.
	 *
	 * WordPress gives an AJAX hook the superglobals slashed and unchecked, unlike a
	 * REST route's parameters.
	 * {@see \Zestry\WPToolkit\Modules\Request\Request::get_submitted_values()}
	 * reads and unslashes them, body then query string, in a route's order. The
	 * validation module then checks them against their schema.
	 *
	 * An action that declares no arguments reads the request itself.
	 *
	 * The method binds the arguments before the capability and nonce checks, which
	 * may read the values. It holds each rule's `check()` back, because a `check()`
	 * is your plugin's code and may look something up. The returned closure runs
	 * the held checks once the caller is allowed in.
	 *
	 * @param AjaxAction $instance The wired action.
	 * @return \Closure(): (true|\WP_Error)|\WP_Error What runs the rules once bound, or why the request was refused.
	 */
	private function bind_arguments( AjaxAction $instance ) {
		$validation = $this->with( Validation::class );

		if ( array() === $validation->get_properties( $instance ) ) {
			return static function () {
				return true;
			};
		}

		[ $values, $rules ] = $validation->resolve_holding_rules( $instance, $this->with( Request::class )->get_submitted_values( $instance ), 'rest_invalid_param' );

		if ( \is_wp_error( $values ) ) {
			return $values;
		}

		$validation->bind( $instance, $values );

		return $rules;
	}

	/**
	 * Bind one action's handlers to WordPress.
	 *
	 * @param string     $name     The action's local name.
	 * @param AjaxAction $instance The wired action.
	 * @return void
	 */
	private function register_action( string $name, AjaxAction $instance ): void {
		$slug = $this->get_action_slug( $name );

		$handler = function () use ( $instance, $name ) {
			/*
			 * Bind the arguments first, so a capability decision can name what it
			 * decides about: current_user_can( 'edit_post', $this->post_id ). Only the
			 * schema is checked here, and WordPress's checks have no side effect that a
			 * caller who is then refused could provoke. The rules wait until the caller
			 * is allowed in.
			 */
			$rules = $this->bind_arguments( $instance );

			if ( \is_wp_error( $rules ) ) {
				$this->send_invalid_json_error( $rules );
			}

			// Authorization next: a nonce proves intent, not permission, so the
			// action's explicit decision gates the request before any nonce work
			// or application code runs.
			$allowed = $instance->permission_check();

			if ( \is_wp_error( $allowed ) ) {
				$this->send_error( $allowed, 403 );
			}

			if ( true !== $allowed ) {
				$this->send_forbidden_json_error( \__( 'You are not allowed to access this action.', 'zestry-toolkit' ) );
			}

			// Enforce the action's nonce policy before invoking application code.
			if ( $instance->is_nonce_required() ) {
				$context = $instance->get_nonce_context();
				if ( ! $this->verify_action_nonce( $name, $context ) ) {
					$this->send_forbidden_json_error( \__( 'Invalid nonce.', 'zestry-toolkit' ) );
				}
			}

			// Allowed in: now the rules.
			$verdict = $rules();

			if ( \is_wp_error( $verdict ) ) {
				$this->send_invalid_json_error( $verdict );
			}

			$result = $instance->handle();

			if ( \is_wp_error( $result ) ) {
				$this->send_error( $result, 500 );
			}

			\wp_send_json_success( $result );
		};

		$nopriv_forbidden_handler = function () {
			// Reject unauthenticated requests unless the action explicitly allows them.
			$this->send_forbidden_json_error( \__( 'You are not allowed to access this action.', 'zestry-toolkit' ) );
		};

		\add_action( 'wp_ajax_' . $slug, $handler, self::HANDLER_PRIORITY );

		\add_action(
			'wp_ajax_nopriv_' . $slug,
			// Logged-out access is opt-in on individual action classes.
			$instance->is_public() ? $handler : $nopriv_forbidden_handler,
			self::HANDLER_PRIORITY
		);
	}

	/**
	 * Send a refusal for arguments that failed their checks.
	 *
	 * @param \WP_Error $error The refusal, carrying each problem by path.
	 * @return void
	 */
	private function send_invalid_json_error( \WP_Error $error ): void {
		$data = $error->get_error_data();

		$this->send_error(
			new \WP_Error(
				$error->get_error_code(),
				$error->get_error_message(),
				array(
					'params' => \is_array( $data ) ? ( $data['params'] ?? array() ) : array(),
					'errors' => \is_array( $data ) ? ( $data['errors'] ?? array() ) : array(),
				)
			),
			400
		);
	}

	/**
	 * Send an error as `{"success":false,"data":{"code":…,"message":…}}`.
	 *
	 * Every refusal and failure has this one shape. The error's data joins the
	 * object, without its `status`, which is the response's own status.
	 *
	 * @param \WP_Error $error    The error.
	 * @param int       $fallback The status when its data names none.
	 * @return void
	 */
	private function send_error( \WP_Error $error, int $fallback ): void {
		$data = $error->get_error_data();
		$body = array(
			'code'    => $error->get_error_code(),
			'message' => $error->get_error_message(),
		);

		if ( \is_array( $data ) ) {
			unset( $data['status'] );
			$body += $data;
		} elseif ( null !== $data && '' !== $data ) {
			$body['data'] = $data;
		}

		\wp_send_json_error( $body, self::get_error_status( $error, $fallback ) );
	}

	/**
	 * Send a refusal as JSON, with the shared forbidden error code.
	 *
	 * @param string $message Human-readable reason for the refusal.
	 * @return void
	 */
	private function send_forbidden_json_error( string $message ): void {
		$this->send_error( new \WP_Error( self::FORBIDDEN_ERROR_CODE, $message ), 403 );
	}

	/**
	 * The local name of this plugin's action the request asks for, or null.
	 *
	 * The method reads `$_REQUEST['action']` as a scalar, as `admin-ajax.php`
	 * does, so it compares the name that WordPress dispatches on. It returns null
	 * for another plugin's action and for a name that no file in the root carries.
	 *
	 * The folder walk decides which files are actions. A name that reaches outside
	 * the root, or names a private file, never matches.
	 *
	 * @return string|null The action's local name.
	 */
	private function get_requested_name(): ?string {
		// Routing on the name is not acting on the request: the handler this
		// selects checks the capability and the nonce before anything runs. Not
		// sanitized, since it is only ever compared against the filenames.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$requested = isset( $_REQUEST['action'] ) && \is_scalar( $_REQUEST['action'] ) ? \wp_unslash( (string) $_REQUEST['action'] ) : '';
		$prefix    = $this->get_action_slug( '' );

		if ( ! \str_starts_with( $requested, $prefix ) || $prefix === $requested ) {
			return null;
		}

		$name     = \substr( $requested, \strlen( $prefix ) );
		$root_dir = $this->with( Path::class )->get_plugin_path( self::ACTIONS_ROOT );

		if ( ! \is_dir( $root_dir ) || ! \in_array( $name . '.php', $this->walk_folder( $root_dir, array( 'php' ), 1 ), true ) ) {
			return null;
		}

		return $name;
	}

	/**
	 * Load one action file, wired, or null when it is switched off.
	 *
	 * The module keeps the instance by name. An action loaded for the request and
	 * the same action found by {@see get_discovered_actions()} are one instance.
	 * That is what {@see get_name_of()} compares.
	 *
	 * @param string $name The action's local name; its file is `{name}.php` in the root.
	 * @return AjaxAction|null The wired action, or null when it is not enabled.
	 * @throws DiscoveryException When the file returns the wrong value.
	 */
	private function load_action( string $name ): ?AjaxAction {
		if ( ! \array_key_exists( $name, $this->loaded ) ) {
			$action_file = $this->with( Path::class )->get_plugin_path( self::ACTIONS_ROOT ) . '/' . $name . '.php';
			$instance    = require $action_file;

			if ( ! $instance instanceof AjaxAction ) {
				// Loading arbitrary files would hide configuration errors until dispatch.
				throw new DiscoveryException(
					\sprintf(
						'The file "%s" must return an instance of %s. Got: %s',
						\esc_html( $action_file ),
						AjaxAction::class,
						\esc_html( \is_object( $instance ) ? $instance::class : \gettype( $instance ) )
					)
				);
			}

			// Wire the action so it behaves like a module: the plugin assigned,
			// so `with()` works before handle() runs.
			$this->get_plugin()->wire( $instance );

			$this->loaded[ $name ] = $instance;
		}

		// A switched-off action is wired first, so is_enabled() can reach a module
		// with `with()`. The module then registers nothing for it.
		return $this->loaded[ $name ]->is_enabled() ? $this->loaded[ $name ] : null;
	}

	/**
	 * The status an error's data names, or a fallback.
	 *
	 * @param \WP_Error $error    The error.
	 * @param int       $fallback The status when its data names none.
	 * @return int
	 */
	private static function get_error_status( \WP_Error $error, int $fallback ): int {
		$data = $error->get_error_data();

		return \is_array( $data ) && \is_int( $data['status'] ?? null ) ? $data['status'] : $fallback;
	}
}
