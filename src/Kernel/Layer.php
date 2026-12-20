<?php

/**
 * Core API: one layer added to a plugin
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Kernel;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * A folder that adds to the plugin, replaces parts of it, or removes them.
 *
 * {@see Plugin::add_layer()} creates it, and {@see Layers::get_applied()} returns
 * the layers the plugin applied. A layer's folder mirrors the plugin's own layout:
 * its `bootstrap.php` declares more modules, and its `resources/` holds more files.
 *
 * Your config closure, given to `add_layer()`, returns the paths and modules the
 * layer replaces or removes:
 *
 * ```
 * array(
 *     'paths'   => array(
 *         'override' => array( 'resources/admin-pages/settings.php' ),
 *         'remove'   => array( 'resources/admin-pages/welcome.php' ),
 *     ),
 *     'modules' => array(
 *         'override' => array( CssCompiler::class => CustomCssCompiler::class ),
 *         'remove'   => array( WelcomeNotices::class ),
 *     ),
 * )
 * ```
 *
 * ## What each list needs
 *
 * - **`paths.override`** needs a file at the path in an earlier layer and in
 *   this one. A folder entry replaces the whole folder with this layer's.
 * - **`paths.remove`** needs a file at the path in an earlier layer, and none in
 *   this one. To replace a file, list it under `paths.override`.
 * - **`modules.override`** needs both classes declared under one hook key. The
 *   second class extends the first.
 * - **`modules.remove`** needs the class declared, and not built yet.
 *
 * A `modules` entry that breaks its rule throws when the plugin starts. A `paths`
 * entry throws when a module reads that folder.
 */
final class Layer {

	/**
	 * The keys a config may hold: the two groups, and the two lists in each.
	 *
	 * @var array<string, string[]>
	 */
	public const CONFIG_KEYS = array(
		'paths'   => array( 'override', 'remove' ),
		'modules' => array( 'override', 'remove' ),
	);

	/**
	 * The layer's name.
	 *
	 * @var string
	 */
	private string $name;

	/**
	 * The layer's folder, absolute, without a trailing slash.
	 *
	 * @var string
	 */
	private string $dir;

	/**
	 * The closure that returns the layer's config, or null for none.
	 *
	 * @var \Closure|null
	 */
	private ?\Closure $config;

	/**
	 * The oldest version of the plugin this layer works with, or null for any.
	 *
	 * @var string|null
	 */
	private ?string $requires;

	/**
	 * The layer's place among the others: lower comes first.
	 *
	 * @var int
	 */
	private int $priority;

	/**
	 * When the layer was added, counted from 0, which breaks a tie in priority.
	 *
	 * @var int
	 */
	private int $order;

	/**
	 * Whether the layer's folder is inside the plugin's own folder.
	 *
	 * @var bool
	 */
	private bool $is_inside;

	/**
	 * The config the closure returned, once read.
	 *
	 * @var array{paths: array{override: string[], remove: string[]}, modules: array{override: array<string, string>, remove: string[]}}
	 */
	private array $resolved = array(
		'paths'   => array(
			'override' => array(),
			'remove'   => array(),
		),
		'modules' => array(
			'override' => array(),
			'remove'   => array(),
		),
	);

	/**
	 * Creates a layer. {@see Plugin::add_layer()} is the way to add one.
	 *
	 * @param string        $name      The layer's name.
	 * @param string        $dir       The layer's folder.
	 * @param \Closure|null $config    The closure returning the layer's config.
	 * @param string|null   $requires  The oldest plugin version the layer works with.
	 * @param int           $priority  The layer's place among the others.
	 * @param int           $order     When the layer was added.
	 * @param bool          $is_inside Whether the folder is inside the plugin's folder.
	 *
	 * @internal
	 */
	public function __construct( string $name, string $dir, ?\Closure $config, ?string $requires, int $priority, int $order, bool $is_inside ) {
		$this->name      = $name;
		$this->dir       = \rtrim( $dir, '/\\' );
		$this->config    = $config;
		$this->requires  = $requires;
		$this->priority  = $priority;
		$this->order     = $order;
		$this->is_inside = $is_inside;
	}

	/**
	 * Returns the layer's name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return $this->name;
	}

	/**
	 * Returns the layer's folder, absolute, without a trailing slash.
	 *
	 * @return string
	 */
	public function get_dir(): string {
		return $this->dir;
	}

	/**
	 * Returns the oldest version of the plugin this layer works with, or null for any.
	 *
	 * @return string|null
	 */
	public function get_requires(): ?string {
		return $this->requires;
	}

	/**
	 * Returns the layer's priority. Lower comes first.
	 *
	 * @return int
	 */
	public function get_priority(): int {
		return $this->priority;
	}

	/**
	 * Returns when the layer was added, counted from 0.
	 *
	 * @return int
	 */
	public function get_order(): int {
		return $this->order;
	}

	/**
	 * Returns whether the layer's folder is inside the plugin's own folder.
	 *
	 * A layer inside the plugin ships with it, such as `extras/`. A layer outside it
	 * belongs to another plugin, an add-on.
	 *
	 * @return bool
	 */
	public function is_inside(): bool {
		return $this->is_inside;
	}

	/**
	 * Returns the path of the layer's own `bootstrap.php`, which may not exist.
	 *
	 * @return string
	 */
	public function get_bootstrap_file(): string {
		return $this->dir . '/bootstrap.php';
	}

	/**
	 * Returns the plugin-relative paths this layer supplies its own file for.
	 *
	 * @return string[]
	 */
	public function get_overridden_paths(): array {
		return $this->resolved['paths']['override'];
	}

