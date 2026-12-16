<?php

/**
 * Abilities API: Abilities module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\Abilities;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Traits\WithFolderWalker;
use Zestry\WPToolkit\Modules\Path;
use Zestry\WPToolkit\Modules\Validation\Validation;

/**
 * Publishes what your plugin can do, for the REST API and for AI agents.
 *
 * A file in `resources/abilities/` returns an {@see Ability}, and its filename is the name
 * it registers under: `create-order.php` becomes `{plugin-slug}/create-order`.
 * Each one carries a description and JSON Schemas for its input and output —
 * enough for something that has never seen your code to call it correctly.
 *
 * WordPress gives every public ability a REST endpoint at
 * `wp-json/wp-abilities/v1/abilities/{ability}/run` for free. An MCP adapter installed on
 * the site turns the same registration into a tool an AI agent can call, also
 * for free: there is no protocol code to write on your side, which is the point
 * of the API. Requires WordPress 7.1 or newer.
 *
 * > [!IMPORTANT]
 * > **No adapter ships with WordPress, and you do not need one to be finished.**
 * > An ability is a registry entry first. WordPress serves the REST half itself,
 * > so that half is testable today; the MCP half is a separate plugin somebody
 * > installs, and whether one is present is a property of the site rather than
 * > of your code. Write and verify against REST, and an adapter picks the same
 * > registration up when it arrives.
 *
 * Three commands prove the REST half end to end, and are worth running once:
 *
 * ```bash
 * # Every ability registered on this site, yours among them.
 * wp eval 'echo wp_json_encode( array_keys( wp_get_abilities() ) );'
 *
 * # And the endpoint, as a client sees it.
 * curl -s "$(wp option get siteurl)/wp-json/wp-abilities/v1/abilities"
 *
 * # Running one. The arguments go under a single `input`, never at the top level.
 * curl -s "$(wp option get siteurl)/wp-json/wp-abilities/v1/abilities/acme-plugin/list-orders/run?input[status]=open"
 * ```
 *
 * An ability missing from the first is not registered; one missing from the
 * second is registered but not {@see Ability::is_public()}. The third is a `GET`
 * because that ability reads; {@see Effect} decides both the method and whether
 * `input` rides in the query string or the JSON body.
 *
 *
 * Abilities are worth writing even when nothing external calls them yet. One
 * ability is one operation, described once, reachable from a REST client, an
 * agent, a WP-CLI command and your own PHP through
 * {@see run()} — instead of the same operation written four times.
 *
 * @example An ability
 * A typed property carrying a [`#[Property]`](../validation/property.md) is both the
 * input schema and the value: it is described once, validated by WordPress, and
 * bound before your code runs. The property says the type, and whether it is
 * required — one with no default has to be supplied.
 *
 * ```
 * // resources/abilities/publish-post.php
 * return new class extends Ability {
 *
 *     public function label(): string {
 *         return __( 'Publish a draft', 'acme-plugin' );
 *     }
 *
 *     public function description(): string {
 *         return __( 'Publishes a draft post immediately. Already-published posts are left alone.', 'acme-plugin' );
 *     }
 *
 *     public function effect(): Effect {
 *         return Effect::Update;
 *     }
 *
 *     public function is_public(): bool {
 *         return true;
 *     }
 *
 *     #[Property( 'The draft to publish.' )]
 *     public int $id;
 *
 *     public function permission_check( mixed $input ): bool {
 *         return current_user_can( 'publish_post', $this->id );
 *     }
 *
 *     public function handle( mixed $input ): mixed {
 *         return array( 'published' => (bool) wp_publish_post( $this->id ) );
 *     }
 * };
 * ```
 *
 * @example Calling one from your own code
 * ```
 * $abilities = $this->with( Abilities::class );
 *
 * $result = $abilities->run( 'publish-post', array( 'id' => 42 ) );
 *
 * if ( is_wp_error( $result ) ) {
 *     // Invalid input, no permission, or the ability said no.
 * }
 * ```
 *
 * @setup-hook init
 * @setup Filing abilities under your own categories
 * ```
 * // bootstrap.php
 * return array(
 *     'init' => array(
 *         Abilities::class => static function ( Abilities $abilities ): void {
 *             $abilities->add_categories(
 *                 array(
 *                     'acme-billing' => array(
 *                         'label'       => __( 'Acme billing', 'acme-plugin' ),
 *                         'description' => __( 'Invoices, refunds and payment methods.', 'acme-plugin' ),
 *                     ),
 *                 )
 *             );
 *         },
 *     ),
 * );
 * ```
 *
 * The callback runs on that hook, right before the module registers anything,
 * which is what makes the `__()` calls safe -- one running at plugin load would
 * report `_load_textdomain_just_in_time` on every request.
 */
