<?php

/**
 * DevTools API: LayerOverrides class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\DevTools;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * What each layer of a running plugin replaces or removes, as chains.
 *
 * `wp zt doctor --overrides` prints it. Each row is one link of a chain. It
 * names the layer, what it put there, and whether that is in effect.
 *
 * The layers handed in are the plugin's own copy, so only their public
 * methods are called.
 *
 * @internal
 */
final class LayerOverrides {

	/**
	 * Every link of every chain, in layer order.
	 *
	 * `kind` is one of `modules.override`, `paths.override`, `modules.remove`,
	 * `paths.remove`, `skipped` and `left-out`. `position` counts the links of
	 * one target from 0. A removal, a skipped layer and a part left out have one
	 * link each.
	 *
	 * @param object $layers The running plugin's `Layers`.
	 * @return array<int, array{kind: string, target: string, position: int, layer: string, value: string, in_effect: bool}>
	 */
	public static function get_rows( object $layers ): array {
		$applied = $layers->get_applied();

		$rows = \array_merge(
			self::get_module_rows( $applied ),
			self::get_path_rows( $layers, $applied )
		);

		foreach ( $applied as $name => $layer ) {
			foreach ( $layer->get_removed_modules() as $class_name ) {
				$rows[] = self::row( 'modules.remove', (string) $class_name, 0, (string) $name, 'removed', true );
			}

			foreach ( $layer->get_removed_paths() as $path ) {
				$rows[] = self::row( 'paths.remove', (string) $path, 0, (string) $name, 'removed', true );
			}
		}

		foreach ( $layers->get_skipped() as $skipped ) {
			$rows[] = self::row( 'skipped', (string) $skipped['name'], 0, (string) $skipped['name'], (string) $skipped['reason'], false );
		}

		foreach ( $layers->get_conflicts() as $name => $reasons ) {
			foreach ( $reasons as $reason ) {
				$rows[] = self::row( 'left-out', (string) $name, 0, (string) $name, (string) $reason, false );
			}
		}

		return $rows;
	}

	/**
	 * The module chains, built the way the plugin redirects them.
	 *
	 * Each layer's override starts where the class resolves so far, so a later
	 * layer builds on an earlier one's class.
	 *
	 * @param array<string, object> $applied The applied layers, by name, in order.
	 * @return array<int, array{kind: string, target: string, position: int, layer: string, value: string, in_effect: bool}>
	 */
	private static function get_module_rows( array $applied ): array {
		$redirects = array();
		$chains    = array();
		$root_of   = array();

		foreach ( $applied as $name => $layer ) {
			foreach ( $layer->get_overridden_modules() as $from => $to ) {
				$current = (string) $from;

				while ( isset( $redirects[ $current ] ) ) {
					$current = $redirects[ $current ];
				}

				if ( $current === $to ) {
					continue;
				}

				$redirects[ $current ] = (string) $to;
				$root                  = $root_of[ $current ] ?? $current;
				$root_of[ $to ]        = $root;

				$chains[ $root ] ??= array( array( '', $root ) );
				$chains[ $root ][] = array( (string) $name, (string) $to );
			}
		}

		$rows = array();

		foreach ( $chains as $target => $links ) {
			$last = \count( $links ) - 1;

			foreach ( $links as $position => [ $layer, $class_name ] ) {
				$rows[] = self::row( 'modules.override', (string) $target, $position, $layer, $class_name, $position === $last );
			}
		}

		return $rows;
	}

	/**
	 * The path chains: every layer with a copy of a path some layer overrides.
	 *
	 * @param object                $layers  The running plugin's `Layers`.
	 * @param array<string, object> $applied The applied layers, by name, in order.
	 * @return array<int, array{kind: string, target: string, position: int, layer: string, value: string, in_effect: bool}>
	 */
	private static function get_path_rows( object $layers, array $applied ): array {
		$targets = array();

		foreach ( $applied as $layer ) {
			foreach ( $layer->get_overridden_paths() as $path ) {
				$targets[ (string) $path ] = true;
			}
		}

		$rows = array();

		foreach ( \array_keys( $targets ) as $path ) {
			$path      = (string) $path;
			$in_effect = self::get_layer_in_effect( $layers, $applied, $path );
			$position  = 0;

			foreach ( $applied as $name => $layer ) {
				$copy = $layer->get_dir() . '/' . $path;

				if ( ! \file_exists( $copy ) ) {
					continue;
				}

				$rows[] = self::row( 'paths.override', $path, $position++, (string) $name, \is_dir( $copy ) ? 'folder' : 'file', $name === $in_effect );
			}
		}

		return $rows;
	}

	/**
	 * The layer whose copy of a path is used, or null when none is.
	 *
	 * A file is found as the plugin finds it. A folder is taken from the last
	 * layer overriding it with a folder of its own. A later removal clears it.
	 *
	 * @param object                $layers  The running plugin's `Layers`.
	 * @param array<string, object> $applied The applied layers, by name, in order.
	 * @param string                $path    The path, relative to the plugin.
	 * @return string|null
	 */
	private static function get_layer_in_effect( object $layers, array $applied, string $path ): ?string {
		$in_effect = null;

		foreach ( $applied as $name => $layer ) {
			$copy = $layer->get_dir() . '/' . $path;

			if ( \in_array( $path, $layer->get_removed_paths(), true ) ) {
				$in_effect = null;
			} elseif ( \file_exists( $copy ) && ( null === $in_effect || \in_array( $path, $layer->get_overridden_paths(), true ) ) ) {
				$in_effect = (string) $name;
			}
		}

		if ( null === $in_effect || \is_dir( $applied[ $in_effect ]->get_dir() . '/' . $path ) ) {
			return $in_effect;
		}

		// A file: ask the plugin, which also applies the add-on rules.
		try {
			$found = $layers->locate( $path );
		} catch ( \RuntimeException $exception ) {
			unset( $exception );
			return null;
		}

		foreach ( $applied as $name => $layer ) {
			if ( $found === $layer->get_dir() . '/' . $path ) {
				return (string) $name;
			}
		}

		return null;
	}

	/**
	 * Build one row.
	 *
	 * @param string $kind      What the chain is.
	 * @param string $target    The class or path it is about.
	 * @param int    $position  The link's place in the chain, from 0.
	 * @param string $layer     The layer of the link, or empty for the class it starts from.
	 * @param string $value     What the link holds.
	 * @param bool   $in_effect Whether this link is the one used.
	 * @return array{kind: string, target: string, position: int, layer: string, value: string, in_effect: bool}
	 */
	private static function row( string $kind, string $target, int $position, string $layer, string $value, bool $in_effect ): array {
		return array(
			'kind'      => $kind,
			'target'    => $target,
			'position'  => $position,
			'layer'     => $layer,
			'value'     => $value,
			'in_effect' => $in_effect,
		);
	}
}
