<?php

/**
 * Post Types API: PostTypes module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\PostTypes;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Contracts\Bootable;
use Zestry\WPToolkit\Kernel\Abstracts\Module;
use Zestry\WPToolkit\Kernel\Exceptions\DiscoveryException;

/**
 * Discovers plugin custom post types and taxonomies and registers them with
 * WordPress.
 *
 * The post types directory holds one PHP file per post type. Each file returns a
 * {@see PostType} instance and registers under the file's name:
 * `resources/post-types/book.php` registers as `book`. The taxonomies directory
 * works the same way with {@see Taxonomy} instances.
 *
 * These names take the filename as written, with no plugin slug in front,
 * because WordPress limits their length. Add your own prefix in the filename.
 * {@see PostType} explains the risk.
 *
 * Taxonomies are registered after every post type, whatever the file order. A
 * taxonomy can attach to any post type from this plugin.
 *
 * A file can return `false` from `is_enabled()` to skip registration. The two
 * `get_discovered_*()` methods still list it.
 *
 * A directory that does not exist is not an error: your plugin has none of those
 * files yet.
 *
 * @setup-hook init
 */
class PostTypes extends Module implements Bootable {

	/**
	 * The plugin-relative directory of post type files.
	 */
	const POST_TYPES_ROOT = 'resources/post-types';

	/**
	 * The plugin-relative directory of taxonomy files.
	 */
	const TAXONOMIES_ROOT = 'resources/taxonomies';

	/**
	 * Discovered post type instances, indexed by their registered name.
	 *
	 * Null until the directory has been walked. Discovery runs once, so every caller
	 * receives the same instances and {@see get_post_type_of()} recognizes them.
	 *
	 * @var array<string, PostType>|null
	 */
	private ?array $post_types = null;

	/**
	 * Discovered taxonomy instances, indexed by their registered name.
	 *
	 * @var array<string, Taxonomy>|null
	 */
	private ?array $taxonomies = null;

	/**
	 * This post type's registered name.
	 *
	 * @param PostType $post_type The instance to look up.
	 * @return string
	 * @throws \InvalidArgumentException When the instance was not discovered by this module.
	 * @throws DiscoveryException When discovery fails.
	 */
	public function get_post_type_of( PostType $post_type ): string {
		$name = \array_search( $post_type, $this->get_discovered_post_types(), true );

		if ( false === $name ) {
			throw new \InvalidArgumentException(
				\sprintf( 'The given %s instance was not discovered by this PostTypes module.', PostType::class )
			);
		}

		return $name;
	}

	/**
	 * This taxonomy's registered name.
	 *
	 * @param Taxonomy $taxonomy The instance to look up.
	 * @return string
	 * @throws \InvalidArgumentException When the instance was not discovered by this module.
	 * @throws DiscoveryException When discovery fails.
	 */
	public function get_taxonomy_of( Taxonomy $taxonomy ): string {
		$name = \array_search( $taxonomy, $this->get_discovered_taxonomies(), true );

		if ( false === $name ) {
			throw new \InvalidArgumentException(
				\sprintf( 'The given %s instance was not discovered by this PostTypes module.', Taxonomy::class )
			);
		}

		return $name;
	}

