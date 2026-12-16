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
 * Action files return a subclass instance. The Ajax module assigns the shared
 * plugin, checks authorization via `permission_check()`, verifies the nonce when
 * required, calls `handle()` and sends what it returns as JSON. For example, an
 * action named `save-profile.php` may return `current_user_can( 'edit_user', $id )`
 * from `permission_check()`, override `get_nonce_context()` with the profile ID,
 * and implement `handle()`. A route and an ability have the same two methods.
 *
 * Authorization is deliberately not optional: `permission_check()` is abstract,
 * so every action must make an explicit allow/deny decision. A nonce proves the
 * request was intended (anti-CSRF); it does not prove the user is permitted, so
 * the two checks are separate and both run before `handle()`.
 *
 * A file at `resources/actions/save-profile.php` registers as
 * `wp_ajax_{plugin}-save-profile` (see {@see Ajax::get_action_slug()}).
 * `wp zt make action <name>` generates a starting point.
 * The page that triggers this action gets its URL (with a nonce attached) from
 * the Ajax module: `$ajax->get_action_url( 'save-profile' )`. The request is
 * rejected before `handle()` runs if `permission_check()` refuses it, or (since
 * `is_nonce_required()` defaults to true) if the request's nonce does not verify.
 *
 * ## What it takes
 *
 * Declare each input with
 * {@see \Zestry\WPToolkit\Modules\Validation\Property} on a typed
 * property, the same way a route and an ability do, and read it as
 * `$this->post_id`:
 *
 * ```
 * #[Property( 'Which post to act on.' )]
 * public int $post_id;
 * ```
 *
 * The value is checked against its schema, cast and cleaned by each rule's
 * `sanitize()`, then bound before `permission_check()` runs, so a capability
 * decision can name what it is deciding about: `current_user_can( 'edit_post',
 * $this->post_id )`. Its rules run once the capability and nonce checks have
 * passed, so a caller turned away never learns what a rule's `check()` would
 * have said. An argument that does not fit, or a required one left out, is
 * answered before `handle()` runs with a 400 and
 * `{"success":false,"data":{"code":"rest_invalid_param","message":…,"params":[…],"errors":{"guests[1].email":…}}}`.
 * Nothing publishes an action's schema, so its descriptions are never read and
 * need no translating.
 *
 * It is also unslashed. WordPress hands an AJAX hook `$_REQUEST` exactly as it
 * arrived, slashes and all, where it unslashes a REST route's parameters first —
 * so an action reading the request itself has to remember `wp_unslash()`, and
 * one that declares its arguments does not.
 *
 * An action that declares none reads the request itself, and nothing here
 * touches it.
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
	 * Decide whether the current request is authorized to run this action.
	 *
	 * Runs before the nonce check and before `handle()`. Return false to reject
	 * the request with a 403, or a `WP_Error` to say why -- its message reaches
	 * the caller, with the `status` in its data or 403. Typical implementations
	 * return a `current_user_can()` call, optionally with a resource id for meta
	 * capabilities.
	 *
	 * Declared properties are already bound -- checked against their schema,
	 * cast, and cleaned by each rule's `sanitize()` -- so a check can decide on
	 * `$this->id`. No rule's `check()` has run yet: the rules run once this and
	 * the nonce allow the request. This is required
	 * so authorization is a conscious, per-action decision rather than an omission;
	 * an action open to any logged-in user should `return true;` explicitly.
	 *
	 * @return bool|\WP_Error True when the current user may run the action.
	 */
	abstract public function permission_check(): bool|\WP_Error;

	/**
	 * Determine whether logged-out visitors may invoke the action.
	 *
	 * Return true only for endpoints designed for unauthenticated requests; the
	 * default keeps the generated `wp_ajax_nopriv_` hook protected with a 403.
	 *
	 * Security note: a nonce does NOT protect an unauthenticated endpoint. For a
	 * logged-out visitor WordPress mints nonces under user id 0 with an empty
	 * session token, so a nonce for a given action is effectively shared by every
	 * anonymous visitor within the tick window and any attacker can generate one by
	 * loading a page that embeds get_action_url(). A public action must therefore
	 * treat every request as hostile: validate and sanitize all input, rate-limit,
	 * and use its own per-request token where genuine CSRF protection is needed.
	 *
	 * @return bool Whether logged-out visitors may run this action.
	 */
	public function is_public(): bool {
		return false;
	}

	/**
	 * Return the optional value used to scope the action nonce.
	 *
	 * Returning a resource identifier, such as a post ID, creates a nonce that
	 * cannot be reused for a different resource. A raw int is accepted as-is --
	 * `return $this->post_id;` works, since declared properties are bound before
	 * this runs and the whole
	 * `string|int|null` range survives dispatch into
	 * {@see Ajax::verify_action_nonce()}. Whatever you return has to match the
	 * value the nonce was minted with, either the third argument to
	 * {@see Ajax::create_action_nonce()} or the argument
	 * {@see Ajax::get_action_url()}'s `$context_key` names. Return null to
	 * scope the nonce to the action name alone.
	 *
	 * @return string|int|null Nonce context, or null for the default scope.
	 */
	public function get_nonce_context(): string|int|null {
		return null;
	}

	/**
	 * Determine whether the dispatcher must validate a nonce.
	 *
	 * Nonce verification protects state-changing endpoints against CSRF for
	 * authenticated users. It provides no CSRF protection on the public
	 * (`wp_ajax_nopriv_`) path — see is_public() — so requiring a nonce
	 * on an action that also allows unauthenticated access is a false sense of
	 * security. Override this only for deliberately nonce-free endpoints such as a
	 * public webhook.
	 *
	 * @return bool Whether a request nonce is required.
	 */
	public function is_nonce_required(): bool {
		return true;
	}

	/**
	 * The action name this is dispatched under.
	 *
	 * Your filename with the plugin slug prefixed, since `wp_ajax_*` is one
	 * namespace shared by every plugin: `resources/actions/save-draft.php` answers to
	 * `{plugin-slug}_save-draft`. This is the value JavaScript sends as its
	 * `action` parameter.
	 *
	 * @return string
	 */
	final public function get_name(): string {
		return $this->with( Ajax::class )->get_name_of( $this );
	}

	/**
	 * Do the thing, once the caller is authorized and every rule has passed.
	 *
	 * Return what the caller should get: it is sent as
	 * `{"success":true,"data":…}`. Return a `WP_Error` for a failure the caller
	 * should see, sent as `{"success":false,"data":[{"code":…,"message":…}]}`
	 * with the `status` in its data, or 500. Like a route's and an ability's
	 * `handle()`, nothing here needs to send a response or end the request.
	 *
	 * @return mixed What to send back, or a `WP_Error`.
	 */
	abstract public function handle(): mixed;
}