	/**
	 * Returns the plugin-relative paths this layer removes.
	 *
	 * @return string[]
	 */
	public function get_removed_paths(): array {
		return $this->resolved['paths']['remove'];
	}

	/**
	 * Returns the module classes this layer redirects, each to the class replacing it.
	 *
	 * @return array<string, string>
	 */
	public function get_overridden_modules(): array {
		return $this->resolved['modules']['override'];
	}

	/**
	 * Returns the module classes this layer removes.
	 *
	 * @return string[]
	 */
	public function get_removed_modules(): array {
		return $this->resolved['modules']['remove'];
	}

	/**
	 * Calls the config closure and checks the shape of what it returns.
	 *
	 * @return string[] What is wrong with the config, or an empty list.
	 *
	 * @internal
	 */
	public function resolve_config(): array {
		if ( null === $this->config ) {
			return array();
		}

		$config = ( $this->config )();

		if ( ! \is_array( $config ) ) {
			return array( \sprintf( 'The config closure returned %s, not an array.', \get_debug_type( $config ) ) );
		}

		$problems = array();

		foreach ( $config as $group => $entries ) {
			if ( ! \is_string( $group ) || ! isset( self::CONFIG_KEYS[ $group ] ) ) {
				$problems[] = \sprintf( 'The config has the key `%s`. The keys are `paths` and `modules`.', (string) $group );
				continue;
			}

			if ( ! \is_array( $entries ) ) {
				$problems[] = \sprintf( 'The config key `%s` holds %s, not an array.', $group, \get_debug_type( $entries ) );
				continue;
			}

			foreach ( $entries as $intent => $list ) {
				if ( ! \in_array( $intent, self::CONFIG_KEYS[ $group ], true ) ) {
					$problems[] = \sprintf( 'The config has the key `%s.%s`. The keys under `%s` are `override` and `remove`.', $group, (string) $intent, $group );
					continue;
				}

				$problems = \array_merge( $problems, $this->resolve_entries( $group, (string) $intent, $list ) );
			}
		}

		// One entry cannot both replace something and take it away.
		$both = \array_merge(
			\array_intersect( $this->resolved['paths']['override'], $this->resolved['paths']['remove'] ),
			\array_intersect( \array_keys( $this->resolved['modules']['override'] ), $this->resolved['modules']['remove'] )
		);

		foreach ( \array_unique( $both ) as $entry ) {
			$problems[] = \sprintf( 'The config lists `%s` under both `override` and `remove`. Keep one.', $entry );
		}

		return $problems;
	}

	/**
	 * Checks one list of the config and keeps it.
	 *
	 * @param string $group  `paths` or `modules`.
	 * @param string $intent `override` or `remove`.
	 * @param mixed  $values What the config holds there.
	 * @return string[] What is wrong with the list, or an empty list.
	 */
	private function resolve_entries( string $group, string $intent, $values ): array {
		$where = $group . '.' . $intent;

		if ( ! \is_array( $values ) ) {
			return array( \sprintf( 'The config key `%s` holds %s, not an array.', $where, \get_debug_type( $values ) ) );
		}

		$problems = array();

		foreach ( $values as $key => $value ) {
			// modules.override maps a class to the class replacing it; every other list holds strings.
			if ( 'modules' === $group && 'override' === $intent ) {
				if ( ! \is_string( $key ) || ! \is_string( $value ) || '' === $value ) {
					$problems[] = \sprintf( 'The config key `%s` must map a class to the class replacing it.', $where );
					continue;
				}

				$this->resolved[ $group ][ $intent ][ \ltrim( $key, '\\' ) ] = \ltrim( $value, '\\' );
				continue;
			}

			if ( ! \is_string( $value ) ) {
				$problems[] = \sprintf( 'The config key `%s` holds %s, not a string.', $where, \get_debug_type( $value ) );
				continue;
			}

			if ( '' === \trim( $value, '/\\' ) ) {
				$problems[] = \sprintf( 'The config key `%s` holds an empty path or class name.', $where );
				continue;
			}

			if ( 'paths' === $group ) {
				$problem = self::get_path_problem( $value );

				if ( null !== $problem ) {
					$problems[] = \sprintf( 'The config key `%s` names `%s`: %s', $where, $value, $problem );
					continue;
				}
			}

			// One spelling per path, so Path compares it with the files it finds as a string.
			$this->resolved[ $group ][ $intent ][] = 'modules' === $group
				? \ltrim( $value, '\\' )
				: \trim( \str_replace( '\\', '/', $value ), '/' );
		}

		return $problems;
	}

	/**
	 * Says what is wrong with a path in a config, or returns null.
	 *
	 * A path names a file or folder relative to the plugin, as it is when the plugin
	 * runs. The release build leaves `src/` out, so a path under it could never match.
	 *
	 * @param string $path The path as the config gives it.
	 * @return string|null
	 */
	private static function get_path_problem( string $path ): ?string {
		if ( \str_starts_with( $path, '/' ) || \str_starts_with( $path, '\\' ) ) {
			return 'a path is relative to the plugin, without a leading slash.';
		}

		$segments = \explode( '/', \trim( \str_replace( '\\', '/', $path ), '/' ) );

		if ( \in_array( '..', $segments, true ) ) {
			return 'a path cannot leave the folder of the plugin.';
		}

		// Files are matched by their path as a string, so `./a.php` or `a//b.php` would match nothing.
		if ( \in_array( '.', $segments, true ) || \in_array( '', $segments, true ) ) {
			return 'write the path without `.` segments or doubled slashes.';
		}

		if ( 'src' === $segments[0] ) {
			return 'a release has no `src/`. Name the built path under `build/` instead.';
		}

		return null;
	}
}