class Abilities extends Module implements Bootable {

	use WithFolderWalker;

	/**
	 * Where abilities are discovered, relative to the plugin root.
	 */
	const ABILITIES_ROOT = 'resources/abilities';

	/**
	 * The oldest WordPress this module registers anything on.
	 */
	private const REQUIRED_WP_VERSION = '7.1';

	/**
	 * Discovered abilities by local name, once the directory has been walked.
	 *
	 * Kept rather than rebuilt, so {@see get_name_of()} compares against the same
	 * instances WordPress holds the callbacks of.
	 *
	 * @var array<string, Ability>|null
	 */
	private ?array $discovered = null;

	/**
	 * Categories declared through add_categories(), in declaration order.
	 *
	 * @var array<string, array{label: string, description: string}>
	 */
	private array $categories = array();

	/**
	 * Registered abilities by their full name, for the validation filter.
	 *
	 * @var array<string, Ability>
	 */
	private array $registered = array();

	/**
	 * What the last validation built for each ability, by its full name: the
	 * input it was given, the values built from it, and what runs its rules.
	 *
	 * WordPress validates an ability's input, then checks permission, then
	 * executes, all for one input; this carries the one walk across the three.
	 *
	 * @var array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: \Closure(): (true|\WP_Error)}>
	 */
	private array $prepared = array();

	/**
	 * Declare ability categories of your own.
	 *
	 * Every ability belongs to exactly one category, and WordPress refuses to
	 * register one whose category does not exist. You already have a category
	 * named after your plugin, registered for you and used by default — this is
	 * for splitting a larger plugin into groups a client can show separately, or
	 * for a category shared with another plugin of yours.
	 *
	 * Keyed by slug, the same shape `bootstrap.php` uses for modules. A plain
	 * string is the label, and an array carries a description alongside it:
	 *
	 * ```
	 * // bootstrap.php
	 * return array(
	 *     'init' => array(
	 *         Abilities::class => static function ( Abilities $abilities ): void {
	 *             $abilities->add_categories(
	 *                 array(
	 *                     'acme-billing' => __( 'Acme billing', 'acme-plugin' ),
	 *                     'acme-reports' => array(
	 *                         'label'       => __( 'Acme reports', 'acme-plugin' ),
	 *                         'description' => __( 'Reads sales figures. Changes nothing.', 'acme-plugin' ),
	 *                     ),
	 *                 )
	 *             );
	 *         },
	 *     ),
	 * );
	 *
	 * // resources/abilities/refund-order.php
	 * public function category(): string {
	 *     return 'acme-billing';
	 * }
	 * ```
	 *
	 * The description is worth writing. A client listing categories shows it to
	 * decide which group to look in, so "Reads sales figures. Changes nothing."
	 * earns its place where the generated fallback does not.
	 *
	 * A slug is registered exactly as given and is not namespaced to the plugin:
	 * WordPress's own `site` and `user` are unprefixed, and an ability naming a
	 * category has to match it verbatim. So choose slugs
	 * distinctive enough not to collide — a category already registered by
	 * WordPress or another plugin is left as it is rather than replaced.
	 *
	 * **Call it from the entry's callback, as the example does.** A label and a
	 * description are both user-visible, so they usually want translating, and
	 * that callback runs on the boot hook, where ordinary `__()` is correct --
	 * which is why both are plain strings and nothing here is lazy. Calling it
	 * from somewhere that runs at plugin load would ask for the text domain
	 * before WordPress is ready, reporting `_load_textdomain_just_in_time` on
	 * every request.
	 *
	 * @param array<string, string|array{label: string, description?: string}> $categories Labels or configuration, keyed by slug.
	 * @return void
	 * @throws \InvalidArgumentException When an entry is an array without a label.
	 */
	public function add_categories( array $categories ): void {
		foreach ( $categories as $slug => $category ) {
			$is_config = \is_array( $category );

			if ( $is_config && ! isset( $category['label'] ) ) {
				throw new \InvalidArgumentException(
					\sprintf( 'Ability category "%s" needs a label.', \esc_html( (string) $slug ) )
				);
			}

			$this->categories[ (string) $slug ] = array(
				'label'       => $is_config ? $category['label'] : $category,
				'description' => $is_config ? ( $category['description'] ?? null ) : null,
			);
		}
	}

