<?php

/**
 * Icons API: Icons module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\IconsLibrary;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;
use Zestry\WPToolkit\Kernel\Helpers\Str;
use Zestry\WPToolkit\Modules\Path;

/**
 * Publishes your plugin's SVG icons, for the Icon block and for your own markup.
 *
 * An icon is a file in `resources/svg-icons/`. `arrow-right.php` registers as
 * `{plugin-slug}/arrow-right`. Requires WordPress 7.1 or newer.
 *
 * A registered icon is available in three places:
 *
 * - The editor's icon picker, under a collection named after your plugin.
 * - The REST API, at `wp/v2/icons`.
 * - PHP, through `$icons->get( 'arrow-right' )`.
 *
 * Keep icons simple: filled paths, no `<g>` or `<use>`. WordPress removes the rest.
 *
 * @example An icon
 * **Write icons as `.php`**, so the label can be translated. The template echoes
 * the SVG and returns the icon's label.
 *
 * ```
 * <!-- resources/svg-icons/arrow-right.php -->
 * <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">
 *     <path d="M5 12h14" />
 * </svg>
 * <?php
 * return array(
 *     'label' => __( 'Arrow, pointing right', 'acme-plugin' ),
 * );
 * ```
 *
 * The label is what the picker shows and what a screen reader announces. Return
 * nothing and the label is built from the filename: `arrow-right.php` becomes
 * "Arrow Right", which is not translated.
 *
 * ## What WordPress keeps
 *
 * WordPress cleans every icon through `wp_kses()`, which keeps a few SVG elements
 * and removes the rest:
 *
 * - WordPress 7.1 keeps `<svg>`, `<path>` and `<polygon>`, and drops `stroke`.
 *   Convert outlines to filled shapes, or an outlined icon renders empty.
 * - WordPress 7.2 adds `<rect>`, `<circle>` and the stroke attributes.
 * - On both versions, `<g>`, `<use>`, `<ellipse>` and any attribute outside a
 *   short list are removed.
 *
 * Export icons as filled paths if the plugin supports 7.1.
 *
 * > [!IMPORTANT]
 * > **An icon registers even when WordPress removes parts of it.** It then
 * > renders as a fragment or as nothing. In debug mode (`wp zt debug on`), a
 * > lossy icon throws a {@see DiscoveryException} naming the
 * > file and the loss.
 *
 * @example A plain `.svg`, when that is all you need
 * A bare `.svg` in the same directory is registered too, straight from the file a
 * designer exported. You write nothing.
 *
 * ```
 * resources/svg-icons/
 *   arrow-right.php    a template: translated label, run on every request
 *   logo.svg           a file: label built from the filename, read on demand
 * ```
 *
 * The label is the only difference. `logo.svg` is announced as "Logo" in every
 * language. Use `.svg` only when the label does not matter.
 *
 * `arrow.php` and `arrow.svg` are one icon. Two files with one name throw a
 * DiscoveryException.
 *
 * @example Using one
 * Call `$this->with( IconsLibrary::class )` where you need the module.
 *
 * ```
 * public function render(): string {
 *     $icons = $this->with( IconsLibrary::class );
 *
 *     return $icons->get( 'arrow-right', array( 'size' => 32 ) );
 * }
 * ```
 *
 * @example Naming one something other than its file
 * `name` replaces the name taken from the filename, so an icon can have a name a
 * filename cannot carry:
 *
 * ```
 * <!-- resources/svg-icons/logo-2024.php -->
 * <svg …>…</svg>
 * <?php
 * return array(
 *     'name'  => 'brand-mark',
 *     'label' => __( 'Acme logo', 'acme-plugin' ),
 * );
 * ```
 *
 * **Do not put your plugin slug in `name`.** WordPress names an icon
 * `collection/icon-name`, and the collection is your plugin. The `name` is the half
 * after the slash, so `{plugin-slug}/brand-mark` is what registers.
 *
 * A name you prefix yourself registers as
 * `{plugin-slug}/{plugin-slug}-brand-mark`.
 *
 * Declare a name only when the file cannot be called what the icon is.
 *
 * @setup-hook init
 * @setup To group icons into your own collections:
 * ```
 * // bootstrap.php
 * return array(
 *     'init' => array(
 *         IconsLibrary::class => static function ( IconsLibrary $icons ): void {
 *             $icons->set_default_collection_details(
 *                 __( 'Acme icons', 'acme-plugin' ),
 *                 __( 'Everything Acme draws.', 'acme-plugin' )
 *             );
 *
 *             $icons->add_collections(
 *                 array( 'acme-brand' => __( 'Acme brand', 'acme-plugin' ) )
 *             );
 *         },
 *     ),
 * );
 * ```
 *
 * You have one collection already, slugged with your plugin slug and labelled
 * `{slug} icons` until you say otherwise. Translations are safe in the callback
 * because it runs on `init`.
 *
 * An icon may name a collection another plugin registers, and this module
 * refuses one it cannot find. If yours does, list it under `'init:20'` so that
 * plugin gets its turn first. The number after the colon is the hook priority,
 * and the default is 10.
 */