	/**
	 * Discover and register every post type, then every taxonomy.
	 *
	 * Post types are registered first. A taxonomy can then name any of them in
	 * `object_types()`, whatever the file order in the two directories.
	 *
	 * This is the only place `is_enabled()` is read. Discovery returns every
	 * file either way, so a file that switches itself off is still listed. Only
	 * registration skips it.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function register_all(): void {
		foreach ( $this->get_discovered_post_types() as $name => $post_type ) {
			if ( ! $post_type->is_enabled() ) {
				continue;
			}

			$result = \register_post_type( $name, $post_type->get_args() );

			// An add-on's post type WordPress refuses is left out, outside plugin debug mode.
			if ( $result instanceof \WP_Error && $this->get_plugin()->get_layers()->give_way( (string) ( new \ReflectionObject( $post_type ) )->getFileName() ) ) {
				continue;
			}

			$this->assert_registered( $result, $name, 'post type' );
		}

		foreach ( $this->get_discovered_taxonomies() as $name => $taxonomy ) {
			if ( ! $taxonomy->is_enabled() ) {
				continue;
			}

			$result = \register_taxonomy( $name, $taxonomy->object_types(), $taxonomy->get_args() );

			if ( $result instanceof \WP_Error && $this->get_plugin()->get_layers()->give_way( (string) ( new \ReflectionObject( $taxonomy ) )->getFileName() ) ) {
				continue;
			}

			$this->assert_registered( $result, $name, 'taxonomy' );
		}
	}

	/**
	 * Every post type this plugin declares, by registered name.
	 *
	 * Returns everything the directory holds, including any file whose
	 * `is_enabled()` returns false. A screen that switches features on can list
	 * the ones currently off. Call `is_enabled()` on an instance to tell them
	 * apart.
	 *
	 * The directory is walked once, and two calls return the same objects.
	 *
	 * @return array<string, PostType> Wired instances keyed by registered name.
	 * @throws DiscoveryException When a file returns the wrong value.
	 */
	public function get_discovered_post_types(): array {
		if ( null !== $this->post_types ) {
			return $this->post_types;
		}

		$this->post_types = array();

		// A post type name is the `post_type` column in wp_posts. The filename is it,
		// verbatim: rewriting one renames every row already stored under it.
		foreach ( $this->get_plugin()->get_layers()->find_files( self::POST_TYPES_ROOT, array( 'php' ), 1 ) as $file => $found ) {
			$name = \basename( $file, '.php' );

			/** @var PostType $instance */
			$instance = require $found;

			if ( ! $instance instanceof PostType ) {
				// An add-on's broken file is left out, outside plugin debug mode.
				if ( $this->get_plugin()->get_layers()->give_way( $found ) ) {
					continue;
				}

				throw new DiscoveryException(
					\sprintf(
						'The file "%s" must return an instance of %s. Got: %s',
						\esc_html( $found ),
						PostType::class,
						\esc_html( \is_object( $instance ) ? $instance::class : \gettype( $instance ) )
					)
				);
			}

			// Wired here rather than at registration, so that is_enabled() can
			// reach a module with `with()` whenever it is asked.
			$this->get_plugin()->wire( $instance );

			$this->post_types[ $name ] = $instance;
		}

		return $this->post_types;
	}

	/**
	 * Every taxonomy this plugin declares, by registered name.
	 *
	 * Returns everything the directory holds, on the same terms as
	 * {@see get_discovered_post_types()}. A file whose `is_enabled()` returns
	 * false is listed here and registered nowhere.
	 *
	 * @return array<string, Taxonomy> Wired instances keyed by registered name.
	 * @throws DiscoveryException When a file returns the wrong value.
	 */
	public function get_discovered_taxonomies(): array {
		if ( null !== $this->taxonomies ) {
			return $this->taxonomies;
		}

		$this->taxonomies = array();

		// A taxonomy name is stored the same way, and is equally not ours to respell.
		foreach ( $this->get_plugin()->get_layers()->find_files( self::TAXONOMIES_ROOT, array( 'php' ), 1 ) as $file => $found ) {
			$name = \basename( $file, '.php' );

			/** @var Taxonomy $instance */
			$instance = require $found;

			if ( ! $instance instanceof Taxonomy ) {
				// An add-on's broken file is left out, outside plugin debug mode.
				if ( $this->get_plugin()->get_layers()->give_way( $found ) ) {
					continue;
				}

				throw new DiscoveryException(
					\sprintf(
						'The file "%s" must return an instance of %s. Got: %s',
						\esc_html( $found ),
						Taxonomy::class,
						\esc_html( \is_object( $instance ) ? $instance::class : \gettype( $instance ) )
					)
				);
			}

			// Wired here rather than at registration, so that is_enabled() can
			// reach a module with `with()` whenever it is asked.
			$this->get_plugin()->wire( $instance );

			$this->taxonomies[ $name ] = $instance;
		}

		return $this->taxonomies;
	}

	/**
	 * Register every post type and taxonomy.
	 *
	 * Runs under the `init` hook key in `bootstrap.php`, at the default priority
	 * (10). WordPress core recommends `init` for `register_post_type()` and
	 * `register_taxonomy()`. Keep the module there, so a post type or taxonomy
	 * exists before anything else on `init` queries it.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function on_boot(): void {
		$this->register_all();
	}

	/**
	 * Throw when WordPress refuses a registration.
	 *
	 * `register_post_type()` and `register_taxonomy()` return a `WP_Error`
	 * instead of throwing. An unchecked call leaves the type absent, with no menu,
	 * no queries and no message.
	 *
	 * The usual cause is a filename longer than WordPress allows. The limit is 20
	 * characters for a post type and 32 for a taxonomy.
	 *
	 * @param mixed  $result What WordPress returned.
	 * @param string $name   The name being registered, from the file.
	 * @param string $kind   `post type` or `taxonomy`, for the message.
	 * @return void
	 * @throws DiscoveryException When WordPress refused the registration.
	 */
	private function assert_registered( mixed $result, string $name, string $kind ): void {
		if ( ! \is_wp_error( $result ) ) {
			return;
		}

		throw DiscoveryException::registration_refused( \esc_html( $kind ), \esc_html( $name ), \esc_html( $result->get_error_message() ) );
	}
}