	/**
	 * Every discovered ability, keyed by its local name.
	 *
	 * @return array<string, Ability> Wired instances keyed by local name.
	 * @throws DiscoveryException When a file returns the wrong value.
	 */
	public function get_discovered_abilities(): array {
		if ( null !== $this->discovered ) {
			return $this->discovered;
		}

		$root_dir = $this->with( Path::class )->get_plugin_path( self::ABILITIES_ROOT );

		if ( ! \is_dir( $root_dir ) ) {
			// Absent: this plugin has none of these yet, which is not an error.
			$this->discovered = array();

			return $this->discovered;
		}

		$instances = array();

		foreach ( $this->walk_folder( $root_dir, array( 'php' ), 0 ) as $file ) {
			$name = \basename( $file, '.php' );
			$path = $root_dir . '/' . $file;

			$instance = require $path;

			if ( ! $instance instanceof Ability ) {
				throw new DiscoveryException(
					\sprintf(
						'The file "%s" must return an instance of %s. Got: %s',
						\esc_html( $path ),
						Ability::class,
						\esc_html( \is_object( $instance ) ? $instance::class : \gettype( $instance ) )
					)
				);
			}

			$this->get_plugin()->wire( $instance );

			// Discovered but switched off: wired first, so is_enabled() can read an
			// module reached with `with()`, then nothing about it is registered.
			if ( ! $instance->is_enabled() ) {
				continue;
			}

			// Checked here rather than left to the registry: WordPress refuses a
			// name outside its charset with a _doing_it_wrong() that names no
			// file, and nothing here rewrites the name to fit.
			if ( ! $this->is_registrable_segment( $name ) ) {
				throw DiscoveryException::unregistrable_ability_name( \esc_html( $file ), \esc_html( $this->get_ability_name( $name ) ) );
			}

			$instances[ $name ] = $instance;
		}

		$this->discovered = $instances;

		return $this->discovered;
	}

	/**
	 * The full name an ability file registers under.
	 *
	 * Namespaced to the plugin, since abilities share one registry with every
	 * other plugin on the site, and joined with the `/` that registry expects.
	 * Both halves are read exactly as written, so `create-order.php` in a plugin
	 * slugged `acme-plugin` registers as `acme-plugin/create-order`.
	 *
	 * WordPress accepts only lowercase letters, digits and dashes in either half.
	 * A file whose name it would refuse is refused here first, when the ability is
	 * discovered — see {@see DiscoveryException::unregistrable_ability_name()}.
	 *
	 * @param string $name The ability's local name — its filename without `.php`.
	 * @return string
	 */
	public function get_ability_name( string $name ): string {
		return $this->get_plugin()->get_namespaced_name( $name, '/' );
	}

	/**
	 * This ability's full name, from the file it was discovered in.
	 *
	 * @param Ability $ability The instance to look up.
	 * @return string
	 * @throws \InvalidArgumentException When the instance was not discovered by this module.
	 */
	public function get_name_of( Ability $ability ): string {
		$name = \array_search( $ability, $this->get_discovered_abilities(), true );

		if ( false === $name ) {
			throw new \InvalidArgumentException(
				\sprintf( 'The given %s instance was not discovered by this Abilities module.', Ability::class )
			);
		}

		return $this->get_ability_name( $name );
	}

	/**
	 * The slug of the category registered for this plugin.
	 *
	 * Your plugin slug, in the form WordPress accepts. It is what
	 * {@see Ability::category()} returns unless an ability says otherwise, and it
	 * is registered only if at least one ability actually uses it.
	 *
	 * @return string
	 */
	public function get_category_slug(): string {
		return $this->get_namespace();
	}