class IconsLibrary extends Module implements Bootable {

	/**
	 * Where icons are discovered, relative to the plugin root.
	 */
	const SVG_ICONS_ROOT = 'resources/svg-icons';

	/**
	 * Discovered icons as local name => absolute path, once the directory has been walked.
	 *
	 * @var array<string, string>|null
	 */
	private ?array $discovered = null;

	/**
	 * Collections declared through add_collections(), in declaration order.
	 *
	 * @var array<string, array{label: string, description: string}>
	 */
	private array $collections = array();

	/**
	 * Label and description for the plugin's own collection, once stated.
	 *
	 * @var array{label: string, description: string}|null
	 */
	private ?array $default_collection = null;

	/**
	 * The full name each local name registered under, filled as they register.
	 *
	 * @var array<string, string>
	 */
	private array $registered = array();

	/**
	 * Declare icon collections of your own.
	 *
	 * Every icon belongs to one collection, and the editor's picker groups icons by
	 * collection. Your plugin already has a collection named after it. Declare more to
	 * split a large set into groups, or to share a collection with another plugin of
	 * yours.
	 *
	 * Pass an array keyed by slug. A plain string is the label, and an array carries a
	 * description alongside it:
	 *
	 * ```
	 * // bootstrap.php
	 * return array(
	 *     'init' => array(
	 *         IconsLibrary::class => static function ( IconsLibrary $icons ): void {
	 *             $icons->add_collections(
	 *                 array(
	 *                     'acme-brand' => __( 'Acme brand', 'acme-plugin' ),
	 *                     'acme-ui'    => array(
	 *                         'label'       => __( 'Acme interface', 'acme-plugin' ),
	 *                         'description' => __( 'Arrows, spinners and toggles.', 'acme-plugin' ),
	 *                     ),
	 *                 )
	 *             );
	 *         },
	 *     ),
	 * );
	 *
	 * // resources/svg-icons/logo.php
	 * return array(
	 *     'collection' => 'acme-brand',
	 *     'label'      => __( 'Acme logo', 'acme-plugin' ),
	 * );
	 * ```
	 *
	 * A slug is registered as given and is not prefixed with your plugin slug, like
	 * WordPress's own `core`. Choose slugs distinctive enough not to collide. A
	 * collection that another plugin already registered is left as it is, and an icon
	 * may file itself under it.
	 *
	 * > [!IMPORTANT]
	 * > **Call `add_collections()` from the entry's callback, as the example does.**
	 * > The callback runs right before the module registers collections, on `init`
	 * > for an entry under `'init'`. A call at plugin load logs
	 * > `_load_textdomain_just_in_time` every request, and one after boot registers
	 * > nothing.
	 *
	 * @param array<string, string|array{label: string, description?: string}> $collections Labels or configuration, keyed by slug.
	 * @return void
	 * @throws \InvalidArgumentException When an entry is an array without a label.
	 */
	public function add_collections( array $collections ): void {
		foreach ( $collections as $slug => $collection ) {
			$is_config = \is_array( $collection );

			if ( $is_config && ! isset( $collection['label'] ) ) {
				throw new \InvalidArgumentException(
					\sprintf( 'Icon collection "%s" needs a label.', \esc_html( (string) $slug ) )
				);
			}

			$this->collections[ (string) $slug ] = array(
				'label'       => $is_config ? $collection['label'] : $collection,
				'description' => $is_config ? ( $collection['description'] ?? '' ) : '',
			);
		}
	}

