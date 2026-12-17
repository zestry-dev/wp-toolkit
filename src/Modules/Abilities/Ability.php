<?php

/**
 * Abilities API: Ability base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Abilities;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\PluginAware;
use Zestry\WPToolkit\Kernel\Traits\WithPlugin;
use Zestry\WPToolkit\Kernel\Traits\WithEnablement;

/**
 * One thing your plugin can do, described for another program to call.
 *
 * A file in `resources/abilities/` returns one of these. Its filename is the
 * name it registers under: `create-order.php` becomes
 * `{plugin-slug}/create-order`.
 *
 * A public ability gets a REST endpoint. An MCP adapter turns the same
 * registration into a tool that an AI agent can call. It works from your
 * `description()` and the schemas of your input and output alone.
 *
 * Use a {@see \Zestry\WPToolkit\Modules\RestApi\Route} for a URL that
 * developers read about. Use an ability when a program must understand the
 * operation without documentation.
 *
 * - `description()` is the whole brief an agent gets, to decide whether to call
 *   the ability.
 * - The declared properties, or `input_schema()`, tell the agent what to send.
 *
 * @stub ability.php.stub
 *
 * @example An ability
 * ```
 * use Acme\Plugin\Core\Modules\Abilities\Ability;
 * use Acme\Plugin\Core\Modules\Abilities\Effect;
 * use Acme\Plugin\Core\Modules\Validation\Property;
 *
 * return new class extends Ability {
 *
 *     public function label(): string {
 *         return __( 'Cancel an order', 'acme-plugin' );
 *     }
 *
 *     public function description(): string {
 *         return __(
 *             'Cancels an order that has not shipped yet and restocks its items. Refunds are not issued.',
 *             'acme-plugin'
 *         );
 *     }
 *
 *     public function effect(): Effect {
 *         return Effect::Update;
 *     }
 *
 *     #[Property( 'The order to cancel.' )]
 *     public int $order_id;
 *
 *     public function permission_check( mixed $input ): bool {
 *         return current_user_can( 'edit_shop_orders', $this->order_id );
 *     }
 *
 *     public function handle( mixed $input ): mixed {
 *         return array( 'cancelled' => acme_cancel_order( $this->order_id ) );
 *     }
 * };
 * ```
 */
abstract class Ability implements PluginAware {

	use WithPlugin;
	use WithEnablement;

	/**
	 * Prevent direct construction from bypassing plugin initialization.
	 *
	 * @return void
	 */
	final public function __construct() {}

	/**
	 * A short, translated name for this ability.
	 *
	 * WordPress shows it wherever abilities are listed. Use a few words.
	 *
	 * @return string
	 */
	abstract public function label(): string;

	/**
	 * What this ability does, in prose.
	 *
	 * An agent reads only this text to decide whether to call your ability.
	 * Write an instruction to a capable stranger:
	 *
	 * - What the ability does.
	 * - What it does not do.
	 * - Anything that would surprise someone who guessed from the label.
	 *
	 * Example: "Cancels an order that has not shipped yet and restocks its items.
	 * Refunds are not issued."
	 *
	 * @return string
	 */
	abstract public function description(): string;

	/**
	 * What running this does to the site.
	 *
	 * You must state it. WordPress turns it into the HTTP method that the REST
	 * endpoint demands, and answers every other method with `405`.
	 *
	 * If you skip it, WordPress assumes the ability is not read-only, so only
	 * `POST` would work. See {@see Effect}.
	 *
	 * @return Effect
	 */
	abstract public function effect(): Effect;

	/**
	 * Whether the current user may run this.
	 *
	 * Runs before {@see handle()}, on every way into the ability: REST, MCP and
	 * your own PHP. Put the capability check here, not in `handle()`.
	 *
	 * Declared properties are already bound, so the check can name the thing
	 * being acted on: `current_user_can( 'edit_post', $this->id )`. They are
	 * checked against their schema, cast, and cleaned by each rule's `sanitize()`.
	 *
	 * The order is: input schema, bind, `permission_check()`, each rule's
	 * `check()`, `handle()`. A refused caller never learns what a rule would have
	 * said.
	 *
	 * Unlike {@see \Zestry\WPToolkit\Modules\RestApi\Route::permission_check()},
	 * this method returns a plain `bool`, so it cannot return a `WP_Error`.
	 * WordPress replaces a `false` with its own message before the caller sees
	 * it. A check cannot leak why it refused someone.
	 *
	 * @param mixed $input The validated input, in the shape input_schema() describes.
	 * @return bool
	 */
	abstract public function permission_check( mixed $input ): bool;

	/**
	 * Do the thing.
	 *
	 * Runs only after the input has been checked against {@see input_schema()} and
	 * {@see permission_check()} has passed. WordPress checks your return value
	 * against {@see output_schema()}. A result that disagrees with the schema is
	 * an error, and the caller never receives it.
	 *
	 * Return a `WP_Error` for a failure the caller should see. Whatever called
	 * your ability reads its message, so write a sentence, not a code.
	 *
	 * Declared properties are bound by now. Read `$this->order_id`, not
	 * `$input['order_id']`.
	 *
	 * @param mixed $input The validated input.
	 * @return mixed The result, or a `WP_Error`.
	 */
	abstract public function handle( mixed $input ): mixed;

