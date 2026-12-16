<?php

/**
 * Admin Pages API: ParentMenu enum
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 * Copyright (c) Zestry
 * Part of Zestry WP Toolkit: https://github.com/zestry-dev/wp-toolkit
 */

declare( strict_types=1 );

namespace Zestry\WPToolkit\Modules\AdminPages;

// Loaded by WordPress, never requested directly.
\defined( 'ABSPATH' ) || exit;

/**
 * The built-in WordPress menus an AdminPage can be nested under.
 *
 * What `AdminPage::parent()` returns decides where the page goes:
 *
 * - One of these cases places the page under that built-in menu.
 * - A slug string nests the page under a custom parent, typically another
 *   AdminPage.
 * - Null places the page by its folder. A file at the root of the pages
 *   directory becomes a top-level menu. Any other file nests under the page of
 *   its top-level folder.
 *
 * The two admin menus hold different sections:
 *
 * - `Sites` exists only in the network menu.
 * - `Posts`, `Media`, `Pages`, `Comments` and `Tools` exist only in a site's
 *   menu.
 *
 * A page that asks for a section its {@see AdminMenu} lacks throws an
 * exception. The page is never registered where nobody sees it.
 */
enum ParentMenu {

	case Dashboard;
	case Posts;
	case Media;
	case Pages;
	case Comments;
	case Themes;
	case Plugins;
	case Users;
	case Tools;
	case Settings;
	case Sites;

	/**
	 * The admin file this menu's entries hang off, in the given menu.
	 *
	 * @param AdminMenu $menu The menu the page belongs to.
	 * @return string
	 * @throws \InvalidArgumentException When that menu has no such section.
	 *
	 * @internal
	 */
	public function get_parent_file( AdminMenu $menu ): string {
		$file = match ( $menu ) {
			AdminMenu::Site    => match ( $this ) {
				self::Dashboard => 'index.php',
				self::Posts     => 'edit.php',
				self::Media     => 'upload.php',
				self::Pages     => 'edit.php?post_type=page',
				self::Comments  => 'edit-comments.php',
				self::Themes    => 'themes.php',
				self::Plugins   => 'plugins.php',
				self::Users     => 'users.php',
				self::Tools     => 'tools.php',
				self::Settings  => 'options-general.php',
				self::Sites     => null,
			},
			AdminMenu::Network => match ( $this ) {
				self::Dashboard => 'index.php',
				self::Themes    => 'themes.php',
				self::Plugins   => 'plugins.php',
				self::Users     => 'users.php',
				self::Settings  => 'settings.php',
				self::Sites     => 'sites.php',
				default         => null,
			},
		};

		if ( null === $file ) {
			throw new \InvalidArgumentException(
				\sprintf( 'The %s admin menu has no "%s" section to nest a page under.', \esc_html( $menu->value ), \esc_html( $this->name ) )
			);
		}

		return $file;
	}
}