	/**
	 * Run one of this plugin's abilities.
	 *
	 * Takes the local name — the filename — and applies your namespace, so
	 * `run( 'publish-post', … )` calls `{plugin-slug}/publish-post`. Everything
	 * an outside caller gets happens here too: the input is validated against the
	 * schema, {@see Ability::permission_check()} is checked, and the result is
	 * validated on the way out.
	 *
	 * Returns whatever the ability returned, or a `WP_Error` for any of those
	 * three failing. That makes an ability the one implementation of an
	 * operation, called the same way from a CLI command, an admin page or a
	 * cron schedule as from an agent.
	 *
	 * @param string $name  The ability's local name.
	 * @param mixed  $input Input matching the ability's schema.
	 * @return mixed The ability's result, or a `WP_Error`.
	 * @throws \InvalidArgumentException When this plugin has no such ability.
	 */
	public function run( string $name, mixed $input = null ): mixed {
		$full = $this->get_ability_name( $name );

		// Asking the registry is what fires wp_abilities_api_init, so this works
		// whether or not anything has touched abilities yet this request. Asked
		// first rather than reading wp_get_ability()'s null, since that reports a
		// miss with _doing_it_wrong() and the exception below says it better.
		if ( ! \wp_has_ability( $full ) ) {
			throw new \InvalidArgumentException(
				\sprintf( 'The ability "%s" is not registered.', \esc_html( $full ) )
			);
		}

		return \wp_get_ability( $full )->execute( $input );
	}

	/**
	 * Register this plugin's ability categories with WordPress.
	 *
	 * @return void
	 * @throws DiscoveryException When discovery fails.
	 *
	 * @internal
	 */
	public function register_categories(): void {
		foreach ( $this->get_all_categories() as $slug => $category ) {
			// Registering over one WordPress or another plugin already has is an
			// error there, and the existing one is the one abilities reference.
			if ( \wp_has_ability_category( $slug ) ) {
				continue;
			}

			$label = $category['label'];

			\wp_register_ability_category(
				$slug,
				array(
					'label'       => $label,
					'description' => null !== $category['description']
						? $category['description']
						: \sprintf(
							/* translators: %s: ability category label. */
							\__( 'Abilities grouped under %s.', 'zestry-toolkit' ),
							$label
						),
				)
			);
		}
	}

	/**
	 * Register every discovered ability with WordPress.
	 *
	 * @return void
	 * @throws DiscoveryException When discovery fails.
	 *
	 * @internal
	 */
	public function register_abilities(): void {
		foreach ( $this->get_discovered_abilities() as $name => $ability ) {
			$args = array(
				'label'               => $ability->label(),
				'description'         => $ability->description(),
				'category'            => $ability->category(),
				// Bound on the way into both, since WordPress checks permission
				// first and a declared property is what a check like
				// current_user_can( 'edit_post', $this->id ) reads. Only the
				// execute side refuses anything: a permission callback cannot
				// carry a refusal, since WordPress replaces whatever it returns
				// with a message about permissions.
				/*
				 * Both take null, because WordPress calls them with no arguments
				 * at all when an ability declares no input schema -- which is the
				 * shape of every "list everything" and "get status" there is.
				 */
				'execute_callback'    => function ( $input = null ) use ( $ability, $name ) {
					[ $built, $rules ] = $this->get_prepared( $this->get_ability_name( $name ), $ability, $input );

					unset( $this->prepared[ $this->get_ability_name( $name ) ] );

					if ( \is_wp_error( $built ) ) {
						return $built;
					}

					// WordPress has checked permission by now, so the rules run
					// here: validation held them back.
					$verdict = $rules();

					if ( \is_wp_error( $verdict ) ) {
						return $verdict;
					}

					if ( \is_array( $input ) ) {
						// handle() is given the input it was always given, with
						// each declared value cast and cleaned in place -- as the
						// caller would have sent it, not as the objects bound.
						$input = \array_merge( $input, $this->with( Validation::class )->to_array( $built ) );
					}

					/*
					 * Bound even with nothing to bind, because binding is also
					 * what takes the last call's arguments back off this same
					 * instance -- and an ability invoked with no input at all is
					 * exactly the call that would otherwise still be holding
					 * them.
					 */
					$this->with( Validation::class )->bind( $ability, $built );

					return $ability->handle( $input );
				},
				'permission_callback' => function ( $input = null ) use ( $ability, $name ) {
					[ $built ] = $this->get_prepared( $this->get_ability_name( $name ), $ability, $input );

					// Input that cannot even be cast binds nothing: execute is
					// where the refusal is reported.
					$this->with( Validation::class )->bind( $ability, \is_wp_error( $built ) ? array() : $built );

					return $ability->permission_check( $input );
				},
				'meta'                => \array_merge(
					$ability->meta(),
					array(
						'annotations'  => $ability->effect()->get_annotations(),
						'public'       => $ability->is_public(),
						// Written rather than left to WordPress's own fallback
						// to `public`, so is_shown_in_rest() is the answer.
						'show_in_rest' => $ability->is_shown_in_rest(),
					)
				),
			);

			// Omitted rather than empty: an empty schema is a schema, and would
			// describe an ability that accepts or returns nothing at all.
			//
			// The declarations are the schema, and input_schema() is stated over
			// them -- which is the only way to reach the parts an attribute cannot
			// carry, a translated description first among them.
			$input_schema = $this->get_input_schema( $ability, $this->get_ability_name( $name ) );
			if ( array() !== $input_schema ) {
				$args['input_schema'] = $input_schema;
			}

			$output_schema = $ability->output_schema();
			if ( array() !== $output_schema ) {
				$args['output_schema'] = $output_schema;
			}

			// The return is deliberately not checked: `wp_register_ability()`
			// calls `_doing_it_wrong()` on every refusal, so WordPress has
			// already reported it.
			\wp_register_ability( $this->get_ability_name( $name ), $args );

			$this->registered[ $this->get_ability_name( $name ) ] = $ability;
		}
	}

