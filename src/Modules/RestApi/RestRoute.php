<?php

/**
 * REST API: RestRoute base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\RestApi;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;
use Zestry\WPToolkit\Kernel\Traits\WithEnablement;
use WP_REST_Request;

/**
 * Base class for a file-based REST API route that handles one HTTP method.
 *
 * A route file returns a {@see Route}, which wraps a `RestRoute` instance.
 * `Route` declares the method, version and URL pattern. This class does the
 * work (see {@see RestApi}).
 *
 * Inside it, `$this->with()` gives you any module. Before `handle()` runs, the
 * module sets each declared property to the checked value from the request.
 * See [`Property`](../validation/property.md).
 *
 * A response `schema()` is published only if you override it.
 *
 * A route file describes its permission and its bound parameters, and
 * implements one `handle()` for the method its `Route` declares.
 *
 * One file handles one HTTP method. `get.php` and `post.php` for the same
 * resource are two route files, each with its own `permission_check()` and
 * properties. Shared code goes in two places:
 *
 * - Logic, such as loading the resource: a module of your own, reached with
 *   `with()`.
 * - A limit: a rule class (`wp zt make rule`).
 */
abstract class RestRoute implements PluginAware {

	use WithPlugin;
	use WithEnablement;

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * @return void
	 */
	final public function __construct() {}

	/**
	 * Decide whether the current request may reach this route.
	 *
	 * Return false to refuse the request with a 401 or 403. Return `true`
	 * explicitly from a route open to the public.
	 *
	 * To refuse with a message, use {@see deny()}. If you return your own
	 * `WP_Error`, add `'status' => 403`, or it goes out as a 500.
	 *
	 * ## Authentication is already done: this method is authorization
	 *
	 * WordPress has identified the caller before this method runs:
	 *
	 * | How the caller signed in | What `current_user_can()` sees |
	 * | --- | --- |
	 * | A login cookie with a valid `wp_rest` nonce | that user |
	 * | An application password (for scripts) | that user |
	 * | A login cookie with a wrong nonce | the request never reaches this method: a 403 |
	 * | A login cookie with no nonce | a logged-out visitor (user 0) |
	 *
	 * `current_user_can()` is usually the whole answer, and its `false` gives the
	 * right status. {@see deny()} adds a message. {@see is_application_password()}
	 * tells you when to refuse a long-lived credential.
	 *
	 * ## Your arguments are already bound
	 *
	 * Every declared property holds what the caller sent. It is checked against
	 * its schema, cast, and cleaned by each rule's `sanitize()` (see
	 * [Rule](../validation/rule.md)). Decide on `$this->id`, the value
	 * `handle()` acts on.
	 *
	 * ```
	 * public function permission_check( WP_REST_Request $request ): bool|\WP_Error {
	 *     return current_user_can( 'edit_post', $this->id );
	 * }
	 * ```
	 *
	 * - Do not decide on `$request['id']`. It holds the value as sent: `?ids=1,2`
	 *   is the string `"1,2"` there, and `array( 1, 2 )` in `$this->ids`.
	 * - A rule's `check()` has not run yet. It runs after this method allows the
	 *   request, so a refused caller never learns what it would have said.
	 * - An optional property that the caller left out holds its default.
	 *
	 * ## A public route is public to the internet
	 *
	 * `return true;` means anyone can call the route, signed in or not. Every
	 * logged-out visitor shares one nonce (user id 0), so a nonce does not make
	 * an anonymous route safe. Treat everything that reaches it as hostile:
	 *
	 * - Check and clean every input.
	 * - Rate-limit by IP or by another key you control.
	 * - Add a token of your own that your page sends with the submission.
	 *
	 * @param WP_REST_Request $request The current REST request.
	 * @return bool|\WP_Error True to allow the request, false or a WP_Error to refuse it.
	 *
	 * @rationale
	 * WordPress also calls this method to build the `Allow` header for a request
	 * to another method on the same path. Such a request rarely carries this
	 * route's fields. A required property it did not send is unset, and reading
	 * it leaves this method out of the header.
	 */
	abstract public function permission_check( WP_REST_Request $request ): bool|\WP_Error;

	/**
	 * Handle the request.
	 *
	 * Runs only after permission_check() has allowed the request. By then every
	 * rule on the declared properties (see
	 * {@see \Zestry\WPToolkit\Modules\Validation\Property}) has passed, and the
	 * values are bound. Read `$this->id`, not `$request`.
	 *
	 * Return what the caller gets. WordPress passes it through `rest_ensure_response()`:
	 *
	 * - An array or a scalar is sent as JSON with a 200.
	 * - A `WP_REST_Response` sets its own status and headers.
	 * - A `WP_Error` becomes an error response with the `status` in its data.
	 *
	 * @param WP_REST_Request $request The current REST request.
	 * @return mixed The data to send, a WP_REST_Response or a WP_Error.
	 */
	abstract public function handle( WP_REST_Request $request ): mixed;

	/**
	 * Describe the shape of this route's response, conforming to JSON Schema.
	 *
	 * Optional. Left out, the route publishes no schema.
	 *
	 * The schema documents the response that handle() returns, not what a request
	 * accepts. A client retrieves it with an OPTIONS request or `?context=help`.
	 *
	 * @return array<string, mixed>|null A JSON Schema description of the response, or null to publish none.
	 */
	public function schema(): ?array {
		return null;
	}