	/**
	 * Name the collection your plugin gets by default.
	 *
	 * Its slug stays your plugin slug. This sets the label the picker shows and the
	 * description under it.
	 *
	 * - Without a label, the label is `{slug} icons`.
	 * - An empty description is left out of the registration.
	 *
	 * Call this from the entry's callback, for the reason {@see add_collections()}
	 * gives. A call after the module boots registers nothing.
	 *
	 * @param string $label       What the picker calls this collection.
	 * @param string $description One sentence under it, or '' for none.
	 * @return void
	 */
	public function set_default_collection_details( string $label, string $description = '' ): void {
		$this->default_collection = array(
			'label'       => $label,
			'description' => $description,
		);
	}

	/**
	 * Every discovered icon, as local name => absolute path.
	 *
	 * @return array<string, string>
	 * @throws DiscoveryException When a name cannot be registered.
	 */
	public function get_discovered_icons(): array {
		if ( null !== $this->discovered ) {
			return $this->discovered;
		}

		$this->discovered = array();

		foreach ( $this->get_plugin()->get_layers()->find_files( self::SVG_ICONS_ROOT, array( 'php', 'svg' ), 1 ) as $file => $found ) {
			$name = \pathinfo( $file, PATHINFO_FILENAME );

			// The only way two icon files can collide: `arrow.php` and
			// `arrow.svg` are one name, and only one of them can be it.
			if ( isset( $this->discovered[ $name ] ) ) {
				// Outside debug, an add-on's icon is left out rather than taking the site down.
				$keep = $this->get_plugin()->get_layers()->settle_name_clash( $this->discovered[ $name ], $found, $name );

				if ( null === $keep ) {
					throw DiscoveryException::name_collision(
						'icons',
						\esc_html( $name ),
						\esc_html( \basename( $this->discovered[ $name ] ) ),
						\esc_html( $file )
					);
				}

				$found = $keep;
			}

			$this->discovered[ $name ] = $found;
		}

		return $this->discovered;
	}

	/**
	 * The full name an icon registers under.
	 *
	 * Prefixed with your plugin slug and joined with the `/` the registry expects.
	 * Neither half is rewritten, so `arrow-right` in a plugin slugged `acme-plugin`
	 * registers as `acme-plugin/arrow-right`.
	 *
	 * An icon in a collection of its own is named for that collection instead. The
	 * collection is the half before the slash.
	 *
	 * @param string      $name       The icon's local name.
	 * @param string|null $collection The collection it belongs to, or null for the plugin's own.
	 * @return string
	 */
	public function get_icon_name( string $name, ?string $collection = null ): string {
		return null === $collection
			? $this->get_plugin()->get_namespaced_name( $name, '/' )
			: $collection . '/' . $name;
	}

	/**
	 * The slug of the icon collection registered for this plugin.
	 *
	 * Your plugin slug, which WordPress accepts as a collection slug. It is
	 * registered only when you have an icon to put in it.
	 *
	 * @return string
	 */
	public function get_collection_slug(): string {
		// No check here: `Plugin` accepts only a slug WordPress would take as a
		// collection slug, so this is registrable by construction.
		return $this->get_plugin()->get_slug();
	}

	/**
	 * The markup for one of this plugin's icons.
	 *
	 * Takes the local name and adds your namespace, so `get( 'arrow-right' )` renders
	 * `{plugin-slug}/arrow-right`. The markup comes back sanitized and ready to echo.
	 * `$args` takes these keys:
	 *
	 * - `size`: width and height in pixels, 24 by default. Pass `null` to keep the
	 *   SVG's own dimensions.
	 * - `class`: class names to add.
	 * - `label`: the text a screen reader announces. Without one, the icon is marked
	 *   `aria-hidden`. That suits an icon beside its own label and not one standing
	 *   alone.
	 *
	 * An icon filed under one of your collections is still reached by its local
	 * name. Pass a collection only to tell two icons of the same name apart.
	 *
	 * @param string               $name       The icon's local name.
	 * @param array<string, mixed> $args       `size`, `class` and `label`, as `wp_get_icon()` takes them.
	 * @param string|null          $collection Which collection to read it from.
	 * @return string The SVG markup, or an empty string if there is no such icon.
	 */
	public function get( string $name, array $args = array(), ?string $collection = null ): string {
		if ( null !== $collection ) {
			return \wp_get_icon( $this->get_icon_name( $name, $collection ), $args );
		}

		return \wp_get_icon( $this->registered[ $name ] ?? $this->get_icon_name( $name ), $args );
	}

