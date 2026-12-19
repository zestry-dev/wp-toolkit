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
use Zestry\WPToolkit\Modules\Validation\Validation;

/**
 * Publishes what your plugin can do, for the REST API and for AI agents.
 *
 * A file in `resources/abilities/` returns an {@see Ability}. Its filename is
 * the name it registers under: `create-order.php` becomes
 * `{plugin-slug}/create-order`.
 *
 * Each ability carries a description and JSON Schemas for its input and output.
 * A program that has never seen your code can call it from them.
 *
 * An ability marked public (see {@see Ability::is_public()}) gets a REST endpoint
 * at `wp-json/wp-abilities/v1/abilities/{ability}/run`. An MCP adapter installed
 * on the site turns the same registration into a tool for an AI agent.
 *
 * MCP, the Model Context Protocol, is how AI agents call tools. You write no
 * protocol code.
 *
 * Requires WordPress 7.1 or newer.
 *
 * > [!IMPORTANT]
 * > You do not need an adapter to build or test abilities. REST works without
 * > one. An adapter is a separate plugin that picks up the same registration.
 *
 * One operation, described once, is reachable from these callers:
 *
 * - a REST client
 * - an AI agent
 * - your own PHP, through {@see run()}
 *
 * @example An ability
 * A typed property with a [`#[Property]`](../validation/property.md) is both the
 * input schema and the value:
 *
 * 1. Declare `public int $id;`. A property with no default is required.
 * 2. WordPress checks the input against it.
 * 3. The module copies the checked value into the property, so you read
 *    `$this->id`.
 *
 * `permission_check()` and `handle()` also get the raw `$input` array, for an
 * ability that declares no properties.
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
 *     #[Property]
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
 * @example Checking that it works
 * Three commands check the REST half end to end. Replace `publish-post` with the
 * name of your ability file.
 *
 * ```bash
 * # Every ability registered on this site, yours among them.
 * wp eval 'echo wp_json_encode( array_keys( wp_get_abilities() ) );'
 *
 * # The endpoint, as a client sees it. Listing needs a logged-in user.
 * curl -s "$(wp option get siteurl)/wp-json/wp-abilities/v1/abilities"
 *
 * # Running one. The arguments go under a single `input`, never at the top level.
 * curl -s -X POST "$(wp option get siteurl)/wp-json/wp-abilities/v1/abilities/acme-plugin/publish-post/run" \
 *   -H 'Content-Type: application/json' -d '{"input":{"id":42}}'
 * ```
 *
 * - An ability missing from the first output is not registered.
 * - An ability missing from the second is registered but not public. A public
 *   ability is shown in REST.
 * - {@see Effect} decides the method. An ability that reads is a `GET`, with
 *   `input` in the query string. This one writes, so it is a `POST` with `input`
 *   in the JSON body.
 *
 * @example Calling one from your own code
 * ```
 * $abilities = $this->with( Abilities::class );
 *
 * // 'publish-post' is the file name, without the plugin slug.
 * $result = $abilities->run( 'publish-post', array( 'id' => 42 ) );
 *
 * if ( is_wp_error( $result ) ) {
 *     // Invalid input, no permission, or the ability said no.
 * }
 * ```
 *
 * @setup-hook init
 * @setup Grouping abilities in your own categories
 * Abilities are grouped in categories. By default yours go in one named after your
 * plugin. To add more:
 *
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
 * The callback runs on `init`, right before the module registers anything.
 * That makes the `__()` calls safe. A call at plugin load would raise a
 * WordPress notice on every request.
 */
