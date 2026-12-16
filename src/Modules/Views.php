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
 * array becomes a local variable in the template. Only names that begin
 * `__include_` are reserved, so every ordinary key reaches the template, `view`
 * and `data` included.
 *
 * The `.php` extension is optional, and a name may address a subdirectory.
 * `'emails/receipt'` and `'emails/receipt.php'` resolve to the same file. A
 * name that escapes the views root throws an `InvalidArgumentException`.
 *
 * @example Rendering a view
 * `render()` echoes the template, and `get()` returns it as a string.
 *
 * ```
 * $views = $plugin->get( Views::class );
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
 * it, `$this` is this module. A template renders a subview with the same
 * `render()` everything else uses, and that costs no variable name.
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
	 * The absolute path of the views root, with symlinks resolved, cached.
	 *
	 * @var string|false|null
	 */
	private string|false|null $real_root = null;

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
	 * Resolve and cache the absolute path of the views root.
	 *
	 * Only a successful resolution is cached, so a root created after a first
	 * miss resolves on a later call.
	 *
	 * @return string|false The resolved root, or false when the directory is absent.
	 */
	private function get_real_root(): string|false {
		if ( $this->real_root === null ) {
			$resolved = \realpath( $this->with( Path::class )->get_plugin_path( self::VIEWS_ROOT ) );
			if ( $resolved === false ) {
				return false;
			}
			$this->real_root = $resolved;
		}

		return $this->real_root;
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

		$full_path = $this->with( Path::class )->get_plugin_path( self::VIEWS_ROOT . '/' . $view . '.php' );

		// Resolve symlinks and .. segments on both the candidate and the root, then
		// require the candidate to sit inside the root. realpath() returns false for
		// a non-existent path, so this also covers the missing-view case.
		$real_view = \realpath( $full_path );
		$real_root = $this->get_real_root();

		// Both messages name the plugin-relative value and never the resolved
		// absolute path. A view name can come from request input, unlike a
		// discovery root, so the message can reach an attacker. The two cases are
		// separate so a mistyped root is not blamed on the view name.
		if ( false === $real_root ) {
			throw new \InvalidArgumentException( 'Views root directory does not exist: ' . \esc_html( self::VIEWS_ROOT ) );
		}

		if ( false === $real_view ) {
			throw new \InvalidArgumentException(
				\sprintf( 'View file does not exist: %s (in views root: %s)', \esc_html( $view ), \esc_html( self::VIEWS_ROOT ) )
			);
		}

		if ( 0 !== \strpos( $real_view, $real_root . DIRECTORY_SEPARATOR ) ) {
			// Resolved outside the views root: refuse without leaking the resolved path.
			throw new \InvalidArgumentException( 'Invalid view name.' );
		}

		return $real_view;
	}
}