	/**
	 * Register this plugin's collections and every discovered icon with WordPress.
	 *
	 * Works in two passes. Which collections exist is known only after every icon
	 * is read. A collection must exist before an icon points at it.
	 *
	 * @return void
	 * @throws DiscoveryException When discovery fails, or an icon renders nothing, names a collection that does not exist, or would not survive sanitizing.
	 *
	 * @internal
	 */
	public function register_icons(): void {
		$icons = $this->read_icons();

		// Register the declared collections whether or not an icon uses them.
		// Declaring one is deliberate, so a plugin that named its groups and drew
		// nothing yet still gets them.
		$this->register_collections();

		if ( array() === $icons ) {
			return;
		}

		// The plugin's own collection is derived, not declared, so it waits until
		// there is an icon to put in it. Register it before the icons, which may name it.
		$this->register_default_collection();

		/*
		 * Use this plugin's own debug switch, not `WP_DEBUG`. The check reads every
		 * icon on every request, which is a cost to opt into while working on this
		 * plugin, not one to impose on every site with debugging on.
		 */
		$debugging = $this->get_plugin()->is_plugin_debug();
		$registry  = \WP_Icon_Collections_Registry::get_instance();

		foreach ( $icons as $icon ) {
			// Check the registry, not what this module declared, so an icon may join
			// `core` or a collection another plugin of yours registered. An icon that
			// names no registered collection is refused here, while its file is in hand.
			if ( ! $registry->is_registered( $icon['collection'] ) ) {
				// An add-on's broken file is left out, outside plugin debug mode.
				if ( $this->get_plugin()->get_layers()->give_way( $icon['path'] ) ) {
					continue;
				}

				throw DiscoveryException::unknown_icon_collection( \esc_html( $icon['file'] ), \esc_html( $icon['collection'] ) );
			}

			$icon_name = $this->get_icon_name( $icon['name'], $icon['collection'] );

			/*
			 * A template has already run, so its markup is in hand. An `.svg` is passed
			 * as a path instead, which WordPress reads and sanitizes only when it
			 * renders the icon. A page that uses none of them reads none of the files.
			 */
			\wp_register_icon(
				$icon_name,
				null === $icon['markup']
					? array(
						'label'     => $icon['label'],
						'file_path' => $icon['path'],
					)
					: array(
						'label'   => $icon['label'],
						'content' => $icon['markup'],
					)
			);

			// The first one wins, so a name in two collections still resolves through
			// get(). Name the collection to reach the other.
			$this->registered[ $icon['name'] ] ??= $icon_name;

			if ( $debugging ) {
				$this->assert_nothing_is_stripped(
					$icon['file'],
					$icon['markup'] ?? (string) \file_get_contents( $icon['path'] ),
					$icon_name
				);
			}
		}
	}

	/**
	 * Register the icons once WordPress is ready to take them.
	 *
	 * Runs under the `init` hook key in `bootstrap.php`, after WordPress built its
	 * collections (priority 0) and its own icons (10).
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		if ( ! \function_exists( 'wp_register_icon' ) ) {
			$this->report_missing_api();

			return;
		}

		$this->register_icons();
	}

	/**
	 * Read what an icon template returned about itself.
	 *
	 * The keys are `label`, `name` and `collection`:
	 *
	 * - `name` replaces the name taken from the filename.
	 * - `collection` files the icon under a collection other than the plugin's own.
	 *
	 * A value that is not an array declares nothing, and the defaults stand. That
	 * includes the `1` PHP returns for a template that returns nothing.
	 *
	 * @param mixed $returned Whatever the template returned.
	 * @return array{label?: string, name?: string, collection?: string}
	 */
	private function get_declared( mixed $returned ): array {
		if ( ! \is_array( $returned ) ) {
			return array();
		}

		$declared = array();

		foreach ( array( 'label', 'name', 'collection' ) as $key ) {
			if ( isset( $returned[ $key ] ) && \is_string( $returned[ $key ] ) && '' !== \trim( $returned[ $key ] ) ) {
				$declared[ $key ] = \trim( $returned[ $key ] );
			}
		}

		return $declared;
	}