class Abilities extends Module implements Bootable {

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
	 * The module keeps the instances, so {@see get_name_of()} compares against the
	 * same instances that WordPress holds the callbacks of.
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
	 * What the last input check built for each ability, by its full name.
	 *
	 * Each entry holds the input, the values built from it, and the closure that
	 * runs its rules. WordPress checks an ability's input, then permission, then
	 * executes, all for one input. This property carries one walk across the three.
	 *
	 * @var array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: \Closure(): (true|\WP_Error)}>
	 */
	private array $prepared = array();

	/**
	 * Declare ability categories of your own.
	 *
	 * WordPress refuses to register an ability whose category does not exist. The
	 * toolkit already registers a category named after your plugin and uses it by
	 * default. Declare your own to split a larger plugin into groups, or to share a
	 * category with another plugin of yours.
	 *
	 * Key the array by slug. A string is the label. An array carries a description
	 * beside the label:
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
	 * A client that lists categories shows the description, so write one.
	 *
	 * - The module registers a slug exactly as given, with no plugin prefix, like
	 *   WordPress's own `site` and `user`.
	 * - An ability's `category()` must return the slug verbatim.
	 * - Choose slugs distinctive enough not to collide. A category already
	 *   registered by WordPress or another plugin stays as it is.
	 *
	 * **Call this method from the entry's callback, as the example does.** The
	 * callback runs on the boot hook, where `__()` is correct. Calling it at
	 * plugin load would report `_load_textdomain_just_in_time` on every request.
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
					\sprintf( 'Ability category "%s" has no label. Give it a label string, or an array with a "label" key.', \esc_html( (string) $slug ) )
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

		$instances = array();
		$files     = array();

		// Every layer's abilities. A folder no layer has gives none, which is not an error.
		foreach ( $this->get_plugin()->get_layers()->find_files( self::ABILITIES_ROOT, array( 'php' ), 0 ) as $file => $path ) {
			$name = \basename( (string) $file, '.php' );

			$instance = require $path;

			if ( ! $instance instanceof Ability ) {
				// An add-on's broken file is left out, outside plugin debug mode.
				if ( $this->get_plugin()->get_layers()->give_way( $path ) ) {
					continue;
				}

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

			// Discovered but switched off: wired first, so is_enabled() can reach a
			// module with `with()`, then nothing about it is registered.
			if ( ! $instance->is_enabled() ) {
				continue;
			}

			// Check here, not in the registry: WordPress refuses a name outside its
			// character set with a _doing_it_wrong() that names no file. The module
			// never rewrites the name to fit.
			if ( ! $this->is_registrable_segment( $name ) ) {
				if ( $this->get_plugin()->get_layers()->give_way( $path ) ) {
					continue;
				}

				throw DiscoveryException::unregistrable_ability_name( \esc_html( $file ), \esc_html( $this->get_ability_name( $name ) ) );
			}

			// A folder means nothing to the name, so two folders can reach one ability.
			if ( isset( $files[ $name ] ) ) {
				$keep = $this->get_plugin()->get_layers()->settle_name_clash( $files[ $name ], $path, $this->get_ability_name( $name ) );

				if ( null === $keep ) {
					throw DiscoveryException::name_collision( 'abilities', \esc_html( $this->get_ability_name( $name ) ), \esc_html( $files[ $name ] ), \esc_html( $path ) );
				}

				if ( $keep !== $path ) {
					continue;
				}
			}

			$files[ $name ]     = $path;
			$instances[ $name ] = $instance;
		}

		$this->discovered = $instances;

		return $this->discovered;
	}

	/**
	 * The full name an ability file registers under.
	 *
	 * The name is your plugin slug and the filename, joined with `/`. The module
	 * reads both as written: `create-order.php` in a plugin slugged `acme-plugin`
	 * registers as `acme-plugin/create-order`.
	 *
	 * WordPress accepts only lowercase letters, digits and dashes in either half.
	 * At discovery the module throws a `DiscoveryException` for a file whose
	 * name has any other character. The message names the file.
	 *
	 * @param string $name The ability's local name, its filename without `.php`.
	 * @return string
	 */
	public function get_ability_name( string $name ): string {
		return $this->get_plugin()->get_namespaced_name( $name, '/' );
	}

	/**
	 * The full name of an ability, from the file it was discovered in.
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
	 * Your plugin slug, in the form WordPress accepts. {@see Ability::category()}
	 * returns it unless the ability returns another category. The module registers
	 * it only if at least one ability uses it.
	 *
	 * @return string
	 */
	public function get_category_slug(): string {
		return $this->get_namespace();
	}

	/**
	 * Run one of this plugin's abilities.
	 *
	 * Pass the local name, which is the filename. The method adds your namespace, so
	 * `run( 'publish-post', … )` calls `{plugin-slug}/publish-post`. The call goes
	 * through the same steps as an outside caller:
	 *
	 * - WordPress checks the input against the schema.
	 * - {@see Ability::permission_check()} runs.
	 * - WordPress checks the result on the way out.
	 *
	 * Returns what the ability returned, or a `WP_Error` if any step fails.
	 *
	 * @param string $name  The ability's local name.
	 * @param mixed  $input Input matching the ability's schema.
	 * @return mixed The ability's result, or a `WP_Error`.
	 * @throws \InvalidArgumentException When this plugin has no such ability.
	 */
	public function run( string $name, mixed $input = null ): mixed {
		$full = $this->get_ability_name( $name );

		// Asking the registry fires wp_abilities_api_init, so this works whether or
		// not anything has used abilities yet in this request. Ask first, not read
		// wp_get_ability()'s null: a miss there calls _doing_it_wrong(), and the
		// exception below is clearer.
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
			// Registering over a category that WordPress or another plugin already has
			// is an error there, and abilities reference the existing one.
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
				// Both callbacks bind the declared properties, because WordPress checks
				// permission first and a check like current_user_can( 'edit_post',
				// $this->id ) reads a property. Only the execute side returns a
				// refusal: WordPress replaces whatever a permission callback returns
				// with a message about permissions.
				/*
				 * Both take null: WordPress calls them with no arguments when an ability
				 * declares no input schema, as every "list everything" and "get status"
				 * ability does.
				 */
				'execute_callback'    => function ( $input = null ) use ( $ability, $name ) {
					[ $built, $rules ] = $this->get_prepared( $this->get_ability_name( $name ), $ability, $input );

					unset( $this->prepared[ $this->get_ability_name( $name ) ] );

					if ( \is_wp_error( $built ) ) {
						return $built;
					}

					// WordPress has checked permission by now, so run the rules that the
					// input check held back.
					$verdict = $rules();

					if ( \is_wp_error( $verdict ) ) {
						return $verdict;
					}

					if ( \is_array( $input ) ) {
						// handle() gets the original input, with each declared value cast and
						// cleaned in place, as the caller would have sent it. It does not
						// get the bound objects.
						$input = \array_merge( $input, $this->with( Validation::class )->to_array( $built ) );
					}

					/*
					 * Bind even with nothing to bind: binding also removes the last call's
					 * arguments from this instance. An ability called with no input would
					 * otherwise still hold them.
					 */
					$this->with( Validation::class )->bind( $ability, $built );

					return $ability->handle( $input );
				},
				'permission_callback' => function ( $input = null ) use ( $ability, $name ) {
					[ $built ] = $this->get_prepared( $this->get_ability_name( $name ), $ability, $input );

					// Input that cannot be built is refused here. permission_check()
					// would read properties that nothing set.
					if ( \is_wp_error( $built ) ) {
						return false;
					}

					$this->with( Validation::class )->bind( $ability, $built );

					return $ability->permission_check( $input );
				},
				'meta'                => \array_merge(
					$ability->meta(),
					array(
						'annotations'  => $ability->effect()->get_annotations(),
						'public'       => $ability->is_public(),
						// Set explicitly, so is_shown_in_rest() decides, not WordPress's
						// fallback to `public`.
						'show_in_rest' => $ability->is_shown_in_rest(),
					)
				),
			);

			// Omit an empty schema: it would describe an ability that accepts or
			// returns nothing. The declarations are the schema, and input_schema() is
			// laid over them to reach what an attribute cannot carry, such as a
			// translated description.
			$input_schema = $this->get_input_schema( $ability, $this->get_ability_name( $name ) );
			if ( array() !== $input_schema ) {
				$args['input_schema'] = $input_schema;
			}

			$output_schema = $ability->output_schema();
			if ( array() !== $output_schema ) {
				$args['output_schema'] = $output_schema;
			}

			// The return value is not checked: `wp_register_ability()` calls
			// `_doing_it_wrong()` on every refusal.
			\wp_register_ability( $this->get_ability_name( $name ), $args );

			$this->registered[ $this->get_ability_name( $name ) ] = $ability;
		}
	}

	/**
	 * Check an ability's input against its declarations, where WordPress checks it.
	 *
	 * One walk checks the input against its schema and reports every problem by
	 * path. It also builds the values that the permission check and handle() read.
	 *
	 * The walk holds each rule's `check()`. WordPress runs this filter before the
	 * permission check, and a rule may look something up. The execute callback
	 * runs the held checks, and WordPress calls it only for an allowed caller.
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

		// An object passes core's check as an array does. From WordPress 7.2 core
		// turns it into an array before execute. Check it the same way here.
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
	 * Both hooks fire the first time anything asks the registry a question, and may
	 * never fire. A request that never uses abilities never reads the directory.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		// The input check uses a filter that older versions never call.
		if ( ! \function_exists( 'wp_register_ability' ) || \version_compare( $GLOBALS['wp_version'], self::REQUIRED_WP_VERSION . '-alpha', '<' ) ) {
			$this->report_missing_api();

			return;
		}

		// Categories first: WordPress initializes that registry ahead of the
		// abilities registry, so an ability can name a category registered here.
		\add_action( 'wp_abilities_api_categories_init', array( $this, 'register_categories' ) );
		\add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );

		\add_filter( 'wp_ability_validate_input', array( $this, 'validate_input' ), 10, 3 );
	}

	/**
	 * The values built for an ability's input, and what runs its rules.
	 *
	 * Takes the values from the check that WordPress last ran on this input. With no
	 * such check (no input, or a skipped check), builds them here with the rules held.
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
	 * The plugin's own category is included only when an ability uses it. A plugin
	 * that files everything under `site` then leaves no empty group.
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
		// No check here: `Plugin` accepts only a slug that WordPress takes as one half
		// of an ability name.
		return $this->get_plugin()->get_slug();
	}

	/**
	 * The schema an ability publishes for its input.
	 *
	 * The declarations are the schema, and `input_schema()` is laid over them.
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
			// An ability's input is JSON, and no schema can describe a file. The
			// property would wait for a value that can never come.
			throw new \InvalidArgumentException(
				\sprintf(
					'The ability %1$s declares an upload, %2$s. An ability\'s input is JSON, which cannot carry a file: take it in a REST route or an AJAX action.',
					\esc_html( $name ),
					\esc_html( \implode( ', ', \array_keys( $files ) ) )
				)
			);
		}

		$schema = $validation->get_schema( $ability, $ability->input_schema() );

		// WordPress fills a missing input only from the schema's default. Without
		// one, a call with no input is refused, even when nothing is required.
		if ( array() !== $schema && ! \array_key_exists( 'default', $schema ) ) {
			$schema['default'] = array();
		}

		return $schema;
	}

	/**
	 * Whether WordPress would accept a value as one half of an ability name.
	 *
	 * The registry matches `^[a-z0-9-]+/[a-z0-9-]+$` (see
	 * `WP_Abilities_Registry::register()`), so underscores are not allowed. The method
	 * tests the name and does not convert it, because `run()` takes the name on disk.
	 *
	 * @param string $value The half to check.
	 * @return bool
	 */
	private function is_registrable_segment( string $value ): bool {
		return 1 === \preg_match( '/^[a-z0-9-]+$/', $value );
	}

	/**
	 * Report that this WordPress has no Abilities API.
	 *
	 * @return void
	 */
	private function report_missing_api(): void {
		\_doing_it_wrong(
			__METHOD__,
			// Not translated: this runs before `init`, where a __() call would
			// itself trigger _load_textdomain_just_in_time.
			'The Abilities module requires WordPress ' . \esc_html( self::REQUIRED_WP_VERSION ) . ' or newer. Nothing was registered.',
			\esc_html( self::REQUIRED_WP_VERSION ) . '.0'
		);
	}
}