	/**
	 * The name this ability is registered under.
	 *
	 * The name is `{plugin-slug}/` and your filename, because abilities share one
	 * registry with every other plugin: `create-order.php` gives
	 * `{plugin-slug}/create-order`. A client calls this name, and it appears in
	 * `wp-json/wp-abilities/v1/abilities`.
	 *
	 * The filename is used as written. WordPress accepts only lowercase letters,
	 * digits and dashes in either half. For a filename with any other character,
	 * the module throws a `DiscoveryException` that names the file, at boot.
	 *
	 * `create_order.php` throws, so spell the filename with dashes.
	 *
	 * @return string
	 */
	final public function get_name(): string {
		return $this->abilities()->get_name_of( $this );
	}

	/**
	 * JSON Schema for what this ability accepts.
	 *
	 * WordPress checks the input against this schema before your code runs, so
	 * `handle()` never sees input that does not fit.
	 *
	 * The toolkit builds the schema from your declared properties (see
	 * {@see \Zestry\WPToolkit\Modules\Validation\Property}), and binds the values
	 * onto the object. Your array is merged into the generated schema. A property
	 * you do not mention stays as generated.
	 *
	 * An attribute argument allows only constant expressions, so `__()` cannot go
	 * inside one. To translate a description, leave it off the attribute and name
	 * the property here:
	 *
	 * ```
	 * // Still the declaration: the type, the required-ness and the binding are
	 * // all still coming from here. Only the description moved.
	 * #[Property]
	 * public int $order_id;
	 *
	 * public function input_schema(): array {
	 *     return array(
	 *         'properties' => array(
	 *             'order_id' => array( 'description' => __( 'The order to cancel.', 'acme-plugin' ) ),
	 *         ),
	 *     );
	 * }
	 * ```
	 *
	 * - A keyed map is merged into the built schema, so the rest of that property
	 *   stays.
	 * - A list, such as `required` or an `enum`, is replaced whole.
	 * - A property you add only here is in the schema but not bound. Read it from
	 *   `$input`.
	 * - If you declare no properties, what you return is the whole schema, written
	 *   by hand. An ability that declares nothing and returns nothing takes no
	 *   input.
	 *
	 * @return array<string, mixed>
	 */
	public function input_schema(): array {
		return array();
	}

	/**
	 * JSON Schema for what this ability returns.
	 *
	 * WordPress checks the result after `handle()`. A result that does not match
	 * is an error.
	 *
	 * An optional `fields` argument lets the caller narrow a wide result, as
	 * WordPress's own abilities do. An agent that needs two of your twenty
	 * properties then reads two:
	 *
	 * ```
	 * #[Property( 'Which properties to return. All of them, if you leave it out.' )]
	 * #[ListOf( 'string' ), Each( new OneOf( 'id', 'title', 'status' ) )]
	 * public array $fields = array( 'id', 'title', 'status' );
	 * ```
	 *
	 * The `OneOf` refuses a name the ability lacks. `handle()` can then filter on
	 * `$this->fields` without checking it first.
	 *
	 * @return array<string, mixed>
	 */
	public function output_schema(): array {
		return array();
	}

	/**
	 * The category this ability is filed under.
	 *
	 * The default is a category named after your plugin, which the toolkit
	 * registers when an ability uses it. Return `'site'` or `'user'` for
	 * WordPress's own categories, or the slug of a category that you registered.
	 * The category must exist by the time abilities register, or WordPress refuses
	 * this ability.
	 *
	 * @return string
	 */
	public function category(): string {
		return $this->abilities()->get_category_slug();
	}

	/**
	 * Whether anything outside your own PHP may call this.
	 *
	 * False by default, as in WordPress. Return true to offer this ability to any
	 * MCP adapter installed on the site. A true here also puts it on the REST API,
	 * unless {@see is_shown_in_rest()} says otherwise.
	 *
	 * {@see permission_check()} still runs for a public ability. It is the only
	 * guard: see the warning on {@see is_shown_in_rest()}.
	 *
	 * @return bool
	 */
	public function is_public(): bool {
		return false;
	}

	/**
	 * Whether this ability is exposed through the REST API.
	 *
	 * Follows {@see is_public()}. WordPress's list and run endpoints both check
	 * this value.
	 *
	 * - The run endpoint checks the input against the schema and calls your
	 *   permission check. It adds no authentication of its own.
	 * - Listing abilities requires a logged-in user. Running one does not.
	 *
	 * Return false from a public ability to keep it available to MCP adapters and
	 * remove it from `wp-json/wp-abilities/v1/abilities`.
	 *
	 * > [!CAUTION]
	 * > **An ability shown in REST is open to anonymous requests.** An anonymous
	 * > request reaches `permission_check()` directly, and its answer decides.
	 * > Read `permission_check()` with a stranger in mind before you return true.
	 *
	 * @return bool
	 */
	public function is_shown_in_rest(): bool {
		return $this->is_public();
	}

	/**
	 * Anything else WordPress or an adapter should record about this ability.
	 *
	 * The parts of `meta` that have no method of their own go here. The toolkit
	 * merges your array under the parts that do:
	 *
	 * - `annotations` comes from {@see effect()}.
	 * - `public` comes from {@see is_public()}.
	 * - `show_in_rest` comes from {@see is_shown_in_rest()}.
	 *
	 * WordPress filters on meta, so
	 * `wp_get_abilities( array( 'meta' => array( 'group' => 'billing' ) ) )`
	 * returns the abilities that declared that value.
	 *
	 * @return array<string, mixed>
	 */
	public function meta(): array {
		return array();
	}

	/**
	 * The module that discovered this ability.
	 *
	 * @return Abilities
	 */
	final protected function abilities(): Abilities {
		return $this->with( Abilities::class );
	}
}