	/**
	 * Read every discovered icon without registering anything.
	 *
	 * A template runs here, which produces its markup and what it says about itself.
	 * An `.svg` stays on disk. Two files that reach one name in one collection throw
	 * a DiscoveryException, which only a declared `name` can cause.
	 *
	 * @return array<int, array{file: string, path: string, name: string, label: string, collection: string, markup: string|null}>
	 * @throws DiscoveryException When discovery fails, an icon renders nothing, or two reach one name.
	 */
	private function read_icons(): array {
		$icons = array();

		foreach ( $this->get_discovered_icons() as $file_name => $path ) {
			$file     = \basename( $path );
			$declared = array();
			$markup   = null;

			if ( \str_ends_with( $path, '.php' ) ) {
				$included = $this->with( Path::class )->include_file( $path );
				$declared = $this->get_declared( $included['returned'] );
				$markup   = \trim( $included['buffer'] );

				if ( '' === $markup ) {
					if ( $this->get_plugin()->get_layers()->give_way( $path ) ) {
						continue;
					}

					throw DiscoveryException::empty_icon_template( \esc_html( $file ) );
				}
			}

			$name       = $declared['name'] ?? $file_name;
			$collection = $declared['collection'] ?? $this->get_collection_slug();

			// Check here, not in the registry: WordPress refuses a name outside its
			// charset with a _doing_it_wrong() that names no file, and nothing here
			// rewrites the name to fit.
			if ( ! $this->is_registrable_segment( $name ) ) {
				if ( $this->get_plugin()->get_layers()->give_way( $path ) ) {
					continue;
				}

				throw DiscoveryException::unregistrable_icon_name( \esc_html( $file ), \esc_html( $this->get_icon_name( $name, $collection ) ) );
			}

			$key = $collection . '/' . $name;

			if ( isset( $icons[ $key ] ) ) {
				$keep = $this->get_plugin()->get_layers()->settle_name_clash( $icons[ $key ]['path'], $path, $key );

				if ( null === $keep ) {
					throw DiscoveryException::name_collision( 'icons', \esc_html( $key ), \esc_html( $icons[ $key ]['file'] ), \esc_html( $file ) );
				}

				if ( $keep !== $path ) {
					continue;
				}
			}

			$icons[ $key ] = array(
				'file'       => $file,
				'path'       => $path,
				'name'       => $name,
				'label'      => $declared['label'] ?? Str::headline( $name ),
				'collection' => $collection,
				'markup'     => $markup,
			);
		}

		return \array_values( $icons );
	}

	/**
	 * Register every collection declared with {@see add_collections()}, and no others.
	 *
	 * @return void
	 */
	private function register_collections(): void {
		$collections = $this->collections;

		foreach ( $collections as $slug => $collection ) {
			$this->register_collection( $slug, $collection );
		}
	}

	/**
	 * Register one collection, unless something already owns the slug.
	 *
	 * An existing collection is left alone, because registering over one is an
	 * error. Icons that name the slug use the existing collection.
	 *
	 * @param string                                     $slug       The collection slug.
	 * @param array{label: string, description: string}  $collection Its label and description.
	 * @return void
	 */
	private function register_collection( string $slug, array $collection ): void {
		if ( \WP_Icon_Collections_Registry::get_instance()->is_registered( $slug ) ) {
			return;
		}

		$args = array( 'label' => $collection['label'] );

		// Omit an empty description: an absent one is honest, where one generated
		// from the label takes the place of a real one.
		if ( '' !== $collection['description'] ) {
			$args['description'] = $collection['description'];
		}

		\wp_register_icon_collection( $slug, $args );
	}

	/**
	 * Register the collection named after this plugin.
	 *
	 * The collection is derived, not declared. Registering it with no icons would put
	 * an empty group in every picker only because the module is installed. A
	 * declaration for the same slug in {@see add_collections()} wins.
	 *
	 * @return void
	 */
	private function register_default_collection(): void {
		$slug = $this->get_collection_slug();

		if ( isset( $this->collections[ $slug ] ) ) {
			return;
		}

		$this->register_collection( $slug, $this->get_default_collection() );
	}

