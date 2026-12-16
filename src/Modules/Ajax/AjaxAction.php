<?php

/**
 * AJAX API: AjaxAction base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Ajax;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;
use Zestry\WPToolkit\Kernel\Traits\WithEnablement;

/**
 * Base class for file-based AJAX action handlers.
 *
 * An action file returns a subclass instance. The Ajax module:
 *
 * - assigns the shared plugin,
 * - checks authorization with `permission_check()`,
 * - verifies the nonce when `is_nonce_required()` returns true,
 * - calls `handle()` and sends what it returns as JSON.
 *
 * For example, `save-profile.php` can return `current_user_can( 'edit_user', $id )`
 * from `permission_check()`, override `get_nonce_context()` with the profile ID,
 * and implement `handle()`. A route and an ability have the same two methods.
 *
 * `permission_check()` is abstract, so every action makes an explicit allow or
 * refuse decision. A nonce proves the request was intended (CSRF protection),
 * not that the user is permitted. Both checks run before `handle()`.
 *
 * A file at `resources/actions/save-profile.php` registers as
 * `wp_ajax_{plugin-slug}_save-profile` (see {@see Ajax::get_action_slug()}).
 * `wp zt make action <name>` generates a starting point.
 *
 * The page that triggers the action gets its URL, with a nonce attached, from
 * the Ajax module: `$ajax->get_action_url( 'save-profile' )`. The module refuses
 * the request before `handle()` runs in two cases:
 *
 * - `permission_check()` refuses it.
 * - `is_nonce_required()` returns true, its default, and the nonce does not
 *   verify.
 *
 * ## What it takes
 *
 * Declare each input as a typed property with
 * {@see \Zestry\WPToolkit\Modules\Validation\Property}, as in a route and an
 * ability. Read it as `$this->post_id`:
 *
 * ```
 * #[Property( 'Which post to act on.' )]
 * public int $post_id;
 * ```
 *
 * Before `permission_check()` runs, the module:
 *
 * - checks the value against its schema,
 * - casts it,
 * - cleans it with each rule's `sanitize()`,
 * - binds it.
 *
 * A capability decision can then name what it decides about:
 * `current_user_can( 'edit_post', $this->post_id )`.
 *
 * The rules' `check()` methods run after the capability and nonce checks pass.
 *
 * An argument that does not fit, or a required argument left out, is refused
 * before `handle()` runs. The response is a 400 with this body:
 *
 * ```json
 * {"success":false,"data":{"code":"rest_invalid_param","message":…,"params":[…],"errors":{"guests[1].email":…}}}
 * ```
 *
 * Nothing publishes an action's schema, so its descriptions need no translation.
 *
 * A bound value is also unslashed. WordPress gives an AJAX hook `$_REQUEST`
 * with its slashes, but unslashes a REST route's parameters. An action that
 * declares no arguments reads the request itself and must call `wp_unslash()`.
 *
 * @stub action.php.stub
 */
abstract class AjaxAction implements PluginAware {

	use WithPlugin;
	use WithEnablement;

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * @return void
	 */
	final public function __construct() {}

	/**
	 * Decide whether the current request may run this action.
	 *
	 * Runs before the nonce check and before `handle()`.
	 *
	 * - Return false to refuse the request with a 403.
	 * - Return a `WP_Error` to say why. Its message reaches the caller, with the
	 *   `status` in its data, or 403.
	 *
	 * A typical implementation returns a `current_user_can()` call, with a resource
	 * id for meta capabilities. The method is abstract, so every action makes its
	 * own decision. An action open to any logged-in user returns `true`.
	 *
	 * Declared properties are already bound: checked against their schema, cast,
	 * and cleaned by each rule's `sanitize()`. The check can decide on `$this->id`.
	 *
	 * No rule's `check()` has run yet. The rules run after this method and the
	 * nonce check allow the request.
	 *
	 * @return bool|\WP_Error True when the current user may run the action.
	 */
	abstract public function permission_check(): bool|\WP_Error;

	/**
	 * Decide whether logged-out visitors may run the action.
	 *
	 * Return true only for endpoints designed for unauthenticated requests. The
	 * default keeps the generated `wp_ajax_nopriv_` hook refusing with a 403.
	 *
	 * > [!CAUTION]
	 * > **A nonce does not protect an unauthenticated action.** Every anonymous
	 * > visitor shares the nonce for an action, and an attacker gets one from any
	 * > page that embeds `get_action_url()`. Treat every request as hostile: check
	 * > input, rate-limit, and add your own per-request token.
	 *
	 * @return bool Whether logged-out visitors may run this action.
	 */
	public function is_public(): bool {
		return false;
	}

	/**
	 * Return the value that scopes the action's nonce, or null.
	 *
	 * Return a resource identifier, such as a post ID, to create a nonce that
	 * cannot be reused for another resource. A raw int is accepted as it is:
	 * `return $this->post_id;` works. Declared properties are bound before this
	 * method runs, and the whole `string|int|null` range reaches
	 * {@see Ajax::verify_action_nonce()}.
	 *
	 * The value must match the one the nonce was created with:
	 *
	 * - the third argument to {@see Ajax::create_action_nonce()}, or
	 * - the argument that the `$context_key` of {@see Ajax::get_action_url()} names.
	 *
	 * Return null to scope the nonce to the action name alone.
	 *
	 * @return string|int|null Nonce context, or null for the default scope.
	 */
	public function get_nonce_context(): string|int|null {
		return null;
	}

	/**
	 * Decide whether the dispatcher must verify a nonce.
	 *
	 * A nonce protects state-changing endpoints against CSRF for authenticated
	 * users. It gives no CSRF protection on the public (`wp_ajax_nopriv_`) path,
	 * see {@see is_public()}. Requiring a nonce on an action that also allows
	 * unauthenticated access gives a false sense of security.
	 *
	 * Override this method only for an endpoint that takes no nonce on purpose,
	 * such as a public webhook.
	 *
	 * @return bool Whether a request nonce is required.
	 */
	public function is_nonce_required(): bool {
		return true;
	}

	/**
	 * The action name this is dispatched under.
	 *
	 * The name is your plugin slug, an underscore and your filename.
	 * `resources/actions/save-draft.php` answers to `{plugin-slug}_save-draft`,
	 * because `wp_ajax_*` is one namespace shared by every plugin. JavaScript
	 * sends this value as its `action` parameter.
	 *
	 * @return string
	 */
	final public function get_name(): string {
		return $this->with( Ajax::class )->get_name_of( $this );
	}

	/**
	 * Do the work, once the caller is authorized and every rule has passed.
	 *
	 * Return what the caller should get. The module sends it as
	 * `{"success":true,"data":…}`.
	 *
	 * Return a `WP_Error` for a failure the caller should see. The module sends
	 * `{"success":false,"data":[{"code":…,"message":…}]}` with the `status` in its
	 * data, or 500. As in a route and an ability, you do not send a response or
	 * end the request yourself.
	 *
	 * @return mixed What to send back, or a `WP_Error`.
	 */
	abstract public function handle(): mixed;
}
