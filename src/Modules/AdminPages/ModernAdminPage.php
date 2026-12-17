<?php

/**
 * Admin Pages API: ModernAdminPage base class
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\AdminPages;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

use Zestry\WPToolkit\Modules\AdminPages\Contracts\RendersCriticalStyles;

/**
 * An AdminPage that gives a custom UI the whole admin canvas.
 *
 * Extend this instead of {@see AdminPage} for a page where your own JavaScript
 * app fills the screen. It implements
 * {@see \Zestry\WPToolkit\Modules\AdminPages\Contracts\RendersCriticalStyles},
 * which is how the module knows to inline the reset.
 *
 * Everything `AdminPage` offers is unchanged: title, capability, menu
 * placement, nonce-verified POST handling, wiring, and discovery from the same
 * `resources/admin-pages/` directory. To move an existing page here, change
 * its `extends` clause and the `use` line that imports the class.
 *
 * It adds a small inline CSS reset, so the page does not jump while it loads.
 * The reset applies only on this plugin's own pages. It removes the padding and
 * margins of wp-admin's content area and hides the footer.
 *
 * The page starts at the viewport edge, with a white background.
 *
 * Write no wrapper markup of your own. {@see AdminPages} wraps whatever
 * `render()` echoes in a `.{plugin-slug}-admin-page-content` div, on every page,
 * and the reset spares that div.
 *
 * > [!IMPORTANT]
 * > **WordPress notices are hidden on this page, so render your own success and
 * > failure messages.** `add_settings_error()` and `admin_notices` print into the
 * > area that the reset hides. Use `set_flash()` for a message after saving.
 *
 * @example Taking the full canvas
 * `wp zt make page <name>` generates a file extending `AdminPage`. Change its
 * `extends` and its `use` line. Every other method behaves as before.
 *
 * ```
 * <?php
 * return new class() extends ModernAdminPage {
 *     public function title(): string {
 *         return __( 'Dashboard', 'acme-plugin' );
 *     }
 *     public function capability(): string {
 *         return 'manage_options';
 *     }
 *     public function render(): void {
 *         // Do not add .wrap or a wrapper div; the module provides the container.
 *         echo '<div id="acme-plugin-app"></div>';
 *     }
 * };
 * ```
 *
 * @example Adding the page's own assets
 * Override `enqueue_assets()`, which runs only while this page is being
 * displayed.
 *
 * ```
 * public function enqueue_assets(): void {
 *     wp_enqueue_script( 'acme-plugin_dashboard' );
 * }
 * ```
 */
abstract class ModernAdminPage extends AdminPage implements RendersCriticalStyles {

	/**
	 * The reset, with `%1$s` standing in for the page's body class.
	 *
	 * Every rule is scoped to that class. The reset reaches this plugin's own
	 * pages and no other wp-admin screen. The placeholder is `%1$s` and not
	 * `%s` because the one value is substituted many times.
	 *
	 * @var string
	 */
	private const CRITICAL_STYLES = '
		body.%1$s {
			background: #fff;
		}

		.%1$s #wpwrap {
			overflow-y: auto;
		}

		/* Reset wp-admin padding. */
		.%1$s #wpcontent {
			padding-inline-start: 0;
		}

		.%1$s #wpbody-content {
			padding: 0;
			min-height: calc(100vh - var(--wp-admin--admin-bar--height));
			background: #fff;
		}

		.%1$s.auto-fold #wpcontent {
			padding: 0;
		}

		.%1$s-content,
		.%1$s .wrap {
			margin: 0;
			box-sizing: border-box;
		}

		.%1$s-content *,
		.%1$s .wrap * {
			box-sizing: border-box;
		}

		/* Hide the chrome a full-canvas page does not use. */
		.%1$s #wpfooter {
			display: none;
		}

		.%1$s #wpbody-content > div:not(.%1$s-content):not(#screen-meta) {
			display: none;
		}

		/* Let the browser scroll once there is room for the sidebar. */
		@media (min-width: 782px) {
			.%1$s #wpwrap {
				overflow-y: initial;
			}
		}
	';

	/**
	 * Inline the reset on the `common` style, built once per request.
	 *
	 * The result depends only on get_base_css_classname(), which comes from the
	 * plugin slug. It is built once and cached in a function-local static.
	 * WordPress registers `common` on every admin request and prints it in
	 * `<head>`, so the reset arrives ahead of first paint.
	 *
	 * @return void
	 *
	 * @internal
	 */
	public function enqueue_critical_styles(): void {
		static $critical_styles;

		if ( null === $critical_styles ) {
			$critical_styles = \sprintf(
				self::CRITICAL_STYLES,
				\esc_attr( $this->get_base_css_classname() )
			);
		}

		\wp_add_inline_style( 'common', $critical_styles );
	}
}