	/**
	 * State the parts of an argument's schema an attribute cannot carry.
	 *
	 * The usual use is a translated description. An attribute allows only
	 * constant expressions, so `__()` cannot go inside one. Leave the
	 * description off the attribute and name the argument here:
	 *
	 * ```
	 * // Still the declaration: the type, the default and the binding come from
	 * // here. Only the description moved.
	 * #[Property]
	 * public string $order_by = 'date';
	 *
	 * public function args(): array {
	 *     return array(
	 *         'order_by' => array( 'description' => __( 'How to sort.', 'acme-plugin' ) ),
	 *     );
	 * }
	 * ```
	 *
	 * What you return is merged into the args your declared properties already
	 * produce (see [`Property`](../validation/property.md)), keyed by argument
	 * name. An argument you name nothing for keeps everything it had.
	 *
	 * Values computed at runtime, like the list of post types, go here too:
	 * `'enum' => get_post_types()`.
	 *
	 * **Write the entries flat, as `register_rest_route()` does, not under
	 * `properties`:**
	 *
	 * ```
	 * // Right.
	 * return array( 'order_by' => array( 'description' => '...' ) );
	 *
	 * // Wrong: registers two parameters called "type" and "properties".
	 * return array( 'type' => 'object', 'properties' => array( ... ) );
	 * ```
	 *
	 * An entry is a map, and a map is merged into the derived entry. A list, such
	 * as an `enum`, is replaced whole. `required` is a boolean on the entry.
	 *
	 * An argument with no property behind it is published and nothing binds it.
	 * Read its value from `$request`.
	 *
	 * @return array<string, array<string, mixed>> Partial schemas, keyed by argument name.
	 *
	 * @rationale
	 * An entry may carry `validate_callback` and `sanitize_callback`, which JSON
	 * Schema has no keyword for.
	 *
	 * - Everything you write wins, and both callbacks run before
	 *   {@see permission_check()}.
	 * - A `validate_callback` replaces the schema check of that argument, not
	 *   its rules. Their `check()` still runs after `permission_check()`.
	 * - The property is built from what your callback lets through, so refuse
	 *   anything its type cannot hold.
	 * - A `sanitize_callback` changes what `$request` holds and what the
	 *   property is built from.
	 * - WordPress checks an unbound argument against its schema when it states a
	 *   `type`, even beside a `sanitize_callback`.
	 */
	public function args(): array {
		return array();
	}

	/**
	 * Refuse the request with the status that tells a client what to do next.
	 *
	 * The status comes from `rest_authorization_required_code()`: **401 when
	 * nobody is logged in, 403 when someone is.** A 401 tells a client to
	 * authenticate and retry. A 403 tells it that retrying will not help.
	 *
	 * Returning `false` gives the same status with WordPress's generic message.
	 * This method adds a message that names the reason.
	 *
	 * Give a `$code` when a client has to tell your refusals apart. **Messages
	 * are translated, so a client cannot branch on them.** The code is the only
	 * stable part of the response:
	 *
	 * ```
	 * return $this->deny( __( 'Your trial has ended.', 'acme-plugin' ), 'trial_expired' );
	 * // {"code":"trial_expired","message":"Your trial has ended.", ...}
	 * ```
	 *
	 * A code does not start with your plugin slug. The default is core's
	 * `rest_forbidden`, so a client that handles it generically keeps working.
	 * Pick a code unlikely to clash with core's, such as `trial_expired`.
	 *
	 * @param string $message Why the request is refused, already translated.
	 * @param string $code    Distinguishes this refusal from your others.
	 * @return \WP_Error An error carrying that message and code at the right status.
	 */
	protected function deny( string $message, string $code = 'rest_forbidden' ): \WP_Error {
		return new \WP_Error(
			$code,
			$message,
			array( 'status' => \rest_authorization_required_code() )
		);
	}

	/**
	 * Whether an application password authenticated this request.
	 *
	 * An application password is a long-lived WordPress credential, often kept
	 * in a script. Accepting one needs nothing from you.
	 *
	 * A route that changes credentials or billing can refuse it, to require a
	 * person:
	 *
	 * ```
	 * if ( $this->is_application_password() ) {
	 *     return $this->deny( __( 'This action requires an interactive session.', 'acme-plugin' ) );
	 * }
	 * ```
	 *
	 * @return bool True when the request authenticated with an application password.
	 */
	protected function is_application_password(): bool {
		return null !== $this->get_application_password_uuid();
	}

	/**
	 * The UUID of the application password that authenticated this request.
	 *
	 * Identifies which credential was used, so you can log or revoke it. Returns
	 * null when the request did not use one.
	 *
	 * @return string|null The password's UUID, or null.
	 */
	protected function get_application_password_uuid(): ?string {
		if ( ! \function_exists( 'rest_get_authenticated_app_password' ) ) {
			return null;
		}

		$uuid = \rest_get_authenticated_app_password();

		return \is_string( $uuid ) ? $uuid : null;
	}
}
