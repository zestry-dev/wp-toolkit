<?php

/**
 * Views API: Views module
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Kernel\Abstracts\Module;

/**
 * Resolves and renders PHP view templates from the plugin directory.
 *
 * A view is an ordinary PHP file under `resources/views/`. Each key in the data
 * array becomes a local variable in the template. Don't start a key with
 * `__include_`: those names are reserved.
 *
 * The `.php` extension is optional, and a name may address a subdirectory.
 * `'emails/receipt'` and `'emails/receipt.php'` resolve to the same file. A
 * name that escapes the views root throws an `InvalidArgumentException`.
 *
 * @example Rendering a view
 * `render()` echoes the template, and `get()` returns it as a string.
 *
 * ```
 * $views = $this->with( Views::class );
 *
 * // Echoes resources/views/emails/receipt.php, with $order and $total in scope:
 * $views->render( 'emails/receipt', array(
 *     'order' => $order,
 *     'total' => $total,
 * ) );
 *
 * // Same, but returns the markup instead of echoing it:
 * $html = $views->get( 'emails/receipt', array( 'order' => $order ) );
 * ```
 *
 * @example Writing a template
 * The template is plain PHP, with the passed data as local variables. Inside
 * it, `$this` is this module, so `$this->render( 'other' )` includes a subview.
 *
 * The leading `-` in `emails/-lines` is a naming habit for partials. It has no
 * effect on rendering.
 *
 * ```
 * <!-- resources/views/emails/receipt.php -->
 * <h1><?php echo esc_html( $order->title ); ?></h1>
 * <?php $this->render( 'emails/-lines', array( 'lines' => $order->lines ) ); ?>
 * ```
 *
 * A template is included and not called, so nothing tells your editor what is
 * in scope. Declare the variables at the top and your editor completes all of
 * them, `$this` included. The generated templates do this:
 *
 * ```
 * @var \Acme\Plugin\Core\Modules\Views $this
 * @var string                             $title
 * ```
 *
 * @example Rendering an admin page
 * An {@see \Zestry\WPToolkit\Modules\AdminPages\AdminPage} calls
 * `$this->view()` and does not resolve this module. `wp zt make page` writes
 * both files. The template gets exactly what the `render()` call names and
 * nothing of the page.
 *
 * You can read its inputs without opening it.
 *
 * ```
 * // resources/admin-pages/settings.php
 * public function render(): void {
 *     $this->view( 'admin-pages/settings', array( 'items' => $this->items ) );
 * }
 * ```
 */
class Views extends Module {

	/**
	 * The plugin-relative directory of view files.
	 */
	const VIEWS_ROOT = 'resources/views';

	/**
	 * The views root in each layer that has one, with symlinks resolved, cached.
	 *
	 * @var string[]
	 */
	private array $real_roots = array();

	/**
	 * Render a view directly to the current output stream.
	 *
	 * @param string               $view The view name.
	 * @param array<string, mixed> $data Variables made available to the view.
	 * @return void
	 * @throws \InvalidArgumentException When the views root or the view is missing, or the view resolves outside the root.
	 */
	public function render( string $view, array $data = array() ): void {
		echo $this->get( $view, $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Render a view and return its output as a string.
	 *
	 * Each key in `$data` becomes a template variable.
	 * `get( 'card', array( 'title' => 'Hello' ) )` makes `$title` available to
	 * `resources/views/card.php`. Escape the data in the template for its
	 * context.
	 *
	 * {@see \Zestry\WPToolkit\Modules\Path::include_file()} includes the
	 * template and reserves the names. Only keys that begin `__include_` are
	 * reserved. A subview costs no name, because a template reaches this module
	 * as `$this`.
	 *
	 * @param string               $view Logical view name.
	 * @param array<string, mixed> $data Variables made available to the view.
	 * @return string Rendered template output.
	 * @throws \InvalidArgumentException When the views root or the view is
	 *      missing, or the view resolves outside the root.
	 */
	public function get( string $view, array $data = array() ): string {
		return $this->with( Path::class )->include_file( $this->normalize_view_path( $view ), $data, $this )['buffer'];
	}

	/**
	 * Resolve and cache the views root of each layer that has one.
	 *
	 * Only a successful resolution is cached, so a root created after a first
	 * miss resolves on a later call.
	 *
	 * @return string[] The resolved roots, empty when no layer has the folder.
	 */
	private function get_real_roots(): array {
		if ( array() === $this->real_roots ) {
			$roots = \array_map( 'realpath', $this->get_plugin()->get_layers()->get_paths( self::VIEWS_ROOT ) );

			$this->real_roots = \array_values( \array_filter( $roots ) );
		}

		return $this->real_roots;
	}

	/**
	 * Convert a view name into the absolute path of an existing PHP file.
	 *
	 * `account/profile` and `account/profile.php` identify the same view. The
	 * file must lie inside the views root.
	 *
	 * The method compares the real path of the file with the real path of the
	 * root, symlinks resolved. `..` segments and symlinks cannot reach an
	 * arbitrary file.
	 *
	 * The method throws when the view is missing or resolves outside the root.
	 *
	 * For a path outside the root, the message is the generic "Invalid view
	 * name." It omits the resolved path. The real path would show the server
	 * layout to whatever displays the error.
	 *
	 * @param string $view Logical view name relative to the views root.
	 * @return string Absolute path to the template file.
	 * @throws \InvalidArgumentException When the views root is missing, the
	 *      view is missing, or the view resolves outside the root.
	 */
	private function normalize_view_path( string $view ): string {
		if ( \str_ends_with( $view, '.php' ) ) {
			$view = \substr( $view, 0, -4 );
		}

		// Each layer may have the view. Layers::locate() picks the one to use.
		$full_path = $this->get_plugin()->get_layers()->locate( self::VIEWS_ROOT . '/' . $view . '.php' );

		// Resolve symlinks and .. segments on both the candidate and the roots, then
		// require the candidate to sit inside a root. realpath() returns false for
		// a non-existent path, so this also covers the missing-view case.
		$real_view  = null === $full_path ? false : \realpath( $full_path );
		$real_roots = $this->get_real_roots();

		// Both messages name the plugin-relative value and never the resolved
		// absolute path. A view name can come from request input, unlike a
		// discovery root, so the message can reach an attacker. The two cases are
		// separate so a mistyped root is not blamed on the view name.
		if ( array() === $real_roots ) {
			throw new \InvalidArgumentException( 'Views root directory does not exist: ' . \esc_html( self::VIEWS_ROOT ) );
		}

		if ( false === $real_view ) {
			throw new \InvalidArgumentException(
				\sprintf( 'View file does not exist: %s (in views root: %s)', \esc_html( $view ), \esc_html( self::VIEWS_ROOT ) )
			);
		}

		foreach ( $real_roots as $real_root ) {
			if ( \str_starts_with( $real_view, $real_root . DIRECTORY_SEPARATOR ) ) {
				return $real_view;
			}
		}

		// Resolved outside every views root: refuse without leaking the resolved path.
		throw new \InvalidArgumentException( 'Invalid view name.' );
	}
}