	/**
	 * Check an ability's input against its declarations where WordPress
	 * validates it.
	 *
	 * One walk checks the input against its schema, reporting every problem by
	 * path, and builds the values the permission check and handle() will read.
	 * Each rule's `check()` is held: WordPress runs this before it checks
	 * permission, and a rule is the plugin's own code, which may look something
	 * up. The execute callback runs them, which WordPress calls only for a
	 * caller the permission check allowed in.
	 *
	 * @param true|\WP_Error $is_valid     What the schema check decided.
	 * @param mixed          $input        The input as it was sent.
	 * @param string         $ability_name The ability's full name.
	 * @return true|\WP_Error
	 *
	 * @internal
	 */
	public function validate_input( $is_valid, mixed $input, string $ability_name ) {
		$ability = $this->registered[ $ability_name ] ?? null;

		if ( true !== $is_valid || null === $ability || ! ( \is_array( $input ) || \is_object( $input ) ) ) {
			return $is_valid;
		}

		// An object passes core's check as readily as an array, and core turns
		// it into one before execute -- so it is checked the same way here.
		$input = \rest_sanitize_object( $input );

		[ $built, $rules ] = $this->with( Validation::class )->resolve_holding_rules( $ability, $input, 'ability_invalid_input', $ability->input_schema() );

		if ( \is_wp_error( $built ) ) {
			return $built;
		}

		$this->prepared[ $ability_name ] = array( $input, $built, $rules );

		return true;
	}

	/**
	 * Register the two hooks WordPress builds its ability registries on.
	 *
	 * Both fire the first time anything asks the registry a question, which may
	 * be an admin page, a REST request, or {@see run()} — and may never happen at
	 * all. Discovery is deferred to them, so a request that never touches
	 * abilities never reads the directory.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		// Input is checked from a filter older versions never call.
		if ( ! \function_exists( 'wp_register_ability' ) || \version_compare( $GLOBALS['wp_version'], self::REQUIRED_WP_VERSION . '-alpha', '<' ) ) {
			$this->report_missing_api();

			return;
		}

		// Categories first: WordPress initializes that registry ahead of the
		// abilities one precisely so an ability can name a category registered here.
		\add_action( 'wp_abilities_api_categories_init', array( $this, 'register_categories' ) );
		\add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );

		\add_filter( 'wp_ability_validate_input', array( $this, 'validate_input' ), 10, 3 );
	}

	/**
	 * The values built for an ability's input, and what runs its rules.
	 *
	 * Taken from the validation WordPress just ran on this input when there
	 * was one. Otherwise -- no input at all, or a call that skipped validation
	 * -- built here, with its rules held all the same.
	 *
	 * @param string  $ability_name The ability's full name.
	 * @param Ability $ability      The ability.
	 * @param mixed   $input        The input WordPress passed the callback.
	 * @return array{0: array<string, mixed>|\WP_Error, 1: \Closure(): (true|\WP_Error)}
	 */
	private function get_prepared( string $ability_name, Ability $ability, mixed $input ): array {
		if ( ! \is_array( $input ) ) {
			return array(
				array(),
				static function () {
					return true;
				},
			);
		}

		$prepared = $this->prepared[ $ability_name ] ?? null;

		if ( null !== $prepared && $prepared[0] === $input ) {
			return array( $prepared[1], $prepared[2] );
		}

		return $this->with( Validation::class )->resolve_holding_rules( $ability, $input, 'ability_invalid_input', $ability->input_schema() );
	}