	/**
	 * Label and description for the collection named after this plugin.
	 *
	 * @return array{label: string, description: string}
	 */
	private function get_default_collection(): array {
		return $this->default_collection ?? array(
			'label'       => \sprintf(
				/* translators: %s: the plugin slug. */
				\__( '%s icons', 'zestry-toolkit' ),
				$this->get_collection_slug()
			),
			'description' => '',
		);
	}

	/**
	 * Throw for an icon that `wp_kses()` would strip parts from.
	 *
	 * `wp_kses()` removes what it does not recognize and keeps the rest. An icon
	 * with anything outside its short list registers without a warning and renders
	 * as a fragment of itself.
	 *
	 * On 7.1 it usually renders as nothing, because a stroked outline loses every
	 * attribute that drew it. WordPress reports only when the whole file
	 * sanitizes away.
	 *
	 * The check renders the icon and compares the result with the template's markup.
	 * It uses the same `wp_kses()` call as production, so it holds no copy of the
	 * allowed list.
	 *
	 * @param string $file      The template's path, for the message.
	 * @param string $content   What the template rendered.
	 * @param string $icon_name The name it registered under.
	 * @return void
	 * @throws DiscoveryException When sanitizing would remove anything.
	 */
	private function assert_nothing_is_stripped( string $file, string $content, string $icon_name ): void {
		$lost = \array_diff(
			$this->get_markup_names( $content ),
			// `size` null so nothing is resized: this asks what survived, and a
			// width WordPress writes in is not something the template lost.
			$this->get_markup_names( \wp_get_icon( $icon_name, array( 'size' => null ) ) )
		);

		if ( array() === $lost ) {
			return;
		}

		throw DiscoveryException::stripped_icon_markup( \esc_html( $file ), \array_map( 'esc_html', $lost ) );
	}

	/**
	 * Every element and attribute name some markup uses.
	 *
	 * Names only, such as `path` and `path[stroke]`, because `wp_kses()` rewrites
	 * quoting and spacing on everything it keeps.
	 *
	 * @param string $markup The markup to read.
	 * @return string[] Unique names, in the order they appear.
	 */
	private function get_markup_names( string $markup ): array {
		$names = array();

		\preg_match_all( '/<([a-z][a-z0-9:-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/i', $markup, $tags, PREG_SET_ORDER );

		foreach ( $tags as $tag ) {
			$element = \strtolower( $tag[1] );
			$names[] = $element;

			\preg_match_all( '/([a-z][a-z0-9:-]*)\s*=/i', $tag[2], $attributes );

			foreach ( $attributes[1] as $attribute ) {
				$names[] = $element . '[' . \strtolower( $attribute ) . ']';
			}
		}

		return \array_values( \array_unique( $names ) );
	}

	/**
	 * Whether WordPress would accept a value as one half of an icon name.
	 *
	 * Both registries match `^[a-z0-9]([a-z0-9_-]*[a-z0-9])?$`. A name takes
	 * lowercase letters, digits, dashes and underscores. It starts and ends with a
	 * letter or digit.
	 *
	 * This is a test, not a converter. A reduced name would register the icon
	 * under a different name, and {@see get()} takes the name as written.
	 *
	 * @param string $value The half to check.
	 * @return bool
	 */
	private function is_registrable_segment( string $value ): bool {
		return 1 === \preg_match( '/^[a-z0-9]([a-z0-9_-]*[a-z0-9])?$/', $value );
	}

	/**
	 * Send a `_doing_it_wrong()` notice that this WordPress has no Icons API.
	 *
	 * @return void
	 */
	private function report_missing_api(): void {
		\_doing_it_wrong(
			__METHOD__,
			// Deliberately not translated: this runs as the module is built,
			// which is before `init` when it is declared under an earlier hook,
			// and there a __() call reports _load_textdomain_just_in_time.
			'The IconsLibrary module needs the Icons API from WordPress 7.1, so it registered no icons. Update WordPress to 7.1 or newer.',
			'7.1.0'
		);
	}
}
