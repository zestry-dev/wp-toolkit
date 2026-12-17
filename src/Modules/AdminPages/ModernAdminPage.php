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
 * Extend this instead of {@see AdminPage} for a page that renders its own
 * full-width application shell. Such a page does not use the usual WordPress
 * `.wrap` layout.
 *
 * Everything `AdminPage` offers is unchanged: title, capability, menu
 * placement, nonce-verified POST handling, wiring, and discovery from the same
 * `resources/admin-pages/` directory. To move an existing page here, change
 * its `extends` clause and the `use` line that imports the class.
 *
 * The difference is a CSS reset, inlined before first paint. The page never
 * renders in the default layout and then jumps.
 *
 * The reset applies only on this plugin's own pages. No other wp-admin screen
 * is touched. It changes:
 *
 * - `#wpcontent` and `#wpbody-content` lose their padding. The page starts at
 *   the viewport edge and gets the full width, collapsed sidebar included.
 * - The background is white, and a short page still fills the screen rather
 *   than ending in grey.
 * - `.wrap` and the content wrapper lose their margins, and everything inside
 *   them is `border-box`.
 * - `#wpfooter` is hidden.
 * - `#wpwrap` scrolls on its own below 782px, so a mobile layout does not trap
 *   content.
 *
 * Write no wrapper markup of your own. {@see AdminPages} wraps whatever
 * `render()` echoes in a `.{plugin-slug}-admin-page-content` div, the one
 * element the reset spares.
 *
 * > [!IMPORTANT]
 * > **Admin notices are hidden, so render your own success and failure
 * > messages.** The reset hides everything in `#wpbody-content` except your
 * > content and `#screen-meta`, and `add_settings_error()` and `admin_notices`
 * > print there. WordPress's own script moves a notice after
 * > `<hr class="wp-header-end">` or the
 * first `h1` or `h2` in a `.wrap`. A notice shows only if your markup has one
 * of these elements.
 *
 * @example Taking the full canvas
 * `wp zt make page <name>` generates a file extending `AdminPage`. Changing
 * that one word is the entire migration. Every other method behaves exactly as
 * it did.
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
 *         // No .wrap and no wrapper div: the module supplies the container,
 *         // and a .wrap here would only have its margins reset anyway.
 *         echo '<div id="acme-plugin-app"></div>';
 *     }
 * };
 * ```
 *
 * @example Adding the page's own assets
 * Override `enqueue_assets()`, which runs only while this page is being
 * displayed. The reset is not in it, so there is no `parent::` call to make.
 *
 * ```
 * public function enqueue_assets(): void {
 *     wp_enqueue_script( 'acme-plugin-dashboard' );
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