	/**
	 * Every category to register: the ones declared, plus this plugin's own.
	 *
	 * The plugin's own is included only when an ability actually asks for it, so
	 * a plugin that files everything under `site` does not leave an empty group
	 * in every client that lists categories.
	 *
	 * @return array<string, array{label: string, description: string|null}>
	 * @throws DiscoveryException When discovery fails.
	 */
	private function get_all_categories(): array {
		$categories = $this->categories;
		$own        = $this->get_category_slug();

		if ( isset( $categories[ $own ] ) ) {
			return $categories;
		}

		foreach ( $this->get_discovered_abilities() as $ability ) {
			if ( $own !== $ability->category() ) {
				continue;
			}

			$name = (string) $this->get_plugin()->get_header( 'Plugin Name' );

			$categories[ $own ] = array(
				'label'       => '' !== $name ? $name : $own,
				'description' => null,
			);

			break;
		}

		return $categories;
	}

	/**
	 * This plugin's half of every ability name, and its own category's slug.
	 *
	 * @return string
	 */
	private function get_namespace(): string {
		// No check here: `Plugin` accepts only a slug WordPress would take as one
		// half of an ability name, so this half is registrable by construction.
		return $this->get_plugin()->get_slug();
	}

	/**
	 * The schema an ability publishes for its input.
	 *
	 * The declarations are the schema, and `input_schema()` is stated over them.
	 *
	 * @param Ability $ability The ability.
	 * @param string  $name    Its full name, for the error message.
	 * @return array<string, mixed> The schema, or an empty array when it declares nothing.
	 * @throws \InvalidArgumentException When it declares an upload, or a declaration cannot be described.
	 */
	private function get_input_schema( Ability $ability, string $name ): array {
		$validation = $this->with( Validation::class );
		$files      = $validation->get_file_properties( $ability );

		if ( array() !== $files ) {
			// An ability's input is JSON, and no schema can describe a file --
			// so the property would wait for a value that can never come.
			throw new \InvalidArgumentException(
				\sprintf(
					'The ability %1$s declares an upload, %2$s. An ability\'s input is JSON, which cannot carry a file: take it in a REST route or an AJAX action.',
					\esc_html( $name ),
					\esc_html( \implode( ', ', \array_keys( $files ) ) )
				)
			);
		}

		return $validation->get_schema( $ability, $ability->input_schema() );
	}

	/**
	 * Whether WordPress would accept a value as one half of an ability name.
	 *
	 * The registry matches `^[a-z0-9-]+/[a-z0-9-]+$` (see
	 * `WP_Abilities_Registry::register()`), so each half takes lowercase letters,
	 * digits and dashes and nothing else. Underscores are the common case in a
	 * plugin slug and a filename, and are not allowed here.
	 *
	 * A test rather than a converter: reducing the name to fit would register an
	 * ability under something other than what its file is called, and `run()`
	 * takes the name on disk.
	 *
	 * @param string $value The half to check.
	 * @return bool
	 */
	private function is_registrable_segment( string $value ): bool {
		return 1 === \preg_match( '/^[a-z0-9-]+$/', $value );
	}

	/**
	 * Say that this WordPress has no Abilities API, so nothing was registered.
	 *
	 * @return void
	 */
	private function report_missing_api(): void {
		\_doing_it_wrong(
			__METHOD__,
			// Deliberately not translated: this runs before `init`, where a
			// __() call would itself trigger _load_textdomain_just_in_time.
			'The Abilities module requires WordPress ' . \esc_html( self::REQUIRED_WP_VERSION ) . ' or newer. Nothing was registered.',
			\esc_html( self::REQUIRED_WP_VERSION ) . '.0'
		);
	}
}
